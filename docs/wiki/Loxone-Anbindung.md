# Loxone-Anbindung

## MQTT-Gateway

Das Abonnement `juwel/#` trägt das Plugin nur beim **Gateway V1** selbst ein. Das **Gateway V2** liest die Abo-Datei von Plugins nicht: Dort `juwel/#` **von Hand** im MQTT Gateway unter Abonnements eintragen (das Plugin prüft es im Reiter MQTT). `juwel/status/ok` und `juwel/status/zaehler` im Gateway auf **No Cache** stellen.

## Virtuelle Eingänge

Das Gateway ersetzt `/` durch `_`: `juwel/aquarium/weiss` wird zu `juwel_aquarium_weiss`. Die Tabelle aller Eingänge zeigt das Plugin im Reiter *Einbindung in Loxone*.

| Eingang | Bedeutung |
|---|---|
| `juwel_aquarium_online` | 1 = SmartControl erreichbar |
| `juwel_aquarium_weiss`, `…_blau`, `…_gruen`, `…_rot` | Helligkeit je Kanal in % |
| `juwel_aquarium_licht` | 1 = Licht an |
| `juwel_aquarium_profil_nr` | aktives Profil 1–8 |
| `juwel_aquarium_manuell` | 1 = manuelle Steuerung läuft |
| `juwel_aquarium_profil`, `…_firmware` | als **virtuelle Texteingänge** anlegen |
| `juwel_status_ok` | 1 = alle SmartControls erreichbar |
| `juwel_status_zaehler` | Lebenszeichen für die Ausfallerkennung |

Keine Leerzeichen in Namen verwenden.

## Befehle

Ab Werk gesperrt, im Reiter *Einstellungen* freizugeben (Licht und Wochenplan getrennt). Virtueller Ausgang: Adresse `/dev/udp/<LoxBerry-IP>/<UDP-Port>` (Standard 11884, steht im Plugin im Reiter „Einbindung in Loxone“), Befehl bei EIN `publish juwel/befehl/<gerät>/<befehl> <wert>` (ohne HTTP-Header/Body, Trennzeichen leer). Für einen Wert aus Loxone `<v>` einsetzen, z. B. `publish juwel/befehl/aquarium/helligkeit <v>`.

| Befehl | Wert | Wirkung |
|---|---|---|
| `licht` | 0 / 1 | Licht ein (mit den Ein-Werten aus den Einstellungen) oder aus |
| `helligkeit` | 0–100 | Helligkeit in %, Ein-Werte anteilig |
| `weiss`, `blau`, `gruen`, `rot` | 0–100 | ein Kanal; die übrigen bleiben, wie die Lampe sie gerade zeigt |
| `farbe` | `w,b,g,r` | alle Kanäle auf einmal in %, z. B. `80,60,40,20` (bei 2 Kanälen `w,b`) |
| `tageszeit` | HH:MM oder Minuten 0–1439 | Licht des Profils zu dieser Uhrzeit zeigen (Simulation der Tageszeit) |
| `automatik` | 1 | zurück zum Profil (beendet manuelle Steuerung und Tageszeit) |
| `profil` | 1–8 | Profil für alle Wochentage (ändert den Wochenplan im Gerät) |
| `plan_montag` … `plan_sonntag` | 1–8 | Profil für diesen Wochentag (ändert den Wochenplan im Gerät) |

Lichtbefehle starten die manuelle Steuerung für die eingestellte Dauer; läuft sie schon, ändern sie nur die Werte. Nach Ablauf kehrt die SmartControl von selbst zum Profil zurück, mit `automatik` sofort.

**Quittung:** Unter `juwel/befehl/<gerät>/<befehl>/quittung` meldet das Plugin zuerst `angenommen` und dann `ausgefuehrt` oder `abgelehnt: <Grund>` (nie retained). `ausgefuehrt` kommt bei Lichtbefehlen erst, wenn die Lampe die Zielwerte zeigt (am echten Gerät nach 2–3 s), beim Wochenplan erst, wenn der neu gelesene Plan stimmt. Steht der Wochenplan schon so im Gerät, wird nichts geschrieben.

Je SmartControl wartet höchstens ein Licht- und ein Wochenplan-Befehl; ein neuerer ersetzt einen noch wartenden mit `abgelehnt: durch neueren Befehl ersetzt` (gut für Dimmer). Zwischen zwei Befehlen an dieselbe SmartControl liegt mindestens 1 s.

**Wichtig:** Ist die Juwel-Weboberfläche im Browser offen, sendet sie jede Sekunde ihre eigenen Reglerwerte und überschreibt damit Befehle. Sie nach dem Einrichten schließen.
