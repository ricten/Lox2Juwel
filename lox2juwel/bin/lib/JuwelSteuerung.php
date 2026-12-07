<?php
/**
 * Alle SmartControls des Plugins: Abfragen im Takt, Befehle aus Loxone (Warteschlange) und die MQTT-Werte.
 * tick() erledigt hoechstens eine Aufgabe (einen Befehl oder eine Abfrage), damit der Dienst ansprechbar bleibt.
 *
 * Befehle: je Geraet und Gruppe (licht, plan) wartet hoechstens ein Befehl. Ein neuerer ersetzt einen noch wartenden
 * (der alte bekommt "abgelehnt: durch neueren Befehl ersetzt"), so laufen z. B. die vielen Werte eines Loxone-Dimmers nicht auf.
 * Zwischen zwei Befehlen an dasselbe Geraet liegt mindestens eine Sekunde.
 */
final class JuwelSteuerung
{
    private const REFRESH = 300;           // alle Werte alle 5 Minuten erneut senden
    private const BEFEHL_ABSTAND = 1.0;    // Sekunden zwischen zwei Befehlen an dasselbe Geraet

    private array $cfg = [];
    /** @var array<string,JuwelGeraet> */
    private array $geraete = [];
    /** @var array<string,array<string,array{0:string,1:string,2:string}>> wartende Befehle: [geraet][gruppe] = [befehl, wert, topic] */
    private array $warten = [];
    /** @var array<string,float> fruehester Zeitpunkt des naechsten Befehls je Geraet */
    private array $befehlFrei = [];
    private array $sent = [];
    /** @var list<array{0:string,1:string}> [topic der Quittung, text] */
    private array $acks = [];
    private Logger $log;

    public function __construct(Logger $log)
    {
        $this->log = $log;
    }

    public function configure(array $cfg): void
    {
        $this->cfg = $cfg;
        $neu = [];
        foreach (JuwelConfig::aktiveGeraete($cfg) as $g) {
            $alt = $this->geraete[$g['name']] ?? null;
            $neu[$g['name']] = $alt !== null && $alt->host === $g['host'] ? $alt : new JuwelGeraet($g['name'], $g['host'], $this->log);
        }
        foreach (array_keys($this->warten) as $name) {
            if (!isset($neu[$name])) {
                foreach ($this->warten[$name] as [, , $topic]) {
                    $this->acks[] = [$topic . '/quittung', 'abgelehnt: Gerät wurde aus den Einstellungen entfernt'];
                }
                unset($this->warten[$name]);
            }
        }
        $this->geraete = $neu;
    }

    /** Alle Geraete sofort abfragen (Wunsch der Weboberflaeche). */
    public function sofort(): void
    {
        foreach ($this->geraete as $g) {
            $g->sofort();
        }
    }

    /**
     * Befehl aus Loxone annehmen. @return string|null erste Quittung ("angenommen" oder "abgelehnt: ..."); null = kein Befehl (z. B. Quittung)
     */
    public function befehl(string $topic, string $wert): ?string
    {
        $t = JuwelBefehle::parseTopic($topic);
        if ($t === null) {
            $f = JuwelBefehle::topicFehler($topic);
            if ($f !== null) {
                $this->log->warn('Befehl auf ' . $topic . ' abgelehnt: ' . $f, 'topic-ungueltig');
                return 'abgelehnt: ' . $f;
            }
            return null;
        }
        [$name, $befehl] = $t;
        $grund = JuwelBefehle::pruefen($this->cfg, isset($this->geraete[$name]), $befehl, $wert);
        if ($grund !== null) {
            $this->log->warn("Befehl $name/$befehl abgelehnt: $grund", 'befehl-' . $name . '-' . $befehl);
            return 'abgelehnt: ' . $grund;
        }
        $gruppe = JuwelBefehle::LISTE[$befehl][0];
        if (isset($this->warten[$name][$gruppe])) {
            $this->acks[] = [$this->warten[$name][$gruppe][2] . '/quittung', 'abgelehnt: durch neueren Befehl ersetzt'];
        }
        $this->warten[$name][$gruppe] = [$befehl, trim($wert), $topic];
        $this->log->info("Befehl $name/$befehl " . trim($wert) . ' angenommen');
        return 'angenommen';
    }

    public function tick(int $now): void
    {
        if (JuwelConfig::problem($this->cfg) !== '' && !$this->geraete) {
            return;
        }
        // zuerst wartende Befehle (je Tick einer)
        foreach ($this->warten as $name => $gruppen) {
            if (!$gruppen || microtime(true) < ($this->befehlFrei[$name] ?? 0.0)) {
                continue;
            }
            $gruppe = (string)array_key_first($gruppen);
            [$befehl, $wert, $topic] = $gruppen[$gruppe];
            unset($this->warten[$name][$gruppe]);
            if (!$this->warten[$name]) {
                unset($this->warten[$name]);
            }
            $ergebnis = $this->geraete[$name]->ausfuehren($befehl, $wert, $this->cfg, $now);
            $this->befehlFrei[$name] = microtime(true) + self::BEFEHL_ABSTAND;
            $this->acks[] = [$topic . '/quittung', $ergebnis];
            if ($ergebnis === 'ausgefuehrt') {
                $this->log->info("Befehl $name/$befehl $wert ausgeführt");
            } else {
                $this->log->warn("Befehl $name/$befehl $wert " . $ergebnis);
            }
            return;
        }
        // dann eine faellige Abfrage
        foreach ($this->geraete as $g) {
            if ($g->faellig($now)) {
                $g->abfragen($now, (int)$this->cfg['intervall']);
                return;
            }
        }
    }

    /** @return list<array{0:string,1:string}> [topic, text] */
    public function takeAcks(): array
    {
        $a = $this->acks;
        $this->acks = [];
        return $a;
    }

    // ------------------------------------------------------------------ Werte

    /** Alle aktuellen Topics (voller Pfad) mit Werten. @return array<string,string> */
    public function werte(): array
    {
        $t = [];
        foreach ($this->geraete as $name => $g) {
            $b = 'juwel/' . $name . '/';
            if (!$g->abgefragt) {
                continue;
            }
            $t[$b . 'online'] = $g->online ? '1' : '0';
            $s = $g->status;
            if ($s !== null) {
                foreach ($s['helligkeit'] as $i => $v) {
                    $t[$b . JuwelConfig::KANAELE[$i]] = (string)$v;
                }
                $t[$b . 'helligkeit_max'] = (string)max($s['helligkeit']);
                $t[$b . 'licht'] = max($s['helligkeit']) > 0 ? '1' : '0';
                $t[$b . 'profil_nr'] = (string)$s['profil_nr'];
                if ($s['profil'] !== '') {
                    $t[$b . 'profil'] = $s['profil'];
                }
                $t[$b . 'manuell'] = $s['manuell'] ? '1' : '0';
                $t[$b . 'tageszeit_aktiv'] = $s['tageszeit'] ? '1' : '0';
                if ($s['zeit'] >= 0) {
                    $t[$b . 'uhrzeit_min'] = (string)$s['zeit'];
                }
            }
            if ($g->plan !== null) {
                foreach ($g->plan['plan'] as $i => $p) {
                    $t[$b . 'plan_' . JuwelProtokoll::TAGE[$i]] = (string)$p;
                }
            }
            if ($g->info !== null && $g->info['firmware'] !== '') {
                $t[$b . 'firmware'] = $g->info['firmware'];
            }
        }
        return $t;
    }

    /** Geaenderte Werte (und alle 5 Minuten alle) senden. @return int Zahl der gesendeten Topics */
    public function veroeffentlichen(MqttClient $out, int $now): int
    {
        $n = 0;
        foreach ($this->werte() as $key => $v) {
            if (!isset($this->sent[$key]) || $this->sent[$key][0] !== $v || $now - $this->sent[$key][1] >= self::REFRESH) {
                if ($out->publish($key, $v)) {
                    $this->sent[$key] = [$v, $now];
                    $n++;
                }
            }
        }
        return $n;
    }

    /** Beim neuen Verbinden zum Broker alle Werte erneut senden. */
    public function vergesseGesendet(): void
    {
        $this->sent = [];
    }

    // ------------------------------------------------------------------ Zustand

    /**
     * Zustand fuer status.json, Healthcheck und die Weboberflaeche (ohne Adressen und MAC).
     * ok = Einstellungen in Ordnung und alle bisher abgefragten Geraete erreichbar (noch nicht abgefragte zaehlen nicht).
     */
    public function status(): array
    {
        $problem = JuwelConfig::problem($this->cfg);
        $geraete = [];
        $fehler = [];
        foreach ($this->geraete as $name => $g) {
            $geraete[$name] = [
                'online' => $g->online, 'abgefragt' => $g->abgefragt, 'fehler' => $g->fehler, 'ts' => $g->letzteAbfrage,
                'status' => $g->status, 'plan' => $g->plan !== null ? ['namen' => $g->plan['namen'], 'plan' => $g->plan['plan']] : null, 'info' => $g->info,
                'wolken' => $g->stat !== null ? $g->stat['wolken'] : null,
            ];
            if ($g->abgefragt && !$g->online) {
                $fehler[] = $name . ': ' . ($g->fehler !== '' ? $g->fehler : 'nicht erreichbar');
            }
        }
        $error = $problem !== '' ? $problem : ($fehler ? $fehler[0] : '');
        return ['ok' => $problem === '' && !$fehler, 'error' => $error, 'geraete' => $geraete];
    }
}
