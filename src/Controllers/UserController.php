<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\PasswordPolicy;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\User;
use PDOException;
use RuntimeException;

/**
 * Gestion des comptes utilisateurs réservée exclusivement à l'ADMIN (EF-04, EF-06, ENF-05).
 */
final class UserController
{
    public function index(): void
    {
        $admin = Auth::requireRole(['ADMIN']);

        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'role' => trim((string) ($_GET['role'] ?? '')),
            'status' => trim((string) ($_GET['status'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = User::listPaginated($filters, $page);

        echo View::render(
            'users/index',
            [
                'title' => 'Comptes et rôles',
                'user' => Auth::viewUser($admin),
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/users',
            ],
            'layout'
        );
    }

    /**
     * Affiche un refus métier. Une erreur PDO, qui hérite de RuntimeException, n'est jamais montrée.
     */
    private function refuse(RuntimeException $exception, string $path): never
    {
        if ($exception instanceof PDOException) {
            throw $exception;
        }
        flash_set('error', $exception->getMessage());
        redirect($path);
    }

    public function createForm(): void
    {
        $admin = Auth::requireRole(['ADMIN']);

        echo View::render(
            'users/form',
            [
                'title' => 'Nouveau compte utilisateur',
                'user' => Auth::viewUser($admin),
                'account' => null,
                'staffOptions' => User::availableStaff(0),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/users',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireRole(['ADMIN']);

        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = strtoupper(trim((string) ($_POST['role'] ?? '')));
        $isCoordinator = !empty($_POST['is_coordinator']) && $role === 'PEDAGOGIQUE';
        $status = ($_POST['status'] ?? 'actif') === 'inactif' ? 'inactif' : 'actif';
        $tempPassword = (string) ($_POST['password'] ?? '');
        $rawStaffId = trim((string) ($_POST['staff_id'] ?? ''));
        $staffId = ctype_digit($rawStaffId) && (int) $rawStaffId > 0 ? (int) $rawStaffId : null;

        $errors = $this->validateAccount($username, $email, $role, 0);
        if (!$this->isStaffAvailable($staffId, 0)) {
            $errors[] = 'Le dossier du personnel choisi est introuvable ou déjà lié à un autre compte.';
        }
        $refusal = PasswordPolicy::refusal($tempPassword, $username, $email);
        if ($refusal !== null) {
            $errors[] = $refusal;
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/users/create');
        }

        try {
            $newId = Database::audited(
                static fn () => User::create([
                    'staff_id' => $staffId,
                    'username' => $username,
                    'email' => $email,
                    'password' => $tempPassword,
                    'role' => $role,
                    'is_coordinator' => $isCoordinator,
                    'status' => $status,
                ]),
                static fn (int $newId) => AuditLog::write(
                    (int) $admin['user_id'],
                    'user_created',
                    'users',
                    $newId,
                    sprintf('Création du compte %s (rôle %s%s).', $username, $role, $isCoordinator ? ', coordinateur' : '')
                )
            );
        } catch (RuntimeException $exception) {
            $this->refuse($exception, '/users/create');
        }

        flash_set('success', 'Compte créé. Le mot de passe temporaire est valable 72 heures et devra être changé à la première connexion.');
        redirect('/users');
    }

    public function editForm(): void
    {
        $admin = Auth::requireRole(['ADMIN']);
        $userId = (int) ($_GET['id'] ?? 0);
        $account = $userId > 0 ? User::findById($userId) : null;

        if ($account === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Compte introuvable',
                'message' => 'Le compte demandé n’existe pas.',
            ]);
            return;
        }

        echo View::render(
            'users/form',
            [
                'title' => 'Modifier le compte ' . (string) $account['username'],
                'user' => Auth::viewUser($admin),
                'account' => $account,
                'staffOptions' => User::availableStaff((int) ($account['staff_id'] ?? 0)),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/users',
            ],
            'layout'
        );
    }

    public function update(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireRole(['ADMIN']);

        $userId = (int) ($_POST['user_id'] ?? 0);
        $account = $userId > 0 ? User::findById($userId) : null;
        if ($account === null) {
            flash_set('error', 'Compte introuvable.');
            redirect('/users');
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = strtoupper(trim((string) ($_POST['role'] ?? '')));
        $isCoordinator = !empty($_POST['is_coordinator']) && $role === 'PEDAGOGIQUE';
        $status = ($_POST['status'] ?? 'actif') === 'inactif' ? 'inactif' : 'actif';
        $rawStaffId = trim((string) ($_POST['staff_id'] ?? ''));
        $staffId = ctype_digit($rawStaffId) && (int) $rawStaffId > 0 ? (int) $rawStaffId : null;

        $errors = $this->validateAccount($username, $email, $role, $userId);
        if (!$this->isStaffAvailable($staffId, (int) ($account['staff_id'] ?? 0))) {
            $errors[] = 'Le dossier du personnel choisi est introuvable ou déjà lié à un autre compte.';
        }

        // Protection anti-verrouillage de son propre compte administrateur
        if ($userId === (int) $admin['user_id']) {
            if ($status !== 'actif') {
                $errors[] = 'Vous ne pouvez pas désactiver votre propre compte.';
            }
            if ($role !== 'ADMIN') {
                $errors[] = 'Vous ne pouvez pas retirer votre propre rôle ADMIN.';
            }
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/users/edit?id=' . $userId);
        }

        try {
            Database::audited(
                static fn () => User::update($userId, [
                    'staff_id' => $staffId,
                    'username' => $username,
                    'email' => $email,
                    'role' => $role,
                    'is_coordinator' => $isCoordinator,
                    'status' => $status,
                ]),
                static fn () => AuditLog::write(
                    (int) $admin['user_id'],
                    'user_updated',
                    'users',
                    $userId,
                    sprintf('Modification de %s (rôle %s%s, statut %s).', $username, $role, $isCoordinator ? ', coordinateur' : '', $status)
                )
            );
        } catch (RuntimeException $exception) {
            $this->refuse($exception, '/users/edit?id=' . $userId);
        }

        flash_set('success', 'Le compte a été mis à jour.');
        redirect('/users');
    }

    public function toggleStatus(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireRole(['ADMIN']);

        $userId = (int) ($_POST['user_id'] ?? 0);
        $account = $userId > 0 ? User::findById($userId) : null;
        if ($account === null) {
            flash_set('error', 'Compte introuvable.');
            redirect('/users');
        }

        if ($userId === (int) $admin['user_id']) {
            flash_set('error', 'Vous ne pouvez pas désactiver votre propre compte administrateur.');
            redirect('/users');
        }

        $nextStatus = (string) $account['status'] === 'actif' ? 'inactif' : 'actif';
        try {
            Database::audited(
                static fn () => User::setStatus($userId, $nextStatus),
                static fn () => AuditLog::write(
                    (int) $admin['user_id'],
                    $nextStatus === 'actif' ? 'user_activated' : 'user_deactivated',
                    'users',
                    $userId,
                    sprintf('Compte %s passé au statut %s.', (string) $account['username'], $nextStatus)
                )
            );
        } catch (RuntimeException $exception) {
            $this->refuse($exception, '/users');
        }

        flash_set(
            'success',
            $nextStatus === 'actif'
                ? 'Compte réactivé.'
                : 'Compte désactivé : son accès est coupé dès la requête suivante.'
        );
        redirect('/users');
    }

    public function resetPasswordForm(): void
    {
        $admin = Auth::requireRole(['ADMIN']);
        $userId = (int) ($_GET['id'] ?? 0);
        $account = $userId > 0 ? User::findById($userId) : null;

        if ($account === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Compte introuvable',
                'message' => 'Le compte demandé n’existe pas.',
            ]);
            return;
        }

        echo View::render(
            'users/reset_password',
            [
                'title' => 'Réinitialiser le mot de passe',
                'user' => Auth::viewUser($admin),
                'account' => $account,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/users',
            ],
            'layout'
        );
    }

    public function resetPassword(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireRole(['ADMIN']);

        $userId = (int) ($_POST['user_id'] ?? 0);
        $account = $userId > 0 ? User::findById($userId) : null;
        if ($account === null) {
            flash_set('error', 'Compte introuvable.');
            redirect('/users');
        }

        $tempPassword = (string) ($_POST['temporary_password'] ?? '');
        $refusal = PasswordPolicy::refusal($tempPassword, (string) $account['username'], (string) $account['email']);
        if ($refusal !== null) {
            flash_set('error', $refusal);
            redirect('/users/reset-password?id=' . $userId);
        }

        Database::audited(
            static fn () => User::updatePassword($userId, $tempPassword, true),
            static fn () => AuditLog::write(
                (int) $admin['user_id'],
                'password_reset',
                'users',
                $userId,
                sprintf('Réinitialisation du mot de passe de %s (changement forcé).', (string) $account['username'])
            )
        );

        flash_set('success', 'Mot de passe temporaire enregistré. Il est valable 72 heures et devra être changé à la prochaine connexion.');
        redirect('/users');
    }

    private function isStaffAvailable(?int $staffId, int $currentStaffId): bool
    {
        return $staffId === null
            || in_array($staffId, array_map('intval', array_column(User::availableStaff($currentStaffId), 'staff_id')), true);
    }

    /**
     * @return list<string>
     */
    private function validateAccount(string $username, string $email, string $role, int $excludeUserId): array
    {
        $errors = [];

        if ($username === '' || mb_strlen($username, 'UTF-8') < 3 || mb_strlen($username, 'UTF-8') > 80) {
            $errors[] = 'Le nom d’utilisateur doit contenir entre 3 et 80 caractères.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
            $errors[] = 'Le nom d’utilisateur ne doit contenir que lettres, chiffres, points, tirets ou tirets bas.';
        }

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Veuillez saisir une adresse e-mail valide.';
        } elseif (mb_strlen($email, 'UTF-8') > 190) {
            $errors[] = 'L’adresse e-mail ne doit pas dépasser 190 caractères.';
        }

        if (!in_array($role, User::ALLOWED_ROLES, true)) {
            $errors[] = 'Rôle sélectionné invalide.';
        }

        if ($errors === []) {
            $conflict = User::existsConflict($username, $email, $excludeUserId);
            if ($conflict !== null) {
                $errors[] = $conflict;
            }
        }

        return $errors;
    }
}
