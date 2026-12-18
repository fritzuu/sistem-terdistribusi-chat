<?php

declare(strict_types=1);

/**
 * Minimal router mapping "METHOD /path" -> callable.
 * Supports a single wildcard segment via {id}.
 */
final class Router
{
    /** @var array<string,array<string,callable>> */
    private array $routes = [];

    public function register(string $method, string $path, callable $handler): void
    {
        $key = strtoupper($method) . ' ' . $path;
        $this->routes[$key] = $handler;
    }

    public function dispatch(string $method, string $uri): never
    {
        $method = strtoupper($method);
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        foreach ($this->routes as $routeKey => $handler) {
            [$routeMethod, $routePath] = explode(' ', $routeKey, 2);
            if ($routeMethod !== $method) {
                continue;
            }
            $params = self::match($routePath, $path);
            if ($params !== null) {
                $handler(...array_values($params));
                exit;
            }
        }

        Response::error('Rute tidak ditemukan.', 404);
    }

    /** @return array<string,string>|null */
    private static function match(string $pattern, string $path): ?array
    {
        $patternSegments = explode('/', trim($pattern, '/'));
        $pathSegments = explode('/', trim($path, '/'));

        if (count($patternSegments) !== count($pathSegments)) {
            return null;
        }

        $params = [];
        foreach ($patternSegments as $i => $segment) {
            if (str_starts_with($segment, '{') && str_ends_with($segment, '}')) {
                $name = trim($segment, '{}');
                $params[$name] = $pathSegments[$i];
            } elseif ($segment !== $pathSegments[$i]) {
                return null;
            }
        }
        return $params;
    }
}