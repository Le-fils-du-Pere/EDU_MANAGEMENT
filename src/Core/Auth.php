<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\AuditLog;
use App\Models\LoginThrottle;
use App\Models\Notification;
use App\Models\User;

/**
 * Service d'authentification, gestion de session, blocage après échecs
 * et contrôle d'accès par rôle (RBAC) conforme à la section 3 du SRS.
 *
 * Couvre EF-01 à EF-07 et ENF-01 à ENF-05.
 */
final class Auth
{
    public const DEFAULT_SESSION_LIFETIME = 1800; // 30 minutes
    public const MAX_SESSION_DURATION = 43200; // 12 heures, même avec une activité continue

    private const SESSION_USER_ID = '_auth_user_id';
    private const SESSION_LAST_ACTIVITY = '_auth_last_activity';
    private const SESSION_STARTED_AT = '_auth_started_at';
    private const SESSION_PASSWORD_MARK = '_auth_password_mark';

    /** @var array<string, mixed>|null|false */
    private static array|null|false $cachedUser = false;

    /**
     * Retourne le rôle effectif normalisé ('ADMIN', 'ADMINISTRATIF', 'COORDINATEUR', 'PEDAGOGIQUE').
     *
     * @param array<string, mixed> $user
     */
    public static function effectiveRole(array $user): string
    {
        $role = strtoupper((string) ($user['role'] ?? ''));
        if ($role === 'PEDAGOGIQUE' && !empty($user['is_coordinator'])) {
            return 'COORDINATEUR';
        }

        return $role;
    }

    /**
     * Libellé français d'un rôle.
     */
    public static function roleLabel(string $role, bool $isCoordinator = false): string
    {
        $upper = strtoupper($role);
        return match (true) {
            $upper === 'ADMIN' => 'Administrateur',
            $upper === 'ADMINISTRATIF' => 'Personnel administratif',
            $upper === 'COORDINATEUR', $upper === 'PEDAGOGIQUE' && $isCoordinator => 'Coordinateur pédagogique',
            $upper === 'PEDAGOGIQUE' => 'Personnel pédagogique',
            default => 'Inconnu',
        };
    }

    /**
     * Vérifie si la session est expirée après inactivité (EF-03 : 30 minutes).
     */
    public static function isSessionExpired(?int $lastActivity, int $lifetimeSeconds = self::DEFAULT_SESSION_LIFETIME, ?int $nowTimestamp = null): bool
    {
        if ($lastActivity === null) {
            return true;
        }

        $now = $nowTimestamp ?? time();
        return ($now - $lastActivity) > $lifetimeSeconds;
    }

    /**
     * Matrice des droits de la section 3 du SRS pour un rôle effectif et une ressource.
     * Niveaux : 'manage' (G), 'read' (C), 'self' (S), 'review' (C et valider), 'none' (—).
     */
    public static function permissionFor(string $role, bool $isCoordinator, string $resource): string
    {
        $effective = strtoupper($role);
        if ($effective === 'PEDAGOGIQUE' && $isCoordinator) {
            $effective = 'COORDINATEUR';
        }

        /** @var array<string, array<string, string>> $matrix */
        $matrix = [
            'users' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'none',
                'PEDAGOGIQUE' => 'none',
                'COORDINATEUR' => 'none',
            ],
            'settings' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'none',
                'PEDAGOGIQUE' => 'none',
                'COORDINATEUR' => 'none',
            ],
            'audit' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'none',
                'PEDAGOGIQUE' => 'none',
                'COORDINATEUR' => 'none',
            ],
            'departments' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'read',
                'PEDAGOGIQUE' => 'read',
                'COORDINATEUR' => 'read',
            ],
            'staff' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'manage',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'self',
            ],
            'attendance' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'manage',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'self',
            ],
            'leaves_request' => [
                'ADMIN' => 'self',
                'ADMINISTRATIF' => 'self',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'self',
            ],
            'leaves_decide' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'manage',
                'PEDAGOGIQUE' => 'none',
                'COORDINATEUR' => 'none',
            ],
            'tasks' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'manage',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'manage',
            ],
            'subjects' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'read',
                'PEDAGOGIQUE' => 'read',
                'COORDINATEUR' => 'manage',
            ],
            'assignments' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'read',
                'PEDAGOGIQUE' => 'read',
                'COORDINATEUR' => 'manage',
            ],
            'timetables' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'read',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'manage',
            ],
            'lesson_plans' => [
                'ADMIN' => 'review',
                'ADMINISTRATIF' => 'none',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'review',
            ],
            'reports' => [
                'ADMIN' => 'manage',
                'ADMINISTRATIF' => 'manage',
                'PEDAGOGIQUE' => 'none',
                'COORDINATEUR' => 'manage',
            ],
            'profile' => [
                'ADMIN' => 'self',
                'ADMINISTRATIF' => 'self',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'self',
            ],
            'notifications' => [
                'ADMIN' => 'self',
                'ADMINISTRATIF' => 'self',
                'PEDAGOGIQUE' => 'self',
                'COORDINATEUR' => 'self',
            ],
        ];

        return $matrix[$resource][$effective] ?? 'none';
    }

    /**
     * Vérifie si la session a dépassé sa durée maximale. Une session sans date de début est refusée.
     */
    public static function isSessionTooOld(mixed $startedAt, ?int $nowTimestamp = null): bool
    {
        return !is_int($startedAt) || (($nowTimestamp ?? time()) - $startedAt) >= self::MAX_SESSION_DURATION;
    }

    /**
     * Indique si le rôle dispose au moins d'un accès sur une ressource donnée.
     */
    public static function canRoleAccess(string $role, bool $isCoordinator, string $resource, bool $requireManage = false): bool
    {
        $level = self::permissionFor($role, $isCoordinator, $resource);
        if ($level === 'none') {
            return false;
        }

        if ($requireManage) {
            return in_array($level, ['manage', 'review'], true);
        }

        return true;
    }

    /**
     * Tente d'authentifier un utilisateur par nom d'utilisateur ou e-mail.
     *
     * @return array{ok: bool, error: string|null, locked: bool, must_change_password: bool}
     */
    public static function attempt(string $identifier, string $password): array
    {
        // Message unique (EF-01) : il ne révèle ni l'existence ni le blocage d'un compte.
        $genericError = 'Identifiants invalides ou compte indisponible. Après 5 échecs, patientez 15 minutes.';
        $cleanIdentifier = trim($identifier);

        if ($cleanIdentifier === '' || $password === '') {
            return ['ok' => false, 'error' => $genericError, 'locked' => false, 'must_change_password' => false];
        }

        $user = User::findByLogin($cleanIdentifier);
        $userId = $user !== null ? (int) $user['user_id'] : null;
        $ip = AuditLog::clientIp();

        // Limitation par compte + adresse et par adresse (EF-02), comptée avant toute vérification.
        $throttle = LoginThrottle::reserve($ip, $userId, $cleanIdentifier);
        if ($throttle['blocked']) {
            PasswordPolicy::simulateCheck($password);
            // Pas d'entrée au journal : le début du blocage y figure déjà, et les essais suivants sont illimités.
            return ['ok' => false, 'error' => $genericError, 'locked' => true, 'must_change_password' => false];
        }

        if ($user === null || $userId === null) {
            PasswordPolicy::simulateCheck($password);
            AuditLog::record(null, 'login_failed', 'users', null, 'Tentative sur un identifiant inconnu (saisie non conservée).');
            self::recordIpFailure($ip);
            return ['ok' => false, 'error' => $genericError, 'locked' => false, 'must_change_password' => false];
        }

        // Vérification du mot de passe (ENF-01)
        if (!password_verify($password, (string) $user['password_hash'])) {
            $isNowLocked = $throttle['account_limit_reached'];
            $minutes = intdiv(LoginThrottle::WINDOW_SECONDS, 60);
            AuditLog::record(
                $userId,
                $isNowLocked ? 'account_locked' : 'login_failed',
                'users',
                $userId,
                $isNowLocked
                    ? sprintf('Connexion bloquée %d minutes depuis cette adresse IP après %d échecs.', $minutes, $throttle['failures'])
                    : sprintf('Échec de connexion (%d/%d).', $throttle['failures'], LoginThrottle::MAX_PER_ACCOUNT)
            );
            self::recordIpFailure($ip);

            return ['ok' => false, 'error' => $genericError, 'locked' => $isNowLocked, 'must_change_password' => false];
        }

        // Compte désactivé : message générique (EF-01 / EF-04)
        if ((string) $user['status'] !== 'actif') {
            AuditLog::record($userId, 'login_inactive', 'users', $userId, 'Tentative sur compte désactivé.');
            self::recordIpFailure($ip);
            return ['ok' => false, 'error' => $genericError, 'locked' => false, 'must_change_password' => false];
        }

        // Mot de passe temporaire jamais utilisé dans le délai : un administrateur doit en définir un autre
        if (PasswordPolicy::isTemporaryExpired($user)) {
            AuditLog::record($userId, 'temp_password_expired', 'users', $userId, 'Tentative avec un mot de passe temporaire expiré.');
            self::recordIpFailure($ip);
            return ['ok' => false, 'error' => $genericError, 'locked' => false, 'must_change_password' => false];
        }

        // Ancienne empreinte moins coûteuse : remplacée tant que le mot de passe est connu
        if (PasswordPolicy::needsRehash((string) $user['password_hash'])) {
            $user['password_hash'] = User::rehash($userId, $password);
        }

        // Succès : régénération de session (ENF-04), réinitialisation du compteur d'échecs
        start_secure_session();
        session_regenerate_id(true);
        Csrf::regenerate();

        $_SESSION[self::SESSION_USER_ID] = $userId;
        $_SESSION[self::SESSION_STARTED_AT] = time();
        $_SESSION[self::SESSION_LAST_ACTIVITY] = time();
        $_SESSION[self::SESSION_PASSWORD_MARK] = self::passwordMark((string) $user['password_hash']);

        LoginThrottle::succeed($ip, $userId);
        User::recordSuccessfulLogin($userId);
        self::$cachedUser = false;

        AuditLog::record($userId, 'login_success', 'users', $userId, 'Connexion réussie.');

        return [
            'ok' => true,
            'error' => null,
            'locked' => false,
            'must_change_password' => !empty($user['must_change_password']),
        ];
    }

    /** Compte l'échec pour l'adresse ; une seule entrée au journal, au moment où elle atteint son seuil. */
    private static function recordIpFailure(?string $ip): void
    {
        if (LoginThrottle::recordIpFailure($ip)) {
            AuditLog::record(null, 'ip_locked', 'users', null, sprintf(
                'Adresse IP bloquée %d minutes après %d échecs, tous comptes confondus.',
                intdiv(LoginThrottle::WINDOW_SECONDS, 60),
                LoginThrottle::MAX_PER_IP
            ));
        }
    }

    /**
     * Déconnecte l'utilisateur et détruit proprement la session (EF-03).
     */
    public static function logout(bool $logEvent = true): void
    {
        start_secure_session();
        $userId = isset($_SESSION[self::SESSION_USER_ID]) ? (int) $_SESSION[self::SESSION_USER_ID] : null;

        if ($logEvent && $userId !== null && $userId > 0) {
            AuditLog::record($userId, 'logout', 'users', $userId, 'Déconnexion manuelle.');
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?? '/',
                    'domain' => $params['domain'] ?? '',
                    'secure' => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();
        self::$cachedUser = null;
    }

    /**
     * Retourne l'utilisateur connecté relu depuis MySQL (EF-03 & EF-04).
     * Un compte désactivé perd immédiatement l'accès à la requête suivante.
     *
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$cachedUser !== false) {
            return self::$cachedUser;
        }

        start_secure_session();
        $userId = $_SESSION[self::SESSION_USER_ID] ?? null;
        if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
            self::$cachedUser = null;
            return null;
        }

        $lifetime = (int) config('app.session_lifetime', self::DEFAULT_SESSION_LIFETIME);
        $lastActivity = isset($_SESSION[self::SESSION_LAST_ACTIVITY]) ? (int) $_SESSION[self::SESSION_LAST_ACTIVITY] : null;

        if (self::isSessionExpired($lastActivity, $lifetime)) {
            $expiredUserId = (int) $userId;
            AuditLog::record($expiredUserId, 'session_expired', 'users', $expiredUserId, 'Session expirée après inactivité.');
            self::logout(false);
            flash_set('warning', 'Votre session a expiré après 30 minutes d’inactivité. Veuillez vous reconnecter.');
            return null;
        }

        if (self::isSessionTooOld($_SESSION[self::SESSION_STARTED_AT] ?? null)) {
            AuditLog::record((int) $userId, 'session_expired', 'users', (int) $userId, 'Session fermée après sa durée maximale.');
            self::logout(false);
            flash_set('warning', 'Votre session a atteint sa durée maximale de 12 heures. Veuillez vous reconnecter.');
            return null;
        }

        $user = User::findById((int) $userId);
        if ($user === null || (string) $user['status'] !== 'actif') {
            self::logout(false);
            flash_set('error', 'Votre compte n’est plus actif. Contactez l’administrateur.');
            return null;
        }

        // Un mot de passe changé ou réinitialisé ferme toutes les autres sessions (EF-06).
        $mark = $_SESSION[self::SESSION_PASSWORD_MARK] ?? '';
        if (!is_string($mark) || !hash_equals(self::passwordMark((string) $user['password_hash']), $mark)) {
            self::logout(false);
            flash_set('warning', 'Votre mot de passe a été modifié. Veuillez vous reconnecter.');
            return null;
        }

        $_SESSION[self::SESSION_LAST_ACTIVITY] = time();
        self::$cachedUser = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user !== null ? (int) $user['user_id'] : null;
    }

    /**
     * Conserve la session courante après que l'utilisateur a changé son propre mot de passe.
     */
    public static function renewAfterPasswordChange(int $userId): void
    {
        $user = User::findById($userId);
        session_regenerate_id(true);
        Csrf::regenerate();
        $_SESSION[self::SESSION_PASSWORD_MARK] = self::passwordMark((string) ($user['password_hash'] ?? ''));
        self::refresh();
    }

    private static function passwordMark(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    /**
     * Vide le cache interne après modification du compte courant.
     */
    public static function refresh(): void
    {
        self::$cachedUser = false;
    }

    /**
     * Exige une session valide et applique le changement de mot de passe forcé (EF-05).
     *
     * @return array<string, mixed>
     */
    public static function requireAuth(bool $allowPasswordChangeRoute = false): array
    {
        $user = self::user();
        if ($user === null) {
            redirect('/login');
        }

        if (!$allowPasswordChangeRoute && !empty($user['must_change_password'])) {
            flash_set('warning', 'Vous devez définir un nouveau mot de passe avant d’accéder à l’application.');
            redirect('/password');
        }

        return $user;
    }

    /**
     * Vérifie le droit d'accès sur une ressource selon la matrice SRS (ENF-05).
     * Retourne HTTP 403 si le rôle n'est pas autorisé.
     *
     * @return array<string, mixed>
     */
    public static function requireAccess(string $resource, bool $requireManage = false): array
    {
        $user = self::requireAuth();
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        if (!self::canRoleAccess($role, $isCoordinator, $resource, $requireManage)) {
            self::forbidden();
        }

        return $user;
    }

    /**
     * Vérifie que l'utilisateur connecté possède l'un des rôles autorisés (ENF-05).
     *
     * @param list<string> $allowedRoles
     * @return array<string, mixed>
     */
    public static function requireRole(array $allowedRoles): array
    {
        $user = self::requireAuth();
        $effective = self::effectiveRole($user);
        $baseRole = strtoupper((string) $user['role']);
        $normalized = array_map('strtoupper', $allowedRoles);

        if (!in_array($effective, $normalized, true) && !in_array($baseRole, $normalized, true)) {
            self::forbidden();
        }

        return $user;
    }

    /**
     * Affiche la page HTTP 403 et interrompt l'exécution.
     */
    public static function forbidden(string $message = 'Vous n’avez pas les droits nécessaires pour accéder à cette page.'): never
    {
        $user = self::$cachedUser !== false ? self::$cachedUser : null;
        if ($user !== null) {
            AuditLog::record(
                (int) $user['user_id'],
                'access_denied',
                'routes',
                null,
                'Accès refusé (403) : ' . (string) ($_SERVER['REQUEST_URI'] ?? '')
            );
        }

        http_response_code(403);
        echo View::render(
            'errors/403',
            [
                'title' => 'Accès refusé',
                'message' => $message,
                'user' => $user !== null ? self::viewUser($user) : null,
                'csrfToken' => Csrf::token(),
                'currentPath' => parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/',
            ],
            $user !== null ? 'layout' : null
        );
        exit;
    }

    /**
     * Données sûres à transmettre au gabarit views/layout.php (jamais de password_hash).
     *
     * @param array<string, mixed> $user
     * @return array{id: int, name: string, username: string, email: string, role: string, is_coordinator: bool}
     */
    public static function viewUser(array $user): array
    {
        $displayName = trim((string) ($user['staff_name'] ?? ''));
        if ($displayName === '') {
            $displayName = (string) ($user['username'] ?? 'Utilisateur');
        }

        return [
            'id' => (int) $user['user_id'],
            'name' => $displayName,
            'username' => (string) ($user['username'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'role' => (string) ($user['role'] ?? ''),
            'is_coordinator' => !empty($user['is_coordinator']),
            'unread_notifications' => Notification::unreadCount((int) $user['user_id']),
        ];
    }
}
