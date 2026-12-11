<?php
declare(strict_types=1);

namespace App;

class Router
{
    private array $routes = [];

    /**
     * @param string|array|null $roles  null = public, '*' = any logged-in user, or list of roles
     */
    public function add(string $method, string $pattern, callable $handler, $roles = '*'): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/')) . '/?$#';
        $this->routes[] = [strtoupper($method), $regex, $handler, $roles, $pattern, self::$group];
    }

    /** Current route file, recorded for the generated API documentation. */
    public static string $group = '';

    /** [method, path, roles, group] for every route (API docs and the access test). */
    public function list(): array
    {
        return array_map(fn($r) => ['method' => $r[0], 'path' => $r[4], 'roles' => $r[3], 'group' => $r[5]], $this->routes);
    }

    public function get(string $p, callable $h, $roles = '*'): void { $this->add('GET', $p, $h, $roles); }
    public function post(string $p, callable $h, $roles = '*'): void { $this->add('POST', $p, $h, $roles); }
    public function put(string $p, callable $h, $roles = '*'): void { $this->add('PUT', $p, $h, $roles); }
    public function delete(string $p, callable $h, $roles = '*'): void { $this->add('DELETE', $p, $h, $roles); }

    public static function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $pos = strpos($uri, '/api/');
        $path = $pos === false ? $uri : substr($uri, $pos + 4);
        return '/' . trim($path, '/');
    }

    public function dispatch(): void
    {
        $method = Http::method();
        $path = self::path();
        $methodMismatch = false;

        foreach ($this->routes as [$m, $regex, $handler, $roles]) {
            if (!preg_match($regex, $path, $match)) continue;
            if ($m !== $method) {
                $methodMismatch = true;
                continue;
            }

            // CSRF: state-changing requests must come from our XHR client.
            if ($method !== 'GET' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
                fail('Missing request header.', 400);
            }

            if ($roles !== null) {
                $user = Auth::user();
                if (!$user) fail('Please sign in to continue.', 401);
                if ($roles !== '*' && !in_array($user['role'], (array)$roles, true)) {
                    Audit::log('access_denied', 'route', null, null, ['path' => $path]);
                    fail('You do not have access to this page.', 403);
                }
            }

            Jobs::tick();
            $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
            $result = $handler($params);
            if ($result !== null) Http::json(array_merge(['success' => true], $result));
            return;
        }

        fail($methodMismatch ? 'Method not allowed.' : 'Not found.', $methodMismatch ? 405 : 404);
    }
}
