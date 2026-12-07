<?php
declare(strict_types=1);
namespace Nexora\Http;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, array $handler): void
    {
        $this->routes[] = [$method, $pattern, $handler];
    }

    public function match(string $method, string $path): array
    {
        $otherMethod = false;
        foreach ($this->routes as [$type, $pattern, $handler]) {
            if (!preg_match('~^' . $pattern . '$~D', $path, $matches)) {
                continue;
            }
            if ($type === $method || ($type === 'GET' && $method === 'HEAD')) {
                return [...$handler, array_slice($matches, 1)];
            }
            $otherMethod = true;
        }
        throw new Problem($otherMethod ? 'This method is unavailable.' : 'This page could not be found.', $otherMethod ? 405 : 404);
    }
}
