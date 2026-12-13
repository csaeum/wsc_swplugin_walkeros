# Consent und Laden von walker.js (Entwurf)

Dieses Plugin fragt **keine Einwilligung** ab. Es liest den Stand über die JS-Schnittstelle des Cookie-Plugins
(`window.wscConsent`, Version 1, siehe `wsc_swplugin_cookieorestbida/docs/js-api.md`) und lädt `walker.js` erst danach.
Das Cookie-Plugin kennt dieses Plugin nicht.

| Aufgabe | Zuständig |
|---|---|
| Einwilligung einholen, Zustand bereitstellen | `wsc_swplugin_cookieorestbida` |
| Dienst `walkeros` im Banner unter „Analyse" (einzeln abwählbar) | `wsc_swplugin_cookieorestbida` ab 2026.11.3 (#5). Pro Verkaufskanal muss der Dienst zugeordnet werden (Default-Deny) |
| `elb`-Stub, `walker.js` nach Zustimmung laden, Consent weitergeben | dieses Plugin (`walkeros-consent.js`) |
| Attribute am HTML, Storefront-JS | dieses Plugin |

## Ladebedingung (übernommen aus dem Sulu-Bundle, dort Entscheidung #27)

```
analytics = categories.analytics && services.walkeros !== false
marketing = categories.marketing
walker.js laden bei: analytics || marketing
elb('walker consent', { analytics, marketing })  bei jeder Änderung, auch beim Widerruf
```

| Zustand | `walker.js` | Consent an walkerOS |
|---|---|---|
| Marketing erteilt | lädt | `marketing: true`, `analytics` wie Formel |
| Nur Analyse, Dienst `walkeros` zugestimmt | lädt | `analytics: true`, `marketing: false` |
| Nur Analyse, Dienst `walkeros` abgewählt | lädt nicht | beides `false` |
| keins von beiden | lädt nicht | beides `false` |

`!== false` statt `=== true`: Fehlt der Dienst im Banner (Dienst im Verkaufskanal nicht zugeordnet), entscheidet die Kategorie,
mit Warnung in der Konsole.

## Ablauf (umgesetzt, #8)

1. Das Plugin gibt im `<head>` (Block `layout_head_javascript_tracking`, `views/storefront/layout/meta.html.twig`) ein externes
   `<script defer src=".../walkeros-consent.js" data-walker="…">` aus. Kein Inline-JS. `defer` macht die Reihenfolge zum
   Cookie-Plugin egal: das Skript läuft nach dem Parsen, also nach `wsc-consent-api.js`. Die Adresse kommt aus der
   Plugin-Konfiguration (`walkerUrl`, Twig-Funktion `wsc_elb_walker_url()`); ist das Tagging aus oder die Adresse leer
   oder ungültig (`Service\WalkerUrl`), steht nichts im HTML.
2. `walkeros-consent.js` setzt den `elb`-Stub (`window.elbLayer`).
3. `window.wscConsent.subscribe(fn)` liefert den Zustand (auch `reason: 'init'` für wiederkehrende Besucher) und jede Änderung.
4. Bei Zustimmung wird `walker.js` einmal nachgeladen, danach geht jeder neue Zustand per `elb('walker consent', …)` weiter.

Fehlt `window.wscConsent`, warnt das Skript in der Konsole und lädt nichts.

**Noch nicht enthalten** (Sulu hat es, kommt mit eigenen Issues): GA4-Mess-ID, Pixel-IDs, Klick-Cookies, Scroll-Marker, Video- und User-Data-Skripte.

## Serverweg (#6)

Der Serverweg (`order complete` sofort beim Bestellabschluss) hat im Backend keinen Browser-Consent. Das Plugin liest den Stand deshalb **beim
Bestellabschluss**, solange der Besucher noch im Request ist, über den `ConsentReader` des Cookie-Plugins (ab 2026.11.7, siehe dessen
`docs/php-api.md`) und speichert ihn als Custom Field `wsc_walkeros` an der Bestellung. Dieselbe Regel wie im Browser: Analyse = Kategorie
`analytics` und Dienst `walkeros` nicht abgewählt, Marketing = Kategorie `marketing`. Ohne Entscheidung, ohne beides oder ohne Cookie-Plugin
wird nichts gespeichert und **nichts gesendet**. Das Cookie ist nicht fälschungssicher; `consentId` und Zeitpunkt bleiben als Nachweis an der Bestellung.
Ablauf und Felder: `docs/events.md`, Abschnitt „Serverweg“.
