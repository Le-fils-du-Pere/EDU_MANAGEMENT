<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Routeur HTTP minimaliste (GET / POST) sans dépendance externe.
 */
final class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [
        'GET' => [],
        'POST' => [],
    ];

    public function get(string $path, callable $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    public function dispatch(string $method, string $requestUri): void
    {
        $normalizedMethod = strtoupper($method);
        if ($normalizedMethod === 'HEAD') {
            $normalizedMethod = 'GET'; // PHP n'envoie pas le corps de la réponse pour HEAD
        }
        $path = $this->normalizePath($requestUri);

        $handler = $this->routes[$normalizedMethod][$path] ?? null;
        if ($handler !== null) {
            $handler();
            return;
        }

        // Vérifie si le chemin existe pour une autre méthode HTTP (405)
        $allowedMethods = [];
        foreach ($this->routes as $registeredMethod => $map) {
            if (array_key_exists($path, $map)) {
                $allowedMethods[] = $registeredMethod;
            }
        }

        if ($allowedMethods !== []) {
            http_response_code(405);
            header('Allow: ' . implode(', ', $allowedMethods));
            echo View::render('errors/404', [
                'title' => 'Méthode non autorisée',
                'message' => 'La méthode HTTP utilisée n’est pas autorisée pour cette adresse.',
            ]);
            return;
        }

        http_response_code(404);
        echo View::render('errors/404', [
            'title' => 'Page introuvable',
            'message' => 'La page demandée n’existe pas.',
        ]);
    }

    private function addRoute(string $method, string $path, callable $handler): void
    {
        $this->routes[$method][$this->normalizePath($path)] = $handler;
    }

    private function normalizePath(string $rawPath): string
    {
        $parsed = parse_url($rawPath, PHP_URL_PATH);
        $path = is_string($parsed) ? $parsed : '/';

        if ($path === '' || $path === '/') {
            return '/';
        }

        $trimmed = rtrim($path, '/');
        return $trimmed === '' ? '/' : $trimmed;
    }
}
