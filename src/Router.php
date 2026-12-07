<?php
/**
 * LAMBDA – minimální router pro GET požadavky.
 * Parametry z query stringu předává handleru jako pole.
 */
declare(strict_types=1);

final class Router
{
    /** @var array<string, callable(array<string, mixed>): void> */
    private array $routes = [];

    /**
     * Zaregistruje GET routu.
     *
     * @param callable(array<string, mixed>): void $handler
     */
    public function get(string $path, callable $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    /**
     * Zaregistruje POST routu.
     *
     * @param callable(array<string, mixed>): void $handler
     */
    public function post(string $path, callable $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    /**
     * Zaregistruje routu pod danou HTTP metodou.
     *
     * @param callable(array<string, mixed>): void $handler
     */
    private function addRoute(string $method, string $path, callable $handler): void
    {
        $this->routes[$method . '|' . $this->normalizePath($path)] = $handler;
    }

    /**
     * Najde routu a vyvolá její handler. Neznámá cesta skončí stránkou 404.
     */
    public function dispatch(string $method, string $requestUri, string $basePath = ''): void
    {
        $method = strtoupper($method);
        $path = (string) (parse_url($requestUri, PHP_URL_PATH) ?? '/');
        $path = $this->normalizePath($path);

        // Aplikace může být na hostingu v podadresáři (např. /lambda).
        $base = $this->normalizePath($basePath);
        if ($base !== '/' && $base !== '') {
            if ($path === $base) {
                $path = '/';
            } elseif (str_starts_with($path, $base . '/')) {
                $path = $this->normalizePath(substr($path, strlen($base)));
            }
        }

        $params = [];
        $query = parse_url($requestUri, PHP_URL_QUERY);
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
        }
        if (!is_array($params)) {
            $params = [];
        }

        $key = $method . '|' . $path;
        if (isset($this->routes[$key])) {
            $this->routes[$key]($params);

            return;
        }

        if ($method === 'GET' || $method === 'HEAD') {
            $this->notFound('Požadovaná stránka neexistuje.', 404);

            return;
        }

        // Cesta existuje pod jinou metodou → 405 Method Not Allowed.
        $allowed = [];
        foreach ($this->routes as $registeredKey => $handler) {
            $parts = explode('|', $registeredKey, 2);
            if ($parts[1] === $path) {
                $allowed[] = $parts[0];
            }
        }
        if ($allowed !== []) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            $this->notFound('Tato metoda pro danou cestu není povolena.', 405);

            return;
        }

        $this->notFound('Požadovaná stránka neexistuje.', 404);
    }

    /**
     * Sjednotí tvar cesty: odstraní duplicitní lomítka a koncové lomítko.
     */
    private function normalizePath(string $path): string
    {
        $path = rawurldecode($path);
        $path = str_replace('\\', '/', $path);
        $path = '/' . trim($path, '/');
        $path = (string) preg_replace('#/{2,}#', '/', $path);

        return $path === '' ? '/' : $path;
    }

    private function notFound(string $message, int $status): void
    {
        http_response_code($status);
        render_view('404', ['message' => $message], 'LAMBDA – Stránka nenalezena');
    }
}
