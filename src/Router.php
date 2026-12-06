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
        $this->routes[$this->normalizePath($path)] = $handler;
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

        if (isset($this->routes[$path])) {
            if ($method === 'GET' || $method === 'HEAD') {
                $this->routes[$path]($params);

                return;
            }

            header('Allow: GET, HEAD');
            $this->notFound('Podporovány jsou pouze požadavky GET a HEAD.', 405);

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
