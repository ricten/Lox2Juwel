# Installation

## ZIP bauen

```bash
bash build.sh
```

Ergebnis: `lox2juwel-<version>.zip` und ein gleiches `lox2juwel.zip` ohne Version im Namen (enthält nur den Inhalt von `lox2juwel/` plus die gemeinsamen Klassen, keine Tests und keine Doku). Fertige ZIPs gibt es auf der [Release-Seite](https://github.com/ricten/Lox2Juwel/releases).

**Immer das neueste Release:** Der Link `https://github.com/ricten/Lox2Juwel/releases/latest/download/lox2juwel.zip` lädt das ZIP des jeweils letzten Releases (ohne Version im Dateinamen).

## Auf dem LoxBerry installieren

1. LoxBerry-Oberfläche → **Plugin-Verwaltung** → **Plugin installieren**.
2. ZIP hochladen und installieren. Vorher prüft die Installation, ob PHP 7.4 oder neuer mit curl da ist; sonst bricht sie mit einer Meldung im Installationslog ab. Die Installation startet den Dienst.
3. Plugin **Lox2Juwel** öffnen, Reiter **Einstellungen**: Name (z. B. `aquarium`) und Adresse der SmartControl eintragen, Schalter **Aktiv** einschalten (leere Zeilen sind ab Werk aus), **Speichern** (siehe [Konfiguration](Konfiguration.md)). Die Adresse steht in der Juwel-App bzw. im Router.
4. Im **MQTT Gateway** das Abo `juwel/#` eintragen: Beim Gateway V1 macht das die Abo-Datei des Plugins, beim **Gateway V2** muss es von Hand unter „Abonnements“ stehen. Der Reiter **MQTT** zeigt, ob es steht.
5. Reiter **Test** → **Selbstprüfung**: liest jede SmartControl einmal (nur lesend).
6. Nach kurzer Zeit erscheinen die Werte im Reiter **Aquarium** und unter `juwel/<gerät>/…` (siehe [MQTT-Topics](MQTT-Topics.md)).

## Was die Installation einrichtet

| Teil | Ort (von LoxBerry gesetzt) |
|---|---|
| Dienst und Bibliotheken | `bin/plugins/lox2juwel/` |
| Konfiguration | `config/plugins/lox2juwel/juwel.json` (Rechte 0600) |
| Logdatei | `log/plugins/lox2juwel/juwel.log` |
| Live-Status (RAM) | `/dev/shm/lox2juwel/status.json` |
| Autostart | Daemon beim Boot (root → startet als `loxberry`) |
| Watchdog | Cronjob jede Minute startet den Dienst, falls er nicht läuft |

Das Plugin ändert nichts außerhalb seiner eigenen Ordner.

## Sicherheit und Datenschutz

- Die SmartControl hat keine Anmeldung. Das Plugin spricht sie nur im eigenen Netz per HTTP an, nie über eine Cloud.
- Die SmartControl meldet ihre IP- und MAC-Adresse (`devvars.js`). Beides wird nie veröffentlicht, geloggt oder in die Statusdatei geschrieben; die Adresse der SmartControl steht nicht im Log (der Name genügt).
- Das einzige Geheimnis des Plugins ist das Passwort eines optionalen eigenen MQTT-Brokers. Es steht nur in der Konfigurationsdatei (Rechte 0600) und wird nie angezeigt, geloggt oder per MQTT gesendet.
- Befehle sind ab Werk gesperrt. Ohne Befehl liest das Plugin nur (GET). Einstellungen des Geräts (WLAN, Passwort, Zeitzone, Firmware), Profile, Neustart und Werksreset ändert es nie. Den Passwort-Hinweis der SmartControl schickt es unverändert zurück.

## Update

Beim Update sichern `preupgrade.sh`/`postupgrade.sh` die **Konfiguration** und spielen sie zurück. Neue Konfigurationsschlüssel ergänzt der Dienst beim Laden automatisch mit Standardwerten. Ist PHP zu alt, bleibt die alte Version unverändert erhalten.

### Automatische Updates

Das Plugin nutzt die Update-Funktion der LoxBerry-Plugin-Verwaltung. In der `plugin.cfg` steht der Verweis auf die Datei `release.cfg` im GitHub-Repository (`ricten/Lox2Juwel`, Zweig `main`). LoxBerry prüft sie täglich.

- In der Plugin-Verwaltung lässt sich bei „Automatische Updates“ *Aus*, *Benachrichtigen* oder *Releases* wählen.
- Die `release.cfg` zeigt immer auf das ZIP der jeweils letzten Version; sie wird erst nach dem GitHub-Release angepasst.

## Deinstallation

Plugin in der Plugin-Verwaltung entfernen. Der Dienst wird beendet und `/dev/shm/lox2juwel` gelöscht.
