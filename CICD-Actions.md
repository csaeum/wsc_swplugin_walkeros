# CI/CD – Forgejo Actions

> Ausgangspunkt war `wsc_swplugin_cookieorestbida`. `.forgejo/workflows/ci.yml` ist eine Mischung: Sicherheits-Job (Gitleaks, Trivy, Semgrep, Werkzeuge mit festen Versionen und Prüfsummen) und Release-Paket aus dem Sulu-Bundle `wsc_sulubundle_walkeros`, PHP-Job (Shopware-Framework auflösen, PHPStan mit `shopwarelabs/phpstan-shopware`) aus dem Cookie-Plugin. Die Jobtabelle unten beschreibt den Stand dieses Plugins (läuft seit #2 auf dem Runner).

Pipeline-Definition: `.forgejo/workflows/ci.yml`. Läuft bei jedem Push (alle Branches)
und bei Versions-Tags `v*`. Self-hosted Forgejo + lokaler Docker-Runner.

## Jobs

| Job | Wann | Zweck |
|-----|------|-------|
| `php` | jeder Push | `composer audit`, php-cs-fixer Dry-Run (`@PSR12` + AGPL-Header), PHPStan Level 8 (+ `shopwarelabs/phpstan-shopware`) gegen aufgelöstes Shopware-Framework, PHPUnit (Unit, ohne DB) |
| `js` | jeder Push | Node-Tests der Storefront-Skripte (`node --test tests/js/*.test.mjs`, ohne npm-Pakete) |
| `sicherheit` | jeder Push | Gitleaks (Historie), Trivy (Pakete, Konfiguration), Semgrep (Code-Muster, blockiert z. B. unquotierte Attribut-Variablen in Twig) |
| `build-release` | nur Tags `v*`, nur wenn `php`, `js` und `sicherheit` grün sind | Plugin-ZIP bauen und an das Forgejo-Release hängen |

Die Jobs `php` und `build-release` laufen im Container `php:8.4-cli`, `js` in `node:22-bookworm`, `sicherheit` in `python:3.13`.

## Design-Entscheidungen (warum so)

- **Keine externen Actions** (`actions/checkout`, `actions/upload-artifact`): Der Runner
  kann sie nicht in seinen Action-Cache klonen und Artefakt-Storage ist nicht garantiert.
  Stattdessen **manueller Checkout** per `git` und **ZIP-Auslieferung über die Release-API**.
- **Manueller Checkout** (in jedem Job):
  ```bash
  git init -q .
  git remote add origin "${GITHUB_SERVER_URL}/${GITHUB_REPOSITORY}.git"
  AUTH=$(printf 'x-access-token:%s' "${GITHUB_TOKEN}" | base64 | tr -d '\n')
  git -c http.sslVerify=false -c http.extraheader="Authorization: Basic ${AUTH}" \
      fetch --depth 1 origin "${GITHUB_SHA}"
  git checkout -q FETCH_HEAD
  ```
  (`sslVerify=false` für die interne Instanz mit eigenem Zertifikat.)
- **phpstan braucht das Framework:** Ohne Shopware-Klassen meldet phpstan hunderte
  `class.notFound`/„extends unknown class" (nicht ignorierbar). Daher im Job:
  ```bash
  composer require shopware/storefront:~6.7.0 \
      --no-interaction --no-progress --ignore-platform-reqs --no-scripts --no-plugins
  ```
  Das zieht `shopware/core` (Plugin-Require) + Symfony/Twig/Doctrine als Dependencies.
  Plugin nutzt nur `Shopware\Core` und `Shopware\Storefront`. Lauf:
  ```bash
  phpstan analyse --configuration=phpstan.neon --memory-limit=1G --autoload-file=vendor/autoload.php
  ```
- **ZIP-Inhalt = nur `composer.json` + `src/`** (was Shopware zur Installation braucht).
  Der Ordner im ZIP heißt wie das **Repo** (`PLUGIN_DIR="${GITHUB_REPOSITORY##*/}"`, also
  `wsc_swplugin_walkeros`) – Shopware übernimmt ihn 1:1 als Verzeichnis unter
  `custom/plugins/`. Auslieferung als Asset am Release `v*` via Forgejo-API (`curl`,
  `GITHUB_TOKEN`).

## Konfigurationsdateien

- `.php-cs-fixer.dist.php`: Regelset `@PSR12`, Finder auf `src/`.
  (Folge: `declare(strict_types=1);` steht auf eigener Zeile, nicht hinter `<?php`.)
- `phpstan.neon`: `level: 8`, `paths: [src]`, bindet `/tmp/phpstan-tools/vendor/shopwarelabs/phpstan-shopware/rules.neon` ein –
  keine Symbol-Ignores nötig, da das Framework im Job aufgelöst wird.
- `phpunit.xml`: Suite `tests/Unit`, Bootstrap `tests/UnitBootstrap.php` (nur Autoloader, Pfad über `WSC_AUTOLOAD`).
  JS-Tests: `node --test tests/js/` (lokal, der PHP-Container hat kein Node).

## Runner-Voraussetzungen (einmalig, am Runner einzurichten)

- **Label** muss zu `runs-on: ubuntu-latest` passen. In der act_runner-`config.yaml`:
  ```yaml
  runner:
    labels: ["ubuntu-latest:docker://node:20-bookworm", "docker:docker://node:20-bookworm"]
  ```
  Danach Container **neu erzeugen** (`docker compose up -d --force-recreate`, nicht nur restart).
- **Docker-Socket-Rechte:** Der Runner braucht Zugriff auf `/var/run/docker.sock`.
  GID ermitteln (`stat -c '%g' /var/run/docker.sock`) und im Compose-Service ergänzen:
  ```yaml
  group_add: ["<GID>"]
  ```

## Lokal vorab testen (Pflicht vor Push – siehe ddev.md „Definition of Done")

CI-Befehle 1:1 im DDEV nachstellen, Tools **isoliert** in `/tmp` (verändert die
Plugin-`composer.json` nicht):

```bash
# php-cs-fixer
ddev exec sh -c 'mkdir -p /tmp/cs-tools && composer require --working-dir=/tmp/cs-tools friendsofphp/php-cs-fixer'
ddev exec /tmp/cs-tools/vendor/bin/php-cs-fixer fix --dry-run --diff \
  --config=custom/plugins/wsc_swplugin_walkeros/.php-cs-fixer.dist.php

# phpstan (nutzt den vorhandenen Shopware-Autoloader des DDEV-Shops)
ddev exec sh -c 'mkdir -p /tmp/phpstan-tools && composer require --working-dir=/tmp/phpstan-tools phpstan/phpstan shopwarelabs/phpstan-shopware --ignore-platform-reqs'
ddev exec sh -c 'cd custom/plugins/wsc_swplugin_walkeros && \
  /tmp/phpstan-tools/vendor/bin/phpstan analyse --configuration=phpstan.neon \
  --memory-limit=1G --autoload-file=/var/www/html/vendor/autoload.php'
```

## Release bauen

Versionstags folgen ab sofort dem Schema `vJJJJ-MM-X` (J = Jahr, M = Monat zweistellig, X = laufende
Nummer des Releases in diesem Monat, ab 1), z. B. `v2026-11-1`, `v2026-11-1`, `v2026-12-1`.
Das Pattern `v*` in `ci.yml` greift unverändert. Ältere Tags (`v1.x`) bleiben bestehen.

Tag setzen und pushen → `build-zip` erstellt das ZIP und legt das Release an:
```bash
git tag -a v2026-11-1 -m "Release v2026-11-1"
git push origin v2026-11-1
```
ZIP liegt danach unter **Releases → v2026-11-1** (`wsc_swplugin_walkeros-v2026-11-1.zip`).
Die Plugin-Version in `composer.json` steht in der Punkt-Schreibweise `JJJJ.MM.X` (z. B. `2026.11.1`),
das ist gültiges SemVer, und Shopware vergleicht sie korrekt. Tag (`v2026-11-1`) und `composer.json`
müssen dieselbe Zahl tragen, nur mit Bindestrichen im Tag. Vor jedem Tag die `composer.json` anpassen.
