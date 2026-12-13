<?php
/**
 * LAMBDA – MeteoAlarm Atom feed (Česká republika).
 *
 * Načte aktuální meteorologické výstrahy z Atom feedu MeteoAlarm,
 * rozparsuje XML bezpečně bez XXE a vrátí normalizované pole připravené
 * k uložení do tabulky `alerts`.
 */
declare(strict_types=1);

final class MeteoAlarm
{
    private const FEED_URL = 'https://feeds.meteoalarm.org/feeds/meteoalarm-legacy-atom-czechia';
    private const SOURCE = 'meteoalarm';
    private const TIMEOUT = 8;

    private const SEVERITY_COLORS = [
        'Minor' => '#f0a878',
        'Moderate' => '#e09a4d',
        'Severe' => '#e8798a',
        'Extreme' => '#a83a4a',
    ];

    /**
     * Načte a rozparsuje aktuální výstrahy z MeteoAlarm Atom feedu.
     *
     * @return array<array{source: string, external_id: string, area: string, severity: string, title: string, description: string, valid_from: string|null, valid_to: string|null, url: string, hash: string, color: string}>
     * @throws RuntimeException Když feed není dostupný nebo jej nelze zpracovat.
     */
    public function fetch(): array
    {
        $xml = $this->loadFeed();

        $document = new DOMDocument();
        // Bezpečnost: žádné externí entity (XXE ochrana).
        // PHP 8 již entity loader neumožňuje zapnout, volání by bylo deprecated.
        $document->substituteEntities = false;
        $previousErrors = libxml_use_internal_errors(true);
        $loaded = @$document->loadXML($xml, LIBXML_NONET | LIBXML_NOENT);
        libxml_use_internal_errors($previousErrors);

        if ($loaded === false) {
            throw new RuntimeException('MeteoAlarm feed nelze zpracovat jako platné XML.');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');
        $xpath->registerNamespace('cap', 'urn:oasis:names:tc:emergency:cap:1.2');

        $alerts = [];
        $entries = $xpath->query('/atom:feed/atom:entry');
        if ($entries === false) {
            return $alerts;
        }

        // Feed obsahuje stejnou výstrahu vícekrát (jednou pro každou část oblasti).
        // Deduplikujeme podle CAP identifieru, aby se v DB ani ve fallbacku neopakovala.
        $unique = [];
        foreach ($entries as $entry) {
            $alert = $this->mapEntry($xpath, $entry);
            if ($alert === null) {
                continue;
            }

            $key = $alert['external_id'] !== '' ? $alert['external_id'] : $alert['hash'];
            if (isset($unique[$key])) {
                continue;
            }

            $unique[$key] = $alert;
        }

        return array_values($unique);
    }

    /**
     * Načte surový Atom feed přes cURL s časovým limitem a ověřením certifikátu.
     */
    private function loadFeed(): string
    {
        $handle = curl_init(self::FEED_URL);
        if ($handle === false) {
            throw new RuntimeException('MeteoAlarm feed nelze inicializovat.');
        }

        $userAgent = 'LAMBDA/0.1';
        if (defined('USER_AGENT') && (string) USER_AGENT !== '') {
            $userAgent = (string) USER_AGENT;
        }

        $caInfo = $this->caBundle();
        if ($caInfo !== null) {
            curl_setopt($handle, CURLOPT_CAINFO, $caInfo);
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HTTPHEADER => ['Accept: application/atom+xml, application/xml, */*'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($handle);
        $errorNumber = (int) curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($body === false || $errorNumber !== 0) {
            $detail = curl_error($handle) ?: 'neznámá chyba';
            throw new RuntimeException('MeteoAlarm feed není dostupný: ' . $detail);
        }

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('MeteoAlarm feed vrátil HTTP kód ' . $status . '.');
        }

        return (string) $body;
    }

    /**
     * Přemapuje jeden Atom entry na normalizovanou výstrahu.
     */
    private function mapEntry(DOMXPath $xpath, DOMNode $entry): ?array
    {
        $externalId = (string) $this->firstText($xpath, $entry, 'cap:identifier');
        if ($externalId === '') {
            $externalId = (string) $this->firstText($xpath, $entry, 'atom:id');
        }

        $area = (string) $this->firstText($xpath, $entry, 'cap:areaDesc');
        $severity = (string) $this->firstText($xpath, $entry, 'cap:severity');
        $title = (string) $this->firstText($xpath, $entry, 'atom:title');

        $description = (string) $this->firstText($xpath, $entry, 'cap:description');
        if ($description === '') {
            $event = (string) $this->firstText($xpath, $entry, 'cap:event');
            $description = $event !== '' ? $event : $title;
        }

        $validFrom = $this->normalizeTime(
            $this->firstText($xpath, $entry, 'cap:effective')
        ) ?? $this->normalizeTime($this->firstText($xpath, $entry, 'atom:published'));

        $validTo = $this->normalizeTime(
            $this->firstText($xpath, $entry, 'cap:expires')
        ) ?? $this->normalizeTime($this->firstText($xpath, $entry, 'atom:updated'));

        $url = $this->findWarningLink($xpath, $entry);

        if ($externalId === '' || $validFrom === null || $validTo === null) {
            return null;
        }

        $hash = hash('sha256', $this->slug($area) . '|' . $validFrom . '|' . $validTo);

        return [
            'source' => self::SOURCE,
            'external_id' => $externalId,
            'area' => $area !== '' ? $area : 'Česko',
            'severity' => $severity !== '' ? $severity : 'Minor',
            'title' => $title !== '' ? $title : 'Meteorologická výstraha',
            'description' => $description,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'url' => $url,
            'hash' => $hash,
            'color' => self::SEVERITY_COLORS[$severity] ?? self::SEVERITY_COLORS['Minor'],
        ];
    }

    /**
     * Najde CA bundle, pokud ho PHP nemá v ini nastavený.
     * Žádné vypínání ověření certifikátů – jen doplnění důvěryhodného řetězce.
     */
    private function caBundle(): ?string
    {
        if (defined('CA_BUNDLE') && (string) CA_BUNDLE !== '') {
            $configured = (string) CA_BUNDLE;

            return is_file($configured) ? $configured : null;
        }

        $fromIni = (string) (ini_get('curl.cainfo') ?? '');
        if ($fromIni !== '' && is_file($fromIni)) {
            return $fromIni;
        }

        if (DIRECTORY_SEPARATOR !== '\\') {
            return null;
        }

        // Běžné umístění certifikátů na Windows (Git for Windows).
        $candidates = [
            'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files\\Git\\mingw64\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files\\Git\\ucrt64\\etc\\ssl\\certs\\ca-bundle.crt',
        ];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Vrátí textový obsah prvního uzlu odpovídajícího XPath dotazu, nebo null.
     */
    private function firstText(DOMXPath $xpath, DOMNode $context, string $query): ?string
    {
        $nodes = $xpath->query($query, $context);
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $node = $nodes->item(0);
        return $node !== null ? (string) $node->textContent : null;
    }

    /**
     * Najde odkaz na detail výstrahy (meteoalarm.org), nikoliv CAP XML odkaz.
     */
    private function findWarningLink(DOMXPath $xpath, DOMNode $entry): string
    {
        $links = $xpath->query('atom:link', $entry);
        if ($links === false) {
            return '';
        }

        foreach ($links as $link) {
            $href = (string) $link->getAttribute('href');
            $type = (string) $link->getAttribute('type');
            if ($href !== '' && str_starts_with($type, 'application/cap+xml') === false) {
                return $href;
            }
        }

        return '';
    }

    /**
     * Převádí časové razítko z feedu (ISO 8601 s časovou zónou) na UTC 'Y-m-d H:i:s'.
     */
    private function normalizeTime(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable $exception) {
            return null;
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Vytvoří url-safe slug z názvu oblasti (pro sestavení deduplikačního hash).
     */
    private function slug(string $text): string
    {
        $slug = mb_strtolower(trim($text), 'UTF-8');
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);

        return trim($slug, '-');
    }
}
