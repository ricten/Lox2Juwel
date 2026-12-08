<?php
/**
 * Protokoll der Juwel HeliaLux SmartControl (Firmware 2.x), gelesen am echten Geraet (Firmware V2.2.2) aus seiner eigenen Weboberflaeche.
 * Reine Funktionen ohne Netzzugriff: Antworten zerlegen, Anfragen bauen.
 *
 * Lesen (GET, ohne Anmeldung):
 *   /statusvars.js  lang=0;debugMode=0;pwdWarn=0;lamp='4Ch';profNum=7;profile='Standard';tsimtime=1390;tsimact=0;csimact=0;brightness=[0,2,0,0];times=[...];CH1=[...];...
 *   /wpvars.js      profnames=["P1-Name",...8];profsel=[7,1,7,1,7,7,7]   (Wochenplan: Profil 0..7 je Tag, Montag zuerst)
 *   /devvars.js     info=['HeliaLux SmartControl','V1.1C','V2.2.2','<IP>','<MAC>']   (IP und MAC werden nie weitergegeben)
 *   POST /stat action=10  Statusabfrage (so fragt die Weboberflaeche des Geraets jede Sekunde), Antwort JSON:
 *                   {"A":{"action":"10"},"S":{"dtime":"1391","stime":1391,"cINT":0,"cMOT":0,"tswi":"","cswi":"","ttime":"01:00","ctime":"01:00"},"C":{"no":4,"ch":[0,2,0,0]}}
 * Schreiben (POST /stat, Formular), wie die Weboberflaeche des Geraets (status.js, Funktion userPost):
 *   action=<a>&ch5=<Minute 0..1439>&tswi=<true|false>&ttime=<HH:MM>&cswi=<true|false>&ctime=<HH:MM>&pwdWarn=<0|1>[&ch1=..&ch2=..(nur wenn cswi=true)]
 *   a = 11 Tageszeit verschoben, 12 Tageszeit-Simulation ein/aus, 13 deren Dauer, 14 manuelle Farbsteuerung ein/aus, 15 deren Dauer, 16 Passwort-Hinweis
 *   Bei laufender manueller Steuerung setzt action=10&ch1=..&chN=.. die Kanaele (das sendet die Weboberflaeche jede Sekunde).
 *   tswi und cswi schliessen sich aus. ttime/ctime sind die Dauer (HH:MM), danach kehrt das Geraet zum Profil zurueck.
 * Wochenplan (POST /week.html, Formular wie week.js): key=BU&s0=P<n> | <Name>&...&s6=...   (s0 = Montag)
 */
final class JuwelProtokoll
{
    public const TAGE = ['montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag', 'sonntag'];
    public const TAG_TEXT = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    public const PROFILE = 8;

    /**
     * Zerlegt die JavaScript-Zeile "name=wert;name=wert;..." in ein Feld. Werte: Zahl, 'Text', "Text", [Liste].
     * Unbekanntes wird uebersprungen, nie ausgefuehrt.
     */
    public static function variablen(string $js): array
    {
        $out = [];
        $n = strlen($js);
        $i = 0;
        while ($i < $n) {
            while ($i < $n && (ctype_space($js[$i]) || $js[$i] === ';')) {
                $i++;
            }
            if (!preg_match('/\G([A-Za-z_][A-Za-z0-9_]*)\s*=\s*/', $js, $m, 0, $i)) {
                $p = strpos($js, ';', $i);              // keine Zuweisung: bis zum naechsten Semikolon ueberspringen
                $i = $p === false ? $n : $p + 1;
                continue;
            }
            $i += strlen($m[0]);
            $ok = true;
            $wert = self::wert($js, $i, $ok);
            if ($ok) {
                $out[$m[1]] = $wert;
            }
            $p = strpos($js, ';', $i);
            $i = $p === false ? $n : $p + 1;
        }
        return $out;
    }

    /** @return mixed */
    private static function wert(string $js, int &$i, bool &$ok)
    {
        $n = strlen($js);
        if ($i >= $n) {
            $ok = false;
            return null;
        }
        $c = $js[$i];
        if ($c === "'" || $c === '"') {
            $s = '';
            $i++;
            while ($i < $n && $js[$i] !== $c) {
                if ($js[$i] === '\\' && $i + 1 < $n) {
                    $i++;
                }
                $s .= $js[$i];
                $i++;
            }
            if ($i >= $n) {
                $ok = false;
                return null;
            }
            $i++;
            return $s;
        }
        if ($c === '[') {
            $liste = [];
            $i++;
            while ($i < $n) {
                while ($i < $n && (ctype_space($js[$i]) || $js[$i] === ',')) {
                    $i++;
                }
                if ($i < $n && $js[$i] === ']') {
                    $i++;
                    return $liste;
                }
                $teil = true;
                $liste[] = self::wert($js, $i, $teil);
                if (!$teil) {
                    $ok = false;
                    return null;
                }
            }
            $ok = false;
            return null;
        }
        if (preg_match('/\G-?\d+(\.\d+)?/', $js, $m, 0, $i)) {
            $i += strlen($m[0]);
            return isset($m[1]) ? (float)$m[0] : (int)$m[0];
        }
        if (preg_match('/\G(true|false)\b/', $js, $m, 0, $i)) {
            $i += strlen($m[0]);
            return $m[0] === 'true';
        }
        $ok = false;
        return null;
    }

    /** Wahrheitswert aus den Antworten der SmartControl ("" = nein; true, 1, "1", "true" = ja). */
    public static function wahr($v): bool
    {
        return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on';
    }

    private static function prozent($v): int
    {
        return max(0, min(100, (int)round((float)$v)));
    }

    /**
     * Status aus statusvars.js. null = unbekanntes Format.
     * @return array{kanaele:int,helligkeit:list<int>,profil_nr:int,profil:string,zeit:int,tageszeit:bool,manuell:bool,pwdwarn:int}|null
     */
    public static function status(array $v): ?array
    {
        if (!is_array($v['brightness'] ?? null) || !is_int($v['profNum'] ?? null) || $v['profNum'] < 0 || $v['profNum'] >= self::PROFILE) {
            return null;
        }
        $anzahl = ($v['lamp'] ?? '') === '2Ch' ? 2 : 4;     // wie die Weboberflaeche des Geraets: 4 Kanaele, nur "2Ch" hat 2
        if (count($v['brightness']) < $anzahl) {
            return null;
        }
        $hell = [];
        foreach (array_slice($v['brightness'], 0, $anzahl) as $b) {
            if (!is_int($b) && !is_float($b)) {
                return null;
            }
            $hell[] = self::prozent($b);
        }
        $zeit = (int)($v['tsimtime'] ?? -1);
        return [
            'kanaele' => $anzahl,
            'helligkeit' => $hell,
            'profil_nr' => $v['profNum'] + 1,
            'profil' => self::text($v['profile'] ?? ''),
            'zeit' => $zeit >= 0 && $zeit < 1440 ? $zeit : -1,
            'tageszeit' => self::wahr($v['tsimact'] ?? 0),
            'manuell' => self::wahr($v['csimact'] ?? 0),
            'pwdwarn' => (int)($v['pwdWarn'] ?? 0) ? 1 : 0,
        ];
    }

    /**
     * Profilnamen und Wochenplan aus wpvars.js. null = unbekanntes Format.
     * @return array{namen:list<string>,roh:list<string>,plan:list<int>}|null  plan: Profil 1..8 je Tag, Montag zuerst; roh = Namen unveraendert (zum Zurueckschreiben)
     */
    public static function plan(array $v): ?array
    {
        $namen = $v['profnames'] ?? null;
        $sel = $v['profsel'] ?? null;
        if (!is_array($namen) || count($namen) < self::PROFILE || !is_array($sel) || count($sel) < 7) {
            return null;
        }
        $plan = [];
        foreach (array_slice($sel, 0, 7) as $p) {
            if (!is_int($p) || $p < 0 || $p >= self::PROFILE) {
                return null;
            }
            $plan[] = $p + 1;
        }
        $roh = array_map(function ($x) {
            return is_scalar($x) ? (string)$x : '';
        }, array_slice($namen, 0, self::PROFILE));
        return ['namen' => array_map(function ($x) {
            return self::text($x);
        }, $roh), 'roh' => $roh, 'plan' => $plan];
    }

    /**
     * Geraetedaten aus devvars.js (ohne IP und MAC). null = unbekanntes Format.
     * @return array{typ:string,hardware:string,firmware:string}|null
     */
    public static function geraet(array $v): ?array
    {
        $info = $v['info'] ?? null;
        if (!is_array($info) || count($info) < 3) {
            return null;
        }
        $ohneV = function ($x): string {
            return (string)preg_replace('/^[Vv](?=\d)/', '', self::text($x));
        };
        return ['typ' => self::text($info[0]), 'hardware' => $ohneV($info[1]), 'firmware' => $ohneV($info[2])];
    }

    /**
     * Antwort von POST /stat (JSON). null = kein JSON im erwarteten Format.
     * @return array{tswi:bool,cswi:bool,stime:int,dtime:int,ttime:string,ctime:string,wolken:bool,kanaele:list<int>}|null
     */
    public static function stat(string $body): ?array
    {
        $j = json_decode($body, true);
        if (!is_array($j) || !is_array($j['S'] ?? null)) {
            return null;
        }
        $s = $j['S'];
        $zeit = function ($x): string {
            return is_string($x) && preg_match('/^\d{1,2}:\d{2}$/', $x) ? $x : '01:00';
        };
        $ch = [];
        foreach (is_array($j['C']['ch'] ?? null) ? $j['C']['ch'] : [] as $c) {
            $ch[] = self::prozent($c);
        }
        return [
            'tswi' => self::wahr($s['tswi'] ?? ''),
            'cswi' => self::wahr($s['cswi'] ?? ''),
            'stime' => max(0, min(1439, (int)($s['stime'] ?? 0))),
            'dtime' => max(0, min(1439, (int)($s['dtime'] ?? 0))),
            'ttime' => $zeit($s['ttime'] ?? ''),
            'ctime' => $zeit($s['ctime'] ?? ''),
            'wolken' => (int)($s['cINT'] ?? 0) > 0 || (int)($s['cMOT'] ?? 0) > 0,
            'kanaele' => $ch,
        ];
    }

    /** Text aus dem Geraet: Steuerzeichen raus, Leerraum zusammenfassen, hoechstens 40 Zeichen. */
    public static function text($s): string
    {
        $s = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F]/', ' ', (string)$s)));
        // zeichengenau kuerzen ohne mbstring (ein Umlaut wird nie mitten im Zeichen abgeschnitten)
        return preg_match('/^.{0,40}/us', $s, $m) ? $m[0] : '';
    }

    /** Minuten als HH:MM (Feldformat des Geraets). */
    public static function hhmm(int $min): string
    {
        $min = max(0, min(1439, $min));
        return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
    }

    /** "HH:MM" oder Minuten als Zahl -> Minute des Tages (0..1439), sonst null. */
    public static function minuten(string $t): ?int
    {
        $t = trim($t);
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $t, $m)) {
            $v = (int)$m[1] * 60 + (int)$m[2];
            return (int)$m[1] < 24 && (int)$m[2] < 60 ? $v : null;
        }
        if (preg_match('/^\d{1,4}$/', $t) && (int)$t < 1440) {
            return (int)$t;
        }
        return null;
    }

    /**
     * Formular fuer POST /stat wie userPost() der Weboberflaeche.
     * @param list<int> $kanaele nur bei cswi = true (sonst ignoriert)
     */
    public static function userKoerper(int $action, int $ch5, bool $tswi, string $ttime, bool $cswi, string $ctime, int $pwdWarn, array $kanaele = []): string
    {
        $b = 'action=' . $action . '&ch5=' . max(0, min(1439, $ch5)) . '&tswi=' . ($tswi ? 'true' : 'false') . '&ttime=' . $ttime
            . '&cswi=' . ($cswi ? 'true' : 'false') . '&ctime=' . $ctime . '&pwdWarn=' . ($pwdWarn ? 1 : 0);
        if ($cswi) {
            foreach (array_values($kanaele) as $i => $w) {
                $b .= '&ch' . ($i + 1) . '=' . self::prozent($w);
            }
        }
        return $b;
    }

    /** Kanaele waehrend der manuellen Steuerung setzen (wie die Weboberflaeche jede Sekunde): action=10&ch1=..&chN=.. */
    public static function kanalKoerper(array $kanaele): string
    {
        $b = 'action=10';
        foreach (array_values($kanaele) as $i => $w) {
            $b .= '&ch' . ($i + 1) . '=' . self::prozent($w);
        }
        return $b;
    }

    /**
     * Formular fuer POST /week.html (Knopf OK der Seite "Wochenplan"): Auswahl je Tag als Text "P<n> | <Name>" wie die Auswahlliste des Geraets.
     * @param list<string> $namen 8 Profilnamen, unveraendert wie vom Geraet (roh)
     * @param list<int> $plan Profil 1..8 je Tag, Montag zuerst
     */
    public static function wochenKoerper(array $namen, array $plan): string
    {
        $b = 'key=BU';
        foreach (array_values($plan) as $i => $p) {
            $b .= '&s' . $i . '=' . urlencode('P' . $p . ' | ' . ($namen[$p - 1] ?? ''));
        }
        return $b;
    }
}
