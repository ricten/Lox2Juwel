# Lox2Juwel

LoxBerry-Plugin für die **Juwel HeliaLux SmartControl**: Aquarienlicht lesen und aus Loxone steuern, lokal über das eigene Netz (ohne Cloud, ohne Anmeldung), Werte per MQTT an den Miniserver.

<img src="docs/logo/lox2juwel.png" width="160" alt="Lox2Juwel">

**Version 0.1.1 (Beta).** Lesen und alle Befehle am echten Gerät geprüft (Firmware 2.2.2, 4 Kanäle), siehe [SPEZIFIKATION.md](SPEZIFIKATION.md).

## Was es kann

- Bis zu vier SmartControls (Firmware 2.x).
- **Lesen** (Standard alle 10 s):
  - Helligkeit je Kanal (Weiß, Blau, Grün, Rot), Licht an/aus.
  - Aktives Profil (Nummer und Name).
  - Manuelle Steuerung bzw. Simulation der Tageszeit aktiv, Uhrzeit der SmartControl.
  - Wochenplan je Tag, Firmware.
- **Befehle aus Loxone**, ab Werk gesperrt:
  - **Licht:** `licht` 0/1, `helligkeit` 0–100, einzelne Kanäle, `farbe` (alle Kanäle), `tageszeit` (Licht des Profils zu einer Uhrzeit zeigen), `automatik` (zurück zum Profil).
  - **Wochenplan:** `profil` 1–8 für alle Tage, `plan_montag` … `plan_sonntag`.
  - Jeder Befehl wird quittiert (`angenommen`, dann `ausgefuehrt` oder `abgelehnt: <Grund>`).
- **Weboberfläche** im LoxBerry Design System:
  - Einstellungen, MQTT, Einbindung in Loxone (alle Topics), Aquarium (Zustand, Kanäle, Wochenplan), Test, Logdateien.
  - Zusätzlich Healthcheck, Loglevel aus der Plugin-Verwaltung und automatische Updates.

Lichtbefehle nutzen die manuelle Steuerung der SmartControl (wie der Schalter in ihrer eigenen Oberfläche) für eine einstellbare Dauer. Danach kehrt das Licht von selbst zum Profil zurück.

## Topics (Auszug)

| Topic | Wert |
|---|---|
| `juwel/<gerät>/online` | 0/1 |
| `juwel/<gerät>/weiss`, `blau`, `gruen`, `rot` | 0–100 % |
| `juwel/<gerät>/licht` | 0/1 |
| `juwel/<gerät>/profil_nr`, `profil` | 1–8, Name |
| `juwel/<gerät>/manuell`, `tageszeit_aktiv` | 0/1 |
| `juwel/<gerät>/uhrzeit_min` | Minuten seit Mitternacht |
| `juwel/<gerät>/plan_montag` … `plan_sonntag` | 1–8 |
| `juwel/status/ok`, `zaehler`, `ts` | Lebenszeichen |
| `juwel/befehl/<gerät>/<befehl>` | Befehl, Quittung unter `…/quittung` |

Die vollständige Liste steht im Plugin unter „Einbindung in Loxone“. Den virtuellen Ausgang in Loxone legst du so an: Adresse `/dev/udp/<LoxBerry-IP>/11884`, Befehl `publish juwel/befehl/aquarium/licht 1`.

## Voraussetzungen

- LoxBerry 4.x mit MQTT Gateway; das Abo `juwel/#` im Gateway eintragen (die Oberfläche prüft das).
- PHP 7.4, 8.2, 8.3 oder 8.4 mit curl.
- Die SmartControl im WLAN (nicht im eigenen Access-Point-Modus), am besten mit fester IP.

## Entwicklung

- `php tests/run.php` (Unit, Ende-zu-Ende mit Fake-SmartControl und Fake-Broker, Healthcheck, Oberfläche, Build), `bash tests/test_phpcheck.sh`.
- `bash build.sh` baut `lox2juwel-<version>.zip` und `lox2juwel.zip`.
- Protokoll und Befunde: [SPEZIFIKATION.md](SPEZIFIKATION.md), Regeln: [CLAUDE.md](CLAUDE.md).
- Ausführliche Doku: [docs/wiki](docs/wiki/Home.md) (Installation, Konfiguration, Topics, Loxone, Fehlersuche), Text fürs LoxBerry-Wiki in [docs/loxberry-wiki](docs/loxberry-wiki/), Forenbeitrag in [docs/forum](docs/forum/loxforum_beitrag.md).

Nicht von Juwel. „Juwel“ und „HeliaLux“ sind Marken ihrer Inhaber.

Lizenz: MIT.
