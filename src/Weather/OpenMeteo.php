<?php
/**
 * LAMBDA – klient pro Open-Meteo (předpověď + geocoding).
 * Normalizuje odpověď API do vlastní stabilní struktury.
 */
declare(strict_types=1);

final class OpenMeteo
{
    private const FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';
    private const GEOCODE_URL = 'https://geocoding-api.open-meteo.com/v1/search';

    private const CURRENT_FIELDS = 'temperature_2m,apparent_temperature,relative_humidity_2m,precipitation,weather_code,wind_speed_10m,wind_direction_10m,surface_pressure,is_day';
    private const HOURLY_FIELDS = 'temperature_2m,precipitation_probability,precipitation,weather_code,wind_speed_10m';
    private const DAILY_FIELDS = 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_speed_10m_max,sunrise,sunset';

    private Http $http;

    public function __construct(?Http $http = null)
    {
        $this->http = $http ?? new Http();
    }

    /**
     * Stáhne 14denní předpověď pro souřadnice a vrátí normalizovaná data.
     *
     * @return array<string, mixed> current, hourly[], daily[], fetched_at, source
     * @throws RuntimeException Při chybě API.
     */
    public function forecast(float $lat, float $lon): array
    {
        $raw = $this->http->get($this->forecastUrl($lat, $lon));

        return $this->normalizeResponse($raw);
    }

    /**
     * Plná URL pro předpověď (pro opakované nebo souběžné volání).
     */
    public function forecastUrl(float $lat, float $lon): string
    {
        $query = http_build_query([
            'latitude' => $lat,
            'longitude' => $lon,
            'current' => self::CURRENT_FIELDS,
            'hourly' => self::HOURLY_FIELDS,
            'daily' => self::DAILY_FIELDS,
            'timezone' => 'auto',
            'forecast_days' => 14,
        ], '', '&', PHP_QUERY_RFC3986);

        return self::FORECAST_URL . '?' . $query;
    }

    /**
     * Normalizuje surovou odpověď Open-Meteo do jednotné struktury.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed> current, hourly[], daily[], location, units, fetched_at, source
     */
    public function normalizeResponse(array $raw): array
    {
        return [
            'current' => $this->normalizeCurrent($raw['current'] ?? null),
            'hourly' => $this->normalizeSeries($raw['hourly'] ?? null, [
                'time' => 'time',
                'temperature' => 'temperature_2m',
                'precipitation_probability' => 'precipitation_probability',
                'precipitation' => 'precipitation',
                'weather_code' => 'weather_code',
                'wind_speed' => 'wind_speed_10m',
            ]),
            'daily' => $this->normalizeSeries($raw['daily'] ?? null, [
                'time' => 'time',
                'weather_code' => 'weather_code',
                'temperature_max' => 'temperature_2m_max',
                'temperature_min' => 'temperature_2m_min',
                'precipitation_sum' => 'precipitation_sum',
                'precipitation_probability_max' => 'precipitation_probability_max',
                'wind_speed_max' => 'wind_speed_10m_max',
                'sunrise' => 'sunrise',
                'sunset' => 'sunset',
            ]),
            'location' => [
                'latitude' => $this->number($raw['latitude'] ?? null),
                'longitude' => $this->number($raw['longitude'] ?? null),
                'elevation' => $this->number($raw['elevation'] ?? null),
                'timezone' => $this->text($raw['timezone'] ?? null),
            ],
            'units' => $this->normalizeUnits($raw['current_units'] ?? null, $raw['hourly_units'] ?? null, $raw['daily_units'] ?? null),
            'utc_offset_seconds' => $this->number($raw['utc_offset_seconds'] ?? null),
            'fetched_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'source' => 'open-meteo',
        ];
    }

    /**
     * Vyhledá lokality přes Open-Meteo geocoding (čeština, max. $limit výsledků).
     * Prázdný výsledek vrací jako prázdné pole.
     *
     * @return array<int, array<string, mixed>>
     * @throws RuntimeException Při chybě API.
     */
    public function geocode(string $query, int $limit = 10): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $count = max(1, min(100, $limit));
        $url = self::GEOCODE_URL . '?' . http_build_query([
            'name' => $query,
            'count' => $count,
            'language' => 'cs',
            'format' => 'json',
        ], '', '&', PHP_QUERY_RFC3986);

        $raw = $this->http->get($url);
        $results = $raw['results'] ?? [];
        if (!is_array($results)) {
            return [];
        }

        $places = [];
        foreach ($results as $item) {
            if (!is_array($item)) {
                continue;
            }
            $places[] = [
                'name' => $this->text($item['name'] ?? null),
                'country' => $this->text($item['country'] ?? null),
                'country_code' => $this->text($item['country_code'] ?? null),
                'admin1' => $this->text($item['admin1'] ?? null),
                'latitude' => $this->number($item['latitude'] ?? null),
                'longitude' => $this->number($item['longitude'] ?? null),
                'timezone' => $this->text($item['timezone'] ?? null),
            ];
            if (count($places) >= $count) {
                break;
            }
        }

        return $places;
    }

    /**
     * Převádí objekt current na jednotnou strukturu.
     *
     * @return array<string, mixed>
     */
    private function normalizeCurrent(mixed $raw): array
    {
        $data = is_array($raw) ? $raw : [];

        return [
            'time' => $this->text($data['time'] ?? null),
            'temperature' => $this->number($data['temperature_2m'] ?? null),
            'apparent_temperature' => $this->number($data['apparent_temperature'] ?? null),
            'humidity' => $this->number($data['relative_humidity_2m'] ?? null),
            'precipitation' => $this->number($data['precipitation'] ?? null),
            'weather_code' => $this->integer($data['weather_code'] ?? null),
            'wind_speed' => $this->number($data['wind_speed_10m'] ?? null),
            'wind_direction' => $this->integer($data['wind_direction_10m'] ?? null),
            'pressure' => $this->number($data['surface_pressure'] ?? null),
            'is_day' => $this->integer($data['is_day'] ?? null),
        ];
    }

    /**
     * Převádí paralelní pole (time + proměnné) na seznam záznamů.
     *
     * @param array<string, string> $map název výstupní hodnoty => název pole v API
     * @return array<int, array<string, mixed>>
     */
    private function normalizeSeries(mixed $raw, array $map): array
    {
        $data = is_array($raw) ? $raw : [];
        $times = ($data['time'] ?? []) ?: [];
        if (!is_array($times)) {
            return [];
        }

        $series = [];
        foreach ($times as $index => $time) {
            $row = [];
            foreach ($map as $outputKey => $sourceKey) {
                $values = $data[$sourceKey] ?? [];
                $value = is_array($values) ? ($values[$index] ?? null) : null;
                // Časy jsou v API řetězce, ostatní hodnoty jsou čísla.
                $row[$outputKey] = $outputKey === 'time' || $outputKey === 'sunrise' || $outputKey === 'sunset'
                    ? $this->text($value)
                    : $this->number($value);
            }
            $series[] = $row;
        }

        return $series;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function normalizeUnits(mixed $currentUnits, mixed $hourlyUnits, mixed $dailyUnits): array
    {
        return [
            'current' => is_array($currentUnits) ? $currentUnits : [],
            'hourly' => is_array($hourlyUnits) ? $hourlyUnits : [],
            'daily' => is_array($dailyUnits) ? $dailyUnits : [],
        ];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) ? $value : (is_int($value) || is_float($value) ? (string) $value : null);
    }

    private function number(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        return is_string($value) && is_numeric($value) ? (float) $value : null;
    }

    private function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
