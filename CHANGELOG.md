# Changelog Lox2Juwel

Alle Änderungen am Plugin. Versionen nach Schema MAJOR.MINOR.PATCH (Bugfix → PATCH, Funktion → MINOR, umbenannte Topics → MAJOR).

## [0.1.0] - 2026-12-07

### Neu
- Erste Version: Juwel HeliaLux SmartControl (Firmware 2.x) per lokalem HTTP ohne Cloud und ohne Anmeldung, bis zu vier Geräte.
- Lesen im Takt (Standard 10 s): Helligkeit je Kanal (Weiß, Blau, Grün, Rot; Lampen mit 2 Kanälen nur Weiß und Blau), hellster Kanal, Licht an/aus, aktives Profil (Nummer und Name), manuelle Steuerung und Simulation der Tageszeit aktiv, Uhrzeit der SmartControl, Wochenplan je Tag, Firmware; nur Änderungen und alle 5 Minuten alle Werte.
- Befehle aus Loxone (ab Werk gesperrt, zwei Freigaben): Licht (`licht`, `helligkeit`, `weiss`, `blau`, `gruen`, `rot`, `farbe`, `tageszeit`, `automatik`) über die manuelle Steuerung der SmartControl für eine einstellbare Dauer; Wochenplan (`profil` für alle Tage, `plan_montag` … `plan_sonntag`). Jeder Befehl mit Quittung und Prüfung durch Neulesen; wartende Dimmerwerte werden durch neuere ersetzt.
- Weboberfläche im LoxBerry Design System ohne JavaScript: Einstellungen, MQTT (mit Prüfung des Gateway-Abos), Einbindung in Loxone, Aquarium (Zustand, Kanäle, Wochenplan), Test (Selbstprüfung liest jede SmartControl), Logdateien.
- `status/ok`, `status/zaehler`, `status/ts`, Healthcheck, Loglevel aus der Plugin-Verwaltung, automatische Updates über `release.cfg`.
- Läuft mit PHP 7.4, 8.2, 8.3 und 8.4; `preinstall.sh` und `preupgrade.sh` prüfen PHP und curl.
