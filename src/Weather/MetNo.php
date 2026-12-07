<?php
/**
 * LAMBDA – klient pro MET Norway locationforecast (compact endpoint).
 * Normalizuje odpověď API do stejné struktury jako Open-Meteo (current, hourly[], daily[]).
 *
 * Poznámka: MET Norway vyžaduje hlavičku User-Agent s identifikací aplikace
 * a kontaktem; ta je povinná a bere se z konstanty USER_AGENT v config.php.
 */
declare(strict_types=1);

final class MetNo
{
    private const COMPACT_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/compact';

    private Http $http;

    public function __construct(?Http $http = null)
    {
        $this->http = $http ?? new Http();
    }

    /**
     * Plná URL pro kompaktní předpověď (pro opakované nebo souběžné volání).
     */
    public function forecastUrl(float $lat, float $lon): string
    {
        return self::COMPACT_URL . '?' . http_build_query([
            'lat' => $lat,
            'lon' => $lon,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Stáhne předpověď pro souřadnice a vrátí normalizovaná data.
     *
     * @return array<string, mixed> current, hourly[], daily[], location, units, fetched_at, source
     * @throws RuntimeException Když chybí User-Agent nebo selže přenos/JSON.
     */
    public function forecast(float $lat, float $lon): array
    {
        $this->requireUserAgent();

        $raw = $this->http->get($this->forecastUrl($lat, $lon));

        return $this->normalizeResponse($raw);
    }

    /**
     * Normalizuje surovou odpověď MET Norway do jednotné struktury.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed> current, hourly[], daily[], location, units, fetched_at, source
     * @throws RuntimeException Když odpověď neobsahuje očekávaná data.
     */
    public function normalizeResponse(array $raw): array
    {
        $properties = $raw['properties'] ?? [];
        if (!is_array($properties)) {
            throw new RuntimeException('MET Norway vrátilo neočekávanou strukturu odpovědi.');
        }

        $timeseries = $properties['timeseries'] ?? [];
        if (!is_array($timeseries)) {
            $timeseries = [];
        }

        $hourly = $this->normalizeTimeseries($timeseries);

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $currentEntry = $this->pickCurrentEntry($timeseries, $now);

        $coordinates = $raw['geometry']['coordinates'] ?? [];
        if (!is_array($coordinates) || count($coordinates) < 2) {
            $coordinates = [null, null];
        }

        // Interní klíče (vítr_směr, vlhkost, tlak) nejsou součástí veřejné struktury.
        $hourly = array_map(
            static fn (array $row) => array_filter($row, static fn (string $key) => str_starts_with($key, '_') === false, ARRAY_FILTER_USE_KEY),
            $hourly
        );

        return [
            'current' => $this->normalizeCurrent($currentEntry),
            'hourly' => $hourly,
            'daily' => $this->normalizeDaily($hourly),
            'location' => [
                'latitude' => $this->number($coordinates[1] ?? null),
                'longitude' => $this->number($coordinates[0] ?? null),
                'elevation' => null,
                'timezone' => 'UTC',
            ],
            'units' => [
                'current' => [
                    'temperature' => '°C',
                    'wind_speed' => 'm/s',
                    'precipitation' => 'mm',
                    'pressure' => 'hPa',
                    'humidity' => '%',
                ],
                'hourly' => [
                    'time' => 'ISO8601',
                    'temperature' => '°C',
                    'precipitation' => 'mm',
                    'weather_code' => 'code',
                    'wind_speed' => 'm/s',
                ],
                'daily' => [
                    'time' => 'ISO8601',
                    'temperature_max' => '°C',
                    'temperature_min' => '°C',
                    'precipitation_sum' => 'mm',
                    'wind_speed_max' => 'm/s',
                ],
            ],
            'fetched_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'source' => 'met-no',
        ];
    }

    /**
     * Převede timeseries ze seznamu paralelních polí na seznam hodinových záznamů.
     *
     * @param array<int, array<string, mixed>> $timeseries
     * @return array<int, array<string, mixed>>
     */
    private function normalizeTimeseries(array $timeseries): array
    {
        $series = [];

        foreach ($timeseries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $data = $entry['data'] ?? [];
            if (!is_array($data)) {
                $data = [];
            }

            $instant = $data['instant'] ?? [];
            $details = is_array($instant) ? ($instant['details'] ?? []) : [];
            $next1 = $data['next_1_hours'] ?? [];
            $next1Details = is_array($next1) ? ($next1['details'] ?? []) : [];
            $next1Summary = is_array($next1) ? ($next1['summary'] ?? []) : [];

            $time = $this->parseTime($this->text($entry['time'] ?? null));
            if ($time === null) {
                continue;
            }

            $series[] = [
                'time' => $time,
                'temperature' => $this->number($details['air_temperature'] ?? null),
                'precipitation_probability' => null,
                'precipitation' => $this->number($next1Details['precipitation_amount'] ?? null),
                'weather_code' => $this->symbolCodeToWeatherCode($this->text($next1Summary['symbol_code'] ?? null)),
                'wind_speed' => $this->number($details['wind_speed'] ?? null),
                // Pouze pro current / denní agregaci, nevystupuje přímo do hodinové řady.
                '_wind_direction' => $this->integer($details['wind_from_direction'] ?? null),
                '_relative_humidity' => $this->number($details['relative_humidity'] ?? null),
                '_pressure' => $this->number($details['air_pressure_at_sea_level'] ?? null),
            ];
        }

        return $series;
    }

    /**
     * Vybere záznam timeseries nejbližší aktuálnímu času – slouží jako „current“.
     *
     * @param array<int, array<string, mixed>> $timeseries
     * @return array<string, mixed>|null
     */
    private function pickCurrentEntry(array $timeseries, DateTimeImmutable $now): ?array
    {
        $best = null;
        $bestDiff = null;

        foreach ($timeseries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $time = $this->parseTime($this->text($entry['time'] ?? null));
            if ($time === null) {
                continue;
            }

            $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $time);
            if ($date === false) {
                continue;
            }

            $diff = abs($date->getTimestamp() - $now->getTimestamp());
            if ($bestDiff === null || $diff < $bestDiff) {
                $bestDiff = $diff;
                $best = $entry;
            }
        }

        return $best;
    }

    /**
     * Převádí jeden záznam timeseries na strukturu current.
     *
     * @param array<string, mixed>|null $entry
     * @return array<string, mixed>
     */
    private function normalizeCurrent(?array $entry): array
    {
        $data = $entry['data'] ?? [];
        $instant = is_array($data) ? ($data['instant'] ?? []) : [];
        $details = is_array($instant) ? ($instant['details'] ?? []) : [];
        $next1 = is_array($data) ? ($data['next_1_hours'] ?? []) : [];
        $next1Details = is_array($next1) ? ($next1['details'] ?? []) : [];
        $next1Summary = is_array($next1) ? ($next1['summary'] ?? []) : [];

        $time = $this->parseTime($this->text($entry['time'] ?? null));

        return [
            'time' => $time,
            'temperature' => $this->number($details['air_temperature'] ?? null),
            'apparent_temperature' => null,
            'humidity' => $this->number($details['relative_humidity'] ?? null),
            'precipitation' => $this->number($next1Details['precipitation_amount'] ?? null),
            'weather_code' => $this->symbolCodeToWeatherCode($this->text($next1Summary['symbol_code'] ?? null)),
            'wind_speed' => $this->number($details['wind_speed'] ?? null),
            'wind_direction' => $this->integer($details['wind_from_direction'] ?? null),
            'pressure' => $this->number($details['air_pressure_at_sea_level'] ?? null),
            'is_day' => null,
        ];
    }

    /**
     * Agreguje hodinovou řadu do denních souhrnů (max/min teplota, součet srážek).
     *
     * @param array<int, array<string, mixed>> $hourly
     * @return array<int, array<string, mixed>>
     */
    private function normalizeDaily(array $hourly): array
    {
        $byDate = [];

        foreach ($hourly as $row) {
            $time = $row['time'] ?? null;
            if (!is_string($time) || $time === '') {
                continue;
            }

            $date = substr($time, 0, 10);
            if (!isset($byDate[$date])) {
                $byDate[$date] = [
                    'time' => $date,
                    'temperature_max' => null,
                    'temperature_min' => null,
                    'precipitation_sum' => 0.0,
                    'wind_speed_max' => null,
                    'weather_code' => null,
                    '_count' => 0,
                ];
            }

            $day = &$byDate[$date];
            $temperature = $row['temperature'] ?? null;
            if (is_numeric($temperature)) {
                if ($day['temperature_max'] === null || $temperature > $day['temperature_max']) {
                    $day['temperature_max'] = $temperature;
                }
                if ($day['temperature_min'] === null || $temperature < $day['temperature_min']) {
                    $day['temperature_min'] = $temperature;
                }
            }

            $precipitation = $row['precipitation'] ?? null;
            if (is_numeric($precipitation)) {
                $day['precipitation_sum'] += (float) $precipitation;
            }

            $windSpeed = $row['wind_speed'] ?? null;
            if (is_numeric($windSpeed)) {
                if ($day['wind_speed_max'] === null || $windSpeed > $day['wind_speed_max']) {
                    $day['wind_speed_max'] = $windSpeed;
                }
            }

            if ($row['weather_code'] !== null) {
                $day['weather_code'] = $row['weather_code'];
            }

            $day['_count']++;
            unset($day);
        }

        $daily = [];
        foreach ($byDate as $day) {
            unset($day['_count']);
            $daily[] = [
                'time' => $day['time'],
                'weather_code' => $day['weather_code'],
                'temperature_max' => $day['temperature_max'],
                'temperature_min' => $day['temperature_min'],
                'precipitation_sum' => $day['precipitation_sum'] > 0 ? $day['precipitation_sum'] : 0.0,
                'precipitation_probability_max' => null,
                'wind_speed_max' => $day['wind_speed_max'],
                'sunrise' => null,
                'sunset' => null,
            ];
        }

        return $daily;
    }

    /**
     * Převede symbolový kód MET Norway na kód počasí podobný WMO (stejná číselná řada jako Open-Meteo).
     * Neznámý kód vede k null.
     */
    private function symbolCodeToWeatherCode(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $map = [
            'clearsky' => 0,
            'clearsky_polartwilight' => 0,
            'fair' => 1,
            'fair_polartwilight' => 1,
            'partlycloudy' => 2,
            'partlycloudy_polartwilight' => 2,
            'cloudy' => 3,
            'fog' => 45,
            'lightrain' => 61,
            'rain' => 63,
            'heavyrain' => 65,
            'lightrainandthunder' => 95,
            'rainandthunder' => 95,
            'rainandthunder_polartwilight' => 95,
            'heavyrainandthunder' => 96,
            'lightsleet' => 66,
            'sleet' => 66,
            'heavysleet' => 66,
            'lightsnow' => 71,
            'snow' => 73,
            'heavysnow' => 75,
            'lightrainshowers' => 80,
            'rainshowers' => 81,
            'heavyrainshowers' => 82,
            'lightsnowshowers' => 85,
            'snowshowers' => 86,
            'heavysnowshowers' => 86,
        ];

        return $map[$code] ?? null;
    }

    private function parseTime(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $value);
        if ($date === false) {
            $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $value);
        }
        if ($date === false) {
            $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
        }

        return $date === false ? null : $date->format('Y-m-d\TH:i');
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

    private function requireUserAgent(): void
    {
        if (!defined('USER_AGENT') || (string) USER_AGENT === '') {
            throw new RuntimeException(
                'MET Norway vyžaduje hlavičku User-Agent – nastavte konstantu USER_AGENT v config.php '
                . '(např. LAMBDA/0.1 (kontakt@example.com)).'
            );
        }
    }
}
