# STATUS – WSC Shopware WalkerOS Plugin

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Pipeline: `CICD-Actions.md`, Event-Katalog: `docs/events.md`, Testmatrix: `docs/testmatrix.md`.

## Aktueller Stand — 2026-12-13

**Aktives Thema:** Release `v2026-12-10`: Browser-Events tragen `category` (#18; Dienste `ProductCategoryResolver`, `StorefrontProductCategories`, Twig-Funktion `wsc_elb_category`), im DDEV geprüft, Live-Test in Matomo nach der Installation offen. In Matomo wirkt sie über `ec_items` bei `cart view`; die Matomo-Produktansicht mit `_pk*` ist Stack #11. Davor `v2026-12-9`: Positions-`category` im Serverweg mit Rückfall auf die zugewiesene Kategorie (#17), live bestätigt mit B-111860 (`itemCategory` gefüllt). Offen: doppelte `product impression` auf der Startseite (#15, im Live-Shop steht der Wrapper doppelt im HTML, lokal nicht). Davor `v2026-12-8`: Plugin-Felder für Collector-Adresse und Token (#13), `source.url` im Event.

**Umfang:**
- Loader `walker.js` nach Einwilligung (`walkeros-consent.js`, `window.wscConsent`), Schalter pro Verkaufskanal und je Ereignis (Standard: aus).
- Tagging: `data-elbglobals`, `product view`, `list view`, `search view`, `product click` (nur Klick auf einen Link der Box, Marker `data-wsc-elb-click`).
- Storefront-JS `walkeros-cart.js`: `product add/remove`, `cart view`, `cart checkout`, `order start` (einmal je Warenkorb und Sitzung), `checkout step`, `order complete` (einmal je Bestellnummer). `elb()` immer in Objektform, wenn Produkte verschachtelt sind (walker.js 4.9).
- Inhalts-Events (#9, PR #20): `file download`, `link outbound`, `contact click`, `accordion toggle`, `page scroll_*`, `page engaged_*`, `video *`, `form submit`, `newsletter signup` (Skripte `walkeros-content.js`, `walkeros-video.js`, je Event ein Schalter) und `user data` (`walkeros-userdata.js`, SHA-256, Opt-in, nur Marketing-Einwilligung). Nicht umgesetzt: `share/cta/teaser`-Regeln des Sulu-Themes. Nur mit Testelementen im Browser geprüft.
- Serverweg: `order complete` sofort beim Bestellabschluss (#10, unabhängig vom Zahlungsstatus) über die Message Queue an `<Collector>/purchase`, mit `discount` und Positions-`category`; Kontext als Custom Field `wsc_walkeros`, Aufräumen nach 30 Tagen (`wsc_walkeros.cleanup_order_context`, täglich).
- Datenschutz: Seiten mit Geheimnis in der URL laden weder `walker.js` noch das Warenkorb-Skript.
- Qualität: CI mit `php`, `js`, `sicherheit`, `build-release`; PHPUnit (116 Tests), PHPStan Level 8, php-cs-fixer, Node-Tests (40).

**Echtlauf 2026-11-30** (lokaler Stack, echte `walker.js` 4.9, Meta-/Pinterest-Attrappen, Matomo): Page, Liste, Produkt, Warenkorb, Checkout, Bestellung, Consent und Widerruf, Serverweg, Netto-Kundengruppe, Gutschein. Ergebnisse und Fehler (Produkte gingen bei `elb()` verloren, `order start` mehrfach, `product click` beim Klick auf „In den Warenkorb“) stehen in `docs/testmatrix.md`; alle sind behoben.

**GA4 (Release `v2026-12-15`):** `v2026-12-14` sendet bei aktivem Google Consent Mode nichts (`gtag('js')` fehlte). GA4 immer mit Consent Mode an testen.
Feld „GA4-Mess-ID“ und Einwilligungsschlüssel `ga4` (`docs/consent.md`, „GA4“).
Offen: Prüfung der Ereignisse in der DebugView mit echter Test-Property.

**Nächster Schritt:**
1. Entschieden (2026-12-02): kein `product impression` (nur `list view`, `product click`), alle Inhalts-Events mit `user data` gehasht als Opt-in, Query in `page view` im Stack lösen (Docker-Stacks #28).
2. Nächstes Release: Version in `composer.json` = Tag, Tag auf `main` setzen, Forgejo-Release und GitHub „Release-Checks“ abwarten.
3. Am 2026-12-05 gesamt mit echter `walker.js` im lokalen Stack `walkeros-swplugin` geprüft (Kaufweg, Serverweg, Einwilligungsfälle, YouTube, Vimeo, Kontakt- und Newsletter-Formular, Entfernen im Offcanvas, Kanal-Schalter, `user data` auf der Danke-Seite), siehe `docs/testmatrix.md`. Mit eingeloggtem Admin und Demo-Varianten (`WSC-DEMO-020`) geprüft: Schalter per Klick, Kanal-Überschreibung, Variantenwechsel, AJAX-Liste; dabei fehlte `variant` bei add/remove/cart/order/Serverweg (behoben). `product click` trägt jetzt `list` (`category`, `search`, `cross_selling`, `slider`), mit echten Listen geprüft. Noch offen: strikte CSP, Scheduled-Task-Runner im Zielshop, echte Matomo-/Meta-/Pinterest-Ziele.
4. Stack (`analytics-walkeros`): Issue #26 (Browser-String-ID gegen Server), #28 (Query in `page view`), Mapping der neuen Inhalts-Events (#29).

**Blocker / Offene Fragen:**
- Dienst `walkeros` im Cookie-Plugin ist erledigt (dort #5). Beim Test der Verkaufskanal-Zuordnung beachten: Default-Deny.
- `walker.js` übernimmt die Query in `page view` (`search`), auch `?orderId=<UUID>`; sichtbar auch in Matomo. Entscheidung: im Stack filtern (Docker-Stacks #28), siehe `docs/events.md`.

## Stolperfallen

- Serverweg: Ohne `source.url` im Event verwirft der Stack den Kauf stumm (keine Matomo-Site auflösbar). Die Adresse kommt aus der Anfrage beim Bestellabschluss (`OrderContext::siteUrl`) und muss zu `MATOMO_SITES` im Stack passen (Schema und Host, ohne `www`, wenn dort so eingetragen).
- Positions-`category` (#17): Hauptkategorie des Kanals, sonst zugewiesene Kategorie im Navigationsbaum (kleinste Ebene, dann Name). Varianten erben die Kategorien des Elternprodukts nur, weil der Handler `setConsiderInheritance(true)` setzt; die Assoziation `parent` lässt sich im Order-Kriterium nicht laden. Im Shop projektleder.de gibt es keine Hauptkategorien.
- Browser-`category` (#18): Der Kategoriebaum des Kanals wird je Seitenaufruf einmal geladen (Obergrenze 2000 Kategorien), plus einmal die Hauptkategorien des Kanals. Bei einem sehr großen Baum prüfen, ob das auf nicht gecachten Seiten spürbar ist.
- `system:config:set` ohne `--json` speichert `"false"` als Text, und `getBool()` macht daraus `true` (siehe `docs/setup.md`).
- `wsc_swplugin_datalayerga4matomo` nicht gleichzeitig aktiv lassen (Doppelbelieferung).
- Bestell-`id` muss ein Nicht-Ziffern-Zeichen enthalten, sonst macht `walker.js` eine Zahl daraus (nur über DOM-Attribute, die JS-Route behält Strings).
- walker.js 4.9 verwirft zusätzliche Positionsargumente bei `elb()`; verschachtelte Produkte nur über `elb({ name, data, nested })`.
- Shopware-HTTP-Cache: keine besucherspezifischen Daten in gecachten Templates.
- php-cs-fixer nur mit `--dry-run --diff` im DDEV, nie `fix` (verändert Dateien dort). Nach einem DDEV-Update ist `/tmp` im Container leer: Prüfwerkzeuge neu installieren (`CICD-Actions.md`, plus `phpunit/phpunit:^11` in `/tmp/unit-tools`). Neue Skripte aus `src/Resources/public/` müssen nach `public/bundles/wscpluginswwalkeros/` kopiert werden.
- Testlauf mit dem Stack: Plugin erlaubt `http` für den Collector nur bei `localhost`, `*.localhost`, `*.test`, `*.ddev.site` (lokal daher Alias `collector.test`).
