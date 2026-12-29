<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Moteur de vues PHP simple et sécurisé.
 * Les modèles HTML utilisent e() pour échapper toute donnée affichée.
 */
final class View
{
    /**
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        $safeTemplate = self::sanitizeTemplateName($template);
        $rootDir = (string) config('app.root_dir', dirname(__DIR__, 2));
        $templatePath = $rootDir . '/views/' . $safeTemplate . '.php';

        if (!is_file($templatePath)) {
            throw new RuntimeException('Vue introuvable : ' . $safeTemplate);
        }

        $content = self::capture($templatePath, $data);

        if ($layout === null) {
            return $content;
        }

        $safeLayout = self::sanitizeTemplateName($layout);
        $layoutPath = $rootDir . '/views/' . $safeLayout . '.php';

        if (!is_file($layoutPath)) {
            throw new RuntimeException('Gabarit introuvable : ' . $safeLayout);
        }

        $layoutData = $data;
        $layoutData['content'] = $content;

        return self::capture($layoutPath, $layoutData);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function capture(string $filePath, array $data): string
    {
        extract($data, EXTR_SKIP);

        ob_start();
        try {
            require $filePath;
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $output = ob_get_clean();
        return $output === false ? '' : $output;
    }

    private static function sanitizeTemplateName(string $name): string
    {
        $cleaned = trim($name, '/');
        if ($cleaned === '' || str_contains($cleaned, '..') || !preg_match('#^[a-zA-Z0-9/_-]+$#', $cleaned)) {
            throw new RuntimeException('Nom de vue invalide.');
        }

        return $cleaned;
    }
}
