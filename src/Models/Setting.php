<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Paramètres de l'établissement (EF-33).
 */
final class Setting
{
    /** Champs du formulaire et clés de la table settings. */
    public const INSTITUTION_KEYS = [
        'name' => 'institution_name',
        'address' => 'institution_address',
        'phone' => 'institution_phone',
        'email' => 'institution_email',
    ];

    /** @var array{name: string, address: string, phone: string, email: string}|null */
    private static ?array $cache = null;

    /**
     * Nom et coordonnées affichés sur les pages et les rapports.
     * Si la base est indisponible, le nom par défaut est utilisé : l'affichage ne doit pas échouer.
     *
     * @return array{name: string, address: string, phone: string, email: string}
     */
    public static function institution(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $stored = Database::connection()
                ->query('SELECT setting_key, setting_value FROM settings')
                ->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable $exception) {
            error_log('[Setting] ' . $exception->getMessage());
            $stored = [];
        }

        $institution = [];
        foreach (self::INSTITUTION_KEYS as $field => $key) {
            $institution[$field] = trim((string) ($stored[$key] ?? ''));
        }
        if ($institution['name'] === '') {
            $institution['name'] = (string) config('app.name', 'Gestion d’établissement');
        }

        return self::$cache = $institution;
    }

    /**
     * Coordonnées renseignées, sur une ligne.
     *
     * @param array{name: string, address: string, phone: string, email: string} $institution
     */
    public static function contactLine(array $institution): string
    {
        return implode(' · ', array_filter([$institution['address'], $institution['phone'], $institution['email']]));
    }

    /**
     * @param array{name: string, address: string, phone: string, email: string} $data
     * @return list<string>
     */
    public static function validate(array $data): array
    {
        $errors = [];
        $length = mb_strlen($data['name'], 'UTF-8');
        if ($length < 3 || $length > 120) {
            $errors[] = 'Le nom de l’établissement doit contenir entre 3 et 120 caractères.';
        }
        if (mb_strlen($data['address'], 'UTF-8') > 255) {
            $errors[] = 'L’adresse ne doit pas dépasser 255 caractères.';
        }
        if ($data['phone'] !== '' && !preg_match('/^[0-9+(). -]{6,40}$/D', $data['phone'])) {
            $errors[] = 'Le téléphone doit contenir de 6 à 40 chiffres, espaces ou signes + ( ) . -';
        }
        if ($data['email'] !== '' && (strlen($data['email']) > 190 || filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false)) {
            $errors[] = 'L’adresse e-mail est invalide.';
        }

        return $errors;
    }

    /**
     * Enregistre les paramètres et leur trace au journal dans une même transaction.
     *
     * @param array{name: string, address: string, phone: string, email: string} $data
     */
    public static function saveInstitution(array $data, int $actorUserId): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO settings (setting_key, setting_value) VALUES (:setting_key, :setting_value)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach (self::INSTITUTION_KEYS as $field => $key) {
                $stmt->execute(['setting_key' => $key, 'setting_value' => $data[$field]]);
            }
            AuditLog::write($actorUserId, 'settings_updated', 'settings', null, 'Nom et coordonnées de l’établissement : ' . $data['name'] . '.');
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        self::$cache = null;
    }
}
