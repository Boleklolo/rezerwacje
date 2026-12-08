<?php
// ./src/Core/Router.php
namespace App\Core;

class Router
{
    private array $routes = [];

    public function add(string $method, string $path, array $handler): void
    {
        $this->routes[] = compact('method', 'path', 'handler');
    }

    public function get(string $path, array $handler): void { $this->add('GET', $path, $handler); }
    public function post(string $path, array $handler): void { $this->add('POST', $path, $handler); }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $basePath = appBasePath();

        if ($basePath !== '') {
            if ($path === $basePath) {
                $path = '/';
            } elseif (str_starts_with($path, $basePath . '/')) {
                $path = substr($path, strlen($basePath));
            }
        }

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['path'] === $path) {
                [$controllerClass, $action] = $route['handler'];
                $controller = new $controllerClass();
                $controller->$action();
                return;
            }
        }

        http_response_code(404);

        $content = 'Nie znaleziono strony.<br><img src="https://http.cat/404" alt="404 Not Found"><br><a href="/">Wróć do strony głównej</a>';
        view('404', $content);
    }
}