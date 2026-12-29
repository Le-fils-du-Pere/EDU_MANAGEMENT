<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\PasswordPolicy;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\LoginThrottle;
use App\Models\User;

/**
 * Contrôleur d'authentification, changement de mot de passe et profil (EF-01 à EF-07).
 */
final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user !== null && !empty($user['must_change_password'])) {
                redirect('/password');
            }
            redirect('/');
        }

        echo View::render('auth/login', [
            'title' => 'Connexion',
            'csrfToken' => Csrf::token(),
            'flashes' => flash_get(),
            'oldIdentifier' => '',
        ]);
    }

    public function login(): void
    {
        Csrf::requireValid();

        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $result = Auth::attempt($identifier, $password);
        if (!$result['ok']) {
            flash_set('error', (string) $result['error']);
            http_response_code(401);
            echo View::render('auth/login', [
                'title' => 'Connexion',
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'oldIdentifier' => $identifier,
            ]);
            return;
        }

        if ($result['must_change_password']) {
            flash_set('warning', 'Première connexion : veuillez définir un mot de passe personnel (10 caractères minimum).');
            redirect('/password');
        }

        flash_set('success', 'Connexion réussie.');
        redirect('/');
    }

    public function logout(): void
    {
        Csrf::requireValid();
        Auth::logout(true);
        start_secure_session();
        flash_set('info', 'Vous avez été déconnecté.');
        redirect('/login');
    }

    public function showPasswordForm(): void
    {
        $user = Auth::requireAuth(true);

        echo View::render(
            'auth/password',
            [
                'title' => 'Changer le mot de passe',
                'user' => Auth::viewUser($user),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'forced' => !empty($user['must_change_password']),
                'currentPath' => '/password',
            ],
            'layout'
        );
    }

    public function changePassword(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAuth(true);

        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $userId = (int) $user['user_id'];
        $errors = [];

        // Une session laissée ouverte ne doit pas permettre de deviner le mot de passe actuel.
        $attempt = LoginThrottle::reservePasswordCheck($userId);
        if (!$attempt['allowed']) {
            flash_set('error', 'Trop d’essais avec un mot de passe actuel incorrect. Patientez 15 minutes.');
            redirect('/password');
        }
        if (password_verify($currentPassword, (string) $user['password_hash'])) {
            LoginThrottle::clearPasswordCheck($userId);
        } else {
            AuditLog::record($userId, 'password_check_failed', 'users', $userId, sprintf(
                'Mot de passe actuel incorrect lors d’un changement (%d/%d).',
                $attempt['failures'],
                LoginThrottle::MAX_PER_ACCOUNT
            ));
            $errors[] = 'Le mot de passe actuel est incorrect.';
        }

        $refusal = PasswordPolicy::refusal($newPassword, (string) $user['username'], (string) $user['email']);
        if ($refusal !== null) {
            $errors[] = $refusal;
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = 'La confirmation ne correspond pas au nouveau mot de passe.';
        }

        if ($newPassword !== '' && $newPassword === $currentPassword) {
            $errors[] = 'Le nouveau mot de passe doit être différent du mot de passe actuel.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/password');
        }

        Database::audited(
            static fn () => User::updatePassword($userId, $newPassword, false),
            static fn () => AuditLog::write($userId, 'password_changed', 'users', $userId, 'Changement de mot de passe effectué par l’utilisateur.')
        );
        Auth::renewAfterPasswordChange($userId);

        flash_set('success', 'Votre mot de passe a été mis à jour.');
        redirect('/');
    }

    public function showProfile(): void
    {
        $user = Auth::requireAuth();

        echo View::render(
            'auth/profile',
            [
                'title' => 'Mon profil',
                'user' => Auth::viewUser($user),
                'account' => $user,
                'roleLabel' => Auth::roleLabel((string) $user['role'], !empty($user['is_coordinator'])),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/profile',
            ],
            'layout'
        );
    }

    public function updateProfile(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAuth();

        $staffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;
        if ($staffId <= 0) {
            flash_set('info', 'Ce compte n’est lié à aucun dossier du personnel.');
            redirect('/profile');
        }

        $phone = trim((string) ($_POST['phone'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        if (mb_strlen($phone, 'UTF-8') > 40) {
            flash_set('error', 'Le numéro de téléphone ne doit pas dépasser 40 caractères.');
            redirect('/profile');
        }

        if (mb_strlen($address, 'UTF-8') > 255) {
            flash_set('error', 'L’adresse ne doit pas dépasser 255 caractères.');
            redirect('/profile');
        }

        $userId = (int) $user['user_id'];
        Database::audited(
            static fn () => User::updateProfileStaff($staffId, $phone, $address),
            static fn () => AuditLog::write($userId, 'profile_updated', 'staff', $staffId, 'Mise à jour téléphone / adresse depuis /profile.')
        );
        Auth::refresh();

        flash_set('success', 'Vos coordonnées ont été mises à jour.');
        redirect('/profile');
    }
}
