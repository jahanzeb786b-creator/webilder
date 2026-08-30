<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\Jwt;
use App\Auth\UserRepository;

final class Router
{
    /** @var list<array{method: string, pattern: string, handler: callable(Request): void, auth: bool, admin: bool}> */
    private array $routes = [];

    /**
     * @param callable(Request): void $handler
     */
    public function add(string $method, string $pattern, callable $handler, bool $auth = true, bool $admin = false): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'handler' => $handler,
            'auth' => $auth,
            'admin' => $admin,
        ];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            $params = $this->match($route['pattern'], $request->path);
            if (null === $params) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                continue;
            }

            $request->params = $params;

            if ($route['auth'] && !$this->authenticate($request)) {
                Response::error('Authentication required.', 401);

                return;
            }
            if ($route['admin'] && true !== $request->user()?->isAdmin()) {
                Response::error('Administrator role required for this action.', 403);

                return;
            }

            ($route['handler'])($request);

            return;
        }

        Response::error('Not found.', 404);
    }

    /**
     * @return array<string, string>|null
     */
    private function match(string $pattern, string $path): ?array
    {
        $regex = '#^'.preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern).'$#';
        if (1 !== preg_match($regex, $path, $matches)) {
            return null;
        }

        $params = [];
        foreach ($matches as $key => $value) {
            if (\is_string($key)) {
                $params[$key] = (string) $value;
            }
        }

        return $params;
    }

    private function authenticate(Request $request): bool
    {
        $token = $request->bearerToken();
        if (null === $token) {
            return false;
        }
        $claims = Jwt::decode($token);
        $subject = $claims['sub'] ?? null;
        if (!\is_string($subject)) {
            return false;
        }
        $user = (new UserRepository())->findById($subject);
        if (null === $user) {
            return false;
        }
        $request->setUser($user);

        return true;
    }
}
