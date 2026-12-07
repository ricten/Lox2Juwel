#!/bin/bash
# $1 Temp-Name, $2 Plugin-Name, $3 Ordner, $4 Version, $5 LBHOMEDIR
# PHP-Pruefung: Das Plugin braucht PHP 7.4 oder neuer (Kommandozeile fuer den Dienst, Apache fuer die Weboberflaeche) mit curl.
# Exit 2 bricht die Installation bzw. das Update ab (Exit 1 wuerde nur warnen); die Meldung steht im Installationslog.
JWL_MODS="${JWL_APACHE_MODS:-/etc/apache2/mods-enabled}"
jwl_phpbin="$(command -v php 2>/dev/null || echo /usr/bin/php)"
jwl_id="$("$jwl_phpbin" -r 'echo PHP_VERSION_ID;' 2>/dev/null)"
jwl_ver="$("$jwl_phpbin" -r 'echo PHP_VERSION;' 2>/dev/null)"
jwl_fehler=""
if ! [ "${jwl_id:-0}" -ge 70400 ] 2>/dev/null; then
  if [ -n "$jwl_ver" ]; then
    jwl_fehler="Auf der Kommandozeile laeuft PHP $jwl_ver."
  else
    jwl_fehler="Auf der Kommandozeile ist kein PHP verfuegbar."
  fi
fi
# die Erweiterung curl (Abfrage der SmartControl per HTTP) muss geladen sein
if [ -n "$jwl_ver" ]; then
  for jwl_e in curl; do
    "$jwl_phpbin" -r "exit(extension_loaded('$jwl_e') ? 0 : 1);" >/dev/null 2>&1 || jwl_fehler="$jwl_fehler Die PHP-Erweiterung $jwl_e fehlt."
  done
fi
for jwl_m in "$JWL_MODS"/php*.load; do
  [ -e "$jwl_m" ] || continue
  jwl_w="$(basename "$jwl_m" .load)"
  jwl_w="${jwl_w#php}"
  case "$jwl_w" in [0-9]*.[0-9]*) ;; *) continue ;; esac
  if [ $(( ${jwl_w%%.*} * 100 + ${jwl_w#*.} )) -lt 704 ]; then
    jwl_fehler="$jwl_fehler Der Webserver (Apache) nutzt PHP $jwl_w."
  fi
done
if [ -n "$jwl_fehler" ]; then
  echo "FEHLER: Dieses Plugin braucht PHP 7.4 oder neuer mit der Erweiterung curl. $jwl_fehler"
  echo "Das Plugin wurde NICHT installiert. Auf Debian 11 und 12 liefert LoxBerry 4.0 PHP 7.4, auf Debian 13 (Trixie) PHP 8.4; ältere Systeme (Debian 10) haben nur PHP 7.3."
  echo "Anleitung zum Upgrade der Debian-Version: https://wiki.loxberry.de/installation_von_loxberry/upgrade_distribution/start"
  exit 2
fi
"$5/bin/plugins/$3/stop.sh"
mkdir -p "/tmp/$1_upgrade/config" "/tmp/$1_upgrade/data"
cp -p -r "$5/config/plugins/$3/." "/tmp/$1_upgrade/config/"
cp -p -r "$5/data/plugins/$3/."   "/tmp/$1_upgrade/data/" 2>/dev/null
exit 0
