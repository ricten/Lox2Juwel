<?php
require_once __DIR__ . '/../../common/php/Util.php';    // Rueckfaelle fuer PHP 7.4 (str_contains usw.)
/**
 * Fake-SmartControl fuer die Tests: ein kleiner HTTP-Server auf 127.0.0.1, verhaelt sich wie die HeliaLux SmartControl (Firmware 2.2.2),
 * soweit am echten Geraet gelesen (statusvars.js, wpvars.js, devvars.js, POST /stat, POST /week.html). Adresse und MAC sind erfunden.
 * Aufruf: php fake_juwel.php <port> <verzeichnis>    (schreibt <verzeichnis>/geraet_<port>.log, liest <verzeichnis>/geraet_<port>.ctl)
 * Protokoll je Anfrage: "<METHODE> <pfad>\t<koerper>\t<user-agent>".
 * Steuerung (JSON in geraet_<port>.ctl, wird bei der naechsten Anfrage gelesen und geloescht):
 *   {"modus":"stumm","anfragen":3}   die naechsten n Anfragen nicht beantworten (auch "500", "kaputt" = Unsinn statt statusvars)
 *   {"lamp":"2Ch"}                   Lampe mit 2 Kanaelen
 *   {"woche_ignorieren":true}        Aenderungen am Wochenplan nicht uebernehmen
 *   {"cswi_ignorieren":true}         manuelle Steuerung nicht einschalten
 */
$port = (int)($argv[1] ?? 0);
$dir = $argv[2] ?? sys_get_temp_dir();
$logf = "$dir/geraet_$port.log";
$ctlf = "$dir/geraet_$port.ctl";
$srv = @stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$srv) {
    fwrite(STDERR, "kein Server: $errstr\n");
    exit(1);
}

// Zustand
$lamp = '4Ch';
$namen = ['Amazonas', 'Weather cloudy', 'Balanced', 'nice weather', 'Weather sunny', 'Extra sun', 'Weather "normal"', 'Standard'];
$sel = [7, 1, 7, 1, 7, 7, 7];             // Montag zuerst, Profil 0..7
$profilWerte = [40, 30, 20, 10];          // was das Profil "gerade" zeigt
$tswi = false;
$cswi = false;
$ttime = '01:00';
$ctime = '01:00';
$stime = (int)date('G') * 60 + (int)date('i');
$manuell = [0, 0, 0, 0];
$modus = ['', 0];
$wocheIgnorieren = false;
$cswiIgnorieren = false;

function logline(string $f, string $s): void
{
    file_put_contents($f, $s . "\n", FILE_APPEND);
}

function antwort($c, string $status, string $typ, string $text): void
{
    fwrite($c, "HTTP/1.1 $status\r\nContent-Type: $typ\r\nAccess-Control-Allow-Origin: *\r\nContent-Length: " . strlen($text) . "\r\nConnection: close\r\n\r\n" . $text);
}

while (true) {
    $c = @stream_socket_accept($srv, 1);
    if (!$c) {
        continue;
    }
    stream_set_timeout($c, 5);
    $kopf = '';
    while (!str_contains($kopf, "\r\n\r\n") && !feof($c) && strlen($kopf) < 65536) {
        $d = fread($c, 8192);
        if ($d === '' || $d === false) {
            break;
        }
        $kopf .= $d;
    }
    $p = strpos($kopf, "\r\n\r\n");
    if ($p === false) {
        fclose($c);
        continue;
    }
    $head = substr($kopf, 0, $p);
    $body = substr($kopf, $p + 4);
    $cl = preg_match('/Content-Length:\s*(\d+)/i', $head, $m) ? (int)$m[1] : 0;
    while (strlen($body) < $cl && !feof($c)) {
        $d = fread($c, 8192);
        if ($d === '' || $d === false) {
            break;
        }
        $body .= $d;
    }
    if (is_file($ctlf)) {
        $s = json_decode((string)file_get_contents($ctlf), true);
        @unlink($ctlf);
        if (is_array($s)) {
            if (isset($s['modus'])) {
                $modus = [(string)$s['modus'], (int)($s['anfragen'] ?? 1)];
            }
            if (isset($s['lamp'])) {
                $lamp = (string)$s['lamp'];
            }
            if (isset($s['woche_ignorieren'])) {
                $wocheIgnorieren = (bool)$s['woche_ignorieren'];
            }
            if (isset($s['cswi_ignorieren'])) {
                $cswiIgnorieren = (bool)$s['cswi_ignorieren'];
            }
        }
    }
    $zeile = explode("\r\n", $head)[0];
    [$methode, $pfad] = preg_match('#^(GET|POST) (\S+)#', $zeile, $m) ? [$m[1], $m[2]] : ['', ''];
    $ua = preg_match('/^User-Agent:\s*(.*)$/mi', $head, $m) ? trim($m[1]) : '';
    logline($logf, "$methode $pfad\t$body\t$ua");
    if ($modus[1] > 0) {
        $modus[1]--;
        if ($modus[0] === 'stumm') {
            fclose($c);
            continue;
        }
        if ($modus[0] === 'kaputt') {
            antwort($c, '200 OK', 'application/javascript', 'lang=0;hallo');
            fclose($c);
            continue;
        }
        antwort($c, $modus[0] . ' X', 'text/plain', 'Fehler');
        fclose($c);
        continue;
    }
    $n = $lamp === '2Ch' ? 2 : 4;
    $heute = (int)date('N') - 1;
    $profNum = $sel[$heute];
    $hell = $cswi ? $manuell : ($tswi ? [$stime % 101, 5, 5, 5] : $profilWerte);
    $f = [];
    parse_str($body, $f);
    if ($methode === 'GET' && $pfad === '/statusvars.js') {
        $t = "lang=0;debugMode=0;pwdWarn=0;lamp='$lamp';profNum=$profNum;profile='" . addslashes($namen[$profNum]) . "';tsimtime=$stime;tsimact=" . ($tswi ? 1 : 0)
            . ';csimact=' . ($cswi ? 1 : 0) . ';brightness=[' . implode(',', $hell) . '];times=[0,630,720,735,885,900,1170,1200,1290,1439];CH1=[0,0,75,30,30,80,80,30,0,0];CH2=[0,0,38,30,30,40,40,20,5,0];';
        antwort($c, '200 OK', 'application/javascript', $t);
    } elseif ($methode === 'GET' && $pfad === '/wpvars.js') {
        antwort($c, '200 OK', 'application/javascript', 'lang=0;debugMode=0;profnames=' . json_encode($namen) . ';profsel=[' . implode(',', $sel) . '];');
    } elseif ($methode === 'GET' && $pfad === '/devvars.js') {
        antwort($c, '200 OK', 'application/javascript', "debugMode=0;updSer='';lang=0;wlan=1;info=['HeliaLux SmartControl','V1.1C','V2.2.2','192.0.2.17','02:00:00:00:00:01'];");
    } elseif ($methode === 'POST' && $pfad === '/stat') {
        $a = (int)($f['action'] ?? 0);
        // wie am echten Geraet (2026-12-08 gemessen): bei laufender manueller Steuerung setzt action=10 die Kanaele, fehlende Werte als 0
        // (action=10 ohne Werte macht die Lampe dunkel); die Antwort zeigt den Stand VOR der Anfrage
        $vorher = $hell;
        if ($a === 10 && $cswi) {
            $manuell = [];
            for ($i = 1; $i <= 4; $i++) {
                $manuell[] = $i <= $n && isset($f['ch' . $i]) ? max(0, min(100, (int)$f['ch' . $i])) : 0;
            }
        } elseif ($a === 11 && $tswi) {
            $stime = (int)$f['ch5'];
        } elseif ($a === 12) {
            $tswi = ($f['tswi'] ?? '') === 'true';
            if ($tswi) {
                $stime = (int)$f['ch5'];
                $ttime = (string)$f['ttime'];
                $cswi = false;
            } else {
                $stime = (int)date('G') * 60 + (int)date('i');
            }
        } elseif ($a === 14 || $a === 15) {
            $neu = ($f['cswi'] ?? '') === 'true' && !$cswiIgnorieren;
            if ($neu && !$cswi) {
                // Einschalten uebernimmt die mitgeschickten Kanalwerte NICHT: die Lampe zeigt weiter, was sie gerade zeigt
                $tswi = false;
                $ctime = (string)$f['ctime'];
                $manuell = array_pad(array_slice($hell, 0, $n), 4, 0);
            }
            $cswi = $neu;
        }
        $j = ['A' => ['action' => (string)$a], 'S' => ['dtime' => (string)((int)date('G') * 60 + (int)date('i')), 'stime' => $stime, 'cINT' => 0, 'cMOT' => 0,
            'tswi' => $tswi ? true : '', 'cswi' => $cswi ? true : '', 'ttime' => $ttime, 'ctime' => $ctime], 'C' => ['no' => $n, 'ch' => array_slice($vorher, 0, $n)]];
        antwort($c, '200 OK', 'application/json', json_encode($j));
    } elseif ($methode === 'POST' && $pfad === '/week.html') {
        if (($f['key'] ?? '') === 'BU' && !$wocheIgnorieren) {
            for ($i = 0; $i < 7; $i++) {
                if (preg_match('/^P([1-8]) \| /', (string)($f['s' . $i] ?? ''), $mm)) {
                    $sel[$i] = (int)$mm[1] - 1;
                }
            }
        }
        antwort($c, '200 OK', 'text/html', '<!DOCTYPE html><html><body>week</body></html>');
    } else {
        antwort($c, '404 Not Found', 'text/plain', 'not found');
    }
    fclose($c);
}
