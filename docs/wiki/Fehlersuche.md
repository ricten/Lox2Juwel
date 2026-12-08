# Fehlersuche

Zuerst im Plugin den Reiter **Test**: *Selbstprüfung* zeigt, was funktioniert (Einstellungen, PHP und curl, eine echte Abfrage je SmartControl, Broker, Gateway-Abo, Dienst). Die Logdatei steht im Reiter **Logdateien**; den Loglevel stellt man in der LoxBerry-Plugin-Verwaltung ein.

| Symptom | Ursache / Lösung |
|---|---|
| Installation bricht ab: „Dieses Plugin braucht PHP 7.4 oder neuer …“ | Auf dem LoxBerry läuft ein älteres PHP (unter 7.4) oder curl fehlt. Debian-Upgrade siehe [Anleitung im LoxBerry-Wiki](https://wiki.loxberry.de/installation_von_loxberry/upgrade_distribution/start) |
| „Keine SmartControl eingetragen und aktiviert“ | Einstellungen vervollständigen; ohne sie fragt das Plugin nichts ab, `status/ok` = 0 |
| „Zeitüberschreitung: die SmartControl antwortet nicht (Strom, WLAN und Adresse prüfen)“ | SmartControl ohne Strom, nicht im WLAN oder unter einer anderen Adresse. Im Router eine feste IP vergeben |
| „Verbindung zur SmartControl nicht möglich (Adresse prüfen)“ | An der Adresse nimmt kein Gerät Verbindungen auf Port 80 an |
| „Der Name der SmartControl lässt sich nicht auflösen“ | Statt des Hostnamens die IP-Adresse eintragen |
| „Unbekannte Antwort der SmartControl (statusvars.js)“ / „Die SmartControl meldet HTTP …“ | An der Adresse ist keine HeliaLux SmartControl mit Firmware 2.x |
| `online` = 0, Log: „… Neuer Versuch in N s“ | Die SmartControl hat zweimal hintereinander nicht geantwortet. Das Plugin versucht es mit wachsendem Abstand (bis 60 s) weiter und meldet „SmartControl wieder erreichbar“. Das WLAN-Modul ist schnell überlastet: das Intervall nicht unter 10 s stellen |
| Licht wurde nach einem Lichtbefehl dunkel | Fehler in Version 0.1.0 (Zustandsabfrage ohne Kanalwerte). Auf 0.1.1 oder neuer aktualisieren, dann `automatik` senden |
| Befehl: „abgelehnt: Befehle für das Licht sind gesperrt“ / „… für den Wochenplan …“ | Im Reiter Einstellungen freigeben |
| Befehl: „abgelehnt: ungültiger Wert (…)“ | Wertebereich steht in der Klammer und in [Loxone-Anbindung](Loxone-Anbindung.md) |
| Befehl: „abgelehnt: Die Lampe zeigt … statt …“ | Die Lampe hat die Werte nicht übernommen. Ist die Juwel-Oberfläche im Browser offen? Sie überschreibt jede Sekunde die Werte |
| Befehl: „abgelehnt: Die SmartControl hat die manuelle Steuerung nicht eingeschaltet“ / „… ist nicht zum Profil zurückgekehrt“ / „… hat die Tageszeit nicht übernommen“ | Die SmartControl hat den Befehl nicht ausgeführt; Verbindung und Log prüfen |
| Befehl: „abgelehnt: Die Lampe hat nur 2 Kanäle (Weiß, Blau)“ | `gruen` und `rot` gibt es nur bei Lampen mit 4 Kanälen |
| Befehl: „abgelehnt: Die SmartControl hat den Wochenplan nicht übernommen“ | Neu gelesener Plan weicht ab; ist die Seite „Wochenplan“ der Juwel-Oberfläche gerade offen? |
| Befehle wirken nur kurz | Die Juwel-Oberfläche im Browser ist offen und sendet ihre eigenen Werte; schließen |
| Keine Werte in Loxone, aber in MQTT | Gateway V2: Abo `juwel/#` von Hand eintragen; der Reiter MQTT zeigt, ob es steht |
| In `start-error.log` steht einmal „log_db_queryid: Could not find database entry“ | Harmlos: Beim allerersten Start kennt die LoxBerry-Logbibliothek die neue Logdatei noch nicht |
