# Konfiguration

Reiter der Plugin-Oberfläche: **Einstellungen · MQTT · Einbindung in Loxone · Aquarium · Test · Logdateien**. Änderungen wirken ohne Neustart; jeder Reiter speichert nur seine eigenen Einstellungen. Die Oberfläche kommt ohne JavaScript aus.

## Einstellungen

| Einstellung | Standard | Beschreibung |
|---|---|---|
| SmartControls (bis zu 4 Zeilen) | leer | je Zeile: **aktiv**, **Name** im Topic (nur a–z, 0–9, _ und -, nicht „befehl“ oder „status“), **Adresse** (IP oder Hostname, ohne `http://`). Eine leere Zeile wird nicht gespeichert; leere Zeilen sind ab Werk nicht aktiv, für eine neue SmartControl den Schalter **aktiv** einschalten |
| Abfragen alle … Sekunden | 10 | 5–300. Profile, Wochenplan und Firmware liest das Plugin nur alle 5 Minuten und nach Befehlen |
| Licht steuern freigeben | aus | erlaubt `licht`, `helligkeit`, Kanäle, `farbe`, `tageszeit`, `automatik` |
| Wochenplan ändern freigeben | aus | erlaubt `profil` und `plan_montag` … `plan_sonntag` |
| Dauer der manuellen Steuerung und der Tageszeit | 60 min | 1–1439. So lange gilt ein Lichtbefehl, danach kehrt die SmartControl von selbst zum Profil zurück |
| Ein-Werte | je Kanal 100 % | Helligkeit je Kanal für `licht 1`; `helligkeit` skaliert sie anteilig (z. B. `helligkeit 50` = halbe Ein-Werte) |

Lichtbefehle schalten die SmartControl in die manuelle Steuerung (wie der Schalter „Manuelle Simulation“ ihrer Weboberfläche). Wochenplan-Befehle ändern den im Gerät gespeicherten Wochenplan (wie die Seite „Wochenplan“ der Juwel-Oberfläche); er bleibt so, bis er wieder geändert wird.

## MQTT-Broker (Reiter MQTT)

Oben zeigt ein farbiges Feld das **Gateway-Abo** (grün ab einem passenden Abo, rot nur ohne Abo).

| Einstellung | Standard | Beschreibung |
|---|---|---|
| Eigenen MQTT-Broker verwenden | aus | Aus: Broker des LoxBerry (Zugangsdaten verwaltet LoxBerry) |
| Host/IP, Port | - / 1883 | Eigener Broker (ohne TLS) |
| Benutzer, Passwort | leer | Optional; das Passwort wird nie angezeigt oder geloggt |

Mit eigenem Broker erreichen die Werte den Miniserver nur, wenn das MQTT-Gateway diesen Broker abonniert.

## Aquarium, Test und Logdateien

| Seite | Wirkung |
|---|---|
| Aquarium | je SmartControl: erreichbar, Stand, Typ, Firmware, Hardware; Profil, Betrieb (Profil, manuelle Steuerung, Tageszeit), Uhrzeit, Helligkeit je Kanal als Balken, Wochenplan (heute hervorgehoben) und die Namen der acht Profile. „Jetzt abfragen“ stößt eine Abfrage an, wartet bis zu 8 s auf das Ergebnis und zeigt dann die neuen Werte |
| Test → Selbstprüfung | Einstellungen, PHP und curl, je aktiver SmartControl eine echte Abfrage (nur lesend), Broker, Gateway-Abo, Dienst |
| Test → Jetzt abfragen (Dienst) | Wie „Jetzt abfragen“ unter Aquarium, danach zeigt die Seite den Reiter Aquarium |
| Test → Dienst neu starten | Beendet und startet den Dienst |
| Logdateien | Die letzten Zeilen der Logdatei |

Der Loglevel wird in der LoxBerry-Plugin-Verwaltung eingestellt (Debug zeigt auch jede einzelne Anfrage an die SmartControl).
