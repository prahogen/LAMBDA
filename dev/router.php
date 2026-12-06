<?php
/**
 * LAMBDA – router pro vestavěný PHP server (pouze lokální vývoj).
 * Použití: php -S localhost:8000 dev/router.php
 * Statické soubory se berou z public/, vše ostatní obslouží index.php.
 * Na produkci se tento soubor nepoužívá (obstará .htaccess + Apache).
 */
declare(strict_types=1);

$publicRoot = realpath(__DIR__ . '/../public');
$requestPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
$requestPath = '/' . ltrim(rawurldecode($requestPath), '/');

if ($publicRoot !== false) {
    // Šablony odkazují soubory jako /public/css/app.css (na produkci je servíruje Apache),
    // lokálně ale kořen webu ukazuje na public/, takže prefix /public odřízneme.
    $assetPath = preg_replace('#^/public/#', '/', $requestPath) ?? $requestPath;
    $file = realpath($publicRoot . $assetPath);
    // Kontrola prefixu brání čtení souborů mimo public/ (např. ../config.php).
    if (
        $file !== false
        && is_file($file)
        && str_starts_with($file, $publicRoot . DIRECTORY_SEPARATOR)
    ) {
        $extension = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        $mimeTypes = [
            'css' => 'text/css',
            'js' => 'text/javascript',
            'json' => 'application/json',
            'html' => 'text/html',
            'txt' => 'text/plain',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
        ];
        $mimeType = $mimeTypes[$extension] ?? 'application/octet-stream';

        header('Content-Type: ' . $mimeType . (str_starts_with($mimeType, 'text/') ? '; charset=utf-8' : ''));
        header('Content-Length: ' . (string) filesize($file));
        readfile($file);

        return true;
    }
}

// Aby url() v aplikaci počítal kořen jako /, ne /dev (router je v podsložce).
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../index.php';

return true;
