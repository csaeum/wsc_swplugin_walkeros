# WSC | WalkerOS (Shopware 6.7)

> **Status: in Planung, noch kein Code.** Siehe `Projekt.md` und `STATUS.md`.

Zeichnet die Shopware-Storefront mit [walkerOS](https://www.walkeros.io/)-Attributen (`data-elb`) aus.
`walker.js` erzeugt daraus Events (Produkt ansehen, In den Warenkorb, Checkout, Bestellung …) und schickt
sie an den walkerOS-Stack, von dort weiter an GA4, Matomo, Meta, Pinterest usw.

Shopware-Gegenstück zum Sulu-Bundle `wsc_sulubundle_walkeros`. Ersetzt `wsc_swplugin_datalayerga4matomo`.

## Voraussetzungen

- Shopware 6.7+, PHP 8.3+
- **`wsc_swplugin_cookieorestbida`** ab 2026.11.4 (Consent Manager, Pflicht; Dienst `walkeros` dem Verkaufskanal zuordnen). Dieses Plugin fragt selbst **keine** Einwilligung ab,
  es liest `window.wscConsent` und lädt `walker.js` erst nach Zustimmung (Analyse oder Marketing).
- Ein erreichbarer walkerOS-Collector (`Docker-Stacks/analytics-walkeros`)

## Installation

Plugin-ZIP aus dem Forgejo-Release nach `custom/plugins/wsc_swplugin_walkeros` entpacken, dann:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate WSCPluginSWWalkerOS
bin/console cache:clear
```

## Konfiguration

Administration → Erweiterungen → Meine Erweiterungen → *WSC | WalkerOS* → Konfigurieren, pro Verkaufskanal
überschreibbar. **Standardmäßig ist alles aus**: ohne Konfiguration bleibt das HTML unverändert.

GA4: je Verkaufskanal ein Feld „GA4-Mess-ID“; GA4 läuft nur nach Einwilligung in Analyse (`docs/consent.md`).

Geplante Einstellungen: Tagging an/aus, Adresse von `walker.js`, je Event ein Schalter, Collector-Adresse und
Token für den Serverweg (Plugin-Feld, Rückfall `.env.local`), Enhanced Conversions (Opt-in).

## Datenschutz

Keine personenbezogenen Daten in Attributen (keine E-Mail, Namen, Adressen, Kundennummern). Beträge brutto als Zahl.
Ohne Einwilligung wird `walker.js` nicht geladen. walkerOS entbindet nicht von der Einwilligung (keine Rechtsberatung).

## Dokumentation

| Datei | Inhalt |
|---|---|
| `Projekt.md` | Zweck, Eckdaten, Phasen, Entscheidungen |
| `STATUS.md` | aktueller Stand |
| `docs/architecture.md` | Aufbau und Zusammenspiel |
| `docs/consent.md` | Laden von `walker.js` nach Einwilligung |
| `docs/events.md` | Event-Katalog |
| `docs/theme.md` | Anleitung für Theme-Entwickler |
| `docs/setup.md` | DDEV-Einbindung |
| `CICD-Actions.md` | Pipeline und Release |

## Lizenz

AGPL-3.0-or-later
