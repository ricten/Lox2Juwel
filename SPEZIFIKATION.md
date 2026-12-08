# Spezifikation Lox2Juwel

Juwel HeliaLux SmartControl (Aquarienlicht-Steuerung im WLAN) → MQTT auf dem LoxBerry, Befehle aus Loxone zurück.

## Gerät und Quellen

- Juwel HeliaLux SmartControl, am echten Gerät gelesen (2026-12-07): Typ „HeliaLux SmartControl“, Hardware V1.1C, Firmware V2.2.2, Lampe mit 4 Kanälen, 8 Profile.
- Lokales HTTP (Port 80) ohne Anmeldung, keine Cloud. Statische Seiten liefert das Gerät gzip-komprimiert aus (`Content-Encoding: gzip`), die `*vars.js` unkomprimiert.
- Das Protokoll stammt aus der Weboberfläche des Geräts selbst (`status.html` + `status.js`, `week.html` + `week.js`, `lang.js`) und deckt sich mit den offenen Projekten MrSleeps/Juwel-HeliaLux-Home-Assistant-Custom-Component, moretea/pyHelialux (Apache-2.0) und denisw160/homebridge-hlsmartcontrol (ISC). Es wurde kein Code übernommen.

## Lesen

| Anfrage | Inhalt (am Gerät gelesen) | Verwendet |
|---|---|---|
| `GET /statusvars.js` | `lang=0;debugMode=0;pwdWarn=0;lamp='4Ch';profNum=7;profile='Standard';tsimtime=1390;tsimact=0;csimact=0;brightness=[0,2,0,0];times=[…];CH1=[…];…` | jede Abfrage: Kanäle (`brightness`, 0–100, Reihenfolge Weiß, Blau, Grün, Rot; `lamp='2Ch'` = nur Weiß und Blau), aktives Profil (`profNum` 0–7, `profile`), Uhrzeit in Minuten (`tsimtime`, bei Tageszeit-Simulation die simulierte), `tsimact`, `csimact`, `pwdWarn` |
| `GET /wpvars.js` | `profnames=["Amazonas",…8];profsel=[7,1,7,1,7,7,7];` | alle 5 Minuten und nach Befehlen: Profilnamen, Wochenplan (Profil 0–7 je Tag, **Montag zuerst**, laut `weekdayString` in `lang.js`) |
| `GET /devvars.js` | `info=['HeliaLux SmartControl','V1.1C','V2.2.2','<IP>','<MAC>'];` | alle 5 Minuten: Typ, Hardware, Firmware. **IP und MAC werden verworfen** |
| `POST /stat` `action=10` | `{"A":{"action":"10"},"S":{"dtime":"1391","stime":1391,"cINT":0,"cMOT":0,"tswi":"","cswi":"","ttime":"01:00","ctime":"01:00"},"C":{"no":4,"ch":[0,2,0,0]}}` | nur bei Befehlen: Zustand der Simulationen (`tswi`, `cswi` leer = aus), deren Dauer (`ttime`, `ctime`), Simulationszeit (`stime`), Wolken (`cINT`, `cMOT`) |

Die Weboberfläche des Geräts sendet `action=10` jede Sekunde, solange sie offen ist und den Fokus hat. Die Uhrzeit der SmartControl stimmte beim Lesen mit der Ortszeit überein (Zeitzone im Gerät: Berlin).

## Schreiben (aus `status.js` und `week.js` des Geräts)

Alle Schreibanfragen sind `POST` mit `Content-Type: application/x-www-form-urlencoded`.

- **`userPost`** (Schalter und Regler der Statusseite): `POST /stat` mit `action=<a>&ch5=<Minute>&tswi=<true|false>&ttime=<HH:MM>&cswi=<true|false>&ctime=<HH:MM>&pwdWarn=<0|1>`, bei `cswi=true` zusätzlich `&ch1=…&chN=…`.
  - `a` = 11 Tageszeit-Regler verschoben, 12 Tageszeit-Simulation ein/aus, 13 deren Dauer, 14 manuelle Farbsteuerung ein/aus, 15 deren Dauer, 16 Passwort-Hinweis.
  - `tswi` und `cswi` schließen sich aus (die Oberfläche schaltet das jeweils andere ab).
  - `ttime`/`ctime` = Dauer als HH:MM; danach kehrt das Gerät zum Profil zurück.
- **Kanäle bei laufender manueller Steuerung:** `POST /stat` `action=10&ch1=…&chN=…` (so sendet die Oberfläche jede Sekunde). Die Oberfläche nutzt für Regelbewegungen außerdem `POST /color` `action=1&ch1=…`; das Plugin nutzt den Weg über `/stat`, weil die Antwort den neuen Zustand enthält.
- **Wochenplan:** `POST /week.html` `key=BU&s0=P<n> | <Name>&…&s6=…` (Knopf OK; `BC` = Abbrechen). Die Auswahl je Tag ist der Text der Option (`P8 | Standard`), `s0` ist Montag.

## Abbildung im Plugin

- **Lesen** im Takt (Standard 10 s, 5–300 s), eine Anfrage nach der anderen mit 0,2 s Pause. Nach einem Fehlschlag Wiederholung nach dem Intervall, dann mit wachsendem Abstand bis 60 s. `online` = 0 erst nach zwei Fehlschlägen in Folge (oder wenn das Gerät noch nie geantwortet hat).
- **Lichtbefehle** (`licht`, `helligkeit`, `weiss`, `blau`, `gruen`, `rot`, `farbe`):
  - Ist die manuelle Steuerung aus, startet `action=14` mit `cswi=true` und der Dauer aus den Einstellungen; danach setzt immer `action=10` mit den Zielwerten die Kanäle (siehe Befehlstest unten).
  - Läuft sie schon, nur `action=10` mit Werten; die Dauer startet dann nicht neu.
  - Ausgangswerte für Einzelkanäle sind das, was die Lampe gerade zeigt (`statusvars.js`).
  - Erfolg = `csimact` an und `brightness` gleich den Zielwerten.
- **`tageszeit`:** Ist die Simulation aus, startet sie `action=12` mit `tswi=true`, `ch5` = Minute und `ttime` = Dauer. Läuft sie schon, verschiebt `action=11` nur die Minute. Erfolg = `tswi` an und `stime` = Minute.
- **`automatik`:** `action=14 cswi=false` bzw. `action=12 tswi=false`. Erfolg = beide aus.
- **`profil`, `plan_<tag>`:** Wochenplan frisch lesen, ändern und mit den unveränderten Profilnamen zurückschreiben. Erfolg = neu gelesener Plan gleich dem Ziel. Ist nichts zu ändern, wird nicht geschrieben.
- `pwdWarn` geht immer mit dem gelesenen Wert zurück.
- **Befehle schonen das Gerät:** mindestens 1 s zwischen zwei Befehlen je Gerät. Je Gerät und Gruppe (Licht, Wochenplan) wartet höchstens ein Befehl; ein neuerer ersetzt ihn mit der Quittung `abgelehnt: durch neueren Befehl ersetzt`.

## Topics

`juwel/<gerät>/…`:
- `online`
- Kanäle: `weiss`, `blau`, `gruen`, `rot`
- `helligkeit_max`, `licht`
- Profil: `profil_nr`, `profil`
- Betrieb: `manuell`, `tageszeit_aktiv`, `uhrzeit_min`
- Wochenplan: `plan_montag` … `plan_sonntag`
- `firmware`

Dazu `juwel/status/ok|zaehler|ts`. Befehle: `juwel/befehl/<gerät>/<befehl>`, Quittung unter `…/quittung`.

## Befehlstest am echten Gerät (2026-12-08, Firmware 2.2.2, 4 Kanäle)

Mit Ricos Freigabe über den Dienst und MQTT geprüft, danach Licht und Wochenplan zurückgestellt.

Befund zu `POST /stat` (mit einem eigenen Messlauf bestätigt):
- `action=14` mit `cswi=true` schaltet die manuelle Steuerung ein, **übernimmt die mitgeschickten Kanalwerte aber nicht**: die Lampe zeigt weiter das Profil.
- Bei laufender manueller Steuerung setzt `action=10&ch1=…` die Kanäle sofort. **`action=10` ohne Kanalwerte setzt alle Kanäle auf 0** (Lampe dunkel). Die Weboberfläche schickt deshalb immer ihre Reglerwerte mit.
- Die Antwort auf `POST /stat` zeigt unter `C.ch` den Stand **vor** der Anfrage; was die Lampe zeigt, steht zuverlässig in `statusvars.js` (`brightness`).
- `action=14` mit `cswi=false` kehrt sofort zum Profil zurück.

Version 0.1.0 hatte das noch falsch (Lampe wurde dunkel, Quittung trotzdem `ausgefuehrt`); seit 0.1.1:
- Lichtbefehl: ist die manuelle Steuerung aus, erst `action=14` (Einschalten mit der Dauer), dann immer `action=10` mit den Zielwerten.
- Zustandsabfrage `action=10` bei laufender manueller Steuerung nur mit den Werten, die die Lampe gerade zeigt (aus `statusvars.js`), sonst ohne Werte.
- Erfolg = `csimact` an und `brightness` gleich den Zielwerten (bis zu dreimal im Abstand von 0,3 s nachgelesen).

Geprüft und in 2–3 s quittiert: `helligkeit`, `weiss`, `blau`, `gruen`, `rot`, `farbe`, `licht` 0/1, `tageszeit`, `automatik`, `plan_<tag>`, `profil` (alle Tage). Ungültige Werte (`weiss 101`) werden ohne Senden abgelehnt. Keine IP oder MAC in Log, MQTT oder `status.json`.

## Offen (am echten Gerät noch nicht geprüft)

- Ob `action=14` bei schon laufender Steuerung die Dauer neu startet. Das Plugin sendet dann bewusst nur `action=10`.
- Ob die manuelle Steuerung nach Ablauf der Dauer wirklich von selbst zum Profil zurückkehrt (abgewartet wurde das nicht).
- Antwort von `POST /week.html` (vermutlich die Seite selbst). Das Plugin prüft durch Neulesen von `wpvars.js`.
- Lampen mit 2 Kanälen (`lamp='2Ch'`) und andere Firmware als 2.2.2.
- Bekannte Eigenheit laut Home-Assistant-Projekt: Ist die Juwel-Oberfläche im Browser offen, sendet sie jede Sekunde ihre eigenen Reglerwerte und überschreibt damit Befehle.
