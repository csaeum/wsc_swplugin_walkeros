# Setup im DDEV (Entwurf)

- DDEV-Projekt: `~/Entwicklungsumgebung/ddev/sw6-plugin/`
- Plugin im DDEV: `custom/plugins/wsc_swplugin_walkeros`
- Quellcode wird nur in diesem Repo editiert und gespiegelt, nie im DDEV bearbeitet.

## Einspielen

```bash
rsync -av --exclude='.git' --exclude='node_modules' \
  /home/csaeum/Entwicklungsumgebung/Forgejou/SW-Plugins/wsc_swplugin_walkeros/ \
  /home/csaeum/Entwicklungsumgebung/ddev/sw6-plugin/custom/plugins/wsc_swplugin_walkeros/

cd /home/csaeum/Entwicklungsumgebung/ddev/sw6-plugin
ddev exec bin/console plugin:refresh
ddev exec bin/console plugin:install --activate WSCPluginSWWalkerOS
ddev exec bin/console cache:clear
```

## Testumgebung

1. `wsc_swplugin_cookieorestbida` installiert und aktiv.
2. `wsc_swplugin_datalayerga4matomo` **deaktivieren** (sonst Doppelbelieferung).
3. Collector: lokaler Stack `Docker-Stacks/analytics-walkeros` oder ein Test-Endpunkt; Adresse in der Plugin-Konfiguration eintragen.
4. Banner: Analyse bzw. Marketing zustimmen, im Netzwerk-Tab prüfen, dass `walker.js` erst danach lädt und Events am Collector ankommen.
5. Ohne Zustimmung: kein `walker.js`, keine Requests an den Collector.

## Build der Storefront-JS (sobald vorhanden)

Nach dem Build in DDEV `src/Resources/app/storefront/dist/` ins Repo zurückkopieren (alte Dateien vorher löschen).
Nicht zurückkopieren: `public/theme/`, `public/bundles/`, `var/`, `vendor/`, `node_modules/`.

## Konfiguration per Konsole setzen (Stolperfalle)

`bin/console system:config:set` speichert Werte standardmäßig als **Text**. `"false"` ist für `SystemConfigService::getBool()`
ein `true` (`(bool) 'false'`), das Tagging bliebe also eingeschaltet. Booleans und leere Werte deshalb mit `--json` setzen:

```bash
ddev exec bin/console system:config:set --json WSCPluginSWWalkerOS.config.taggingEnabled true
ddev exec bin/console system:config:set --json WSCPluginSWWalkerOS.config.walkerUrl '"/walker.js"'
ddev exec bin/console system:config:set --json WSCPluginSWWalkerOS.config.taggingEnabled false
```

Die Administration speichert echte Booleans, dort tritt das Problem nicht auf.

## GA4

```bash
ddev exec bin/console system:config:set --json WSCPluginSWWalkerOS.config.ga4MeasurementId '"G-WSCTEST01"'
ddev exec bin/console cache:clear
```

Im Banner müssen der Dienst `walkeros` und, wenn er einzeln abwählbar sein soll, `googleanalytics4` dem Verkaufskanal
zugeordnet sein. Prüfen: `walker.js` wird mit `?ga4=…` geladen, nach Zustimmung in Analyse gehen Anfragen an Google.
Ein GTM darf an dieselbe GA4-Property nur senden, was walkerOS nicht sendet (auch kein eigenes `page_view`).

## Loader im Browser prüfen (ohne echten Collector)

Als `walker.js`-Adresse eine vorhandene Datei eintragen (z. B. `/bundles/wscpluginswwalkeros/walkeros-consent.js`) und im
Netzwerk-Tab prüfen, ob sie erst nach der Einwilligung geladen wird. Den Dienst `walkeros` vorher im Cookie-Plugin dem
Verkaufskanal zuordnen. Danach `taggingEnabled` wieder auf `false` und `walkerUrl` leer setzen.

## Demo-Produkte im DDEV anlegen

`framework:demodata` braucht `shopware/dev-tools` und würde die `composer.json` des gemeinsamen DDEV ändern. Stattdessen legt
`docs/demo-produkte.php.txt` per DAL 12 Produkte (`WSC-DEMO-001` bis `-012`), 3 Kategorien („Demo …“) und 3 Hersteller an, brutto
ab 6,50 bis 89,00 EUR. Ein Produkt hat im Namen `;`, `'`, `"` und `&` (Test für das Escaping in walkerOS-Attributen). Das Skript
läuft nur einmal (zweiter Lauf: „existieren schon“) und gehört nicht zum Plugin:

```bash
cd ~/Entwicklungsumgebung/ddev/sw6-plugin
cat ~/Entwicklungsumgebung/Forgejou/SW-Plugins/wsc_swplugin_walkeros/docs/demo-produkte.php.txt | ddev exec php
```

Vorher einen DB-Dump machen (`ddev export-db --file=…`). Entfernen: Produkte, Kategorien und Hersteller in der Administration löschen.

## Serverweg im DDEV prüfen (ohne echten Collector)

Der Serverweg braucht die Plugin-Felder `serverCollectorUrl` und `serverPurchaseToken` (oder als Rückfall die Umgebungsvariablen
`WSC_WALKEROS_COLLECTOR_URL` und `WSC_WALKEROS_PURCHASE_TOKEN`). Im DDEV ohne Änderung an `.ddev/` ging das so (Wegwerf-Prüfung, nichts davon gehört ins Repo):

0. Felder setzen: `bin/console system:config:set --json WSCPluginSWWalkerOS.config.serverCollectorUrl '"http://127.0.0.1:9099"'` und `…serverPurchaseToken '"test"'`, danach `taggingEnabled` einschalten. Nach dem Test die zwei Felder wieder löschen und `taggingEnabled` ausschalten.

1. Mock-Collector in `/tmp` des Web-Containers: `php -S 127.0.0.1:9099 /tmp/mock.php` (schreibt Methode, Pfad, `Authorization` und Body in eine Logdatei).
2. Zweiter Shop-Server (ohne Umgebungsvariablen): `HTTPS=on php -S 127.0.0.1:8081 -t public public/index.php`,
   Anfragen mit `Host: sw6-plugin.ddev.site`. Gast-Bestellung per `curl` mit Cookies `cc_cookie` (gültige Revision aus `/cookie-consent/config`) und `elbDeviceId`.
3. Bestellung aufgeben (das Einreihen passiert beim Bestellabschluss, ein Zahlungsstatus ist nicht nötig), dann
   `WSC_…=… bin/console messenger:consume async --limit=15 --time-limit=20`.
4. Im Log des Mock-Collectors steht genau eine Anfrage `POST /purchase`; ein erneutes Abarbeiten derselben Bestellung sendet nicht erneut; eine Bestellung ohne `cc_cookie` hat kein Custom Field.

Mit `pkill -f` im Container wäre die eigene Shell betroffen: Prozesse über `ps` und `kill <pid>` beenden.

## Lokaler Stack `walkeros-swplugin` (für Echtläufe mit `walker.js`)

Eigene Instanz des Stacks `Docker-Stacks/analytics-walkeros`, getrennt von `walkeros-lokal` (Sulu). Die Konfiguration liegt
außerhalb des Stack-Repos: eine Env-Datei (`COMPOSE_PROJECT_NAME=walkeros-swplugin`, `PROXY_NETWORK=walkeros-swplugin`,
`MATOMO_ORIGIN=https://sw6-plugin.ddev.site`), ein Compose-Override mit den Ports `127.0.0.1:18090` (Collector) und
`127.0.0.1:18091` (`walker.js`) und eine `nginx.conf` des `walker`-Dienstes, in der `localhost:18080` durch `localhost:18090` ersetzt ist.

```bash
docker network create walkeros-swplugin
docker compose -p walkeros-swplugin --project-directory <stack-repo> --env-file <stack-repo>/.env --env-file <env> \
  -f <stack-repo>/docker-compose.yml -f <override> up -d --build
```

Im Plugin `walkerUrl` auf `http://localhost:18091/walker.js` setzen (`localhost` ist von der Mixed-Content-Sperre ausgenommen),
Tagging einschalten. Events erscheinen mit `docker logs walkeros-swplugin-walkerOS`.

## Demo-Produkt mit Varianten

`WSC-DEMO-020` „T-Shirt Polarlicht“ (Eigenschaftsgruppen „Größe“ S/M/L und „Farbe“ Blau/Schwarz, sechs Varianten `WSC-DEMO-020-<Größe>-<Farbe>`, Preis 20 EUR, Größe L 24 EUR) wurde über die Admin-API angelegt, Sichtbarkeit im Storefront-Kanal und in den Demo-Kategorien. Entfernen: Produkt und beide Eigenschaftsgruppen in der Administration löschen.

Zusätzlich im Demo-Shop: Cross-Selling „Passend dazu“ am Hoodie (`WSC-DEMO-002`) und ein Produkt-Slider auf der Testseite `/wsc-walkeros-test` (für den `list`-Kontext).
