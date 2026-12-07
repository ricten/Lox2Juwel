<?php
/**
 * HTTP-Client (curl) fuer die SmartControl im lokalen Netz: unverschluesseltes HTTP ohne Anmeldung.
 * Kurze Zeitgrenzen, damit ein nicht erreichbares Geraet den Dienst nicht lange blockiert.
 * Das Geraet liefert seine Seiten teils gzip-komprimiert aus; curl packt sie aus.
 */
final class JuwelHttp
{
    private const MAX_BYTES = 262144;      // die Antworten der SmartControl sind wenige hundert Bytes
    public const VERBINDUNG = 3.0;         // Sekunden
    public const GESAMT = 6.0;

    public static function userAgent(): string
    {
        return 'Lox2Juwel/' . AppVersion::CURRENT . ' (LoxBerry-Plugin)';
    }

    /** Basisadresse aus der Adresse in der Konfiguration ("192.0.2.17" oder "aquarium.lan:8080"). */
    public static function basis(string $host): string
    {
        return 'http://' . $host;
    }

    /** @return array{status:int,body:string,error:string}  status 0 = keine Antwort (error nennt den Grund) */
    public static function get(string $url, float $verbindung = self::VERBINDUNG, float $gesamt = self::GESAMT): array
    {
        return self::anfrage($url, null, $verbindung, $gesamt);
    }

    /** POST mit Formular-Koerper (application/x-www-form-urlencoded), wie die Weboberflaeche der SmartControl. */
    public static function post(string $url, string $body, float $verbindung = self::VERBINDUNG, float $gesamt = self::GESAMT): array
    {
        return self::anfrage($url, $body, $verbindung, $gesamt);
    }

    private static function anfrage(string $url, ?string $body, float $verbindung, float $gesamt): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => '', 'error' => 'Die PHP-Erweiterung curl fehlt'];
        }
        $ch = curl_init($url);
        $daten = '';
        $zuGross = false;
        $opt = [
            CURLOPT_HTTPHEADER => ['Accept: */*'],
            CURLOPT_USERAGENT => self::userAgent(),
            CURLOPT_CONNECTTIMEOUT_MS => (int)($verbindung * 1000),
            CURLOPT_TIMEOUT_MS => (int)($gesamt * 1000),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',                     // gzip/deflate annehmen
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
            CURLOPT_WRITEFUNCTION => function ($ch, string $teil) use (&$daten, &$zuGross): int {
                $daten .= $teil;
                if (strlen($daten) > self::MAX_BYTES) {
                    $zuGross = true;
                    return 0;                           // Abbruch
                }
                return strlen($teil);
            },
        ];
        if ($body !== null) {
            $opt[CURLOPT_POST] = true;
            $opt[CURLOPT_POSTFIELDS] = $body;
            $opt[CURLOPT_HTTPHEADER] = ['Accept: */*', 'Content-Type: application/x-www-form-urlencoded'];
        }
        curl_setopt_array($ch, $opt);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $msg = curl_error($ch);
        if ($zuGross) {
            return ['status' => 0, 'body' => '', 'error' => 'Antwort zu groß (ist das eine SmartControl?)'];
        }
        if ($ok === false && $status === 0) {
            return ['status' => 0, 'body' => '', 'error' => self::fehlertext($errno, $msg)];
        }
        return ['status' => $status, 'body' => $daten, 'error' => ''];
    }

    private static function fehlertext(int $errno, string $msg): string
    {
        // libcurl-Fehlernummern: 28 Zeitueberschreitung, 6 Name nicht aufloesbar, 7 keine Verbindung
        if ($errno === 28) {
            return 'Zeitüberschreitung: die SmartControl antwortet nicht (Strom, WLAN und Adresse prüfen)';
        }
        if ($errno === 6) {
            return 'Der Name der SmartControl lässt sich nicht auflösen (besser die IP-Adresse eintragen)';
        }
        if ($errno === 7) {
            return 'Verbindung zur SmartControl nicht möglich (Adresse prüfen)';
        }
        return 'Verbindung zur SmartControl fehlgeschlagen' . ($msg !== '' ? ' (' . preg_replace('/[^ -~]/', '', $msg) . ')' : '');
    }
}
