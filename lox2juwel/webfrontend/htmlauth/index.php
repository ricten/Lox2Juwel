<?php
// Weboberflaeche Lox2Juwel: Einstellungen · MQTT · Einbindung in Loxone · Aquarium · Test · Logdateien (ohne JavaScript, nur Formulare)
// Achtung: LBWeb::lbheader() und mqtt_connectiondetails() ueberschreiben die globale Variable $cfg -> eigene Konfiguration heisst $jcfg.

require_once 'loxberry_system.php';
require_once 'loxberry_web.php';
require_once 'loxberry_io.php';
require_once LBPBINDIR . '/lib/bootstrap.php';

session_start();
if (empty($_SESSION['jwl_token'])) {
    $_SESSION['jwl_token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['jwl_token'];

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Schalter im Stil des LoxBerry Design Systems (Checkbox mit lb-toggle); $text darf feste HTML-Auszeichnung enthalten. */
function schalter(string $name, bool $an, string $text = ''): string
{
    return '<label class="lb-toggle"><input type="checkbox" name="' . h($name) . '" value="1"' . ($an ? ' checked' : '') . '><span class="lb-toggle-slider"></span></label>'
        . ($text !== '' ? ' <span class="jwl-schalter-text">' . $text . '</span>' : '');
}

/** Minute des Tages als Uhrzeit. */
function uhr(int $min): string
{
    return $min >= 0 ? JuwelProtokoll::hhmm($min) . ' Uhr' : '-';
}

$paths = Paths::detect();
$jcfg = JuwelConfig::load($paths->config);
$tab = $_GET['tab'] ?? 'einstellungen';
if (!in_array($tab, ['einstellungen', 'mqtt', 'loxone', 'aquarium', 'test', 'logs'], true)) {
    $tab = 'einstellungen';
}
// Meldungen der letzten Aktion (nach der Weiterleitung aus der Sitzung)
$meldungen = isset($_SESSION['jwl_meldungen']) && is_array($_SESSION['jwl_meldungen']) ? $_SESSION['jwl_meldungen'] : [];
unset($_SESSION['jwl_meldungen']);

/**
 * Nach einer Aktion auf einen Reiter weiterleiten (Post/Redirect/Get): Neuladen zeigt dann den aktuellen Stand,
 * statt das Formular noch einmal zu senden. Die Meldungen stehen bis zum nächsten Aufruf in der Sitzung.
 */
function weiterleiten(string $tab, array $meldungen): void
{
    $_SESSION['jwl_meldungen'] = $meldungen;
    session_write_close();
    header('Location: ?tab=' . rawurlencode($tab), true, 303);
    echo '<!--WEITER:' . h($tab) . '-->';
    exit;
}

/**
 * Hat der Dienst seit $start neu abgefragt? Ja, wenn er die Anforderung abgeholt hat und jede erreichbare SmartControl
 * seitdem eine Antwort hat (nicht erreichbare ändern ihren Stand nicht und zählen nicht).
 */
function abfrageFertig(Paths $paths, int $start): bool
{
    clearstatcache();
    if (is_file($paths->abfrageFile())) {
        return false;
    }
    $s = Util::jsonLoad($paths->statusFile());
    if ((int)($s['time'] ?? 0) <= $start) {
        return false;
    }
    foreach ((is_array($s['geraete'] ?? null) ? $s['geraete'] : []) as $g) {
        if (!empty($g['online']) && (int)($g['ts'] ?? 0) < $start) {
            return false;
        }
    }
    return true;
}

// ------------------------------------------------------------ Aktionen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, (string)($_POST['token'] ?? ''))) {
        http_response_code(403);
        exit('Ungueltiges Formular-Token, Seite neu laden.');
    }
    $aktion = (string)($_POST['aktion'] ?? '');
    $meldungen = [];
    if ($aktion === 'speichern') {
        $neu = JuwelConfig::fromPost($jcfg, $_POST);
        if (Util::jsonSave($paths->config, $neu)) {
            $meldungen[] = 'Einstellungen gespeichert.';
        } else {
            $meldungen[] = 'FEHLER: Einstellungen konnten nicht gespeichert werden.';
        }
        weiterleiten($tab, $meldungen);
    } elseif ($aktion === 'neustart') {
        exec(escapeshellarg(LBPBINDIR . '/stop.sh') . ' 2>&1');
        exec(escapeshellarg(LBPBINDIR . '/start.sh') . ' 2>&1');
        weiterleiten($tab, ['Dienst neu gestartet.']);
    } elseif ($aktion === 'abfragen') {
        $s = Util::jsonLoad($paths->statusFile());
        if (isset($s['time']) && time() - (int)$s['time'] <= 10) {
            $start = time();
            if (@file_put_contents($paths->abfrageFile(), (string)$start) !== false) {
                // auf die Abfrage des Dienstes warten (höchstens 8 s), dann die Werte im Reiter Aquarium zeigen
                $bis = microtime(true) + 8;
                $fertig = false;
                while (!$fertig && microtime(true) < $bis) {
                    usleep(250000);
                    $fertig = abfrageFertig($paths, $start);
                }
                $meldungen[] = $fertig ? 'Abfrage ausgeführt, die Werte sind aktuell.'
                    : 'Abfrage angefordert, der Dienst ist noch nicht fertig. Die Werte erscheinen nach wenigen Sekunden (Seite neu laden).';
            } else {
                $meldungen[] = 'FEHLER: Die Abfrage konnte nicht angefordert werden.';
            }
        } else {
            $meldungen[] = 'FEHLER: Der Dienst läuft nicht. Er wird vom Wächter spätestens nach einer Minute gestartet; „Dienst neu starten“ geht auch sofort.';
        }
        weiterleiten('aquarium', $meldungen);
    }
}

$status = Util::jsonLoad($paths->statusFile());
$alter = isset($status['time']) ? time() - (int)$status['time'] : null;
$laeuft = $alter !== null && $alter <= 10;
$basis = '?tab=';

$tabs = ['einstellungen' => 'Einstellungen', 'mqtt' => 'MQTT', 'loxone' => 'Einbindung in Loxone', 'aquarium' => 'Aquarium', 'test' => 'Test', 'logs' => 'Logdateien'];
// Menüleiste der LoxBerry-Oberfläche: $navbar muss vor lbheader() definiert sein
$navbar = [];
$nr = 10;
foreach ($tabs as $k => $t) {
    $navbar[$nr] = ['Name' => $t, 'URL' => $basis . $k] + ($tab === $k ? ['active' => true] : []);
    $nr += 10;
}
// UDP-Port des Gateways für Befehle aus Loxone (einstellbar, steht in den MQTT-Verbindungsdaten)
$udp = GatewayInfo::udpPort(function_exists('mqtt_connectiondetails') ? mqtt_connectiondetails() : null, GatewayInfo::general());

// 4. Parameter true: LoxBerry Design System (lb-*-Klassen) statt jQuery Mobile
LBWeb::lbheader('Lox2Juwel ' . AppVersion::CURRENT, '', '', true);
?>
<style>
 .jwl pre { background:var(--lb-gray-100,#f4f4f4); color:var(--lb-text,#222); padding:8px; overflow:auto; max-height:420px; border-radius:var(--lb-radius-sm,4px); }
 .jwl .ok { color:var(--lb-success,#2a8a2a); font-weight:bold; } .jwl .fehler { color:var(--lb-danger,#c0392b); font-weight:bold; }
 .jwl .hinweis { color:var(--lb-text-muted,#666); font-size:90%; }
 .jwl .lb-card { margin:12px 0; padding:4px 16px 12px 16px; }
 .jwl .jwl-opt { margin:6px 0; display:flex; align-items:flex-start; gap:8px; }
 .jwl .jwl-opt .lb-toggle { flex:none; }
 .jwl .lb-table td .lb-input, .jwl .lb-table td .lb-select { width:auto; max-width:100%; }
 .jwl .jwl-schmal { width:90px !important; } .jwl .jwl-mittel { width:200px !important; }
 .jwl .jwl-rechts { text-align:right; white-space:nowrap; }
 .jwl .jwl-balken { display:inline-block; width:160px; height:10px; background:var(--lb-gray-100,#eee); border-radius:5px; vertical-align:middle; margin-right:8px; overflow:hidden; }
 .jwl .jwl-balken span { display:block; height:100%; }
 .jwl .jwl-weiss span { background:#b8c4cc; } .jwl .jwl-blau span { background:#2f6fd0; } .jwl .jwl-gruen span { background:#2a9a4a; } .jwl .jwl-rot span { background:#d0402f; }
 .jwl .jwl-heute { font-weight:bold; }
</style>
<div class="lb-content jwl">
<?php foreach ($meldungen as $m) { echo '<div class="lb-callout' . (str_starts_with($m, 'FEHLER') ? ' lb-callout-warning' : '') . '"><span class="' . (str_starts_with($m, 'FEHLER') ? 'fehler' : 'ok') . '">' . h($m) . '</span></div>'; } ?>

<?php if ($tab === 'einstellungen') {
    $problem = JuwelConfig::problem($jcfg);
    $zeilen = $jcfg['geraete'];
    while (count($zeilen) < JuwelConfig::MAX_GERAETE) {
        $zeilen[] = ['name' => '', 'host' => '', 'aktiv' => false];
    }
    ?>
<form method="post" action="<?= $basis ?>einstellungen">
<input type="hidden" name="token" value="<?= h($token) ?>">

<?php if ($problem !== '') { ?><div class="lb-callout lb-callout-warning"><span class="fehler"><?= h($problem) ?></span></div><?php } ?>

<div class="lb-card">
<h3>SmartControls</h3>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Aktiv</th><th>Name (im Topic)</th><th>Adresse (IP oder Hostname)</th></tr>
<?php foreach ($zeilen as $i => $g) { ?>
<tr><td><?= schalter('geraete[' . $i . '][aktiv]', !empty($g['aktiv'])) ?></td>
<td><input class="lb-input jwl-mittel" type="text" name="geraete[<?= $i ?>][name]" value="<?= h($g['name']) ?>" maxlength="32" placeholder="<?= $i === 0 ? 'aquarium' : '' ?>"></td>
<td><input class="lb-input jwl-mittel" type="text" name="geraete[<?= $i ?>][host]" value="<?= h($g['host']) ?>" maxlength="100" placeholder="<?= $i === 0 ? '192.0.2.17' : '' ?>"></td></tr>
<?php } ?>
</table></div>
<p class="hinweis">Bis zu <?= JuwelConfig::MAX_GERAETE ?> Juwel HeliaLux SmartControl (Firmware 2.x) im WLAN. Die Adresse steht in der Juwel-App bzw. im Router; am besten im Router eine feste IP vergeben.
Der Name erscheint in den Topics (<code>juwel/&lt;name&gt;/…</code>): nur a–z, 0–9, _ und -, nicht „befehl“ oder „status“. Eine leere Zeile wird nicht gespeichert; für eine neue SmartControl den Schalter „Aktiv“ einschalten.
Die SmartControl hat keine Anmeldung; das Plugin spricht sie per HTTP im eigenen Netz an, nicht über eine Cloud.</p>
<div class="lb-form-row"><label class="lb-form-label" for="intervall">Abfragen alle … Sekunden (<?= JuwelConfig::INTERVALL_MIN ?>–<?= JuwelConfig::INTERVALL_MAX ?>)</label>
<div class="lb-form-field"><input class="lb-input jwl-schmal" type="number" id="intervall" name="intervall" min="<?= JuwelConfig::INTERVALL_MIN ?>" max="<?= JuwelConfig::INTERVALL_MAX ?>" value="<?= (int)$jcfg['intervall'] ?>"></div></div>
</div>

<div class="lb-card">
<h3>Befehle aus Loxone</h3>
<div class="jwl-opt"><?= schalter('befehle_licht', !empty($jcfg['befehle_licht']), 'Licht steuern freigeben (<code>licht</code>, <code>helligkeit</code>, Kanäle, <code>farbe</code>, <code>tageszeit</code>, <code>automatik</code>)') ?></div>
<div class="jwl-opt"><?= schalter('befehle_plan', !empty($jcfg['befehle_plan']), 'Wochenplan ändern freigeben (<code>profil</code>, <code>plan_montag</code> … <code>plan_sonntag</code>)') ?></div>
<p class="hinweis">Ab Werk gesperrt. Lichtbefehle schalten die SmartControl in die manuelle Steuerung (wie der Schalter „Manuelle Simulation“ in ihrer Weboberfläche) für die Dauer unten; danach kehrt sie von selbst zum Profil zurück, <code>automatik</code> sofort.
Wochenplan-Befehle ändern den im Gerät gespeicherten Wochenplan (wie die Seite „Wochenplan“ der Juwel-Oberfläche); er bleibt so, bis er wieder geändert wird.</p>
<div class="lb-form-row"><label class="lb-form-label" for="dauer">Dauer der manuellen Steuerung und der Tageszeit in Minuten (<?= JuwelConfig::DAUER_MIN ?>–<?= JuwelConfig::DAUER_MAX ?>)</label>
<div class="lb-form-field"><input class="lb-input jwl-schmal" type="number" id="dauer" name="dauer" min="<?= JuwelConfig::DAUER_MIN ?>" max="<?= JuwelConfig::DAUER_MAX ?>" value="<?= (int)$jcfg['dauer'] ?>"></div></div>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Ein-Werte (für <code>licht 1</code> und <code>helligkeit</code>)</th><?php foreach (JuwelConfig::KANAL_TEXT as $k => $t) { ?><th><?= h($t) ?> %</th><?php } ?></tr>
<tr><td></td><?php foreach (JuwelConfig::KANAELE as $k) { ?><td><input class="lb-input jwl-schmal" type="number" name="ein[<?= $k ?>]" min="0" max="100" value="<?= (int)$jcfg['ein'][$k] ?>"></td><?php } ?></tr>
</table></div>
</div>

<p><button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="speichern">Speichern</button></p>
</form>

<?php } elseif ($tab === 'mqtt') {
    $own = JuwelConfig::ownBroker($jcfg);
    $d = $own !== null ? ['brokerhost' => $own[0], 'brokerport' => $own[1]] : (function_exists('mqtt_connectiondetails') ? mqtt_connectiondetails() : []);
    $gw = GatewayInfo::subscription('juwel/#', GatewayInfo::general());
    ?>
<h3>MQTT</h3>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th><?= $own !== null ? 'Broker (eigener, aus den Plugin-Einstellungen)' : 'Broker (aus der LoxBerry-Konfiguration)' ?></th><td><?= h(($d['brokerhost'] ?? '?') . ':' . ($d['brokerport'] ?? '?')) ?></td></tr>
<tr><th>Gateway-Abo</th><td><?= GatewayInfo::feldHtml($gw, 'juwel/#') ?></td></tr>
<tr><th>Dienst</th><td><?= $laeuft ? '<span class="ok">läuft</span> (Version ' . h($status['version'] ?? '?') . ')' : '<span class="fehler">läuft nicht</span> (der Wächter startet ihn spätestens nach einer Minute)' ?></td></tr>
<tr><th>Broker-Verbindung des Dienstes</th><td><?= !empty($status['mqtt']) ? '<span class="ok">verbunden</span>' : '<span class="fehler">getrennt</span> ' . h($status['mqtt_error'] ?? '') ?></td></tr>
<tr><th>status/ok</th><td><?= isset($status['ok']) ? (int)$status['ok'] : '-' ?></td></tr>
<tr><th>status/zaehler</th><td><?= isset($status['zaehler']) ? (int)$status['zaehler'] : '-' ?></td></tr>
<tr><th>status/ts</th><td><?= !empty($status['ts']) ? h(date('d.m.Y H:i:s', (int)$status['ts'])) : '-' ?></td></tr>
</table></div>
<form method="post" action="<?= $basis ?>mqtt">
<input type="hidden" name="token" value="<?= h($token) ?>">
<h3>MQTT-Broker</h3>
<?php $mq = $jcfg['mqtt']; ?>
<div class="jwl-opt"><?= schalter('mqtt[eigener_broker]', !empty($mq['eigener_broker']), 'Eigenen MQTT-Broker verwenden (statt dem Broker des LoxBerry)') ?></div>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Host/IP</th><td><input class="lb-input" type="text" name="mqtt[host]" value="<?= h($mq['host']) ?>"></td>
<th>Port</th><td><input class="lb-input jwl-schmal" type="number" name="mqtt[port]" value="<?= (int)$mq['port'] ?>"></td></tr>
<tr><th>Benutzer</th><td><input class="lb-input jwl-mittel" type="text" name="mqtt[benutzer]" value="<?= h($mq['benutzer']) ?>" autocomplete="off"></td>
<th>Passwort</th><td><input class="lb-input jwl-mittel" type="password" name="mqtt[passwort]" value="" autocomplete="new-password" placeholder="<?= $mq['passwort'] !== '' ? '(gesetzt)' : '' ?>"></td></tr>
</table></div>
<p class="hinweis">Ohne Haken verwendet das Plugin den MQTT-Broker aus der LoxBerry-Konfiguration (empfohlen, Zugangsdaten verwaltet LoxBerry). Mit eigenem Broker erreichen die Werte den Miniserver nur, wenn das MQTT-Gateway diesen Broker abonniert. Ein leeres Passwortfeld behält das gespeicherte Passwort.</p>
<p><button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="speichern">Speichern</button></p>
</form>

<?php } elseif ($tab === 'loxone') {
    $namen = array_column(JuwelConfig::aktiveGeraete($jcfg), 'name') ?: ['aquarium'];
    $n1 = $namen[0];
    // [Topic (relativ zu juwel/<name>/), Einheit, Bedeutung]
    $werte = [
        ['online', '0/1', '1 = SmartControl antwortet (0 erst nach zwei Fehlschlägen in Folge)'],
        ['weiss', '%', 'Helligkeit Kanal Weiß 0–100 (was die Lampe gerade zeigt: Profil oder manuell)'],
        ['blau', '%', 'Helligkeit Kanal Blau'],
        ['gruen', '%', 'Helligkeit Kanal Grün (nicht bei Lampen mit 2 Kanälen)'],
        ['rot', '%', 'Helligkeit Kanal Rot (nicht bei Lampen mit 2 Kanälen)'],
        ['helligkeit_max', '%', 'hellster Kanal'],
        ['licht', '0/1', '1 = mindestens ein Kanal über 0'],
        ['profil_nr', '1–8', 'aktives Profil'],
        ['profil', 'Text', 'Name des aktiven Profils'],
        ['manuell', '0/1', '1 = manuelle Steuerung läuft (per Befehl oder Juwel-App)'],
        ['tageszeit_aktiv', '0/1', '1 = Simulation der Tageszeit läuft'],
        ['uhrzeit_min', 'min', 'Uhrzeit der SmartControl in Minuten seit Mitternacht (bei Tageszeit-Simulation die simulierte)'],
        ['plan_montag … plan_sonntag', '1–8', 'Profil des Wochentags laut Wochenplan'],
        ['firmware', 'Text', 'Firmware der SmartControl'],
    ];
    ?>
<h3>Einbindung in Loxone</h3>
<p>Der Eingangsname ist das Topic mit _ statt /. Die Werte kommen über das MQTT-Gateway (Abo juwel/#) als virtuelle Eingänge, z. B. <code>juwel_<?= h($n1) ?>_weiss</code>.
Zahlen sind reine Zahlen mit Punkt, Zustände 0/1. Gesendet werden nur Änderungen und alle 5 Minuten alle Werte.</p>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Topic</th><th>Eingangsname</th><th>Einheit</th><th>Bedeutung</th><th>retained</th></tr>
<?php
foreach ($namen as $n) {
    foreach ($werte as $w) {
        $topic = 'juwel/' . $n . '/' . $w[0];
        $name = strpos($w[0], ' ') === false ? str_replace('/', '_', $topic) : '(Topic mit _ statt /)';
        echo '<tr><td>' . h($topic) . '</td><td>' . h($name) . '</td><td>' . h($w[1]) . '</td><td>' . h($w[2]) . '</td><td>nein</td></tr>';
    }
}
foreach ([['juwel/status/ok', '0/1', 'Alle SmartControls erreichbar und Einstellungen vollständig (No Cache)'], ['juwel/status/zaehler', '0–999', 'Lebenszeichen, zählt alle 10 s (No Cache)'],
    ['juwel/status/ts', 's', 'Unix-Zeitstempel des letzten Lebenszeichens']] as $w) {
    echo '<tr><td>' . h($w[0]) . '</td><td>' . h(str_replace('/', '_', $w[0])) . '</td><td>' . h($w[1]) . '</td><td>' . h($w[2]) . '</td><td>nein</td></tr>';
}
?>
</table></div>
<p class="hinweis">Beim Absturz des Dienstes setzt der Broker juwel/status/ok per Letzter-Wille-Nachricht auf 0. Ist eine SmartControl nicht erreichbar, bleiben ihre letzten Werte stehen; <code>…/online</code> und <code>status/ok</code> werden 0.</p>

<h3>Befehle aus Loxone</h3>
<p>Licht: <?= !empty($jcfg['befehle_licht']) ? '<span class="ok">freigegeben</span>' : '<span class="fehler">gesperrt</span>' ?>, Wochenplan: <?= !empty($jcfg['befehle_plan']) ? '<span class="ok">freigegeben</span>' : '<span class="fehler">gesperrt</span>' ?> (im Reiter „Einstellungen“).
Virtueller Ausgang: Adresse <code>/dev/udp/&lt;LoxBerry-IP&gt;/<?= (int)$udp ?></code>, Befehl bei EIN z. B. <code>publish juwel/befehl/<?= h($n1) ?>/licht 1</code>, bei AUS <code>publish juwel/befehl/<?= h($n1) ?>/licht 0</code>
(ohne HTTP-Header/Body, Trennzeichen leer); für Werte <code>publish juwel/befehl/<?= h($n1) ?>/helligkeit &lt;v&gt;</code>. Die Quittung steht unter <code>juwel/befehl/&lt;gerät&gt;/&lt;befehl&gt;/quittung</code>:
<code>angenommen</code>, dann <code>ausgefuehrt</code> oder <code>abgelehnt: &lt;grund&gt;</code> (nie retained).</p>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Topic</th><th>Wert</th><th>Wirkung</th></tr>
<?php
$wertText = ['licht' => '0 / 1', 'helligkeit' => '0–100', 'weiss' => '0–100', 'blau' => '0–100', 'gruen' => '0–100', 'rot' => '0–100', 'farbe' => 'w,b,g,r', 'tageszeit' => 'HH:MM oder 0–1439', 'automatik' => '1', 'profil' => '1–8'];
foreach (JuwelBefehle::LISTE as $b => [$gruppe, $text]) {
    if (str_starts_with($b, 'plan_') && $b !== 'plan_montag') {
        continue;
    }
    $topic = 'juwel/befehl/' . $n1 . '/' . ($b === 'plan_montag' ? 'plan_montag … plan_sonntag' : $b);
    $text = $b === 'plan_montag' ? 'Profil 1–8 für diesen Wochentag' : $text;
    echo '<tr><td>' . h($topic) . '</td><td>' . h($wertText[$b] ?? '1–8') . '</td><td>' . h($text) . ($gruppe === 'plan' ? ' (ändert den Wochenplan im Gerät)' : '') . '</td></tr>';
}
?>
</table></div>
<p class="hinweis">Lichtbefehle starten die manuelle Steuerung für <?= (int)$jcfg['dauer'] ?> Minuten (Einstellung „Dauer“); läuft sie schon, ändern sie nur die Werte. Ein Kanalbefehl (z. B. <code>blau</code>) übernimmt die übrigen Kanäle von dem, was die Lampe gerade zeigt.
Je SmartControl wartet höchstens ein Licht- und ein Wochenplan-Befehl; ein neuerer ersetzt einen noch wartenden (gut für Dimmer). Die Juwel-Oberfläche im Browser offen zu lassen stört: sie sendet jede Sekunde ihre eigenen Regler-Werte.</p>

<?php } elseif ($tab === 'aquarium') {
    $geraete = is_array($status['geraete'] ?? null) ? $status['geraete'] : [];
    $heute = (int)date('N') - 1;
    ?>
<h3>Aquarium</h3>
<form method="post" action="<?= $basis ?>aquarium">
<input type="hidden" name="token" value="<?= h($token) ?>">
<p><button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="abfragen">Jetzt abfragen</button></p>
</form>
<?php
if (!$laeuft) {
    echo '<p class="fehler">Der Dienst läuft nicht (der Wächter startet ihn spätestens nach einer Minute).</p>';
} elseif (!$geraete) {
    echo '<p>' . (($status['fehler'] ?? '') !== '' ? '<span class="fehler">' . h($status['fehler']) . '</span>' : 'Noch keine SmartControl eingetragen.') . '</p>';
}
foreach ($geraete as $name => $g) {
    $s = is_array($g['status'] ?? null) ? $g['status'] : null;
    echo '<div class="lb-card"><h3>' . h($name) . '</h3>';
    echo '<p class="hinweis">' . (!empty($g['online']) ? '<span class="ok">erreichbar</span>' : (!empty($g['abgefragt']) ? '<span class="fehler">nicht erreichbar: ' . h($g['fehler'] ?? '') . '</span>' : 'noch nicht abgefragt'))
        . ' · Stand: ' . (!empty($g['ts']) ? h(date('d.m.Y H:i:s', (int)$g['ts'])) : '-')
        . (is_array($g['info'] ?? null) ? ' · ' . h($g['info']['typ']) . ', Firmware ' . h($g['info']['firmware']) . ', Hardware ' . h($g['info']['hardware']) : '') . '</p>';
    if ($s === null) {
        echo '</div>';
        continue;
    }
    $plan = is_array($g['plan'] ?? null) ? $g['plan'] : null;
    echo '<div class="lb-table-scroll"><table class="lb-table">';
    echo '<tr><th>Profil</th><td>P' . (int)$s['profil_nr'] . ' ' . h($s['profil']) . '</td></tr>';
    echo '<tr><th>Betrieb</th><td>' . ($s['manuell'] ? 'manuelle Steuerung' : ($s['tageszeit'] ? 'Simulation der Tageszeit' : 'Profil (automatisch)')) . '</td></tr>';
    echo '<tr><th>Uhrzeit der SmartControl</th><td>' . h(uhr((int)$s['zeit'])) . '</td></tr>';
    foreach ($s['helligkeit'] as $i => $v) {
        $k = JuwelConfig::KANAELE[$i];
        echo '<tr><th>' . h(JuwelConfig::KANAL_TEXT[$k]) . '</th><td><span class="jwl-balken jwl-' . $k . '"><span style="width:' . (int)$v . '%"></span></span>' . (int)$v . ' %</td></tr>';
    }
    echo '</table></div>';
    if ($plan !== null) {
        echo '<h4>Wochenplan</h4><div class="lb-table-scroll"><table class="lb-table"><tr>';
        foreach (JuwelProtokoll::TAG_TEXT as $i => $t) {
            echo '<th' . ($i === $heute ? ' class="jwl-heute"' : '') . '>' . h($t) . '</th>';
        }
        echo '</tr><tr>';
        foreach ($plan['plan'] as $i => $p) {
            echo '<td' . ($i === $heute ? ' class="jwl-heute"' : '') . '>P' . (int)$p . ' ' . h($plan['namen'][$p - 1] ?? '') . '</td>';
        }
        echo '</tr></table></div>';
        echo '<p class="hinweis">Profile: ';
        foreach ($plan['namen'] as $i => $pn) {
            echo ($i ? ' · ' : '') . 'P' . ($i + 1) . ' ' . h($pn);
        }
        echo '</p>';
    }
    echo '</div>';
}
?>

<?php } elseif ($tab === 'test') { ?>
<h3>Test</h3>
<form method="post" action="<?= $basis ?>test">
<input type="hidden" name="token" value="<?= h($token) ?>">
<button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="selbst">Selbstprüfung</button>
<button class="lb-btn" type="submit" name="aktion" value="abfragen">Jetzt abfragen (Dienst)</button>
<button class="lb-btn lb-btn-danger" type="submit" name="aktion" value="neustart">Dienst neu starten</button>
</form>
<?php
    $a = (string)($_POST['aktion'] ?? '');
    if ($a === 'selbst') {
        $zeile = function (string $name, bool $ok, string $text): void {
            echo '<tr><td>' . h($name) . '</td><td class="' . ($ok ? 'ok' : 'fehler') . '">' . ($ok ? 'OK' : 'Fehler') . '</td><td>' . h($text) . '</td></tr>';
        };
        echo '<div class="lb-table-scroll"><table class="lb-table"><tr><th>Prüfung</th><th>Ergebnis</th><th>Details</th></tr>';
        $problem = JuwelConfig::problem($jcfg);
        $aktive = JuwelConfig::aktiveGeraete($jcfg);
        $zeile('Einstellungen', $problem === '', $problem === '' ? count($aktive) . ' SmartControl(s), Abfrage alle ' . $jcfg['intervall'] . ' s' : $problem);
        $zeile('PHP', PHP_VERSION_ID >= 70400 && function_exists('curl_init'), 'PHP ' . PHP_VERSION . ', curl ' . (function_exists('curl_init') ? 'vorhanden' : 'fehlt'));
        // je SmartControl eine echte Abfrage (nur lesend)
        $tlog = new Logger(null, 'Test', 'Test', true);
        foreach ($aktive as $g) {
            $ger = new JuwelGeraet($g['name'], $g['host'], $tlog);
            $okg = $ger->abfragen(time(), (int)$jcfg['intervall'], true);
            $s = $ger->status;
            $zeile('SmartControl ' . $g['name'], $okg, $okg
                ? 'erreichbar, Profil P' . $s['profil_nr'] . ' ' . $s['profil'] . ', ' . $s['kanaele'] . ' Kanäle (' . implode(' / ', $s['helligkeit']) . ' %)'
                    . ($ger->info !== null ? ', Firmware ' . $ger->info['firmware'] : '') . ($ger->plan === null ? ', Wochenplan nicht lesbar' : '')
                : $ger->fehler);
        }
        $own = JuwelConfig::ownBroker($jcfg);
        $d = $own !== null ? ['brokerhost' => $own[0], 'brokerport' => $own[1], 'brokeruser' => $own[2], 'brokerpass' => $own[3]] : (function_exists('mqtt_connectiondetails') ? mqtt_connectiondetails() : []);
        $mq = new MqttClient((string)($d['brokerhost'] ?? 'localhost'), (int)($d['brokerport'] ?? 1883), (string)($d['brokeruser'] ?? ''), (string)($d['brokerpass'] ?? ''), 'juwel_test_' . $paths->folder, 'juwel/status/test');
        $okm = $mq->connect();
        $zeile('Broker', $okm, $okm ? 'Verbindung möglich' : $mq->lastError());
        $mq->close();
        $gw = GatewayInfo::subscription('juwel/#', GatewayInfo::general());
        $zeile('Gateway-Abo', $gw['state'] === 'ok', $gw['text']);
        $zeile('Dienst', $laeuft, $laeuft ? 'läuft, letzte Statusmeldung vor ' . $alter . ' s' : 'keine aktuelle Statusmeldung');
        echo '</table></div>';
    }
} elseif ($tab === 'logs') {
    echo '<h3>Logdateien</h3>';
    $dateien = glob(LBPLOGDIR . '/*.log') ?: [];
    if (!$dateien) {
        echo '<p>Noch keine Logdatei vorhanden.</p>';
    }
    foreach ($dateien as $f) {
        $size = (int)filesize($f);
        $text = (string)@file_get_contents($f, false, null, max(0, $size - 20000));   // nur das Ende lesen
        $zeilen = array_slice(explode("\n", $text), -200);
        // Beim allerersten Start meldet die LoxBerry-Logbibliothek, dass die neue Logdatei noch nicht in ihrer Datenbank steht. Harmlos, nicht anzeigen.
        $zeilen = array_filter($zeilen, function ($z) {
            return !str_contains($z, 'log_db_queryid: Could not find database entry');
        });
        echo '<h4>' . h(basename($f)) . ' (letzte Zeilen)</h4><pre>' . h(implode("\n", $zeilen)) . '</pre>';
    }
}
?>
</div>
<?php LBWeb::lbfooter(); ?>
