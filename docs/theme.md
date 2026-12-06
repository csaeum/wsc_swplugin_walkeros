# Anleitung für Theme-Entwickler (Entwurf)

Wird in Phase 2/3 mit den echten Block- und Funktionsnamen gefüllt. Block-Namen der Shopware-Templates sind
**noch nicht gegen die Version des DDEV geprüft**.

## Grundprinzip

- Das Plugin ergänzt Storefront-Templates über Blöcke und gibt Attribute nur aus, wenn Tagging für den Verkaufskanal
  eingeschaltet ist. Ausgeschaltet ist das HTML identisch mit dem ohne Plugin.
- Ein Theme kann gezielt abweichen: **vorhandene `data-elb*`-Attribute werden nie überschrieben.**
- Escaping von Werten übernehmen die Twig-Funktionen (`wsc_elb_*`), nicht das Theme.

## Twig-Funktionen (umgesetzt, #3)

Alle Funktionen geben nichts aus, wenn das Tagging für den Verkaufskanal aus ist. Ungültige Eingaben werden im Log vermerkt und
ergeben ebenfalls nichts (die Storefront bricht nie wegen des Taggings). Werte werden für die walkerOS-Syntax (`;`, `'`, `\`) und für HTML
geschützt, deshalb in Templates **ohne** `|escape`. Wird das Ergebnis erst mit `{% set %}` gespeichert, geht die HTML-Markierung verloren.
Dann nicht `|raw` verwenden (Semgrep blockiert unquotierte Attribute in der CI), sondern `wsc_elb_globals_value()` in ein selbst
quotiertes Attribut schreiben und Twig escapen lassen.

| Funktion | Ausgabe | Beispiel |
|---|---|---|
| `wsc_elb_globals({…})` | `data-elbglobals="…"` | siehe `views/storefront/base.html.twig` |
| `wsc_elb_globals_value({…})` | nur der Wert, ohne HTML-Escaping | `<div hidden data-elbglobals="{{ wsc_elb_globals_value({…}) }}">` |
| `wsc_elb_context({…})` | `data-elbcontext="…"` | `<ul {{ wsc_elb_context({ list: 'category' }) }}>` |
| `wsc_elb_entity('product', {…})` | `data-elb="product" data-elb-product="…"` | `<div {{ wsc_elb_entity('product', { id: product.productNumber }) }}>` |
| `wsc_elb_action('click:add')` | `data-elbaction="click:add"` | `<button {{ wsc_elb_action('click:add') }}>` |
| `wsc_elb_value({…})` | nur der Wert (für `data-elb-ENTITY`, `data-elbcontext`), Twig escaped | `data-elb-product="{{ wsc_elb_value({ id: 'A-1' }) }}"` |
| `wsc_elb_event('product_click')` | `true`, wenn Tagging und Ereignis an sind | `{% if wsc_elb_event('product_view') %}` |
| `wsc_elb_page_type(activeRoute)` | Seitentyp als Text | `product` |
| `wsc_elb_walker_url()` | Adresse von walker.js, intern für den Loader | |

Schlüssel und Entitäten: Buchstaben, Ziffern, `_` und `-`. Werte: Text, Zahl (Punkt, keine Tausendertrenner), Wahrheitswert oder Liste. Verschachtelte
Arrays sind nicht erlaubt. Aktionen: `load`, `click`, `impression`, `visible`, `hover`, `submit`, `scroll(n)`, `wait(ms)`, `pulse(ms)`, optional mit `:aktion`.

## Produktbox und Seiten (#4)

Das Plugin erweitert `box-standard`, `box-minimal` und `box-image` (Block `component_product_box`) um einen Container
`<div class="h-100" data-wsc-elb-click='{…Produktdaten als JSON…}'>`. `walkeros-cart.js` sendet `product click`, wenn ein **Link** in diesem
Container angeklickt wird; ein Klick auf „In den Warenkorb“ oder den Merkzettel zählt nicht. **Bitte im Theme gegenprüfen:** Der zusätzliche
Container kann das Layout beeinflussen (Kartenhöhe). Ein Theme, das die Box überschreibt, ruft `{{ parent() }}` auf oder setzt das Attribut selbst.
`product view`, `list view` und `search view` stehen als versteckte Elemente im Block `base_body_script` (`base.html.twig`).

## Warenkorb (#5)

Das Plugin erweitert `buy-widget-form`, `component/product/card/action`, `line-item/element/remove` (jeweils der Block `…redirect…` innerhalb des
Formulars) um ein verstecktes Feld ohne Namen (wird nicht mitgeschickt), dazu Warenkorbseite und Offcanvas um ein verstecktes
Element mit den Warenkorbdaten. Themes, die diese Blöcke überschreiben, brauchen `{{ parent() }}`, sonst entfällt das Event.

## Checkout und Bestellung (#6)

Das Plugin erweitert `page/checkout/confirm/index.html.twig` (Block `page_checkout_confirm_hidden_line_items_information`) und
`page/checkout/finish/index.html.twig` (Block `page_checkout_finish`) um ein verstecktes Element mit den Bestelldaten. „Zur Kasse“ wird über
die Klasse `begin-checkout-btn` erkannt, Zahl- und Versandart über `input[name=paymentMethodId|shippingMethodId]`. Themes, die diese Blöcke
überschreiben, brauchen `{{ parent() }}`; Themes, die Klasse oder Feldnamen ändern, verlieren `cart checkout` bzw. `checkout step`.

## Consent-Loader

Der Loader wird vom Plugin selbst im `<head>` ausgegeben, **nach** dem Cookie-Plugin. Das Theme muss ihn nicht einbinden,
darf aber den Block `layout_head_javascript_tracking` nicht ohne `{{ parent() }}` überschreiben.
