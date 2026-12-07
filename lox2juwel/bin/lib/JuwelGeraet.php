<?php
/**
 * Eine HeliaLux SmartControl: abfragen (statusvars.js, alle 5 Minuten auch wpvars.js und devvars.js) und Befehle ausfuehren.
 * Eine Anfrage nach der anderen mit kurzer Pause: das WLAN-Modul der SmartControl ist schnell ueberlastet.
 *
 * Fehlerverhalten: Schlaegt eine Abfrage fehl, bleiben die letzten Werte stehen und es wird nach dem Intervall, dann mit wachsendem
 * Abstand (hoechstens 60 s) erneut gefragt. Erst ab dem zweiten Fehlschlag in Folge gilt das Geraet als offline (einzelne verlorene
 * Anfragen im WLAN sind normal).
 */
final class JuwelGeraet
{
    private const DETAILS = 300;           // Profilnamen, Wochenplan und Firmware alle 5 Minuten neu lesen
    private const PAUSE_US = 200000;       // Pause zwischen zwei Anfragen an dasselbe Geraet
    private const MAX_WARTEN = 60;

    public string $name;
    public string $host;
    public bool $online = false;
    public string $fehler = '';
    public int $letzteAbfrage = 0;          // Zeitpunkt der letzten erfolgreichen Abfrage
    public bool $abgefragt = false;         // mindestens ein Versuch
    /** @var array|null JuwelProtokoll::status() */
    public ?array $status = null;
    /** @var array|null JuwelProtokoll::plan() */
    public ?array $plan = null;
    /** @var array|null JuwelProtokoll::geraet() */
    public ?array $info = null;
    /** @var array|null letzte Antwort von POST /stat */
    public ?array $stat = null;

    private int $versuche = 0;
    private int $naechste = 0;
    private int $detailsTs = 0;
    private float $frei = 0.0;
    private Logger $log;

    public function __construct(string $name, string $host, Logger $log)
    {
        $this->name = $name;
        $this->host = $host;
        $this->log = $log;
    }

    public function faellig(int $now): bool
    {
        return $now >= $this->naechste;
    }

    /** Naechste Abfrage sofort (nach einem Befehl oder auf Wunsch der Weboberflaeche); auch Profile und Firmware neu lesen. */
    public function sofort(): void
    {
        $this->naechste = 0;
        $this->detailsTs = 0;
    }

    private function url(string $pfad): string
    {
        return JuwelHttp::basis($this->host) . $pfad;
    }

    /** Wartet die Pause seit der letzten Anfrage ab. */
    private function warten(): void
    {
        $rest = $this->frei - microtime(true);
        if ($rest > 0) {
            usleep((int)($rest * 1000000));
        }
    }

    /** @return array{0:bool,1:string,2:string} [ok, body, fehler] */
    private function anfrage(string $pfad, ?string $body = null): array
    {
        $this->warten();
        $r = $body === null ? JuwelHttp::get($this->url($pfad)) : JuwelHttp::post($this->url($pfad), $body);
        $this->frei = microtime(true) + self::PAUSE_US / 1000000;
        $this->log->debug($this->name . ': ' . ($body === null ? 'GET ' : 'POST ') . $pfad . ($body !== null ? ' ' . $body : '') . ' -> ' . ($r['status'] ?: $r['error']));
        if ($r['status'] === 0) {
            return [false, '', $r['error']];
        }
        if ($r['status'] === 404) {
            return [false, '', 'Die SmartControl kennt ' . $pfad . ' nicht (HTTP 404; ist das eine HeliaLux SmartControl mit Firmware 2.x?)'];
        }
        if ($r['status'] >= 400) {
            return [false, '', 'Die SmartControl meldet HTTP ' . $r['status'] . ' für ' . $pfad];
        }
        return [true, $r['body'], ''];
    }

    /**
     * Status abfragen; alle 5 Minuten (oder mit $details) auch Profile, Wochenplan und Firmware.
     * @return bool Erfolg
     */
    public function abfragen(int $now, int $intervall, bool $details = false): bool
    {
        $this->abgefragt = true;
        [$ok, $body, $fehler] = $this->anfrage('/statusvars.js');
        $st = $ok ? JuwelProtokoll::status(JuwelProtokoll::variablen($body)) : null;
        if ($ok && $st === null) {
            $fehler = 'Unbekannte Antwort der SmartControl (statusvars.js); ist das eine HeliaLux SmartControl mit Firmware 2.x?';
        }
        if ($st === null) {
            $this->versuche++;
            $this->fehler = $fehler;
            if ($this->versuche >= 2 || $this->letzteAbfrage === 0) {
                $this->online = false;
            }
            $warte = (int)min(self::MAX_WARTEN, max($intervall, $intervall * (2 ** min(4, $this->versuche - 1))));
            $this->naechste = $now + $warte;
            $this->log->warn($this->name . ': ' . $fehler . '. Neuer Versuch in ' . $warte . ' s.', 'abfrage-' . $this->name);
            return false;
        }
        if (!$this->online && $this->letzteAbfrage > 0) {
            $this->log->info($this->name . ': SmartControl wieder erreichbar');
        }
        $this->status = $st;
        $this->online = true;
        $this->fehler = '';
        $this->versuche = 0;
        $this->letzteAbfrage = $now;
        $this->naechste = $now + $intervall;
        if ($details || $now - $this->detailsTs >= self::DETAILS) {
            $this->detailsTs = $now;
            [$ok, $body] = $this->anfrage('/wpvars.js');
            $p = $ok ? JuwelProtokoll::plan(JuwelProtokoll::variablen($body)) : null;
            if ($p !== null) {
                $this->plan = $p;
            } else {
                $this->log->warn($this->name . ': Profile und Wochenplan (wpvars.js) nicht lesbar', 'wpvars-' . $this->name);
            }
            [$ok, $body] = $this->anfrage('/devvars.js');
            $i = $ok ? JuwelProtokoll::geraet(JuwelProtokoll::variablen($body)) : null;
            if ($i !== null) {
                $this->info = $i;
            }
        }
        return true;
    }

    /** POST /stat action=10: Zustand der Simulationen (so fragt die Weboberflaeche der SmartControl jede Sekunde). */
    private function statAbfragen(): ?array
    {
        [$ok, $body] = $this->anfrage('/stat', 'action=10');
        $s = $ok ? JuwelProtokoll::stat($body) : null;
        if ($s !== null) {
            $this->stat = $s;
        }
        return $s;
    }

    /**
     * Fuehrt einen geprueften Befehl aus (JuwelBefehle::pruefen() war in Ordnung) und prueft das Ergebnis durch Neulesen.
     * @return string "ausgefuehrt" oder "abgelehnt: <Grund>"
     */
    public function ausfuehren(string $befehl, string $wert, array $cfg, int $now): string
    {
        if (!$this->abfragen($now, (int)$cfg['intervall'])) {
            return 'abgelehnt: ' . $this->fehler;
        }
        $ergebnis = JuwelBefehle::LISTE[$befehl][0] === 'plan' ? $this->planBefehl($befehl, $wert) : $this->lichtBefehl($befehl, $wert, $cfg);
        $this->abfragen($now, (int)$cfg['intervall'], true);       // neuen Zustand gleich lesen (wird danach veroeffentlicht)
        return $ergebnis;
    }

    private function lichtBefehl(string $befehl, string $wert, array $cfg): string
    {
        $st = $this->statAbfragen();
        if ($st === null) {
            return 'abgelehnt: Die SmartControl liefert keinen Zustand (POST /stat)';
        }
        $pw = (int)$this->status['pwdwarn'];
        $n = (int)$this->status['kanaele'];
        $dauer = JuwelProtokoll::hhmm((int)$cfg['dauer']);
        if ($befehl === 'tageszeit') {
            $min = (int)JuwelProtokoll::minuten($wert);
            // laeuft die Tageszeit schon, nur verschieben (11), sonst einschalten (12) mit der eingestellten Dauer
            $k = JuwelProtokoll::userKoerper($st['tswi'] ? 11 : 12, $min, true, $st['tswi'] ? $st['ttime'] : $dauer, false, $st['ctime'], $pw);
            [$ok, , $f] = $this->anfrage('/stat', $k);
            if (!$ok) {
                return 'abgelehnt: ' . $f;
            }
            $neu = $this->statAbfragen();
            return $neu !== null && $neu['tswi'] && $neu['stime'] === $min ? 'ausgefuehrt' : 'abgelehnt: Die SmartControl hat die Tageszeit nicht übernommen';
        }
        if ($befehl === 'automatik') {
            if ($st['cswi']) {
                [$ok, , $f] = $this->anfrage('/stat', JuwelProtokoll::userKoerper(14, $st['stime'], false, $st['ttime'], false, $st['ctime'], $pw));
                if (!$ok) {
                    return 'abgelehnt: ' . $f;
                }
            }
            if ($st['tswi']) {
                [$ok, , $f] = $this->anfrage('/stat', JuwelProtokoll::userKoerper(12, $st['stime'], false, $st['ttime'], false, $st['ctime'], $pw));
                if (!$ok) {
                    return 'abgelehnt: ' . $f;
                }
            }
            $neu = $this->statAbfragen();
            return $neu !== null && !$neu['cswi'] && !$neu['tswi'] ? 'ausgefuehrt' : 'abgelehnt: Die SmartControl ist nicht zum Profil zurückgekehrt';
        }
        $i = array_search($befehl, JuwelConfig::KANAELE, true);
        if ($i !== false && $i >= $n) {
            return 'abgelehnt: Die Lampe hat nur ' . $n . ' Kanäle (' . implode(', ', array_slice(array_values(JuwelConfig::KANAL_TEXT), 0, $n)) . ')';
        }
        // Ausgangswerte: bei laufender manueller Steuerung deren Werte, sonst was das Profil gerade zeigt
        $aktuell = $st['cswi'] && count($st['kanaele']) >= $n ? array_slice($st['kanaele'], 0, $n) : $this->status['helligkeit'];
        $ziel = JuwelBefehle::ziel($befehl, $wert, $aktuell, $cfg['ein']);
        if ($st['cswi']) {
            $k = JuwelProtokoll::kanalKoerper($ziel);
        } else {
            $k = JuwelProtokoll::userKoerper(14, $st['stime'], false, $st['ttime'], true, $dauer, $pw, $ziel);
        }
        [$ok, , $f] = $this->anfrage('/stat', $k);
        if (!$ok) {
            return 'abgelehnt: ' . $f;
        }
        $neu = $this->statAbfragen();
        if ($neu === null || !$neu['cswi']) {
            return 'abgelehnt: Die SmartControl hat die manuelle Steuerung nicht eingeschaltet';
        }
        if (array_slice($neu['kanaele'], 0, $n) !== $ziel) {
            // das Geraet blendet eventuell weich über; kein Fehler, aber im Log sichtbar
            $this->log->debug($this->name . ': Kanäle nach dem Befehl ' . implode(',', $neu['kanaele']) . ', Ziel ' . implode(',', $ziel));
        }
        return 'ausgefuehrt';
    }

    private function planBefehl(string $befehl, string $wert): string
    {
        [$ok, $body, $f] = $this->anfrage('/wpvars.js');
        $p = $ok ? JuwelProtokoll::plan(JuwelProtokoll::variablen($body)) : null;
        if ($p === null) {
            return 'abgelehnt: ' . ($ok ? 'Wochenplan der SmartControl nicht lesbar (wpvars.js)' : $f);
        }
        $this->plan = $p;
        $neu = JuwelBefehle::neuerPlan($befehl, $wert, $p['plan']);
        if ($neu === $p['plan']) {
            return 'ausgefuehrt';               // nichts zu aendern
        }
        [$ok, , $f] = $this->anfrage('/week.html', JuwelProtokoll::wochenKoerper($p['roh'], $neu));
        if (!$ok) {
            return 'abgelehnt: ' . $f;
        }
        [$ok, $body] = $this->anfrage('/wpvars.js');
        $p2 = $ok ? JuwelProtokoll::plan(JuwelProtokoll::variablen($body)) : null;
        if ($p2 === null || $p2['plan'] !== $neu) {
            return 'abgelehnt: Die SmartControl hat den Wochenplan nicht übernommen';
        }
        $this->plan = $p2;
        return 'ausgefuehrt';
    }
}
