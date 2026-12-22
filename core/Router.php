<?php
declare(strict_types=1);

namespace SecretMe\Core;

final class Router
{
    public static function dispatch(string $route, string $method, array $routes, array $controllers): void
    {
        if (!isset($routes[$route])) {
            $controllers['home']->notFound();
            return;
        }

        $handler = $routes[$route];
        if (is_array($handler) && isset($handler[$method])) {
            $handler = $handler[$method];
        }

        if (!is_array($handler) || count($handler) < 2) {
            $controllers['home']->notFound();
            return;
        }

        [$controllerName, $action] = $handler;
        if (!isset($controllers[$controllerName]) || !method_exists($controllers[$controllerName], $action)) {
            $controllers['home']->notFound();
            return;
        }

        $params = $handler[2] ?? [];
        $controllers[$controllerName]->{$action}(...$params);
    }
}
