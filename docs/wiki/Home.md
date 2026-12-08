# Lox2Juwel

![Logo](../logo/lox2juwel.png)

**Lox2Juwel** ist ein LoxBerry-Plugin für die **Juwel HeliaLux SmartControl** (Aquarienlicht, Firmware 2.x). Es liest das Licht im eigenen Netz (ohne Cloud, ohne Anmeldung), veröffentlicht den Zustand an den MQTT-Broker des LoxBerry und nimmt Befehle aus Loxone an. Über das LoxBerry-MQTT-Gateway gelangen die Werte als virtuelle Eingänge in den Loxone Miniserver.

> **Stand: Beta (0.1.1).** Lesen und alle Befehle sind an einer echten SmartControl (Firmware 2.2.2, Lampe mit 4 Kanälen) geprüft. **Version 0.1.1 oder neuer verwenden:** In 0.1.0 machten die Lichtbefehle die Lampe dunkel. Lampen mit 2 Kanälen und andere Firmware sind nach dem Protokoll umgesetzt, aber ungetestet. Rückmeldungen sind willkommen.

## Was kann das Plugin?

- Bis zu **vier SmartControls**
- **Lesen** alle 5 bis 300 Sekunden (Standard 10), eine Anfrage nach der anderen: Helligkeit je Kanal (Weiß, Blau, Grün, Rot; Lampen mit 2 Kanälen nur Weiß und Blau), hellster Kanal, Licht an/aus, aktives Profil (Nummer und Name), manuelle Steuerung bzw. Simulation der Tageszeit aktiv, Uhrzeit der SmartControl, **Wochenplan** je Tag, Firmware
- **Befehle aus Loxone** (ab Werk gesperrt, zwei Freigaben, mit Quittung):
  - **Licht:** `licht` 0/1, `helligkeit`, einzelne Kanäle, `farbe`, `tageszeit` (Licht des Profils zu einer Uhrzeit zeigen), `automatik` (zurück zum Profil). Lichtbefehle nutzen die manuelle Steuerung der SmartControl für eine einstellbare Dauer; danach kehrt das Licht von selbst zum Profil zurück
  - **Wochenplan:** `profil` 1–8 für alle Tage, `plan_montag` … `plan_sonntag`
  - `ausgefuehrt` erst, wenn die Lampe die Zielwerte zeigt bzw. der neu gelesene Wochenplan stimmt
- Veröffentlicht nur **Änderungen** (alle 5 Minuten alle Werte); ist eine SmartControl nicht erreichbar, bleiben ihre letzten Werte stehen
- MQTT-Broker des LoxBerry oder **eigener Broker**
- Lebenszeichen `juwel/status/ok|zaehler|ts` für die Ausfallerkennung in Loxone, Healthcheck
- Weboberfläche mit Einstellungen, MQTT-Reiter (Gateway-Abo), Topic- und Befehlstabelle, Aquariumansicht (Kanäle, Wochenplan), Selbstprüfung und Log

## Seiten

1. [Installation](Installation.md)
2. [Konfiguration](Konfiguration.md)
3. [MQTT-Topics](MQTT-Topics.md)
4. [Loxone-Anbindung](Loxone-Anbindung.md)
5. [Fehlersuche](Fehlersuche.md)
6. [Entwicklung](Entwicklung.md)

## Voraussetzungen

- LoxBerry ≥ 4.0 mit aktivem MQTT-Broker (Mosquitto) und MQTT-Gateway (oder eigener Broker)
- PHP ≥ 7.4 mit curl (Kommandozeile und Web). Das bringt LoxBerry 4.0 auf Debian 11, 12 und 13 mit (PHP 7.4 bis 8.4). Die Installation prüft das und bricht sonst mit einem Hinweis ab
- Die SmartControl hängt im WLAN des Hauses (nicht im eigenen Access-Point-Modus), am besten mit fester IP

## Lizenz

MIT, siehe [LICENSE](../../LICENSE). „Juwel“ und „HeliaLux“ sind Marken ihrer Inhaber; dieses Plugin ist inoffiziell und nicht von Juwel.
