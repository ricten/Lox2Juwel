# MQTT-Topics

Schema `juwel/<gerät>/<wert>`. Zahlen mit Punkt ohne Einheit, Zustände 0/1, nicht retained. Gesendet werden nur Änderungen und alle 5 Minuten alle Werte. `<gerät>` ist der Name aus den Einstellungen (z. B. `aquarium`).

## Je SmartControl: `juwel/<gerät>/…`

| Topic | Einheit | Bedeutung |
|---|---|---|
| `online` | 0/1 | 1 = SmartControl antwortet (0 erst nach zwei Fehlschlägen in Folge) |
| `weiss` | % | Helligkeit Kanal Weiß 0–100 (was die Lampe gerade zeigt: Profil oder manuell) |
| `blau` | % | Helligkeit Kanal Blau |
| `gruen` | % | Helligkeit Kanal Grün (nicht bei Lampen mit 2 Kanälen) |
| `rot` | % | Helligkeit Kanal Rot (nicht bei Lampen mit 2 Kanälen) |
| `helligkeit_max` | % | hellster Kanal |
| `licht` | 0/1 | 1 = mindestens ein Kanal über 0 |
| `profil_nr` | 1–8 | aktives Profil |
| `profil` | Text | Name des aktiven Profils |
| `manuell` | 0/1 | 1 = manuelle Steuerung läuft (per Befehl oder Juwel-App) |
| `tageszeit_aktiv` | 0/1 | 1 = Simulation der Tageszeit läuft |
| `uhrzeit_min` | min | Uhrzeit der SmartControl in Minuten seit Mitternacht (bei Tageszeit-Simulation die simulierte) |
| `plan_montag` … `plan_sonntag` | 1–8 | Profil des Wochentags laut Wochenplan |
| `firmware` | Text | Firmware der SmartControl |

## Weitere

| Topic | Bedeutung |
|---|---|
| `juwel/status/ok` | 1 = alle SmartControls erreichbar und Einstellungen vollständig; der Broker setzt 0, wenn der Dienst abbricht |
| `juwel/status/zaehler` | Lebenszeichen 0–999, zählt alle 10 s |
| `juwel/status/ts` | Zeitstempel des letzten Lebenszeichens |
| `juwel/befehl/<gerät>/<befehl>` | Eingang für Befehle (siehe [Loxone-Anbindung](Loxone-Anbindung.md)), Quittung unter `…/quittung` |

Ist eine SmartControl nicht erreichbar, bleiben ihre letzten Werte stehen; `…/online` und `status/ok` werden 0.
