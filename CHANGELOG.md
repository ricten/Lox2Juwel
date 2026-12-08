# Changelog Lox2Juwel

Alle Änderungen am Plugin. Versionen nach Schema MAJOR.MINOR.PATCH (Bugfix → PATCH, Funktion → MINOR, umbenannte Topics → MAJOR).

## [0.1.2] - 2026-12-08

### Behoben
- Einstellungen: Leere Zeilen der Geräteliste waren ab Werk auf „Aktiv“ gestellt. Jetzt sind sie aus; für ein neues Gerät den Schalter einschalten.
- „Jetzt abfragen“ (Reiter Aquarium und Test): Die Seite bat darum, sie neu zu laden, aber Neuladen schickte das Formular noch einmal ab, und im Reiter Test gab es keine Werte zu sehen. Jetzt wartet die Seite bis zu 8 s, bis der Dienst abgefragt hat, und zeigt danach den Reiter Aquarium mit den neuen Werten.
- Nach „Speichern“, „Jetzt abfragen“ und „Dienst neu starten“ leitet die Seite weiter (Post/Redirect/Get): Neuladen zeigt den aktuellen Stand, statt das Formular erneut zu senden.

## [0.1.1] - 2026-12-08

### Behoben
- **Lichtbefehle machten die Lampe dunkel.** Beim Einschalten der manuellen Steuerung übernimmt die SmartControl die mitgeschickten Kanalwerte nicht, und eine Zustandsabfrage (`action=10`) ohne Kanalwerte setzt bei laufender manueller Steuerung alle Kanäle auf 0. Das Plugin setzt die Werte jetzt wie die Weboberfläche des Geräts mit `action=10` samt Kanalwerten und fragt bei laufender Steuerung nie mehr ohne Werte ab.
- Ein Lichtbefehl gilt erst als `ausgefuehrt`, wenn die Lampe die Zielwerte tatsächlich zeigt (bisher genügte, dass die manuelle Steuerung an war); sonst `abgelehnt: Die Lampe zeigt … statt …`.

### Geändert
- Alle Befehle an einer echten SmartControl geprüft (Licht, Kanäle, Farbe, Tageszeit, Automatik, Profil, Wochenplan), Befund in SPEZIFIKATION.md. Die nachgebaute SmartControl der Tests verhält sich jetzt wie das echte Gerät.
- Doku ergänzt: Wiki-Seiten (`docs/wiki`), Text fürs LoxBerry-Wiki und Forenbeitrag.

## [0.1.0] - 2026-12-07

### Neu
- Erste Version: Juwel HeliaLux SmartControl (Firmware 2.x) per lokalem HTTP ohne Cloud und ohne Anmeldung, bis zu vier Geräte.
- Lesen im Takt (Standard 10 s): Helligkeit je Kanal (Weiß, Blau, Grün, Rot; Lampen mit 2 Kanälen nur Weiß und Blau), hellster Kanal, Licht an/aus, aktives Profil (Nummer und Name), manuelle Steuerung und Simulation der Tageszeit aktiv, Uhrzeit der SmartControl, Wochenplan je Tag, Firmware; nur Änderungen und alle 5 Minuten alle Werte.
- Befehle aus Loxone (ab Werk gesperrt, zwei Freigaben): Licht (`licht`, `helligkeit`, `weiss`, `blau`, `gruen`, `rot`, `farbe`, `tageszeit`, `automatik`) über die manuelle Steuerung der SmartControl für eine einstellbare Dauer; Wochenplan (`profil` für alle Tage, `plan_montag` … `plan_sonntag`). Jeder Befehl mit Quittung und Prüfung durch Neulesen; wartende Dimmerwerte werden durch neuere ersetzt.
- Weboberfläche im LoxBerry Design System ohne JavaScript: Einstellungen, MQTT (mit Prüfung des Gateway-Abos), Einbindung in Loxone, Aquarium (Zustand, Kanäle, Wochenplan), Test (Selbstprüfung liest jede SmartControl), Logdateien.
- `status/ok`, `status/zaehler`, `status/ts`, Healthcheck, Loglevel aus der Plugin-Verwaltung, automatische Updates über `release.cfg`.
- Läuft mit PHP 7.4, 8.2, 8.3 und 8.4; `preinstall.sh` und `preupgrade.sh` prüfen PHP und curl.
