**Titel:** [LoxBerry-Plugin] Lox2Juwel – Juwel HeliaLux SmartControl per MQTT an den Miniserver

---

Hallo zusammen,

Lox2Juwel bindet die **Juwel HeliaLux SmartControl** (Aquarienlicht, Firmware 2.x) an den Miniserver an: Licht lesen und aus Loxone steuern, **lokal im eigenen Netz**, ohne Cloud und ohne Anmeldung. Die Werte landen per **MQTT** und MQTT-Gateway als virtuelle Eingänge im Miniserver. Das Plugin ist im Beta-Status.

**Funktionen**

- Bis zu vier SmartControls
- **Lesen** (Standard alle 10 s): Helligkeit je Kanal (Weiß, Blau, Grün, Rot; Lampen mit 2 Kanälen nur Weiß und Blau), Licht an/aus, aktives Profil (Nummer und Name), manuelle Steuerung bzw. Simulation der Tageszeit aktiv, Uhrzeit der SmartControl, **Wochenplan** je Tag, Firmware
- **Befehle aus Loxone** mit Quittung, ab Werk **gesperrt** (zwei Freigaben, Licht und Wochenplan getrennt):
  - **Licht:** `licht` 0/1, `helligkeit` 0–100, einzelne Kanäle (`weiss`, `blau`, `gruen`, `rot`), `farbe` (alle Kanäle auf einmal), `tageszeit` (Licht des Profils zu einer Uhrzeit zeigen), `automatik` (zurück zum Profil). Lichtbefehle nutzen die manuelle Steuerung der SmartControl für eine einstellbare Dauer, danach kehrt das Licht von selbst zum Profil zurück
  - **Wochenplan:** `profil` 1–8 für alle Tage, `plan_montag` … `plan_sonntag`
  - `ausgefuehrt` kommt erst, wenn die Lampe die Zielwerte zeigt bzw. der Wochenplan neu gelesen stimmt
- Es werden nur Änderungen gesendet. Lebenszeichen `juwel/status/ok|zaehler|ts`, Healthcheck, automatische Updates

**Voraussetzungen**

- LoxBerry 4.0 mit **PHP 7.4 oder neuer** mit curl (Debian 11, 12 und 13 bringen PHP 7.4 bis 8.4 mit), MQTT Gateway. Die Installation prüft das und bricht sonst mit einem Hinweis ab
- Die SmartControl hängt im WLAN des Hauses (nicht im eigenen Access-Point-Modus), am besten mit fester IP

**Installation**

1. ZIP in der Plugin-Verwaltung installieren: `https://github.com/ricten/Lox2Juwel/releases/latest/download/lox2juwel.zip`
2. Im Plugin unter Einstellungen Name und IP der SmartControl eintragen, Schalter „Aktiv“ einschalten, speichern.
3. Im MQTT Gateway das Abo `juwel/#` eintragen (Gateway V1 über die Abo-Datei des Plugins, **Gateway V2 von Hand**; der Reiter MQTT zeigt es).
4. Befehle bei Bedarf im Plugin freigeben. Virtueller Ausgang: `/dev/udp/<LoxBerry-IP>/11884`, Befehl z. B. `publish juwel/befehl/aquarium/helligkeit <v>`.

**Stand (Beta):** Lesen und alle Befehle sind an einer echten SmartControl (Firmware 2.2.2, Lampe mit 4 Kanälen) geprüft. Bitte **Version 0.1.1 oder neuer** verwenden: In 0.1.0 machten die Lichtbefehle die Lampe dunkel. Lampen mit 2 Kanälen und andere Firmware sind nach dem Protokoll umgesetzt, aber ungetestet. Ein Hinweis: Ist die Juwel-Weboberfläche im Browser offen, sendet sie jede Sekunde ihre eigenen Reglerwerte und überschreibt damit Befehle. Rückmeldungen sind sehr willkommen.

Download, Quellcode und Doku: https://github.com/ricten/Lox2Juwel (MIT). Das Plugin ist inoffiziell und nicht von Juwel.

Viele Grüße
Rico
