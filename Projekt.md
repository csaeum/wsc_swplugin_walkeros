<!-- ============================================
     Projekt-Doku für WSCPluginSWWalkerOS
     Pfad: /home/csaeum/Entwicklungsumgebung/Forgejou/SW-Plugins/wsc_swplugin_walkeros/Projekt.md
     Wird über CLAUDE.md → AGENTS.md (@Projekt.md) geladen.

     Vorlage: Sulu-Bundle wsc_sulubundle_walkeros
     (~/Entwicklungsumgebung/Forgejo/Sulu-Bundles/wsc_sulubundle_walkeros)
     Globale Einstellungen gelten zusätzlich aus:
     ~/AI-Rules-MD/AGENTS.md (user.md, base.md, git.md, ddev.md, shopware.md)
     ============================================ -->

# Projekt: WSC Shopware WalkerOS Plugin

**Repository:** `SW-Plugins/wsc_swplugin_walkeros` (Forgejo, `ssh://git@forgejo.localdomain:2222`)
**Autor:** Christian Säum – Christian.Saeum@Web-SEO-Consulting.eu
**Lizenz:** AGPL-3.0-or-later (wie das Sulu-Bundle; Entscheidung 2026-11-22)
**Roadmap:** Issue #1, Phasen als Issues #2–#7 (Label `Phase/N`), weitere Issues siehe Forgejo

---

## Zweck des Projekts

Ein Shopware-6.7-Plugin, das die Storefront mit **walkerOS-Attributen (`data-elb`)** auszeichnet.
`walker.js` liest diese Attribute im Browser und erzeugt daraus Events, **ohne eigenes JavaScript
im Theme**. Die Events gehen an den walkerOS-Stack (`Docker-Stacks/analytics-walkeros`) und von dort
an GA4, Matomo, Meta, Pinterest usw. GA4 und Google Ads bedient walkerOS im Browser über
`@walkeros/web-destination-gtag`.

Das Plugin ist das **Shopware-Gegenstück zum Sulu-Bundle `wsc_sulubundle_walkeros`** und ersetzt
`wsc_swplugin_datalayerga4matomo` (GTM-`dataLayer`, wird eingestellt). Für Shopware gibt es danach nur
noch das Consent-Plugin und dieses Plugin. Gleiche Event-Namen und Felder wie in Sulu und Sylius,
damit der Stack **ein** Mapping je Ziel hat.

**Unterschied zu Sulu:** In Sulu sind Inhalte (Seiten) das Hauptthema und der Shop ein Fremdsystem
(Sylius, Übergabe per Token). In Shopware **ist** der Shop die Storefront. Die Shop-Events
(`product view`, `product add`, `order complete` …) gehören deshalb in dieses Plugin. Der
Shop-Übergang (`/shop-uebergang`, Token, `wsc_shop_url`) entfällt.

**Das Plugin fragt keine Einwilligung ab.** Die holt `wsc_swplugin_cookieorestbida` ein. Dieses Plugin
liest den Stand über dessen JS-Schnittstelle `window.wscConsent` (Version 1, identisch zum Sulu-Bundle,
siehe dortige `docs/js-api.md`) und lädt `walker.js` erst danach. Ohne Einwilligung sind die
Attribute nur toter HTML-Text.

```
Storefront-Templates (Plugin-Blöcke) ── data-elb-Attribute (Produkt, Listing, Warenkorb, Checkout, Danke-Seite)
Storefront-JS-Plugin ── elb() für Add/Remove-to-Cart und Interaktionen (Video, Scroll, …)
Cookie-Plugin ── window.wscConsent ── Glue-Skript dieses Plugins ── walker.js nach Einwilligung
walker.js ── POST https://collect.example.com/collect ── walkerOS-Stack ── GA4, Matomo, Meta, Pinterest, …
Bestellabschluss (`CheckoutOrderPlacedEvent`) ── Serverweg: order complete ── Collector
```

---

## Eckdaten

| Merkmal | Wert |
|---|---|
| Plugin-Name | `WSCPluginSWWalkerOS` |
| Plugin-Klasse | `WSC\WSCPluginSWWalkerOS\WSCPluginSWWalkerOS` |
| Namespace | `WSC\WSCPluginSWWalkerOS` |
| Composer-Name | `wsc/wsc-plugin-sw-walkeros` |
| `installer-name` | `wsc_swplugin_walkeros` |
| Typ | `shopware-platform-plugin` |
| Label | `WSC \| WalkerOS` (de-DE, en-GB, fr-FR) |
| Shopware | 6.7+ (`shopware/core ~6.7.0`), Test mit der Version des DDEV `sw6-plugin` |
| PHP | `>=8.3` (CI auf 8.4, `strict_types=1`, durchgängige Type-Hints) |
| Datenbank | MariaDB 11.8 (Plugin legt voraussichtlich **keine** Tabellen an, Einstellungen über SystemConfig) |
| walkerOS | Doku-Stand v4.9 (`walker.js`, `@walkeros/*`) |
| Lokale Umgebung | DDEV `~/Entwicklungsumgebung/ddev/sw6-plugin` |
| Code-Qualität | PHP-CS-Fixer (@PSR12), PHPStan Level 8 + `shopwarelabs/phpstan-shopware`, PHPUnit |
| CI | Forgejo Actions, Self-hosted Runner (siehe `CICD-Actions.md`) |
| Versionsformat | Tag `vJJJJ-MM-X`, `composer.json` `JJJJ.MM.X` (siehe „Versionierung") |
| Auslieferung | Plugin-ZIP als Forgejo-Release-Asset (nur `composer.json` + `src/`) |
| Sprachen | Deutsch (de-DE), Englisch (en-GB), Französisch (fr-FR) |

---

## Abhängigkeiten und Testumgebung

### Pflicht-Partner im DDEV

| Plugin | Rolle | Quelle |
|---|---|---|
| `wsc_swplugin_cookieorestbida` ab 2026.11.4 | **Consent Manager**, Pflicht. Liefert die Einwilligung und `window.wscConsent` | `SW-Plugins/wsc_swplugin_cookieorestbida` (Forgejo) |
| `wsc_swplugin_walkeros` | dieses Plugin | rsync aus diesem Repo |

`wsc_swplugin_datalayerga4matomo` darf im Testshop **nicht gleichzeitig** aktiv sein
(Doppelbelieferung von GA4/Matomo, siehe „Ziele").

### Dienst `walkeros` im Cookie-Plugin (erledigt)

Der Dienst `walkeros` steht seit `wsc_swplugin_cookieorestbida` 2026.11.3 (dort #5, Datensatz-Version 1.1) im Standard-Datensatz
unter „Analyse“, mit Migration für bestehende Shops. Die Migration ordnet ihn **keinem Verkaufskanal** zu (Default-Deny):
Wer walkerOS einsetzt, ordnet den Dienst im Cookie-Plugin dem Verkaufskanal zu, sonst erscheint er nicht im Banner und
`services.walkeros` fehlt im Zustand (der Loader fällt dann auf die Kategorie zurück, mit Warnung in der Konsole).

### Analytics-Stack

`Docker-Stacks/analytics-walkeros` (`flow.json`, `web/flow.web.json`) ist das Gegenstück:
Event-Namen und Felder dieses Plugins müssen zu den Mappings dort passen. Abweichungen im Stack
werden dort als eigenes Issue erfasst, nicht in diesem Repo gelöst.

---

## Event-Katalog (verbindlich wird `docs/events.md`)

**Gemeinsamer Katalog mit dem Sulu-Bundle** (`docs/events.md` dort ist die Quelle für Namen und
Felder; Abweichungen werden dort entschieden). Schema von walkerOS: **Entität + Aktion**.

### Shop-Events (Kern dieses Plugins)

| Schalter | Event | Auslöser | Weg |
|---|---|---|---|
| – | `page view` | jede Seite | automatisch durch `walker.js` (globals) |
| `product_view` | `product view` | Produktseite beim Laden | Twig-Attribut |
| `list_view` | `list view` | Kategorie-/Listing-/Suchseite beim Laden | Twig-Attribut |
| `product_click` | `product click` | Klick auf Produkt im Listing | Twig-Attribut |
| `cart_add` | `product add` | „In den Warenkorb" (auch Offcanvas/AJAX) | JS-Plugin |
| `cart_remove` | `product remove` | Position entfernt | JS-Plugin |
| `cart_view` | `cart view` | Warenkorbseite beim Laden | Twig-Attribut |
| `checkout_begin` | `cart checkout` | Klick „Zur Kasse" | Twig-Attribut |
| `order_start` | `order start` | erster Checkout-Schritt beim Laden | Twig-Attribut |
| `checkout_step` | `checkout step` | Versandart gewählt (`shipping`) / Zahlart gewählt (`payment`) | Twig-Attribut |
| `order_complete` | `order complete` | Danke-Seite, **einmal pro Bestellung**; zusätzlich serverseitig sofort beim Bestellabschluss (unabhängig vom Zahlungsstatus) | Twig-Attribut + Serverweg |

Felder, Typen und Zuordnung zu GA4/Meta/Pinterest: siehe Sulu-`docs/events.md`, Abschnitt
„Shop-Events". Wichtigste Regeln: Beträge als Zahl mit Punkt, **brutto**, keine Cent;
Produkt-`id` = **Artikelnummer (`productNumber`)**, identisch zum Produkt-Feed für Meta/Pinterest;
Bestell-`id` = Bestellnummer, muss ein Nicht-Ziffern-Zeichen enthalten (`walker.js` wandelt reine
Ziffern in eine Zahl um, siehe Sulu-Doku); keine personenbezogenen Daten.

### Inhalts-Events (aus dem Sulu-Katalog, umgesetzt in PR #20)

`file download`, `link outbound`, `contact click`, `search view`, `video start/progress/complete`,
`page scroll_*`, `newsletter signup`, `form submit`, `user data` (Enhanced Conversions, Opt-in).
Alle bis auf die Sulu-Theme-Regeln sind umgesetzt, jedes mit eigenem Schalter
(entschieden am 2026-12-02, siehe „Entschiedene Fragen").

---

## Phasen

Jede Phase hat ein Issue (Label `Phase/N`). Die Phasen tragen **keine** festen Versionsnummern –
die Version ergibt sich aus dem Release-Datum (die Label-Beschreibungen `v0.1.0`/`v1.0.0` sind überholt).

| Phase | Issue | Inhalt | Stand (2026-12-02) |
|---|---|---|---|
| 1 – Grundgerüst | #2 | Plugin-Skeleton, Doku, CI, DDEV, Schalter pro Verkaufskanal (Standard: aus) | auf `main`; Schalter in der Administration und Kanal-Überschreibung am 2026-12-05 per Klick geprüft |
| 2 – Grundattribute | #3 | `data-elbglobals`, `data-elbcontext`, `docs/events.md`, Preisbasis | auf `main`; `list` bei `product click` (category, search, cross_selling, slider) auf dem Branch `fix/inhalts-events-testseite` |
| 3 – Produkt und Listen | #4 | `product view`, `click`, `list view`, `search view` | auf `main`; `product click` nur bei Klick auf einen Link der Box; kein `product impression` (Entscheidung 2026-12-02); Variantenwechsel und AJAX-Listen am 2026-12-05 geprüft, `variant` auf dem Branch |
| 4 – Warenkorb | #5 | `product add`, `product remove`, `cart view` (Storefront-JS für AJAX/Offcanvas) | auf `main`; „Entfernen“ im Offcanvas am 2026-12-05 geprüft |
| 5 – Checkout und Bestellung | #6 | `cart checkout`, `order start`, `checkout step`, `order complete`, Serverweg über die Message Queue | auf `main`, mit Stack und echter `walker.js` geprüft |
| 6 – Prüfung und Release | #7 | Testmatrix, Datenschutz-Check, Release-Job, GitHub-Mirror | Testmatrix und Aufräumen (30 Tage) auf `main`; offen: Tag/Release, GitHub-Mirror |

Ohne eigene Phase: Loader `walker.js` nach Einwilligung (`walkeros-consent.js`, Issue #8, gehört zu Phase 1/2)
und die Inhalts-Events aus dem Sulu-Katalog (Issue #9, Entscheidung 2026-12-02: alle außer den Sulu-Theme-Regeln, `user data` als Opt-in; umgesetzt in PR #20).
Dazu im Cookie-Plugin: `wsc_swplugin_cookieorestbida` #5 (Dienst `walkeros` im Standard-Datensatz).

Hinweis: Die Issues #1–#7 stammen vom 2026-11-08 und gingen davon aus, dass das Cookie-Plugin `walker.js` lädt und
das Plugin keinerlei Skript ausgibt. Seit der Sulu-Entscheidung vom 2026-11-12 lädt das **walkeros-Plugin** selbst
(siehe `docs/consent.md`). Das ist in #1 kommentiert.

---

## walkerOS-Grundlagen für die Umsetzung

Quellen: [walkerOS-Doku](https://www.walkeros.io/docs/) und
[Diskussion #757](https://github.com/elbwalker/walkerOS/discussions/757).

### Attribute

```html
<div data-elb="ENTITY"
     data-elb-ENTITY="key:value;key2:value2"
     data-elbaction="TRIGGER:ACTION"
     data-elbcontext="key:value"
     data-elbglobals="key:value"></div>
```

- `data-elb` setzt die Entität; erlaubt sind Buchstaben, Ziffern, `_` und `-`. Ohne `data-elb` ist die Entität `page`.
- `data-elbaction` gilt für die nächste Entität, `data-elbactions` für alle darüber (nur `click` und `submit`).
- `data-elbglobals` gilt seitenweit für jedes Event, `data-elbcontext` nur innerhalb des Elements.
- Trigger: `load`, `click`, `impression`, `visible`, `hover`, `submit`, `scroll(depth)`, `wait(ms)`, `pulse(ms)`.
  Es gibt **kein** `data-elbvisible`.
- `page view` erzeugt `walker.js` selbst.

### Regeln für Werte (Falle beim Twig-Escaping)

- Zahlen mit Punkt, ohne Tausendertrenner und Währungszeichen. `119,90` kommt als Text an.
- Im Attributwert: `\;` für Semikolon, `\'` für Apostroph, `\\` für Backslash, zusätzlich das übliche
  HTML-Escaping. Die Twig-Funktionen des Plugins kapseln das, damit Theme-Entwickler es nicht selbst tun müssen.
- Auf Listings steht kein `load:view` in jedem Produktkasten, sonst sendet jede Box ein eigenes Event.

### Consent

- walkerOS entbindet nicht von der Einwilligung (§ 25 TDDDG, keine Rechtsberatung).
- `event.consent` reist mit jedem Event; der Server prüft pro Event. Kategorienamen müssen zu denen des
  Cookie-Plugins passen (`analytics`, `marketing`).
- Ladebedingung wie im Sulu-Bundle (Entscheidung dort #27): `analytics = categories.analytics && services.walkeros !== false`,
  `marketing = categories.marketing`, `walker.js` lädt bei `analytics || marketing`. Details in `docs/consent.md`.

### Ziele

- **GA4/Google Ads:** im Browser über `@walkeros/web-destination-gtag`. Keine Server-Destination für GA4.
- **Matomo:** serverseitig über `@walkeros/server-destination-api` oder im Browser über `@walkeros/web-destination-matomo` (Beta).
- **Nie dasselbe Ziel doppelt beliefern:** Schickt walkerOS an GA4 oder eine Matomo-Site, darf derselbe
  Dienst nicht zusätzlich über `wsc_swplugin_datalayerga4matomo`, einen GTM-Container oder ein Theme-Skript
  beliefert werden. Wird in Phase 6 geprüft.

---

## Architektur-Grundsätze (getroffene Entscheidungen)

- **Template-Blöcke und Twig-Funktionen statt überschriebener Templates** – das Plugin erweitert Storefront-Templates
  nur über `{% sw_extends %}` und Blöcke (`{{ parent() }}` immer aufrufen). Themes und andere Plugins bleiben unberührt.
  *Entscheidung 2026-11-22.*
- **Tagging per Twig-Attribut, Add/Remove-to-Cart per kleinem Storefront-JS-Plugin** (diese Aktionen laufen per AJAX/Offcanvas
  und haben beim Laden der Seite kein Attribut). *Entscheidung 2026-11-22.*
- **Keine eigene Einwilligung, Abhängigkeit nur in eine Richtung** – das Cookie-Plugin kennt dieses Plugin nicht.
  Eigene Skripte nur als externe Dateien, kein Inline-JS (CSP ohne `unsafe-inline`).
- **Einstellungen über Shopware-SystemConfig (`config.xml`) pro Verkaufskanal**, Standard: **aus**, jedes Event einzeln
  schaltbar. Bei „aus" geben Twig-Funktionen und Blöcke nichts aus, das HTML ist identisch mit dem ohne Plugin.
  Keine eigene Tabelle, keine eigene Admin-Oberfläche. *Entscheidung 2026-11-22.*
- **Serverweg für `order complete` ist Teil des Plans** (Phase 5, #6): asynchron über die Message Queue, Collector-Adresse und Token als Plugin-Felder je Verkaufskanal (#13, seit 2026-12-13; vorher nur `.env.local`. Entscheidung: ein Feld im Admin ist einfacher zu pflegen als eine Datei auf dem Server, Umgebungsvariablen bleiben als Rückfall; das Token liegt in der Datenbank, nie im Repo), dieselbe Bestell-ID wie im Browser-Event.
  *Entscheidung 2026-11-22.*
- **Datenschutz zuerst:** keine Formularinhalte, keine E-Mail-Adressen, keine Namen, keine Adressen, keine Kundennummern
  in Attributen; bei Links nur Ziel-Host ohne Pfad und Query; Gutschein nur als Code.
- **Ausnahme Enhanced Conversions (`user_data`):** je Verkaufskanal als Opt-in (Standard aus), gehashte E-Mail/Telefon
  (SHA-256) nur mit Marketing-Einwilligung, nie im Klartext und nie in Attributen. Gleiche Vorgabe wie im Sulu-Bundle.
- **Vorhandene `data-elb`-Attribute werden nie überschrieben**, damit das Theme gezielt abweichen kann.
- **HTTP-Cache und Kompatibilität:** Ausgaben dürfen keine besucherspezifischen Daten enthalten (Shopware-HTTP-Cache);
  besucherbezogene Werte (z. B. Warenkorb) kommen aus dem JS bzw. aus nicht gecachten Routen.
- **`docs/events.md` ist die einzige Quelle** für Event-Namen und Felder dieses Plugins; Namen bleiben identisch zum
  Sulu-Katalog.
- **Keine echten Domains:** Domains, Kundennamen und Kundendaten nur als Platzhalter (`example.com`, `domain.xx`,
  `kunde.xx`, `max@domain.xx`).
- **Keine Secrets im Repo** (Collector-Token, Mess-IDs nur über die Plugin-Konfiguration).
- **Qualitäts-Gates in der CI:** php-cs-fixer, PHPStan Level 8, PHPUnit, Node-Tests für JS. Tests laufen gegen Mocks,
  nie gegen einen laufenden Shop.
- **Snippets:** immer de-DE, en-GB und fr-FR, Keys mit Prefix `wsc.walkeros.`.

---

## Offene Entscheidungen (vor/in Phase 1 klären)

| Thema | Frage |
|---|---|
| Serverweg | Token-Format am Collector (Stack `analytics-walkeros` #1); Queue und Token (Plugin-Feld, Rückfall `.env.local`) sind entschieden (#6, #13) |
| Produkt-ID | `productNumber` als `id` (Vorschlag) – passt das zum Produkt-Feed? Varianten: Variantennummer als `variant`? |
| Test-Theme | Standard-Storefront-Theme oder `sw6-theme` aus dem DDEV-Verzeichnis zusätzlich testen? |

---

## Entschiedene Fragen (2026-11-22, ergänzt 2026-12-02)

| Thema | Entscheidung |
|---|---|
| Inhalts-Events (2026-12-02) | Alle Events, die walkerOS unterstützt, außer den Sulu-Theme-Regeln (`share/cta/teaser`); `user data` gehasht, Opt-in, nur Marketing-Einwilligung. Kein `product impression`. |
| Preisbasis | Beträge so, wie der Kunde sie sieht; das Global `price_basis` (`gross`/`net`/`tax-free`) sagt, ob brutto oder netto. Keine Umrechnung auf brutto. |

---

## Versionierung

- Tag: **`vJJJJ-MM-X`** (Jahr, Monat zweistellig, laufende Nummer im Monat ab 1), z. B. `v2026-11-1`, `v2026-12-1`
- `composer.json`: Punkt-Schreibweise `JJJJ.MM.X` (z. B. `2026.11.1`), muss zum Tag passen
- Nach jedem abgeschlossenen Bugfix oder Feature wird `X` erhöht; im neuen Monat beginnt `X` wieder bei 1
- Vor jedem Tag die `composer.json` anpassen (siehe `CICD-Actions.md`)

---

## Projektstruktur (Soll-Zustand nach Phase 1)

```
~/Entwicklungsumgebung/Forgejou/SW-Plugins/wsc_swplugin_walkeros/   ← Plugin-Quellcode
~/Entwicklungsumgebung/ddev/sw6-plugin/                              ← DDEV-Testumgebung
```

```
composer.json                  # wsc/wsc-plugin-sw-walkeros, AGPL-3.0-or-later
src/
  WSCPluginSWWalkerOS.php
  Resources/config/            # services.xml, config.xml
  Resources/views/storefront/  # Block-Erweiterungen (sw_extends)
  Resources/app/storefront/    # JS-Plugin (Add/Remove-to-Cart, Interaktionen), dist wird eingecheckt
  Resources/public/            # walkeros-consent.js (Loader, Glue zu window.wscConsent)
  Resources/snippet/           # de-DE, en-GB, fr-FR
  Service/                     # TaggingSettings, ProductMapper, OrderMapper, CollectorClient
  Subscriber/                  # Zahlungsstatus → Serverweg
  Tagging/                     # AttributeBuilder (Escaping)
  Twig/                        # wsc_elb_* Funktionen
tests/
docs/                          # setup.md, architecture.md, consent.md, events.md, theme.md
.forgejo/workflows/            # CI-Pipeline
```

---

## Deployment ins DDEV

Quellcode wird ausschließlich in diesem Repo editiert und per `rsync` nach DDEV gespiegelt, nie im DDEV bearbeitet:

```
rsync -av --exclude='.git' --exclude='node_modules' /home/csaeum/Entwicklungsumgebung/Forgejou/SW-Plugins/wsc_swplugin_walkeros/ /home/csaeum/Entwicklungsumgebung/ddev/sw6-plugin/custom/plugins/wsc_swplugin_walkeros/
cd /home/csaeum/Entwicklungsumgebung/ddev/sw6-plugin && ddev exec bin/console cache:clear
```

Danach auf Bestätigung warten. Erlaubte DDEV-Befehle: `ddev logs`, `ddev describe`, `bin/console cache:clear`,
`plugin:refresh`, `plugin:install --activate WSCPluginSWWalkerOS`, `plugin:update`, `database:migrate --all`.
Build-Artefakte (`src/Resources/app/storefront/dist/`) nach dem Build ins Repo zurückkopieren.

---

## Dokumentation im Repository

| Datei | Inhalt | Status |
|---|---|---|
| `Projekt.md` | diese Datei – Zweck, Eckdaten, Phasen, Entscheidungen | **vorhanden** |
| `AGENTS.md` / `CLAUDE.md` | Verweis auf globale Regeln und Projektdateien | **vorhanden** |
| `STATUS.md` | Übergabe: Stand, nächster Schritt, Stolperfallen | **vorhanden** |
| `CICD-Actions.md` | CI/CD-Pipeline | **vorhanden**, `ci.yml` läuft auf dem Runner (Jobs `php`, `js`, `sicherheit`, `build-release`) |
| `README.md` | Zweck, Voraussetzungen, Installation, Konfiguration | **vorhanden** (Entwurf) |
| `docs/architecture.md` | Aufbau und Zusammenspiel | **vorhanden** (Entwurf) |
| `docs/consent.md` | Laden von `walker.js` nach Einwilligung | **vorhanden** (Entwurf) |
| `docs/events.md` | Event-Katalog Shopware | **vorhanden** (Entwurf) |
| `docs/setup.md` | DDEV und Einbindung | **vorhanden** (Entwurf) |
| `docs/theme.md` | Anleitung für Theme-Entwickler | **vorhanden** (Entwurf) |
| `docs/testmatrix.md` | Testmatrix für den Release, Datenschutz-Check | **vorhanden**, Echtlauf vom 2026-11-30, Reste offen |

Entscheidungen werden **mit Begründung** festgehalten, offene Schritte im jeweiligen Issue – nicht in dieser Datei.
Den lebenden Projektstand liefert immer `STATUS.md`.
