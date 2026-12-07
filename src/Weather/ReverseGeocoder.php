<?php
/**
 * LAMBDA – reverzní geokódování souřadnic na název místa.
 *
 * Používá bezklíčové API BigDataCloud. Volá se pouze ze serveru (PHP proxy),
 * takže prohlížeč uživatele nekomunikuje s třetí stranou přímo.
 */
declare(strict_types=1);

final class ReverseGeocoder
{
    private const ENDPOINT = 'https://api.bigdatacloud.net/data/reverse-geocode-client';

    private Http $http;

    public function __construct(?Http $http = null)
    {
        $this->http = $http ?? new Http();
    }

    /**
     * @return array{name: string, country: string, admin1: string, lat: float, lon: float}
     * @throws RuntimeException Když API neodpovídá nebo vrátí neplatná data.
     */
    public function locate(float $lat, float $lon): array
    {
        $url = self::ENDPOINT . '?' . http_build_query([
            'latitude' => $lat,
            'longitude' => $lon,
            'localityLanguage' => 'cs',
        ], '', '&', PHP_QUERY_RFC3986);

        $raw = $this->http->get($url);

        $name = $this->text($raw['city'] ?? null)
            ?? $this->text($raw['locality'] ?? null)
            ?? $this->text($raw['principalSubdivision'] ?? null);
        $country = $this->text($raw['countryName'] ?? null);
        $admin1 = $this->text($raw['principalSubdivision'] ?? null);

        // Když je kraj/oblast stejný jako název místa (typicky Praha), neopakujeme ho.
        if ($admin1 !== null && $name !== null && $this->sameText($admin1, $name)) {
            $admin1 = null;
        }

        return [
            'name' => $name ?? 'Vaše poloha',
            'country' => $country ?? '',
            'admin1' => $admin1 ?? '',
            'lat' => $lat,
            'lon' => $lon,
        ];
    }

    private function text(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function sameText(string $first, string $second): bool
    {
        $normalize = static fn (string $value): string => function_exists('mb_strtolower')
            ? mb_strtolower($value, 'UTF-8')
            : strtolower($value);

        return $normalize($first) === $normalize($second);
    }
}
