# Architektur (Entwurf)

```
Storefront-Templates (Plugin-Blöcke) ── data-elb-Attribute
Storefront-JS-Plugin ── elb() für Add/Remove-to-Cart
Cookie-Plugin ── window.wscConsent ── walkeros-consent.js ── walker.js nach Einwilligung
walker.js ── POST https://collect.example.com/collect ── walkerOS-Stack
Bestellabschluss (`CheckoutOrderPlacedEvent`) ── Queue ── Collector (Serverweg, `order complete`)
```

## Grundsätze

- **Keine eigene Einwilligung.** Abhängigkeit nur in eine Richtung: Das Cookie-Plugin kennt dieses Plugin nicht.
- **Blöcke und Twig-Funktionen statt überschriebener Templates** (`sw_extends`, immer `{{ parent() }}`).
- **Standardmäßig aus**, Einstellungen pro Verkaufskanal über SystemConfig.
- **Kein Inline-JavaScript** (CSP ohne `unsafe-inline`); Adressen und Werte stehen in `data-`-Attributen.
- **HTTP-Cache-tauglich:** keine besucherspezifischen Daten in gecachten Templates.

## Geplante Bausteine

| Klasse / Datei | Aufgabe |
|---|---|
| `WSCPluginSWWalkerOS` | Plugin-Klasse |
| `Resources/config/config.xml` | Schalter pro Verkaufskanal (Tagging, je Event, `walker.js`-URL, Collector, Enhanced Conversions) |
| `Service\TaggingSettings` | Reine Logik: Tagging/Event für einen Verkaufskanal an oder aus (SystemConfig, Rangfolge: Verkaufskanal vor global) |
| `Tagging\AttributeBuilder` | Baut `data-elb*`-Attribute, escaped für walkerOS-Syntax und HTML, lehnt ungültige Eingaben ab (Port aus dem Sulu-Bundle) |
| `Service\ProductMapper` / `OrderMapper` | Shopware-Entities → Felder des Event-Katalogs (Brutto, Punkt, `productNumber`) |
| `Twig\WalkerOSExtension` | `wsc_elb_*`-Funktionen für Templates |
| `Resources/views/storefront/**` | Block-Erweiterungen für Produkt, Listing, Warenkorb, Checkout, Danke-Seite |
| `Resources/app/storefront/src/**` | JS-Plugin: Add/Remove-to-Cart (AJAX/Offcanvas) per `elb()` |
| `Resources/public/walkeros-consent.js` | `elb`-Stub, Laden von `walker.js`, Consent-Weitergabe |
| `Server\OrderContextRecorder` | Bestellabschluss → Kontext speichern und `SendOrderComplete` einreihen (Serverweg) |
| `Service\CollectorClient` | POST an den Collector, Bestell-ID zur Deduplizierung |

Namen sind Vorschläge und werden in Phase 1/2 festgelegt.

## Unterschiede zum Sulu-Bundle

| Sulu | Shopware |
|---|---|
| Konfiguration pro Webspace (Doctrine-Entity, Admin-Tab) | SystemConfig pro Verkaufskanal |
| Response-Listener zeichnet Links aus (HTML-Parser) | entfällt: Inhalts-Events kommen aus `walkeros-content.js` (Klick, Scrollen, Zeit), ohne HTML-Parser |
| Shop-Übergang per Token zu Sylius | entfällt (Shop = Storefront) |
| Shop-Events kommen aus Headless-/Sylius-Bundle | Shop-Events kommen aus diesem Plugin |
