<?php
/**
 * Befehle aus Loxone: juwel/befehl/<geraet>/<befehl> = Wert, Quittung unter .../quittung (nie retained).
 * Reine Funktionen (kein Netzzugriff): Topic zerlegen, pruefen, Zielwerte berechnen. Ausgefuehrt wird in JuwelGeraet.
 *
 * Gruppe "licht" (Freigabe befehle_licht): startet bzw. aendert die manuelle Steuerung der SmartControl fuer die eingestellte Dauer,
 * danach kehrt das Geraet von selbst zu seinem Profil zurueck. "automatik" beendet sie sofort.
 * Gruppe "plan" (Freigabe befehle_plan): aendert den Wochenplan im Geraet (bleibt dort gespeichert).
 */
final class JuwelBefehle
{
    /** Befehl => [Gruppe, Bezeichnung]. Kanalbefehle heissen wie die Kanaele (JuwelConfig::KANAELE). */
    public const LISTE = [
        'licht' => ['licht', 'Licht ein (1, mit den Ein-Werten) oder aus (0)'],
        'helligkeit' => ['licht', 'Helligkeit 0–100 % (Ein-Werte anteilig)'],
        'weiss' => ['licht', 'Kanal Weiß 0–100 %'],
        'blau' => ['licht', 'Kanal Blau 0–100 %'],
        'gruen' => ['licht', 'Kanal Grün 0–100 %'],
        'rot' => ['licht', 'Kanal Rot 0–100 %'],
        'farbe' => ['licht', 'alle Kanäle auf einmal: „weiß,blau,grün,rot“ in %'],
        'tageszeit' => ['licht', 'Licht des Profils zu dieser Uhrzeit zeigen (HH:MM oder Minuten 0–1439)'],
        'automatik' => ['licht', 'zurück zum Profil (beendet manuelle Steuerung und Tageszeit)'],
        'profil' => ['plan', 'Profil 1–8 für alle Wochentage'],
        'plan_montag' => ['plan', 'Profil 1–8 für Montag'],
        'plan_dienstag' => ['plan', 'Profil 1–8 für Dienstag'],
        'plan_mittwoch' => ['plan', 'Profil 1–8 für Mittwoch'],
        'plan_donnerstag' => ['plan', 'Profil 1–8 für Donnerstag'],
        'plan_freitag' => ['plan', 'Profil 1–8 für Freitag'],
        'plan_samstag' => ['plan', 'Profil 1–8 für Samstag'],
        'plan_sonntag' => ['plan', 'Profil 1–8 für Sonntag'],
    ];

    /** Befehlstopic zerlegen; Quittungen (…/quittung) und Fremdes ergeben null. @return array{0:string,1:string}|null [geraet, befehl] */
    public static function parseTopic(string $topic): ?array
    {
        // ".../quittung" ist nie ein Befehl (das Plugin abonniert juwel/befehl/# und bekommt seine eigenen Quittungen zurueck)
        return preg_match('#^juwel/befehl/([a-z0-9_-]+)/([a-z_]+)$#', $topic, $m) && $m[2] !== 'quittung' ? [$m[1], $m[2]] : null;
    }

    /**
     * Grund, warum ein Topic unter juwel/befehl/ kein Befehl ist (ohne "abgelehnt: "), oder null
     * (gueltige Form, Quittungen und Topics ausserhalb von juwel/befehl/).
     */
    public static function topicFehler(string $topic): ?string
    {
        if (strpos($topic, 'juwel/befehl/') !== 0 || substr($topic, -9) === '/quittung' || self::parseTopic($topic) !== null) {
            return null;
        }
        return 'Topic ungültig, erwartet juwel/befehl/<gerät>/<befehl>';
    }

    /**
     * Prueft Freigabe und Wert. Liefert null (in Ordnung) oder den Ablehnungsgrund (ohne "abgelehnt: ").
     * @param bool $bekannt Geraet ist eingetragen und aktiv
     */
    public static function pruefen(array $cfg, bool $bekannt, string $befehl, string $wert): ?string
    {
        if (!isset(self::LISTE[$befehl])) {
            return 'unbekannter Befehl';
        }
        $gruppe = self::LISTE[$befehl][0];
        if ($gruppe === 'licht' && empty($cfg['befehle_licht'])) {
            return 'Befehle für das Licht sind gesperrt (im Plugin unter Einstellungen freigeben)';
        }
        if ($gruppe === 'plan' && empty($cfg['befehle_plan'])) {
            return 'Befehle für den Wochenplan sind gesperrt (im Plugin unter Einstellungen freigeben)';
        }
        if (!$bekannt) {
            return 'unbekanntes Gerät (im Plugin eingetragen und aktiv?)';
        }
        $w = trim($wert);
        if ($befehl === 'licht') {
            return preg_match('/^[01]$/', $w) ? null : 'ungültiger Wert (0 oder 1)';
        }
        if ($befehl === 'automatik') {
            return $w === '1' ? null : 'ungültiger Wert (1 erwartet)';
        }
        if ($befehl === 'helligkeit' || in_array($befehl, JuwelConfig::KANAELE, true)) {
            return self::prozent($w) !== null ? null : 'ungültiger Wert (0 bis 100)';
        }
        if ($befehl === 'farbe') {
            return self::farbe($w) !== null ? null : 'ungültiger Wert (z. B. 80,60,40,20 für Weiß, Blau, Grün, Rot)';
        }
        if ($befehl === 'tageszeit') {
            return JuwelProtokoll::minuten($w) !== null ? null : 'ungültiger Wert (HH:MM oder Minuten 0 bis 1439)';
        }
        return preg_match('/^[1-8]$/', $w) ? null : 'ungültiger Wert (Profil 1 bis 8)';
    }

    /** Prozentwert 0..100 (ganze Zahl, auch "55.0"), sonst null. */
    public static function prozent(string $w): ?int
    {
        $w = trim($w);
        if (!preg_match('/^\d{1,3}(\.\d+)?$/', $w)) {
            return null;
        }
        $v = (int)round((float)$w);
        return $v <= 100 ? $v : null;
    }

    /** "w,b,g,r" (2 bis 4 Werte, auch mit ; oder Leerzeichen getrennt) -> Liste, sonst null. @return list<int>|null */
    public static function farbe(string $w): ?array
    {
        $teile = preg_split('/[\s,;]+/', trim($w)) ?: [];
        if (count($teile) < 2 || count($teile) > 4) {
            return null;
        }
        $out = [];
        foreach ($teile as $t) {
            $p = self::prozent($t);
            if ($p === null) {
                return null;
            }
            $out[] = $p;
        }
        return $out;
    }

    /** Lichtbefehl, der Kanalwerte setzt (alles ausser tageszeit und automatik)? */
    public static function setztKanaele(string $befehl): bool
    {
        return self::LISTE[$befehl][0] === 'licht' && !in_array($befehl, ['tageszeit', 'automatik'], true);
    }

    /**
     * Zielwerte der Kanaele fuer einen Lichtbefehl.
     * @param list<int> $aktuell aktuelle Helligkeit je Kanal (Laenge = Kanalzahl der Lampe)
     * @param array<string,int> $ein Ein-Werte aus der Konfiguration
     * @return list<int>
     */
    public static function ziel(string $befehl, string $wert, array $aktuell, array $ein): array
    {
        $n = count($aktuell);
        $einListe = [];
        foreach (array_slice(JuwelConfig::KANAELE, 0, $n) as $k) {
            $einListe[] = (int)($ein[$k] ?? 100);
        }
        $w = trim($wert);
        if ($befehl === 'licht') {
            return $w === '1' ? $einListe : array_fill(0, $n, 0);
        }
        if ($befehl === 'helligkeit') {
            $p = (int)self::prozent($w);
            return array_map(function ($e) use ($p) {
                return (int)round($e * $p / 100);
            }, $einListe);
        }
        if ($befehl === 'farbe') {
            $f = (array)self::farbe($w);
            $out = $aktuell;
            foreach ($f as $i => $v) {
                if ($i < $n) {
                    $out[$i] = $v;
                }
            }
            return array_values($out);
        }
        $i = array_search($befehl, JuwelConfig::KANAELE, true);
        $out = array_values($aktuell);
        if ($i !== false && $i < $n) {
            $out[$i] = (int)self::prozent($w);
        }
        return $out;
    }

    /**
     * Neuer Wochenplan fuer einen Planbefehl.
     * @param list<int> $plan bisheriger Plan (Profil 1..8, Montag zuerst)
     * @return list<int>
     */
    public static function neuerPlan(string $befehl, string $wert, array $plan): array
    {
        $p = (int)trim($wert);
        if ($befehl === 'profil') {
            return array_fill(0, 7, $p);
        }
        $i = array_search(substr($befehl, 5), JuwelProtokoll::TAGE, true);
        if ($i !== false) {
            $plan[$i] = $p;
        }
        return array_values($plan);
    }
}
