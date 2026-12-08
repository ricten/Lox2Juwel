# Entwicklung

## Aufbau

```
lox2juwel/               das Plugin (landet im ZIP)
  plugin.cfg             Name, Version, Autoupdate, Loglevel
  bin/juweld.php         Dienst: fragt die SmartControls ab, veröffentlicht Änderungen, nimmt Befehle an
  bin/lib/               JuwelConfig (Konfiguration), JuwelHttp (curl), JuwelProtokoll (Antworten zerlegen, Anfragen bauen),
                         JuwelBefehle (Befehle prüfen, Zielwerte), JuwelGeraet (eine SmartControl),
                         JuwelSteuerung (alle Geräte, Warteschlange, MQTT-Werte);
                         Util, Logger, MqttClient, GatewayInfo kommen aus ../common/php
  bin/healthcheck        Healthcheck der LoxBerry-Seite
  webfrontend/htmlauth/  Weboberfläche (LoxBerry Design System, ohne JavaScript)
  daemon, cron, *.sh     Autostart, Watchdog, Installation (mit PHP-Prüfung) und Update
tests/                   Testlauf, Fake-SmartControl, Fake-Broker, Attrappen der LoxBerry-Bibliotheken
tools/make_logo.py       erzeugt Logo und Icons
docs/                    Wiki-Seiten, Text fürs LoxBerry-Wiki, Forenbeitrag
build.sh                 baut das ZIP
```

## Tests

```bash
php tests/run.php
bash tests/test_phpcheck.sh
```

Unter Windows ohne `php.ini`: `php -d extension_dir=<php>/ext -d extension=curl tests/run.php`. Der Lauf nutzt feste Ports (18891 Fake-Broker, 18892 Fake-SmartControl, 18899 bleibt leer) und darf nicht parallel laufen. Er prüft:

- Konfiguration, Zerlegen der Antworten (`statusvars.js`, `wpvars.js`, `devvars.js`, `POST /stat`) mit echten Werten, Aufbau der Anfragen, Befehlsprüfung und Zielwerte
- den Dienst gegen Fake-SmartControl und Fake-Broker: Werte, nur Änderungen, alle Licht- und Wochenplanbefehle mit Quittung, gesperrte und ersetzte Befehle, Ausfall und Wiederkehr, Lampe mit 2 Kanälen
- Die Fake-SmartControl verhält sich wie das echte Gerät (am 2026-12-08 gemessen): Einschalten der manuellen Steuerung übernimmt keine Kanalwerte, `action=10` ohne Werte macht die Lampe bei laufender manueller Steuerung dunkel, die Antwort zeigt den Stand vor der Anfrage. Ein Test stellt sicher, dass das Plugin dann nie `action=10` ohne Werte sendet
- IP und MAC aus `devvars.js` dürfen nirgends auftauchen; im Repository steht keine private Adresse und keine echte MAC
- Healthcheck, alle Reiter der Weboberfläche (ohne JavaScript), `build.sh` und ZIP

Vor jedem Release mit PHP 7.4, 8.2, 8.3 und 8.4 laufen lassen. `tests/test_phpcheck.sh` prüft die PHP-Prüfung der Installation mit vorgetäuschten PHP-Versionen.

Lokal gegen eine echte SmartControl (nur lesend, solange die Befehle gesperrt sind): `JWL_DEV_DIR=<Ordner mit juwel.json> JWL_DEV_MQTT=127.0.0.1:18891 php lox2juwel/bin/juweld.php` mit dem Fake-Broker `php tests/fake_mqtt.php 18891 <Ordner>`.

## Protokoll

Siehe [SPEZIFIKATION.md](../../SPEZIFIKATION.md): lokales HTTP ohne Anmeldung, Lesen und Schreiben wie die Weboberfläche der SmartControl (`status.js`, `week.js`), Befund des Befehlstests am echten Gerät. Code anderer Projekte wurde nicht übernommen.

## Regeln

Siehe [CLAUDE.md](../../CLAUDE.md) und die übergeordneten Konventionen: Topics `<plugin>/<gerät>/<wert>`, keine Leerzeichen, Zahlen mit Punkt, Zustände 0/1, `status/ok|zaehler|ts`, Befehle ab Werk gesperrt und mit Quittung, läuft ab PHP 7.4.

## Release

1. Version in `lox2juwel/plugin.cfg` und `lox2juwel/bin/lib/AppVersion.php` anheben, `CHANGELOG.md` ergänzen, Tests mit PHP 7.4, 8.2, 8.3 und 8.4 laufen lassen.
2. Commit ohne `release.cfg`, Push, Tag `vX.Y.Z`, `gh release create` mit `lox2juwel-X.Y.Z.zip` **und** `lox2juwel.zip`.
3. Danach `bash build.sh release-cfg`, `release.cfg` committen und pushen (löst bei Installationen mit Auto-Updates das Update aus; nur nach Rücksprache).
