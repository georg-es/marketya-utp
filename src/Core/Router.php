<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method: string, regex: string, handler: callable, middlewares: array<int, callable>}> */
    private array $routes = [];

    /** @param array<int, callable> $middlewares */
    public function add(string $method, string $pattern, callable $handler, array $middlewares = []): void
    {
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }
            if (preg_match($route['regex'], $request->path, $matches) === 1) {
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $request->params[$key] = $value;
                    }
                }
                foreach ($route['middlewares'] as $middleware) {
                    $middleware($request);
                }
                ($route['handler'])($request);
                return;
            }
        }

        throw new HttpException(404, 'Ruta no encontrada: ' . $request->method . ' ' . $request->path);
    }
}