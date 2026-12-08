<?php
/**
 * Test-Runner ohne Abhaengigkeiten: php tests/run.php   (unter Windows ohne php.ini: php -d extension_dir=<php>/ext -d extension=curl tests/run.php)
 * Teil 1: Unit-Tests (Konfiguration, Protokoll gegen echte Antworten der SmartControl, Befehle)
 * Teil 2: Ende-zu-Ende: der Dienst (juweld.php im Entwicklungsmodus) gegen eine Fake-SmartControl und einen Fake-Broker.
 * Teil 3: Healthcheck, Weboberflaeche mit Attrappen, build.sh und ZIP.
 * Nicht getestet werden koennen hier: LoxBerry-Bibliotheken, das echte Aussehen der Oberflaeche, die echte SmartControl
 * (die Lesewerte sind am echten Geraet geprueft, siehe SPEZIFIKATION.md) und der Dienst auf dem LoxBerry.
 */
$root = dirname(__DIR__);
date_default_timezone_set('Europe/Berlin');
// Gemeinsamer Code direkt aus ../common (im ZIP liegt er in bin/lib)
foreach (['Util', 'Logger', 'MqttClient', 'GatewayInfo'] as $c) {
    require_once $root . '/../common/php/' . $c . '.php';
}
foreach (['AppVersion', 'JuwelConfig', 'JuwelHttp', 'JuwelProtokoll', 'JuwelBefehle', 'JuwelGeraet', 'JuwelSteuerung'] as $c) {
    require_once $root . '/lox2juwel/bin/lib/' . $c . '.php';
}

$fails = 0;
$count = 0;
function check(string $name, $actual, $expected): void
{
    global $fails, $count;
    $count++;
    if ($actual !== $expected) {
        $fails++;
        echo "FAIL $name: erwartet " . var_export($expected, true) . ", erhalten " . var_export($actual, true) . "\n";
    }
}
function waitFor(callable $f, float $timeout = 10.0): bool
{
    $end = microtime(true) + $timeout;
    while (microtime(true) < $end) {
        if ($f()) {
            return true;
        }
        usleep(100000);
    }
    return false;
}
function startProc(array $cmd, array $env = []): array
{
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/jwl_test_out.txt', 'a'], 2 => ['file', sys_get_temp_dir() . '/jwl_test_err.txt', 'a']], $pipes, null, $env ? array_merge(getenv(), $env) : null);
    return [$p, $pipes];
}
function stopProc(array $pp): void
{
    if (!is_resource($pp[0])) {
        return;
    }
    @proc_terminate($pp[0]);
    foreach ($pp[1] as $h) {
        @fclose($h);
    }
    @proc_close($pp[0]);
}

$dir = sys_get_temp_dir() . '/jwl_test_' . getmypid();
$dir = str_replace('\\', '/', $dir);
@mkdir($dir, 0777, true);

// Echte Antworten der SmartControl (Firmware V2.2.2); in devvars.js Adresse und MAC durch erfundene ersetzt
const ECHT_STATUS = "lang=0;debugMode=0;pwdWarn=0;lamp='4Ch';profNum=7;profile='Standard';tsimtime=1390;tsimact=0;csimact=0;brightness=[0,2,0,0];times=[0,630,720,735,885,900,1170,1200,1290,1439];CH1=[0,0,75,30,30,80,80,30,0,0];CH2=[0,0,38,30,30,40,40,20,5,0];CH3=[0,0,75,30,30,80,80,50,0,0];CH4=[0,0,75,30,30,80,80,80,0,0];";
const ECHT_WP = 'lang=0;debugMode=0;profnames=["Amazonas","Weather cloudy","Balanced","nice weather","Weather sunny","Extra sun","Weather normal","Standard"];profsel=[7,1,7,1,7,7,7];';
const ECHT_DEV = "debugMode=0;updSer='';lang=0;wlan=1;info=['HeliaLux SmartControl','V1.1C','V2.2.2','192.0.2.17','02:00:00:00:00:01'];";
const ECHT_STAT = '{"A":{"action":"10"},"S":{"dtime":"1391","stime":1391,"cINT":0,"cMOT":0,"tswi":"","cswi":"","ttime":"01:00","ctime":"01:00"},"C":{"no":4,"ch":[0,2,0,0]}}';

// ---------------------------------------------------------------- Konfiguration
check('cleanName: Kleinbuchstaben, Umlaute, Leerzeichen', [JuwelConfig::cleanName('Mein Aquarium'), JuwelConfig::cleanName('Becken Küche'), JuwelConfig::cleanName('  '), strlen(JuwelConfig::cleanName(str_repeat('a', 50)))], ['mein_aquarium', 'becken_kueche', '', 32]);
check('cleanHost: IP, Name, Port, http:// und / entfernt, Unsinn leer', [JuwelConfig::cleanHost('192.0.2.17'), JuwelConfig::cleanHost(' http://aquarium.lan/ '), JuwelConfig::cleanHost('192.0.2.17:8080'), JuwelConfig::cleanHost('a b'), JuwelConfig::cleanHost('x;rm')],
    ['192.0.2.17', 'aquarium.lan', '192.0.2.17:8080', '', '']);
$d = JuwelConfig::defaults();
check('Standard: keine Geraete, 10 s, 60 min, Ein-Werte 100, Befehle gesperrt', [$d['geraete'], $d['intervall'], $d['dauer'], $d['ein'], $d['befehle_licht'], $d['befehle_plan']], [[], 10, 60, ['weiss' => 100, 'blau' => 100, 'gruen' => 100, 'rot' => 100], false, false]);
check('problem: ohne Geraet', JuwelConfig::problem($d), 'Keine SmartControl eingetragen und aktiviert.');
$d['geraete'] = [['name' => 'aquarium', 'host' => '192.0.2.17', 'aktiv' => true]];
check('problem: vollstaendig', JuwelConfig::problem($d), '');
$d2 = $d;
$d2['geraete'][] = ['name' => '', 'host' => '192.0.2.18', 'aktiv' => true];
check('problem: Name fehlt', JuwelConfig::problem($d2), 'Gerät 2: Name fehlt (nur a–z, 0–9, _ und -).');
$d2['geraete'][1]['name'] = 'aquarium';
check('problem: Name doppelt', JuwelConfig::problem($d2), 'Gerät 2: Der Name „aquarium“ ist doppelt.');
$d2['geraete'][1]['name'] = 'befehl';
check('problem: reservierter Name', JuwelConfig::problem($d2), 'Gerät 2: Der Name „befehl“ ist nicht erlaubt (Teil anderer Topics).');
$d2['geraete'][1] = ['name' => 'zwei', 'host' => '', 'aktiv' => true];
check('problem: Adresse fehlt', JuwelConfig::problem($d2), 'Gerät 2 (zwei): Adresse fehlt oder ist ungültig.');
$d2['geraete'] = [['name' => 'aquarium', 'host' => '192.0.2.17', 'aktiv' => false]];
check('problem: nur inaktive Geraete', JuwelConfig::problem($d2), 'Keine SmartControl eingetragen und aktiviert.');
$d2['geraete'] = [['name' => 'a', 'host' => '192.0.2.17', 'aktiv' => true], ['name' => 'b', 'host' => '192.0.2.18', 'aktiv' => false], ['name' => 'a', 'host' => '192.0.2.19', 'aktiv' => true], ['name' => 'status', 'host' => '192.0.2.20', 'aktiv' => true]];
check('aktiveGeraete: inaktive, doppelte und reservierte fallen weg', JuwelConfig::aktiveGeraete($d2), [['name' => 'a', 'host' => '192.0.2.17']]);
Util::jsonSave($dir . '/c.json', ['geraete' => [['name' => 'Becken 1', 'host' => 'http://192.0.2.17/', 'aktiv' => 1], ['name' => '', 'host' => ''], 'x', ['name' => 'b', 'host' => '192.0.2.18'], ['name' => 'c', 'host' => '192.0.2.19'], ['name' => 'd', 'host' => '192.0.2.20'], ['name' => 'e', 'host' => '192.0.2.21']],
    'intervall' => 1, 'dauer' => 5000, 'ein' => ['weiss' => 150, 'blau' => -3, 'gruen' => 'x'], 'befehle_licht' => 1]);
$l = JuwelConfig::load($dir . '/c.json');
check('load: Geraete bereinigt, leere Zeilen weg, hoechstens vier', [count($l['geraete']), $l['geraete'][0], $l['geraete'][1]['aktiv']], [4, ['name' => 'becken_1', 'host' => '192.0.2.17', 'aktiv' => true], false]);
check('load: Intervall und Dauer begrenzt, Ein-Werte 0..100, Befehle', [$l['intervall'], $l['dauer'], $l['ein'], $l['befehle_licht'], $l['befehle_plan']], [5, 1439, ['weiss' => 100, 'blau' => 0, 'gruen' => 100, 'rot' => 100], true, false]);
check('load: fehlende Datei = Standard', JuwelConfig::load($dir . '/gibtsnicht.json') == JuwelConfig::defaults(), true);
$old = JuwelConfig::defaults();
$old['mqtt']['passwort'] = 'altespasswort';
$post = ['intervall' => '20', 'dauer' => '90', 'geraete' => [['name' => 'Aquarium', 'host' => '192.0.2.17', 'aktiv' => '1'], ['name' => '', 'host' => ''], ['name' => 'zwei', 'host' => '192.0.2.18']],
    'ein' => ['weiss' => '80', 'blau' => '60', 'gruen' => '40', 'rot' => '20'], 'befehle_licht' => '1'];
$new = JuwelConfig::fromPost($old, $post);
check('fromPost: Geraete (ohne Haken inaktiv), Intervall, Dauer, Ein-Werte, Freigaben', [$new['geraete'], $new['intervall'], $new['dauer'], $new['ein'], $new['befehle_licht'], $new['befehle_plan']],
    [[['name' => 'aquarium', 'host' => '192.0.2.17', 'aktiv' => true], ['name' => 'zwei', 'host' => '192.0.2.18', 'aktiv' => false]], 20, 90, ['weiss' => 80, 'blau' => 60, 'gruen' => 40, 'rot' => 20], true, false]);
check('fromPost: ohne Abschnitt aendert nichts', JuwelConfig::fromPost($new, []), $new);
$new2 = JuwelConfig::fromPost($new, ['mqtt' => ['eigener_broker' => '1', 'host' => 'broker.lan', 'port' => '1884', 'benutzer' => 'u', 'passwort' => '']]);
check('fromPost: MQTT-Abschnitt behaelt Passwort, andere Abschnitte unveraendert', [JuwelConfig::ownBroker($new2), $new2['geraete'][0]['name']], [['broker.lan', 1884, 'u', 'altespasswort'], 'aquarium']);
check('secrets: nur Passwoerter ab 4 Zeichen', [JuwelConfig::secrets($old), JuwelConfig::secrets(JuwelConfig::defaults())], [['altespasswort'], []]);

// ---------------------------------------------------------------- Protokoll (echte Antworten)
$v = JuwelProtokoll::variablen(ECHT_STATUS);
check('variablen: Zahlen, Texte, Listen', [$v['lang'], $v['lamp'], $v['profNum'], $v['profile'], $v['brightness'], count($v['times']), $v['CH4'][2]], [0, '4Ch', 7, 'Standard', [0, 2, 0, 0], 10, 75]);
$st = JuwelProtokoll::status($v);
check('status: echte statusvars.js', $st, ['kanaele' => 4, 'helligkeit' => [0, 2, 0, 0], 'profil_nr' => 8, 'profil' => 'Standard', 'zeit' => 1390, 'tageszeit' => false, 'manuell' => false, 'pwdwarn' => 0]);
check('status: 2 Kanaele, Simulationen aktiv', JuwelProtokoll::status(JuwelProtokoll::variablen("lamp='2Ch';profNum=0;profile='A';tsimtime=60;tsimact=1;csimact=1;brightness=[50,60];pwdWarn=1;")),
    ['kanaele' => 2, 'helligkeit' => [50, 60], 'profil_nr' => 1, 'profil' => 'A', 'zeit' => 60, 'tageszeit' => true, 'manuell' => true, 'pwdwarn' => 1]);
check('status: unbekanntes Format = null', [JuwelProtokoll::status([]), JuwelProtokoll::status(JuwelProtokoll::variablen('profNum=9;brightness=[1,2,3,4];')), JuwelProtokoll::status(JuwelProtokoll::variablen("profNum=1;brightness=[1,2];lamp='4Ch';")),
    JuwelProtokoll::status(JuwelProtokoll::variablen('<html>Fehler</html>'))], [null, null, null, null]);
check('status: Helligkeit auf 0..100 begrenzt', JuwelProtokoll::status(JuwelProtokoll::variablen('profNum=0;brightness=[120,-5,50.4,3];'))['helligkeit'], [100, 0, 50, 3]);
$pl = JuwelProtokoll::plan(JuwelProtokoll::variablen(ECHT_WP));
check('plan: echte wpvars.js, Profil 1..8, Montag zuerst', [$pl['plan'], $pl['namen'][1], $pl['namen'][7], count($pl['roh'])], [[8, 2, 8, 2, 8, 8, 8], 'Weather cloudy', 'Standard', 8]);
check('plan: unbekanntes Format = null', [JuwelProtokoll::plan([]), JuwelProtokoll::plan(JuwelProtokoll::variablen('profnames=["a"];profsel=[0,0,0,0,0,0,0];')), JuwelProtokoll::plan(JuwelProtokoll::variablen(str_replace('[7,1,7', '[9,1,7', ECHT_WP)))], [null, null, null]);
$gi = JuwelProtokoll::geraet(JuwelProtokoll::variablen(ECHT_DEV));
check('geraet: Typ, Hardware und Firmware ohne V; Adresse und MAC nicht enthalten', [$gi, str_contains((string)json_encode($gi), '192.0.2'), str_contains((string)json_encode($gi), '02:00')], [['typ' => 'HeliaLux SmartControl', 'hardware' => '1.1C', 'firmware' => '2.2.2'], false, false]);
$sj = JuwelProtokoll::stat(ECHT_STAT);
check('stat: echte Antwort auf action=10', $sj, ['tswi' => false, 'cswi' => false, 'stime' => 1391, 'dtime' => 1391, 'ttime' => '01:00', 'ctime' => '01:00', 'wolken' => false, 'kanaele' => [0, 2, 0, 0]]);
check('stat: wahr bei true, "true", 1; Wolken; kein JSON = null', [JuwelProtokoll::stat('{"S":{"tswi":true,"cswi":"true","cINT":3}}')['tswi'], JuwelProtokoll::stat('{"S":{"cswi":"true"}}')['cswi'], JuwelProtokoll::stat('{"S":{"cINT":3}}')['wolken'],
    JuwelProtokoll::stat('{"S":{"ttime":"x"}}')['ttime'], JuwelProtokoll::stat('<html>'), JuwelProtokoll::stat('{"A":1}')], [true, true, true, '01:00', null, null]);
check('variablen: Texte mit Semikolon und Anfuehrungszeichen, Unsinn wird uebersprungen', JuwelProtokoll::variablen("a='x;y';b=\"sag \\\"hi\\\"\";kaputt;c=[\"p;q\",'r'];d=-4;e=true;f=alert(1);g=2"),
    ['a' => 'x;y', 'b' => 'sag "hi"', 'c' => ['p;q', 'r'], 'd' => -4, 'e' => true, 'g' => 2]);
check('text: Steuerzeichen, Leerraum, Laenge', [JuwelProtokoll::text("  A\tB\nC  "), strlen(JuwelProtokoll::text(str_repeat('x', 100)))], ['A B C', 40]);
check('text: kuerzt zeichengenau (Umlaut nie halb, ohne mbstring)', [JuwelProtokoll::text(str_repeat('ä', 50)), JuwelProtokoll::text('x' . str_repeat('ü', 45))],
    [str_repeat('ä', 40), 'x' . str_repeat('ü', 39)]);
check('hhmm und minuten', [JuwelProtokoll::hhmm(0), JuwelProtokoll::hhmm(60), JuwelProtokoll::hhmm(1439), JuwelProtokoll::hhmm(5000), JuwelProtokoll::minuten('08:30'), JuwelProtokoll::minuten('8:05'), JuwelProtokoll::minuten('510'),
    JuwelProtokoll::minuten('24:00'), JuwelProtokoll::minuten('12:60'), JuwelProtokoll::minuten('1440'), JuwelProtokoll::minuten('x')], ['00:00', '01:00', '23:59', '23:59', 510, 485, 510, null, null, null, null]);
check('userKoerper: wie die Weboberflaeche der SmartControl (Kanaele nur bei cswi)', [JuwelProtokoll::userKoerper(14, 1391, false, '01:00', true, '02:30', 0, [80, 60, 40, 20]), JuwelProtokoll::userKoerper(12, 510, true, '01:00', false, '01:00', 1, [1, 2, 3, 4])],
    ['action=14&ch5=1391&tswi=false&ttime=01:00&cswi=true&ctime=02:30&pwdWarn=0&ch1=80&ch2=60&ch3=40&ch4=20', 'action=12&ch5=510&tswi=true&ttime=01:00&cswi=false&ctime=01:00&pwdWarn=1']);
check('kanalKoerper', JuwelProtokoll::kanalKoerper([10, 20]), 'action=10&ch1=10&ch2=20');
check('wochenKoerper: wie das Formular der Seite Wochenplan', JuwelProtokoll::wochenKoerper($pl['roh'], [3, 3, 3, 3, 3, 3, 8]),
    'key=BU&s0=P3+%7C+Balanced&s1=P3+%7C+Balanced&s2=P3+%7C+Balanced&s3=P3+%7C+Balanced&s4=P3+%7C+Balanced&s5=P3+%7C+Balanced&s6=P8+%7C+Standard');

// ---------------------------------------------------------------- Befehle
check('parseTopic: Befehl, Quittungen und Fremdes', [JuwelBefehle::parseTopic('juwel/befehl/aquarium/licht'), JuwelBefehle::parseTopic('juwel/befehl/aquarium/licht/quittung'), JuwelBefehle::parseTopic('juwel/befehl/aquarium/quittung'), JuwelBefehle::parseTopic('juwel/aquarium/licht')],
    [['aquarium', 'licht'], null, null, null]);
check('topicFehler: falsch gebaut ja, Quittung und Fremdes nein', [JuwelBefehle::topicFehler('juwel/befehl/licht'), JuwelBefehle::topicFehler('juwel/befehl/aquarium/licht/1'), JuwelBefehle::topicFehler('juwel/befehl/aquarium/licht/quittung'),
    JuwelBefehle::topicFehler('juwel/befehl/aquarium/licht'), JuwelBefehle::topicFehler('fremd/x')], ['Topic ungültig, erwartet juwel/befehl/<gerät>/<befehl>', 'Topic ungültig, erwartet juwel/befehl/<gerät>/<befehl>', null, null, null]);
$bc = JuwelConfig::defaults();
check('pruefen: gesperrt (Licht und Wochenplan getrennt)', [JuwelBefehle::pruefen($bc, true, 'licht', '1'), JuwelBefehle::pruefen($bc, true, 'profil', '1')],
    ['Befehle für das Licht sind gesperrt (im Plugin unter Einstellungen freigeben)', 'Befehle für den Wochenplan sind gesperrt (im Plugin unter Einstellungen freigeben)']);
$bc['befehle_licht'] = true;
check('pruefen: nur Licht frei', [JuwelBefehle::pruefen($bc, true, 'licht', '1'), JuwelBefehle::pruefen($bc, true, 'plan_montag', '1') !== null, JuwelBefehle::pruefen($bc, true, 'neustart', '1'), JuwelBefehle::pruefen($bc, false, 'licht', '1')],
    [null, true, 'unbekannter Befehl', 'unbekanntes Gerät (im Plugin eingetragen und aktiv?)']);
$bc['befehle_plan'] = true;
$ok = function (string $b, string $w) use ($bc): bool {
    return JuwelBefehle::pruefen($bc, true, $b, $w) === null;
};
check('pruefen: gueltige Werte', [$ok('licht', '0'), $ok('helligkeit', '55.0'), $ok('blau', '100'), $ok('farbe', '80,60,40,20'), $ok('farbe', '80;60'), $ok('tageszeit', '08:30'), $ok('tageszeit', '1439'), $ok('automatik', '1'), $ok('profil', '8'), $ok('plan_sonntag', '1')],
    [true, true, true, true, true, true, true, true, true, true]);
check('pruefen: ungueltige Werte', [$ok('licht', '2'), $ok('helligkeit', '101'), $ok('rot', '-1'), $ok('farbe', '80'), $ok('farbe', '1,2,3,4,5'), $ok('tageszeit', '25:00'), $ok('automatik', '0'), $ok('profil', '9'), $ok('plan_montag', '0')],
    [false, false, false, false, false, false, false, false, false]);
$ein = ['weiss' => 80, 'blau' => 60, 'gruen' => 40, 'rot' => 20];
check('ziel: licht 1/0, helligkeit anteilig, Kanal, farbe (teilweise), 2 Kanaele', [JuwelBefehle::ziel('licht', '1', [1, 2, 3, 4], $ein), JuwelBefehle::ziel('licht', '0', [1, 2, 3, 4], $ein), JuwelBefehle::ziel('helligkeit', '50', [1, 2, 3, 4], $ein),
    JuwelBefehle::ziel('blau', '77', [1, 2, 3, 4], $ein), JuwelBefehle::ziel('farbe', '9,8', [1, 2, 3, 4], $ein), JuwelBefehle::ziel('licht', '1', [0, 0], $ein), JuwelBefehle::ziel('farbe', '9,8,7,6', [0, 0], $ein)],
    [[80, 60, 40, 20], [0, 0, 0, 0], [40, 30, 20, 10], [1, 77, 3, 4], [9, 8, 3, 4], [80, 60], [9, 8]]);
check('neuerPlan: profil = alle Tage, plan_<tag> nur ein Tag', [JuwelBefehle::neuerPlan('profil', '3', [8, 2, 8, 2, 8, 8, 8]), JuwelBefehle::neuerPlan('plan_sonntag', '5', [8, 2, 8, 2, 8, 8, 8])],
    [[3, 3, 3, 3, 3, 3, 3], [8, 2, 8, 2, 8, 8, 5]]);
check('setztKanaele', [JuwelBefehle::setztKanaele('licht'), JuwelBefehle::setztKanaele('farbe'), JuwelBefehle::setztKanaele('tageszeit'), JuwelBefehle::setztKanaele('automatik')], [true, true, false, false]);

// ---------------------------------------------------------------- Prozesse (Fake-SmartControl, Fake-Broker)
$php = PHP_BINARY;
$phpOpt = [];
if (PHP_OS_FAMILY === 'Windows' && !php_ini_loaded_file()) {
    $phpOpt = ['-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=curl'];       // ohne php.ini sind die Erweiterungen nicht geladen
}
$curlOk = function_exists('curl_init');
if (!$curlOk) {
    $fails++;
    $count++;
    echo "FEHLT: PHP-Erweiterung curl; Tests mit der Fake-SmartControl uebersprungen\n";
}
$mqPort = 18891;
$gePort = 18892;
$totPort = 18899;            // dort lauscht nichts
$mlog = function () use ($dir): string {
    return (string)@file_get_contents($dir . '/mqtt.log');
};
$glog = function () use ($dir, $gePort): string {
    return (string)@file_get_contents($dir . "/geraet_$gePort.log");
};
$has = function (string $topic, string $val) use ($mlog): bool {
    return (bool)preg_match('/(^|\n)' . preg_quote($topic, '/') . "\t" . preg_quote($val, '/') . '(\r?\n|$)/', $mlog());
};
$inject = function (string $zeilen) use ($dir): void {
    file_put_contents($dir . '/inject.txt', $zeilen);
};
$ctl = function (array $c) use ($dir, $gePort): void {
    file_put_contents($dir . "/geraet_$gePort.ctl", json_encode($c));
};
if ($curlOk) {
    $mqProc = startProc([$php, __DIR__ . '/fake_mqtt.php', (string)$mqPort, $dir]);
    $geProc = startProc([$php, __DIR__ . '/fake_juwel.php', (string)$gePort, $dir]);
    foreach ([$mqPort, $gePort] as $pt) {
        waitFor(function () use ($pt) {
            return @stream_socket_client("tcp://127.0.0.1:$pt", $e, $es, 1) !== false;
        }, 8);
    }

    // ---------------------------------------------------------------- HTTP-Client
    $r = JuwelHttp::get("http://127.0.0.1:$gePort/statusvars.js");
    check('HTTP: GET statusvars.js', [$r['status'], $r['error'], str_contains($r['body'], "lamp='4Ch'")], [200, '', true]);
    check('HTTP: ehrlicher User-Agent mit Version', str_contains($glog(), "\tLox2Juwel/" . AppVersion::CURRENT . ' (LoxBerry-Plugin)'), true);
    $r = JuwelHttp::post("http://127.0.0.1:$gePort/stat", 'action=10');
    check('HTTP: POST /stat als Formular, JSON-Antwort', [$r['status'], JuwelProtokoll::stat($r['body']) !== null, str_contains($glog(), "POST /stat\taction=10\t")], [200, true, true]);
    $r = JuwelHttp::get("http://127.0.0.1:$totPort/statusvars.js", 3.0, 4.0);
    check('HTTP: nichts am Port = Verbindung nicht moeglich', [$r['status'], $r['error']], [0, 'Verbindung zur SmartControl nicht möglich (Adresse prüfen)']);
    $ctl(['modus' => 'stumm', 'anfragen' => 1]);
    $r = JuwelHttp::get("http://127.0.0.1:$gePort/statusvars.js");
    check('HTTP: Verbindung ohne Antwort geschlossen = status 0 mit Text', [$r['status'], str_starts_with($r['error'], 'Verbindung zur SmartControl fehlgeschlagen')], [0, true]);
    $r = JuwelHttp::get("http://127.0.0.1:$gePort/gibtsnicht");
    check('HTTP: 404 kommt als Status an', $r['status'], 404);

    // ---------------------------------------------------------------- Geraet direkt (ohne Dienst)
    $tl = new Logger(null, 't', 't', true);
    $ger = new JuwelGeraet('aquarium', "127.0.0.1:$gePort", $tl);
    check('Geraet: Abfrage mit Details', [$ger->abfragen(time(), 10, true), $ger->online, $ger->status['helligkeit'], $ger->plan['plan'], $ger->info['firmware'], $ger->plan['namen'][6]], [true, true, [40, 30, 20, 10], [8, 2, 8, 2, 8, 8, 8], '2.2.2', 'Weather "normal"']);
    $ctl(['modus' => 'kaputt', 'anfragen' => 1]);
    check('Geraet: unbekannte Antwort = Fehler, aber nach einem Fehlschlag noch online', [$ger->abfragen(time(), 10), $ger->online, str_contains($ger->fehler, 'Unbekannte Antwort')], [false, true, true]);
    $ctl(['modus' => '500', 'anfragen' => 1]);
    check('Geraet: zweiter Fehlschlag in Folge = offline, Text mit HTTP-Status', [$ger->abfragen(time(), 10), $ger->online, $ger->fehler], [false, false, 'Die SmartControl meldet HTTP 500 für /statusvars.js']);
    check('Geraet: wieder erreichbar', [$ger->abfragen(time(), 10), $ger->online, $ger->fehler], [true, true, '']);
    $tot = new JuwelGeraet('tot', "127.0.0.1:$totPort", $tl);
    check('Geraet: nie erreichbar = sofort offline', [$tot->abfragen(time(), 10), $tot->online, $tot->status], [false, false, null]);
    @unlink($dir . "/geraet_$gePort.log");

    // ---------------------------------------------------------------- Ende-zu-Ende: Dienst
    $e2e = $dir . '/e2e';
    @mkdir($e2e, 0777, true);
    $conf = JuwelConfig::defaults();
    $conf['geraete'] = [['name' => 'aquarium', 'host' => "127.0.0.1:$gePort", 'aktiv' => true]];
    $conf['intervall'] = 2;
    $conf['dauer'] = 90;
    $conf['ein'] = ['weiss' => 80, 'blau' => 60, 'gruen' => 40, 'rot' => 20];
    $conf['mqtt']['passwort'] = 'brokerpasswort77';
    Util::jsonSave($e2e . '/juwel.json', $conf);
    @unlink($dir . '/mqtt.log');
    $dienstEnv = ['JWL_DEV_DIR' => $e2e, 'JWL_DEV_MQTT' => "127.0.0.1:$mqPort", 'JWL_DEV_LOGLEVEL' => 'debug'];
    $svc = startProc(array_merge([$php], $phpOpt, [dirname(__DIR__) . '/lox2juwel/bin/juweld.php']), $dienstEnv);
    $bl = function () use ($e2e): string {
        return (string)@file_get_contents($e2e . '/juwel.log');
    };
    $stat = function () use ($e2e): array {
        return Util::jsonLoad($e2e . '/run/status.json');
    };
    $q = function (string $befehl) use ($mlog): array {
        preg_match_all('#juwel/befehl/' . preg_quote($befehl, '#') . "/quittung\t([^\r\n]*)#", $mlog(), $m);
        return $m[1];
    };

    check('Dienst: Letzter Wille fuer status/ok beim Broker angemeldet, Befehle abonniert', waitFor(function () use ($mlog) {
        return str_contains($mlog(), "CONNECT\tjuwel_lox2juwel\tjuwel/status/ok") && str_contains($mlog(), "SUB\tjuwel/befehl/#");
    }, 12), true);
    check('Werte: online, Kanaele, Profil, Betrieb, Uhrzeit', waitFor(function () use ($has, $mlog) {
        return $has('juwel/aquarium/online', '1') && $has('juwel/aquarium/weiss', '40') && $has('juwel/aquarium/blau', '30') && $has('juwel/aquarium/gruen', '20') && $has('juwel/aquarium/rot', '10')
            && $has('juwel/aquarium/helligkeit_max', '40') && $has('juwel/aquarium/licht', '1') && $has('juwel/aquarium/manuell', '0') && $has('juwel/aquarium/tageszeit_aktiv', '0')
            && (bool)preg_match('/juwel\/aquarium\/uhrzeit_min\t\d+/', $mlog());
    }, 15), true);
    $heuteProfil = [8, 2, 8, 2, 8, 8, 8][(int)date('N') - 1];
    check('Werte: aktives Profil, Wochenplan, Firmware', waitFor(function () use ($has, $heuteProfil) {
        return $has('juwel/aquarium/profil_nr', (string)$heuteProfil) && $has('juwel/aquarium/profil', $heuteProfil === 8 ? 'Standard' : 'Weather cloudy') && $has('juwel/aquarium/plan_montag', '8')
            && $has('juwel/aquarium/plan_dienstag', '2') && $has('juwel/aquarium/plan_sonntag', '8') && $has('juwel/aquarium/firmware', '2.2.2');
    }, 10), true);
    check('Lebenszeichen und status/ok = 1', waitFor(function () use ($has, $mlog) {
        return $has('juwel/status/ok', '1') && (bool)preg_match('/juwel\/status\/zaehler\t\d+/', $mlog()) && (bool)preg_match('/juwel\/status\/ts\t\d{10}/', $mlog());
    }, 12), true);
    $s = $stat();
    check('status.json: laeuft, ok, Geraet mit Status, Plan und Firmware, ohne Adresse und MAC', [$s['service'] ?? '', $s['ok'] ?? null, $s['geraete']['aquarium']['online'] ?? null, $s['geraete']['aquarium']['status']['helligkeit'] ?? null,
        $s['geraete']['aquarium']['plan']['plan'] ?? null, $s['geraete']['aquarium']['info']['firmware'] ?? null, str_contains((string)json_encode($s), '02:00:00'), str_contains((string)json_encode($s), '192.0.2.17'), $s['version'] ?? ''],
        ['running', 1, true, [40, 30, 20, 10], [8, 2, 8, 2, 8, 8, 8], '2.2.2', false, false, AppVersion::CURRENT]);
    check('Abfrage: statusvars.js im Takt, wpvars.js und devvars.js nicht bei jeder Abfrage', waitFor(function () use ($glog) {
        return substr_count($glog(), 'GET /statusvars.js') >= 3;
    }, 15) && substr_count($glog(), 'GET /wpvars.js') === 1 && substr_count($glog(), 'GET /devvars.js') === 1, true);
    check('Abfrage: liest nur (kein POST ohne Befehl)', str_contains($glog(), 'POST '), false);

    // nur Aenderungen
    @unlink($dir . '/mqtt.log');
    sleep(5);
    check('Nur Aenderungen: gleiche Werte werden nicht erneut gesendet', [str_contains($mlog(), "juwel/aquarium/weiss\t"), str_contains($mlog(), "juwel/aquarium/plan_montag\t")], [false, false]);

    // Befehle: ab Werk gesperrt
    $inject("juwel/befehl/aquarium/licht\t1\n");
    check('Befehl licht ohne Freigabe: abgelehnt, gesperrt, kein POST', waitFor(function () use ($q) {
        return in_array('abgelehnt: Befehle für das Licht sind gesperrt (im Plugin unter Einstellungen freigeben)', $q('aquarium/licht'), true);
    }, 8) && !str_contains($glog(), 'POST '), true);
    $inject("juwel/befehl/aquarium/profil\t3\n");
    check('Befehl profil ohne Freigabe: abgelehnt', waitFor(function () use ($q) {
        return in_array('abgelehnt: Befehle für den Wochenplan sind gesperrt (im Plugin unter Einstellungen freigeben)', $q('aquarium/profil'), true);
    }, 8), true);
    sleep(1);
    $conf['befehle_licht'] = true;
    Util::jsonSave($e2e . '/juwel.json', $conf);
    check('Konfigurationsaenderung wird ohne Neustart uebernommen', waitFor(function () use ($bl) {
        return str_contains($bl(), 'Befehle Licht frei');
    }, 5), true);
    @unlink($dir . "/geraet_$gePort.log");
    @unlink($dir . '/mqtt.log');

    $inject("juwel/befehl/aquarium/licht\t1\n");
    check('licht 1: angenommen, dann ausgefuehrt', waitFor(function () use ($q) {
        return $q('aquarium/licht') === ['angenommen', 'ausgefuehrt'];
    }, 10), true);
    check('licht 1: manuelle Steuerung mit Ein-Werten und Dauer 01:30 (action=14), Werte kommen an', [str_contains($glog(), "POST /stat\taction=14&ch5="), (bool)preg_match('/&tswi=false&ttime=01:00&cswi=true&ctime=01:30&pwdWarn=0&ch1=80&ch2=60&ch3=40&ch4=20\t/', $glog()),
        waitFor(function () use ($has) {
            return $has('juwel/aquarium/manuell', '1') && $has('juwel/aquarium/weiss', '80') && $has('juwel/aquarium/rot', '20');
        }, 8)], [true, true, true]);
    check('licht 1: Werte danach mit action=10 gesetzt (action=14 uebernimmt sie am echten Geraet nicht)',
        (bool)preg_match("/cswi=true[^\n]*\nPOST \/stat\taction=10&ch1=80&ch2=60&ch3=40&ch4=20\t/", $glog()), true);
    @unlink($dir . "/geraet_$gePort.log");
    $inject("juwel/befehl/aquarium/blau\t5\n");
    check('blau 5 bei laufender Steuerung: nur Kanaele setzen (action=10 mit Werten), uebrige Kanaele bleiben', [waitFor(function () use ($q) {
        return in_array('ausgefuehrt', $q('aquarium/blau'), true);
    }, 10), str_contains($glog(), "POST /stat\taction=10&ch1=80&ch2=5&ch3=40&ch4=20\t"), str_contains($glog(), 'action=14'), waitFor(function () use ($has) {
        return $has('juwel/aquarium/blau', '5') && $has('juwel/aquarium/weiss', '80');
    }, 8)], [true, true, false, true]);
    $inject("juwel/befehl/aquarium/helligkeit\t50\n");
    check('helligkeit 50: Ein-Werte anteilig', waitFor(function () use ($has, $q) {
        return in_array('ausgefuehrt', $q('aquarium/helligkeit'), true) && $has('juwel/aquarium/weiss', '40') && $has('juwel/aquarium/blau', '30') && $has('juwel/aquarium/rot', '10');
    }, 10), true);
    $inject("juwel/befehl/aquarium/farbe\t1,2,3,4\n");
    check('farbe 1,2,3,4', waitFor(function () use ($has, $q) {
        return in_array('ausgefuehrt', $q('aquarium/farbe'), true) && $has('juwel/aquarium/weiss', '1') && $has('juwel/aquarium/rot', '4') && $has('juwel/aquarium/helligkeit_max', '4');
    }, 10), true);
    $inject("juwel/befehl/aquarium/licht\t0\n");
    check('licht 0: alle Kanaele 0, licht 0, manuell bleibt 1', waitFor(function () use ($has, $mlog) {
        return $has('juwel/aquarium/licht', '0') && $has('juwel/aquarium/helligkeit_max', '0') && substr_count($mlog(), "juwel/befehl/aquarium/licht/quittung\tausgefuehrt") >= 2;
    }, 10), true);
    check('bei laufender manueller Steuerung nie action=10 ohne Werte (machte die Lampe am echten Geraet dunkel)', [str_contains($glog(), "POST /stat\taction=10&ch1="), str_contains($glog(), "POST /stat\taction=10\t")], [true, false]);
    @unlink($dir . "/geraet_$gePort.log");
    $inject("juwel/befehl/aquarium/tageszeit\t08:30\n");
    check('tageszeit 08:30: Simulation der Tageszeit (action=12, ch5=510, Dauer 01:30), beendet die manuelle Steuerung', [waitFor(function () use ($q) {
        return in_array('ausgefuehrt', $q('aquarium/tageszeit'), true);
    }, 10), (bool)preg_match("/POST \/stat\taction=12&ch5=510&tswi=true&ttime=01:30&cswi=false&ctime=01:30&pwdWarn=0\t/", $glog()), waitFor(function () use ($has) {
        return $has('juwel/aquarium/tageszeit_aktiv', '1') && $has('juwel/aquarium/manuell', '0') && $has('juwel/aquarium/uhrzeit_min', '510');
    }, 8)], [true, true, true]);
    $inject("juwel/befehl/aquarium/tageszeit\t600\n");
    check('tageszeit 600 bei laufender Simulation: nur verschieben (action=11)', waitFor(function () use ($q, $glog, $has) {
        return count(array_keys($q('aquarium/tageszeit'), 'ausgefuehrt', true)) === 2 && str_contains($glog(), "POST /stat\taction=11&ch5=600&tswi=true") && $has('juwel/aquarium/uhrzeit_min', '600');
    }, 10), true);
    $inject("juwel/befehl/aquarium/automatik\t1\n");
    check('automatik 1: zurueck zum Profil (action=12 tswi=false), Profilwerte kommen wieder', waitFor(function () use ($q, $glog, $has) {
        return in_array('ausgefuehrt', $q('aquarium/automatik'), true) && str_contains($glog(), "action=12&ch5=600&tswi=false") && $has('juwel/aquarium/tageszeit_aktiv', '0') && $has('juwel/aquarium/weiss', '40');
    }, 10), true);
    $inject("juwel/befehl/aquarium/licht\t1\n");
    waitFor(function () use ($mlog) {
        return substr_count($mlog(), "juwel/befehl/aquarium/licht/quittung\tausgefuehrt") >= 3;
    }, 10);
    @unlink($dir . "/geraet_$gePort.log");
    $inject("juwel/befehl/aquarium/automatik\t1\n");
    check('automatik 1 nach manueller Steuerung: action=14 cswi=false', waitFor(function () use ($q, $glog, $has) {
        return count(array_keys($q('aquarium/automatik'), 'ausgefuehrt', true)) === 2 && (bool)preg_match('/action=14&ch5=\d+&tswi=false&ttime=\S+&cswi=false/', $glog()) && $has('juwel/aquarium/manuell', '0');
    }, 10), true);

    // Fehler bei Befehlen
    $inject("juwel/befehl/aquarium/blau\t500\n");
    check('blau 500: abgelehnt, ungueltiger Wert', waitFor(function () use ($q) {
        return in_array('abgelehnt: ungültiger Wert (0 bis 100)', $q('aquarium/blau'), true);
    }, 8), true);
    $inject("juwel/befehl/becken2/licht\t1\n");
    check('unbekanntes Geraet: abgelehnt', waitFor(function () use ($q) {
        return in_array('abgelehnt: unbekanntes Gerät (im Plugin eingetragen und aktiv?)', $q('becken2/licht'), true);
    }, 8), true);
    $inject("juwel/befehl/aquarium/neustart\t1\n");
    check('unbekannter Befehl: abgelehnt', waitFor(function () use ($q) {
        return in_array('abgelehnt: unbekannter Befehl', $q('aquarium/neustart'), true);
    }, 8), true);
    $inject("juwel/befehl/licht\t1\n");
    check('falsch gebautes Topic: Quittung mit Hinweis, Warnung im Log', waitFor(function () use ($q, $bl) {
        return in_array('abgelehnt: Topic ungültig, erwartet juwel/befehl/<gerät>/<befehl>', $q('licht'), true) && str_contains($bl(), 'Befehl auf juwel/befehl/licht abgelehnt');
    }, 8), true);
    check('eigene Quittungen loesen keine weiteren Quittungen aus', str_contains($mlog(), '/quittung/quittung'), false);
    $ctl(['lamp' => '2Ch']);
    sleep(3);
    $inject("juwel/befehl/aquarium/gruen\t50\n");
    check('gruen bei Lampe mit 2 Kanaelen: abgelehnt', waitFor(function () use ($q) {
        return in_array('abgelehnt: Die Lampe hat nur 2 Kanäle (Weiß, Blau)', $q('aquarium/gruen'), true);
    }, 10), true);
    $ctl(['lamp' => '4Ch', 'cswi_ignorieren' => true]);
    sleep(1);
    $inject("juwel/befehl/aquarium/licht\t1\n");
    check('Geraet uebernimmt die manuelle Steuerung nicht: abgelehnt', waitFor(function () use ($q) {
        return in_array('abgelehnt: Die SmartControl hat die manuelle Steuerung nicht eingeschaltet', $q('aquarium/licht'), true);
    }, 10), true);
    $ctl(['cswi_ignorieren' => false]);

    // Dimmer: viele Werte schnell hintereinander
    sleep(2);
    @unlink($dir . '/mqtt.log');
    $inject("juwel/befehl/aquarium/helligkeit\t10\njuwel/befehl/aquarium/helligkeit\t20\njuwel/befehl/aquarium/helligkeit\t30\njuwel/befehl/aquarium/helligkeit\t100\n");
    check('Dimmer: wartende Werte werden ersetzt, der letzte gilt', waitFor(function () use ($q, $has) {
        $a = $q('aquarium/helligkeit');
        return in_array('abgelehnt: durch neueren Befehl ersetzt', $a, true) && in_array('ausgefuehrt', $a, true) && $has('juwel/aquarium/weiss', '80') && $has('juwel/aquarium/rot', '20');
    }, 15), true);
    $a = $q('aquarium/helligkeit');
    check('Dimmer: jeder Befehl bekommt genau eine Schlussquittung', count($a) - count(array_keys($a, 'angenommen', true)), 4);

    // Wochenplan
    $inject("juwel/befehl/aquarium/automatik\t1\n");
    waitFor(function () use ($has) {
        return $has('juwel/aquarium/manuell', '0');
    }, 10);
    $conf['befehle_plan'] = true;
    Util::jsonSave($e2e . '/juwel.json', $conf);
    waitFor(function () use ($bl) {
        return str_contains($bl(), 'Wochenplan frei');
    }, 5);
    @unlink($dir . "/geraet_$gePort.log");
    $inject("juwel/befehl/aquarium/profil\t7\n");
    check('profil 7: Wochenplan an allen Tagen P7 (Formular wie die Seite Wochenplan, Name mit Anfuehrungszeichen)', [waitFor(function () use ($q) {
        return in_array('ausgefuehrt', $q('aquarium/profil'), true);
    }, 10), str_contains($glog(), "POST /week.html\tkey=BU&s0=P7+%7C+Weather+%22normal%22&s1=P7+%7C+Weather+%22normal%22"), waitFor(function () use ($has) {
        return $has('juwel/aquarium/plan_montag', '7') && $has('juwel/aquarium/plan_dienstag', '7') && $has('juwel/aquarium/plan_sonntag', '7') && $has('juwel/aquarium/profil_nr', '7') && $has('juwel/aquarium/profil', 'Weather "normal"');
    }, 8)], [true, true, true]);
    $inject("juwel/befehl/aquarium/plan_sonntag\t1\n");
    check('plan_sonntag 1: nur der Sonntag aendert sich', waitFor(function () use ($q, $has) {
        return in_array('ausgefuehrt', $q('aquarium/plan_sonntag'), true) && $has('juwel/aquarium/plan_sonntag', '1');
    }, 10) && str_contains($glog(), 's5=P7+%7C+Weather+%22normal%22&s6=P1+%7C+Amazonas'), true);
    $n = substr_count($glog(), 'POST /week.html');
    $inject("juwel/befehl/aquarium/plan_sonntag\t1\n");
    check('plan_sonntag 1 nochmal: ausgefuehrt ohne Schreiben (nichts zu aendern)', waitFor(function () use ($q) {
        return count(array_keys($q('aquarium/plan_sonntag'), 'ausgefuehrt', true)) === 2;
    }, 10) && substr_count($glog(), 'POST /week.html') === $n, true);
    $ctl(['woche_ignorieren' => true]);
    sleep(1);
    $inject("juwel/befehl/aquarium/plan_montag\t2\n");
    check('Geraet uebernimmt den Wochenplan nicht: abgelehnt', waitFor(function () use ($q) {
        return in_array('abgelehnt: Die SmartControl hat den Wochenplan nicht übernommen', $q('aquarium/plan_montag'), true);
    }, 10), true);
    $ctl(['woche_ignorieren' => false]);

    // Geraet faellt aus
    sleep(1);
    @unlink($dir . '/mqtt.log');
    $ctl(['modus' => 'stumm', 'anfragen' => 4]);
    check('SmartControl faellt aus: online 0, status/ok 0, Warnung im Log', waitFor(function () use ($has, $bl) {
        return $has('juwel/aquarium/online', '0') && $has('juwel/status/ok', '0') && str_contains($bl(), 'Neuer Versuch in');
    }, 30), true);
    check('Letzte Werte bleiben stehen (keine leeren Werte)', (bool)preg_match("/juwel\/aquarium\/\w+\t\r?\n/", $mlog()), false);
    $inject("juwel/befehl/aquarium/licht\t1\n");
    check('SmartControl kommt wieder: online 1 und status/ok 1', waitFor(function () use ($has) {
        return $has('juwel/aquarium/online', '1') && $has('juwel/status/ok', '1');
    }, 60), true);
    check('Befehl waehrend des Ausfalls bekommt eine Schlussquittung', waitFor(function () use ($q) {
        $a = $q('aquarium/licht');
        return count($a) >= 2;
    }, 30), true);
    check('Log: wieder erreichbar', str_contains($bl(), 'aquarium: SmartControl wieder erreichbar'), true);

    // zweites Geraet, das nie antwortet
    sleep(1);
    $conf['geraete'][] = ['name' => 'becken2', 'host' => "127.0.0.1:$totPort", 'aktiv' => true];
    Util::jsonSave($e2e . '/juwel.json', $conf);
    @unlink($dir . '/mqtt.log');
    check('Zweites Geraet nicht erreichbar: becken2/online 0, aquarium weiter 1, status/ok 0', waitFor(function () use ($has) {
        return $has('juwel/becken2/online', '0') && $has('juwel/status/ok', '0');
    }, 20) && !$has('juwel/aquarium/online', '0'), true);
    check('status.json: Fehler nennt das Geraet', str_starts_with((string)($stat()['fehler'] ?? ''), 'becken2: Verbindung zur SmartControl nicht möglich'), true);
    check('Log und MQTT: keine Zugangsdaten, keine Adresse oder MAC des Geraets, kein Absturz', [str_contains($bl(), 'brokerpasswort77'), str_contains($bl() . $mlog(), '02:00:00:00'), str_contains($bl() . $mlog(), '192.0.2.17'), str_contains($bl(), 'abgestuerzt'), str_contains($bl(), 'Fehler in der Hauptschleife')],
        [false, false, false, false, false]);

    // Einstellungen unvollstaendig
    sleep(1);
    $conf2 = $conf;
    $conf2['geraete'] = [];
    Util::jsonSave($e2e . '/juwel.json', $conf2);
    @unlink($dir . '/mqtt.log');
    check('Ohne Geraet: status/ok 0, Grund in status.json', waitFor(function () use ($has, $stat) {
        return $has('juwel/status/ok', '0') && ($stat()['fehler'] ?? '') === 'Keine SmartControl eingetragen und aktiviert.';
    }, 15), true);
    check('Lebenszeichen laeuft trotzdem weiter', waitFor(function () use ($mlog) {
        return (bool)preg_match('/juwel\/status\/zaehler\t\d+/', $mlog());
    }, 12), true);
    stopProc($svc);
    stopProc($geProc);
    stopProc($mqProc);
}

// ---------------------------------------------------------------- Healthcheck
$hcDir = $dir . '/hc';
@mkdir("$hcDir/run", 0777, true);
$hc = function (string $arg, ?array $status) use ($php, $root, $hcDir): array {
    $f = "$hcDir/run/status.json";
    @unlink($f);
    if ($status !== null) {
        file_put_contents($f, json_encode($status));
    }
    $p = proc_open([$php, $root . '/lox2juwel/bin/healthcheck', $arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), ['JWL_DEV_DIR' => $hcDir, 'JWL_DEV_RUN' => "$hcDir/run"]));
    $o = (string)stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    return [$o, json_decode($o, true)];
};
$res = function (?array $s) use ($hc): array {
    return $hc('check', $s)[1] ?? [];
};
check('Healthcheck title: nur eine Zeile', trim($hc('title', null)[0]), 'Lox2Juwel: Dienst, MQTT-Broker und SmartControls');
check('Healthcheck: ohne Statusdatei = Fehler 3', $res(null)['status'] ?? null, 3);
$basis = ['time' => time(), 'mqtt' => 1, 'mqtt_error' => '', 'version' => AppVersion::CURRENT, 'fehler' => '',
    'geraete' => ['aquarium' => ['online' => true, 'abgefragt' => true, 'fehler' => ''], 'becken2' => ['online' => false, 'abgefragt' => false, 'fehler' => '']]];
check('Healthcheck: veraltete Statusdatei = Fehler 3', $res(['time' => time() - 120] + $basis)['status'] ?? null, 3);
check('Healthcheck: kein Broker = Warnung 4', $res(['mqtt' => 0, 'mqtt_error' => 'weg'] + $basis)['status'] ?? null, 4);
check('Healthcheck: kein Geraet eingetragen = Info 6', $res(['geraete' => [], 'fehler' => 'Keine SmartControl eingetragen und aktiviert.'] + $basis)['status'] ?? null, 6);
$j = $res(['geraete' => ['aquarium' => ['online' => false, 'abgefragt' => true, 'fehler' => 'Zeitüberschreitung: die SmartControl antwortet nicht']]] + $basis);
check('Healthcheck: Geraet nicht erreichbar = Warnung 4, Name und Grund im Text', [$j['status'] ?? null, str_contains($j['result'] ?? '', 'aquarium (Zeitüberschreitung: die SmartControl antwortet nicht)')], [4, true]);
check('Healthcheck: Einstellungen mit Problem, Geraete erreichbar = Info 6', $res(['fehler' => 'Gerät 2: Name fehlt'] + $basis)['status'] ?? null, 6);
$j = $res($basis);
check('Healthcheck: alles gut = OK 5 mit Zahl der Geraete und Version (noch nicht abgefragte zaehlen nicht)', [$j['status'] ?? null, $j['result'] ?? ''], [5, '1 SmartControl(s) erreichbar, Version ' . AppVersion::CURRENT]);
check('Healthcheck: ohne Logdatei kein logfile', isset($j['logfile']), false);
file_put_contents($hcDir . '/juwel.log', "x\n");
check('Healthcheck: mit Logdatei der Pfad', $res($basis)['logfile'] ?? null, $hcDir . '/juwel.log');
check('Healthcheck: Ausgabe ist genau eine JSON-Zeile', substr_count(rtrim($hc('check', $basis)[0], "\n"), "\n"), 0);

// ---------------------------------------------------------------- Weboberflaeche mit Attrappen der LoxBerry-Bibliotheken
// Rendert jeden Reiter (ohne echtes LoxBerry): findet undefinierte Variablen, Syntax- und Laufzeitfehler und prueft Menueleiste,
// Gateway-Abo und UDP-Port. Nicht pruefbar: das echte Aussehen in LoxBerry.
$uiDir = $dir . '/ui';
foreach (['config', 'log', 'data', 'sys', 'dev/run', 'sess'] as $sub) {
    @mkdir("$uiDir/$sub", 0777, true);
}
$uiEnv = function (array $env = []) use ($root, $uiDir): array {
    return array_merge(getenv(), [
        'STUB_INDEX' => $root . '/lox2juwel/webfrontend/htmlauth/index.php', 'STUB_BIN' => $root . '/lox2juwel/bin', 'STUB_CONFIG' => "$uiDir/config",
        'STUB_LOG' => "$uiDir/log", 'STUB_DATA' => "$uiDir/data", 'STUB_SYSCONFIG' => "$uiDir/sys", 'JWL_DEV_DIR' => "$uiDir/dev",
    ], $env);
};
$uiRun = function (string $tab, array $env = []) use ($php, $phpOpt, $root, $uiDir, $uiEnv): array {
    $cmd = array_merge([$php], $phpOpt, ['-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'include_path="' . $root . '/tests/stubs"', '-d', 'session.save_path="' . "$uiDir/sess" . '"', $root . '/tests/ui_page.php', $tab]);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $uiEnv($env));
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
    return [$out, $err];
};
$uiPost = function (string $aktion, string $tab = 'test') use ($uiRun): array {
    return $uiRun($tab, ['STUB_POST_AKTION' => $aktion]);
};
$bad = function (string $o, string $e): bool {
    return (bool)preg_match('/(Warning|Notice|Fatal error|Deprecated|Parse error|Uncaught)/', $o . $e);
};
file_put_contents("$uiDir/sys/general.json", json_encode(['Mqtt' => ['Gatewayversion' => 2, 'Udpinport' => '12345']]));
file_put_contents("$uiDir/sys/subscriptions.json", json_encode(['Subscriptions' => [['Id' => 'shellies/#']]]));
file_put_contents("$uiDir/log/test.log", "2026-01-01 <INFO> Testzeile\n");
$uiConf = JuwelConfig::defaults();
$uiConf['geraete'] = [['name' => 'aquarium', 'host' => "127.0.0.1:$gePort", 'aktiv' => true], ['name' => 'becken2', 'host' => '192.0.2.18', 'aktiv' => false]];
$uiConf['befehle_licht'] = true;
$uiConf['mqtt']['passwort'] = 'brokerpasswort77';
Util::jsonSave("$uiDir/dev/juwel.json", $uiConf);
$schreibeStatus = function (array $extra = []) use ($uiDir): void {
    $st = ['service' => 'running', 'time' => time(), 'ok' => 1, 'zaehler' => 5, 'ts' => time(), 'mqtt' => 1, 'mqtt_error' => '', 'version' => AppVersion::CURRENT, 'fehler' => '',
        'geraete' => ['aquarium' => ['online' => true, 'abgefragt' => true, 'fehler' => '', 'ts' => time() - 3,
            'status' => JuwelProtokoll::status(JuwelProtokoll::variablen(ECHT_STATUS)), 'plan' => ['namen' => JuwelProtokoll::plan(JuwelProtokoll::variablen(ECHT_WP))['namen'], 'plan' => [8, 2, 8, 2, 8, 8, 8]],
            'info' => ['typ' => 'HeliaLux SmartControl', 'hardware' => '1.1C', 'firmware' => '2.2.2'], 'wolken' => null],
            'becken3' => ['online' => false, 'abgefragt' => true, 'fehler' => 'Zeitüberschreitung: die SmartControl antwortet nicht', 'ts' => 0, 'status' => null, 'plan' => null, 'info' => null, 'wolken' => null]]];
    file_put_contents("$uiDir/dev/run/status.json", json_encode($extra + $st));
};
$schreibeStatus();
foreach (['einstellungen', 'mqtt', 'loxone', 'aquarium', 'test', 'logs'] as $tab) {
    [$o, $e] = $uiRun($tab, ['STUB_UDP' => '12345']);
    check("UI $tab: ohne PHP-Warnungen und -Fehler", [$bad($o, $e), $e], [false, '']);
    check("UI $tab: Kopf und Fuss", str_contains($o, '<!--HEADER:') && str_contains($o, '<!--FOOTER-->'), true);
    preg_match('/<!--NAVBAR:(.*?)-->/', $o, $m);
    $nav = json_decode($m[1] ?? '[]', true) ?: [];
    check("UI $tab: Menueleiste mit 6 Eintraegen", count($nav), 6);
    $aktiv = array_values(array_filter($nav, function ($n) {
        return !empty($n['active']);
    }));
    check("UI $tab: genau ein aktiver Eintrag, und zwar dieser", [count($aktiv), $aktiv[0]['URL'] ?? null], [1, '?tab=' . $tab]);
    check("UI $tab: Design System (nojqm gesetzt, lb-content, kein jQuery-Mobile-Rest), kein JavaScript", [str_contains($o, '<!--NOJQM:1-->'), str_contains($o, 'class="lb-content'), str_contains($o, 'data-role='), str_contains($o, 'data-ajax='), stripos($o, '<script') !== false],
        [true, true, false, false, false]);
    check("UI $tab: kein Zugangsdatum im HTML", str_contains($o, 'brokerpasswort77'), false);
}
[$o] = $uiRun('einstellungen');
check('UI Einstellungen: vier Geraetezeilen, Felder, Schalter, Speichern', [substr_count($o, 'name="geraete['), str_contains($o, 'name="geraete[0][name]" value="aquarium"'), str_contains($o, 'name="geraete[1][aktiv]" value="1">'), str_contains($o, 'name="geraete[0][aktiv]" value="1" checked'),
    str_contains($o, 'name="intervall"'), str_contains($o, 'name="dauer"'), str_contains($o, 'name="ein[rot]"'), str_contains($o, 'name="befehle_licht" value="1" checked'), str_contains($o, 'name="befehle_plan" value="1">'), str_contains($o, 'lb-btn lb-btn-primary')],
    [12, true, true, true, true, true, true, true, true, true]);
check('UI Einstellungen: leere Zeilen sind nicht aktiv', [str_contains($o, 'name="geraete[2][aktiv]" value="1">'), str_contains($o, 'name="geraete[3][aktiv]" value="1">')], [true, true]);
check('UI Einstellungen: Hinweise (keine Anmeldung, ab Werk gesperrt, Wochenplan im Geraet)', [str_contains($o, 'keine Anmeldung'), str_contains($o, 'Ab Werk gesperrt'), str_contains($o, 'im Gerät gespeicherten Wochenplan')], [true, true, true]);
Util::jsonSave("$uiDir/dev/juwel.json", JuwelConfig::defaults());
[$o] = $uiRun('einstellungen');
check('UI Einstellungen: ohne Geraet eine Warnung', str_contains($o, 'Keine SmartControl eingetragen und aktiviert.'), true);
Util::jsonSave("$uiDir/dev/juwel.json", $uiConf);
[$o] = $uiRun('loxone', ['STUB_UDP' => '12345']);
check('UI Loxone: Topics fuer das aktive Geraet, Eingangsnamen, Status, nicht fuer inaktive', [str_contains($o, 'juwel/aquarium/weiss'), str_contains($o, 'juwel_aquarium_profil_nr'), str_contains($o, 'juwel/aquarium/plan_montag … plan_sonntag'), str_contains($o, 'juwel/status/zaehler'),
    str_contains($o, 'becken2')], [true, true, true, true, false]);
check('UI Loxone: Befehle mit UDP-Port, Freigaben, Quittung', [str_contains($o, '/dev/udp/&lt;LoxBerry-IP&gt;/12345'), str_contains($o, 'Licht: <span class="ok">freigegeben</span>'), str_contains($o, 'Wochenplan: <span class="fehler">gesperrt</span>'),
    str_contains($o, 'juwel/befehl/aquarium/helligkeit'), str_contains($o, 'juwel/befehl/aquarium/plan_montag … plan_sonntag'), str_contains($o, 'quittung'), str_contains($o, 'publish juwel/befehl/aquarium/licht 1')], [true, true, true, true, true, true, true]);
$befehleUi = [];
foreach (array_keys(JuwelBefehle::LISTE) as $b) {
    if (!str_starts_with($b, 'plan_') && !str_contains($o, 'juwel/befehl/aquarium/' . $b . '<')) {
        $befehleUi[] = $b;
    }
}
check('UI Loxone: jeder Befehl steht in der Tabelle', $befehleUi, []);
[$o] = $uiRun('mqtt', ['STUB_UDP' => '12345']);
check('UI mqtt: Gateway V2, Abo fehlt, mit Anleitung', str_contains($o, 'Gateway V2: Das Abo „juwel/#“ fehlt'), true);
file_put_contents("$uiDir/sys/subscriptions.json", json_encode(['Subscriptions' => [['Id' => 'juwel/#']]]));
[$o] = $uiRun('mqtt', ['STUB_UDP' => '12345']);
check('UI mqtt: Gateway V2, Abo eingetragen = gruenes Feld', str_contains($o, 'Gateway V2: eingetragen (juwel/#)') && str_contains($o, 'gw-abo-ok') && !str_contains($o, 'gw-abo-fehler'), true);
check('UI mqtt: Dienst laeuft, Broker verbunden, Passwort nur als "(gesetzt)"', [str_contains($o, '<span class="ok">läuft</span> (Version ' . AppVersion::CURRENT . ')'), str_contains($o, '<span class="ok">verbunden</span>'), str_contains($o, 'placeholder="(gesetzt)"')], [true, true, true]);
[$o] = $uiRun('aquarium');
check('UI Aquarium: Profil, Betrieb, Uhrzeit, Kanaele, Wochenplan, Firmware', [str_contains($o, 'P8 Standard'), str_contains($o, 'Profil (automatisch)'), str_contains($o, '23:10 Uhr'), str_contains($o, 'jwl-blau"><span style="width:2%"></span></span>2 %'),
    str_contains($o, '<th class="jwl-heute">' . JuwelProtokoll::TAG_TEXT[(int)date('N') - 1] . '</th>'), str_contains($o, 'P2 Weather cloudy'), str_contains($o, 'Firmware 2.2.2'), str_contains($o, 'Jetzt abfragen')],
    [true, true, true, true, true, true, true, true]);
check('UI Aquarium: nicht erreichbares Geraet mit Grund', str_contains($o, 'nicht erreichbar: Zeitüberschreitung: die SmartControl antwortet nicht'), true);
$schreibeStatus(['time' => time() - 120]);
[$o] = $uiRun('aquarium');
check('UI Aquarium: Dienst laeuft nicht = Hinweis', str_contains($o, 'Der Dienst läuft nicht'), true);
$schreibeStatus();
@unlink("$uiDir/dev/run/abfrage.flag");
$t0 = microtime(true);
[$o, $e] = $uiPost('abfragen', 'test');
$dauerAbfrage = microtime(true) - $t0;
check('UI: Abfrage ohne Antwort des Dienstes: Flag-Datei, wartet hoechstens 8 s, leitet zum Reiter Aquarium weiter', [$bad($o, $e), file_exists("$uiDir/dev/run/abfrage.flag"), $dauerAbfrage > 7 && $dauerAbfrage < 12, trim($o)],
    [false, true, true, '<!--WEITER:aquarium-->']);
[$o] = $uiRun('aquarium', ['STUB_SITZUNG' => '1']);
check('UI: nach der Weiterleitung die Meldung "noch nicht fertig", beim Neuladen nicht mehr', [str_contains($o, 'der Dienst ist noch nicht fertig'), str_contains($uiRun('aquarium', ['STUB_SITZUNG' => '1'])[0], 'noch nicht fertig')], [true, false]);
@unlink("$uiDir/dev/run/abfrage.flag");
$schreibeStatus();                     // nach 8 s Warten ist der Status sonst fast zu alt („Dienst läuft nicht“)
$dienst = startProc([$php, __DIR__ . '/fake_dienst.php', "$uiDir/dev/run/abfrage.flag", "$uiDir/dev/run/status.json", 'aquarium']);
[$o, $e] = $uiPost('abfragen', 'aquarium');
stopProc($dienst);
[$o2] = $uiRun('aquarium', ['STUB_SITZUNG' => '1']);
check('UI: Abfrage, die der Dienst ausfuehrt: Weiterleitung, Meldung "Werte sind aktuell", Flag-Datei abgeholt', [$bad($o, $e), trim($o), str_contains($o2, 'Abfrage ausgeführt, die Werte sind aktuell.'), file_exists("$uiDir/dev/run/abfrage.flag")],
    [false, '<!--WEITER:aquarium-->', true, false]);
$schreibeStatus(['time' => time() - 120]);
@unlink("$uiDir/dev/run/abfrage.flag");
[$o] = $uiPost('abfragen', 'aquarium');
[$o2] = $uiRun('aquarium', ['STUB_SITZUNG' => '1']);
check('UI: Abfrage anfordern ohne laufenden Dienst = Fehlermeldung, keine Flag-Datei', [file_exists("$uiDir/dev/run/abfrage.flag"), trim($o), str_contains($o2, 'Der Dienst läuft nicht. Er wird vom Wächter')], [false, '<!--WEITER:aquarium-->', true]);
$schreibeStatus();
[$o] = $uiPost('speichern', 'einstellungen');
[$o2] = $uiRun('einstellungen', ['STUB_SITZUNG' => '1']);
check('UI: Speichern leitet zum selben Reiter weiter und meldet es dort', [trim($o), str_contains($o2, 'Einstellungen gespeichert.')], ['<!--WEITER:einstellungen-->', true]);
Util::jsonSave("$uiDir/dev/juwel.json", $uiConf);
[$o] = $uiRun('logs');
check('UI logs: zeigt die Logdatei', str_contains($o, 'Testzeile'), true);
$schreibeStatus();
if ($curlOk) {
    $geProc2 = startProc([$php, __DIR__ . '/fake_juwel.php', (string)$gePort, $dir]);
    waitFor(function () use ($gePort) {
        return @stream_socket_client("tcp://127.0.0.1:$gePort", $e, $es, 1) !== false;
    }, 8);
    @unlink($dir . "/geraet_$gePort.log");
    [$o, $e] = $uiPost('selbst');
    check('UI Test: Selbstpruefung ohne Warnungen, Einstellungen, PHP, Geraet, Broker, Gateway-Abo, Dienst', [$bad($o, $e), str_contains($o, '<td>Einstellungen</td>'), str_contains($o, '<td>PHP</td>'), str_contains($o, '<td>SmartControl aquarium</td>'), str_contains($o, '<td>Broker</td>'),
        str_contains($o, '<td>Gateway-Abo</td>'), str_contains($o, '<td>Dienst</td>')], [false, true, true, true, true, true, true]);
    check('UI Test: Selbstpruefung liest die SmartControl (nur lesend), inaktive nicht', [str_contains($o, 'erreichbar, Profil P'), str_contains($o, '4 Kanäle (40 / 30 / 20 / 10 %), Firmware 2.2.2'), str_contains($glog(), 'POST'), str_contains($o, 'becken2')], [true, true, false, false]);
    stopProc($geProc2);
}

// ---------------------------------------------------------------- plugin.cfg, Installationsskripte, Bauen, ZIP
$pcfg = (string)file_get_contents($root . '/lox2juwel/plugin.cfg');
check('plugin.cfg: Identitaet (Autor mit Name und Adresse, Name, Ordner, Titel, Version)', [(bool)preg_match("/\[AUTHOR\]\nNAME=Rico Tengler\nEMAIL=\S+@\S+\n/", $pcfg), str_contains($pcfg, "NAME=lox2juwel\nFOLDER=lox2juwel\nTITLE=Lox2Juwel\n"), str_contains($pcfg, 'VERSION=' . AppVersion::CURRENT . "\n")], [true, true, true]);
check('plugin.cfg: Autoupdate an, RELEASECFG auf raw.githubusercontent.com (main), PRERELEASECFG leer, WEBSITE',
    [str_contains($pcfg, "\nAUTOMATIC_UPDATES=true\n"), str_contains($pcfg, "\nRELEASECFG=https://raw.githubusercontent.com/ricten/Lox2Juwel/main/release.cfg\n"), str_contains($pcfg, "\nPRERELEASECFG=\n"), str_contains($pcfg, "\nWEBSITE=https://github.com/ricten/Lox2Juwel\n")], [true, true, true, true]);
check('plugin.cfg: Loglevel-Auswahl der Plugin-Verwaltung frei', str_contains($pcfg, "\nCUSTOM_LOGLEVELS=true\n"), true);
check('Plugin-Icons als PNG in allen vier Groessen, kein icon.svg, keine release.cfg im Plugin', [is_file($root . '/lox2juwel/icons/icon_64.png') && is_file($root . '/lox2juwel/icons/icon_128.png') && is_file($root . '/lox2juwel/icons/icon_256.png') && is_file($root . '/lox2juwel/icons/icon_512.png'),
    is_file($root . '/lox2juwel/icons/icon.svg'), is_file($root . '/lox2juwel/release.cfg')], [true, false, false]);
check('Abo-Datei: ein Topic je Zeile', file_get_contents($root . '/lox2juwel/config/mqtt_subscriptions.cfg'), "juwel/#\n");
$hart = [];
$typisiert = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/lox2juwel', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (str_ends_with($f->getFilename(), '.png')) {
        continue;           // Bilddateien sind Binaerdaten (enthalten zufaellig CRLF-Bytes)
    }
    $t = (string)file_get_contents($f->getPathname());
    if (str_contains($t, '/opt/loxberry')) {
        $hart[] = $f->getFilename();
    }
    if (str_contains($t, "\r\n")) {
        $hart[] = 'CRLF:' . $f->getFilename();
    }
    if (str_ends_with($f->getFilename(), '.php') && preg_match('/\bconst\s+(string|int|array|float|bool)\s+[A-Z_]+\s*=/', $t)) {
        $typisiert[] = $f->getFilename();
    }
}
check('Keine festen /opt/loxberry-Pfade, nur LF-Zeilenenden im Plugin', $hart, []);
check('Keine typisierten Klassenkonstanten (erst ab PHP 8.3, das Plugin laeuft ab PHP 7.4)', $typisiert, []);
$alles = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    $p = $f->getPathname();
    if (str_contains($p, DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR) || str_contains($p, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR) || preg_match('/\.(png|zip)$/', $p)) {
        continue;
    }
    $alles .= (string)file_get_contents($p);
}
check('Repo: keine private IP-Adresse (nur 192.0.2.x und 127.0.0.1)', (bool)preg_match('/\b(192\.168|10\.\d+|172\.(1[6-9]|2\d|3[01]))\.\d+\.\d+\b/', $alles), false);
check('Repo: keine echte MAC-Adresse (nur erfundene 02:00:00:…)', (bool)preg_match('/\b(?!02:00:00)[0-9A-Fa-f]{2}(:[0-9A-Fa-f]{2}){5}\b/', $alles), false);

$bashOk = false;
$pr = @proc_open(['bash', '-c', 'command -v python3 >/dev/null 2>&1 || command -v python >/dev/null 2>&1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
if (is_resource($pr)) {
    stream_get_contents($pp[1]);
    stream_get_contents($pp[2]);
    $bashOk = proc_close($pr) === 0;
}
if ($bashOk) {
    // build.sh in einer Kopie des Repos (sonst entstuende eine echte release.cfg bzw. ein ZIP im Repo)
    $rc = $dir . '/rc';
    $copy = function (string $from, string $to) use (&$copy): void {
        @mkdir($to, 0777, true);
        foreach (scandir($from) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            is_dir("$from/$f") ? $copy("$from/$f", "$to/$f") : copy("$from/$f", "$to/$f");
        }
    };
    @mkdir("$rc/juwel", 0777, true);
    copy($root . '/build.sh', "$rc/juwel/build.sh");
    copy($root . '/CHANGELOG.md', "$rc/juwel/CHANGELOG.md");
    $copy($root . '/lox2juwel', "$rc/juwel/lox2juwel");
    $copy(dirname($root) . '/common', "$rc/common");
    $ver = AppVersion::CURRENT;
    $bs = function (string $arg = '') use ($rc): string {
        $cmd = $arg !== '' ? ['bash', 'build.sh', $arg] : ['bash', 'build.sh'];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, "$rc/juwel");
        $o = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($p);
        return $o;
    };
    $bs();
    check('build.sh: baut beide ZIPs (mit und ohne Version), ohne release.cfg zu schreiben', [file_exists("$rc/juwel/lox2juwel-$ver.zip"), file_exists("$rc/juwel/lox2juwel.zip"), file_exists("$rc/juwel/release.cfg")], [true, true, false]);
    check('build.sh: die beiden ZIPs sind gleich', md5_file("$rc/juwel/lox2juwel-$ver.zip"), md5_file("$rc/juwel/lox2juwel.zip"));
    $bs('release-cfg');
    $cfgtxt = (string)@file_get_contents("$rc/juwel/release.cfg");
    check('build.sh release-cfg: Version, ZIP-Link des Release-Anhangs, Info-Link, LF', [str_contains($cfgtxt, "[AUTOUPDATE]\n"), str_contains($cfgtxt, "\nVERSION=$ver\n"),
        str_contains($cfgtxt, "\nARCHIVEURL=https://github.com/ricten/Lox2Juwel/releases/download/v$ver/lox2juwel-$ver.zip\n"), str_contains($cfgtxt, "\nINFOURL=https://github.com/ricten/Lox2Juwel/releases/tag/v$ver\n"), str_contains($cfgtxt, "\r")], [true, true, true, true, false]);
    $zp = proc_open(['bash', '-c', 'P=$(command -v python3 || command -v python); "$P" -c "import sys,zipfile;z=zipfile.ZipFile(sys.argv[1]);print(chr(10).join(z.namelist()));print(chr(0));print(sum(1 for n in z.namelist() if b\'brokerpasswort77\' in z.read(n)))" "$1"', 'x', "$rc/juwel/lox2juwel-$ver.zip"],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $zpp);
    $zout = str_replace("\r\n", "\n", stream_get_contents($zpp[1]));
    stream_get_contents($zpp[2]);
    proc_close($zp);
    [$zl, $zs] = array_pad(explode("\n\0\n", $zout, 2), 2, '');
    $namen = explode("\n", $zl);
    check('ZIP: plugin.cfg zuerst, Dienst, Healthcheck, gemeinsame Klassen, Weboberflaeche, Installationspruefung', [$namen[0] ?? '', in_array('bin/juweld.php', $namen, true), in_array('bin/healthcheck', $namen, true), in_array('bin/lib/MqttClient.php', $namen, true),
        in_array('bin/lib/GatewayInfo.php', $namen, true), in_array('bin/lib/JuwelGeraet.php', $namen, true), in_array('webfrontend/htmlauth/index.php', $namen, true), in_array('uninstall/uninstall', $namen, true), in_array('preinstall.sh', $namen, true)],
        ['plugin.cfg', true, true, true, true, true, true, true, true]);
    check('ZIP: keine release.cfg, vier PNG-Icons und kein icon.svg, keine Tests', [in_array('release.cfg', $namen, true), count(array_filter($namen, function ($n) {
        return (bool)preg_match('#^icons/icon_(64|128|256|512)\.png$#', $n);
    })), in_array('icons/icon.svg', $namen, true), count(array_filter($namen, function ($n) {
        return str_contains($n, 'tests/');
    }))], [false, 4, false, 0]);
    check('ZIP: keine Zugangsdaten in den Dateien', trim($zs), '0');
    file_put_contents("$rc/juwel/release.cfg", str_replace("VERSION=$ver", 'VERSION=0.0.1', $cfgtxt));
    check('build.sh: abweichende release.cfg nur als Hinweis (kein Fehler)', str_contains($bs(), 'Hinweis: release.cfg zeigt auf 0.0.1'), true);
} else {
    echo "Hinweis: bash/python fehlen, build.sh-Tests uebersprungen\n";
}

echo "\n$count Pruefungen, $fails Fehler\n";
exit($fails ? 1 : 0);
