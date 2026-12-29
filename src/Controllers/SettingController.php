<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Models\Setting;

/**
 * Paramètres de l'établissement, réservés à l'ADMIN (EF-33).
 */
final class SettingController
{
    public function index(): void
    {
        $admin = Auth::requireAccess('settings', true);
        $this->render($admin, Setting::institution());
    }

    public function save(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireAccess('settings', true);

        $data = [];
        foreach (array_keys(Setting::INSTITUTION_KEYS) as $field) {
            $value = $_POST[$field] ?? '';
            $data[$field] = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
        }

        $errors = Setting::validate($data);
        if ($errors !== []) {
            // La saisie est réaffichée pour être corrigée.
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            http_response_code(422);
            $this->render($admin, $data);
            return;
        }

        Setting::saveInstitution($data, (int) $admin['user_id']);
        flash_set('success', 'Paramètres de l’établissement enregistrés.');
        redirect('/settings');
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, string> $values
     */
    private function render(array $admin, array $values): void
    {
        echo View::render(
            'settings/index',
            [
                'title' => 'Paramètres',
                'user' => Auth::viewUser($admin),
                'values' => $values,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/settings',
            ],
            'layout'
        );
    }
}
