<?php
/**
 * LAMBDA – tenký cURL wrapper pro serverová volání externích API.
 * Všechny chyby (timeout, HTTP stav, nevalidní JSON) končí výjimkou.
 */
declare(strict_types=1);

final class Http
{
    /**
     * Načte URL a vrátí dekódované JSON pole.
     *
     * @param array<int, string> $headers Další HTTP hlavičky (např. User-Agent pro MET Norway).
     * @return array<mixed> Dekódovaná odpověď.
     * @throws RuntimeException Při chybě přenosu, HTTP stavu nebo nevalidním JSON.
     */
    public function get(string $url, array $headers = [], int $timeout = 8): array
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('Rozšíření cURL není na serveru dostupné.');
        }
        if ($timeout < 1) {
            $timeout = 8;
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Požadavek se nepodařilo inicializovat.');
        }

        // User-Agent se bere z configu (MET_USER_AGENT je ponechán pro zpětnou kompatibilitu).
        $userAgent = 'LAMBDA/0.1';
        if (defined('USER_AGENT') && (string) USER_AGENT !== '') {
            $userAgent = (string) USER_AGENT;
        } elseif (defined('MET_USER_AGENT') && (string) MET_USER_AGENT !== '') {
            $userAgent = (string) MET_USER_AGENT;
        }

        $defaultHeaders = [
            'Accept: application/json',
        ];

        // TLS zůstává zapnuté; na Windows někdy chybí CA bundle v konfiguraci PHP.
        $caInfo = $this->caBundle();
        if ($caInfo !== null) {
            curl_setopt($handle, CURLOPT_CAINFO, $caInfo);
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HTTPHEADER => array_merge($defaultHeaders, $headers),
            // TLS se vždy ověřuje – nikdy nevypínat verifypeer/verifyhost.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($handle);
        $errorNumber = curl_errno($handle);
        $errorMessage = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($body === false || $errorNumber !== 0) {
            $detail = $errorMessage !== '' ? $errorMessage : 'neznámá chyba';
            if ($errorNumber === CURLE_OPERATION_TIMEDOUT) {
                throw new RuntimeException('Časový limit API (' . $timeout . ' s) vypršel: ' . $detail);
            }

            throw new RuntimeException('API požadavek selhal (' . $errorNumber . '): ' . $detail);
        }

        if ($status === 429) {
            throw new RuntimeException('API vrátilo HTTP 429 – překročen limit požadavků.');
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('API vrátilo neočekávaný HTTP kód ' . $status . '.');
        }

        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('API vrátilo nevalidní JSON odpověď.');
        }

        return $decoded;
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
}
