<?php
/**
 * LAMBDA – PDO singleton.
 * Připojení se otevírá až při prvním použití (v M1 ještě žádné dotazy neprobíhají).
 */
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    /**
     * Vrátí sdílené PDO připojení k MySQL.
     *
     * @throws RuntimeException Když chybí konfigurace nebo se připojení nepodaří.
     */
    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER') || !defined('DB_PASS')) {
            throw new RuntimeException('Chybí konfigurace databáze v config.php.');
        }

        $charset = defined('DB_CHARSET') ? (string) DB_CHARSET : 'utf8mb4';
        $port = defined('DB_PORT') ? ';port=' . (int) DB_PORT : '';
        $dsn = 'mysql:host=' . DB_HOST . $port . ';dbname=' . DB_NAME . ';charset=' . $charset;

        try {
            self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $exception) {
            // Detaily připojení nevyzrazujeme uživateli, pouze do logu.
            error_log('LAMBDA – připojení k DB selhalo: ' . $exception->getMessage());

            throw new RuntimeException('Databázi se nepodařilo připojit.', 0, $exception);
        }

        return self::$pdo;
    }

    /**
     * Bylo už připojení vytvořeno? (vhodné pro ladění, žádné nové připojení)
     */
    public static function isConnected(): bool
    {
        return self::$pdo instanceof PDO;
    }
}
