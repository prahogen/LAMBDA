<?php
/**
 * LAMBDA – Jednoduchá cache s TTL.
 * Primárně ukládá do tabulky api_cache, při výpadku DB plynule přechází na soubory.
 */
declare(strict_types=1);

final class Cache
{
    // Když DB jednou selže, zbytek requestu už chodí přes souborovou cache.
    private static bool $databaseUsable = true;

    /**
     * Vrátí hodnotu nebo null, když záznam chybí/expiroval.
     */
    public function get(string $key): mixed
    {
        if (self::$databaseUsable) {
            try {
                $statement = Db::connection()->prepare(
                    'SELECT payload, expires_at FROM api_cache WHERE cache_key = :cache_key LIMIT 1'
                );
                $statement->execute([':cache_key' => $key]);
                $row = $statement->fetch();

                if (is_array($row)) {
                    if (!$this->isExpired((string) $row['expires_at'])) {
                        $value = json_decode((string) $row['payload'], true);

                        return is_array($value) || is_scalar($value) || $value === null ? $value : null;
                    }

                    // Expirovaný záznam odstraníme, aby se tabulka neplnila starými daty.
                    $delete = Db::connection()->prepare('DELETE FROM api_cache WHERE cache_key = :cache_key');
                    $delete->execute([':cache_key' => $key]);
                }

                return null;
            } catch (Throwable $exception) {
                self::$databaseUsable = false;
                // 503 = DB je označená jako dočasně nedostupná, nezaplavujeme log.
                if ((int) $exception->getCode() !== 503) {
                    error_log('LAMBDA – cache přes DB nedostupná, přepínám na soubory: ' . $exception->getMessage());
                }
            }
        }

        return $this->fileGet($key);
    }

    /**
     * Uloží hodnotu na $ttl sekund. Chyba zápisu nesmí shodit aplikaci.
     */
    public function set(string $key, mixed $value, int $ttl): void
    {
        $payload = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return;
        }
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(1, $ttl));

        if (self::$databaseUsable) {
            try {
                $statement = Db::connection()->prepare(
                    'INSERT INTO api_cache (cache_key, payload, expires_at) '
                    . 'VALUES (:cache_key, :payload, :expires_at) '
                    . 'ON DUPLICATE KEY UPDATE payload = :payload_new, expires_at = :expires_new'
                );
                $statement->execute([
                    ':cache_key' => $key,
                    ':payload' => $payload,
                    ':expires_at' => $expiresAt,
                    ':payload_new' => $payload,
                    ':expires_new' => $expiresAt,
                ]);

                return;
            } catch (Throwable $exception) {
                self::$databaseUsable = false;
                if ((int) $exception->getCode() !== 503) {
                    error_log('LAMBDA – zápis cache do DB selhal, použiji soubory: ' . $exception->getMessage());
                }
            }
        }

        $this->fileSet($key, $value, $ttl);
    }

    /**
     * Vrátí hodnotu z cache, nebo ji vypočítá a uloží.
     *
     * @param callable(): mixed $fn
     */
    public function remember(string $key, int $ttl, callable $fn): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }

        $value = $fn();
        $this->set($key, $value, $ttl);

        return $value;
    }

    /**
     * Porovná DB časové razítko (UTC) s aktuálním časem.
     */
    private function isExpired(string $expiresAt): bool
    {
        $timestamp = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $expiresAt,
            new DateTimeZone('UTC')
        );

        return $timestamp === false || $timestamp->getTimestamp() <= time();
    }

    /**
     * Název souboru odvozujeme z hash klíče – žádné uživatelské vstupy v cestě.
     */
    private function filePath(string $key): string
    {
        $directory = defined('CACHE_DIR') ? (string) CACHE_DIR : dirname(__DIR__) . '/runtime/cache';
        $directory = rtrim($directory, '/\\');
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        return $directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }

    private function fileGet(string $key): mixed
    {
        try {
            $file = $this->filePath($key);
            if (!is_file($file)) {
                return null;
            }
            $content = (string) @file_get_contents($file);
            $envelope = json_decode($content, true);
            if (!is_array($envelope) || !isset($envelope['expires_at'], $envelope['value'])) {
                return null;
            }
            if ((int) $envelope['expires_at'] <= time()) {
                @unlink($file);

                return null;
            }

            return $envelope['value'];
        } catch (Throwable $exception) {
            error_log('LAMBDA – čtení souborové cache selhalo: ' . $exception->getMessage());

            return null;
        }
    }

    private function fileSet(string $key, mixed $value, int $ttl): void
    {
        try {
            $file = $this->filePath($key);
            $envelope = json_encode([
                'expires_at' => time() + max(1, $ttl),
                'value' => $value,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($envelope !== false) {
                @file_put_contents($file, $envelope, LOCK_EX);
            }
        } catch (Throwable $exception) {
            error_log('LAMBDA – zápis souborové cache selhal: ' . $exception->getMessage());
        }
    }
}
