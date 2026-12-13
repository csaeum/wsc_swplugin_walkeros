# Event-Katalog (Entwurf)

Einzige Quelle für Event-Namen und Felder dieses Plugins. Namen und Felder sind **identisch zum Sulu-Katalog**
(`wsc_sulubundle_walkeros/docs/events.md`, Abschnitt „Shop-Events"), damit der Stack (`Docker-Stacks/analytics-walkeros`)
ein Mapping je Ziel hat. Abweichungen werden im Sulu-Katalog entschieden und hier nachgezogen.

Status: ⏳ geplant, ✅ umgesetzt.

**Abgleich mit dem Stack (2026-11-22, `Docker-Stacks/analytics-walkeros`, `web/flow.web.json`):** Der Stack mappt für GA4
`product view/click/add/remove`, `list view`, `cart view/checkout`, `order start/complete`, `checkout step`, `search view`,
dazu die Inhalts-Events. Für Meta `product view/add`, `order start/complete`, `checkout step`; für Pinterest
`product view/add`, `list view`, `order complete`. **Nicht gemappt:** `product impression`. Das Plugin nutzt deshalb die
Namen des Stacks (`search view`, nicht `search`) und plant `product impression` nur als optionales Event, sobald der Stack
es mappt (eigenes Issue dort).

## Automatisch

| Event | Auslöser | Status |
|---|---|---|
| `page view` | jeder Seitenaufruf mit `globals` (`walker.js`, kein Schalter) | ✅ globals (#3), Event durch `walker.js` |

## Globals (`data-elbglobals`, #3)

Ein verstecktes Element am Body-Ende (`<div hidden data-elbglobals="…">`, Block `base_body_script`). Jedes Event trägt diese Werte.
Nur Werte ohne Personenbezug, identisch für alle Besucher mit demselben Verkaufskanal, derselben Sprache und Währung (HTTP-Cache-tauglich).

| Global | Quelle | Beispiel |
|---|---|---|
| `sales_channel` | Name des Verkaufskanals | `Storefront` |
| `language` | Locale der Seite | `de-DE` |
| `currency` | ISO-Code der Kontext-Währung | `EUR` |
| `pagetype` | aus der Route: `home`, `category`, `landing`, `product`, `search`, `cart`, `checkout`, `finish`, `account`, `other` | `product` |
| `price_basis` | Steuermodus des Kontexts: `gross`, `net`, `tax-free` | `gross` |

**Preisbasis (entschieden 2026-11-22):** Shopware zeigt Preise je Kundengruppe brutto oder netto. Das Plugin sendet die Beträge
**so, wie der Kunde sie sieht**, und `price_basis` sagt dazu, ob brutto oder netto. Damit bleibt der Wert konsistent zur Anzeige, der Stack kann Netto
erkennen. Das weicht bewusst vom Sulu-Katalog ab („immer brutto“): Eine Umrechnung für Netto-Kundengruppen (B2B) ist nicht geplant. Im Stack gilt: ist `price_basis` nicht `gross`, sind die Beträge netto.

## Liste (`list`) bei `product click`

`product click` trägt das Feld `list`: die Liste, in der die Produktbox steht. Das JS (`walkeros-cart.js`) bestimmt sie beim Klick aus dem
umgebenden Storefront-Element, es braucht keine Änderung im Theme:

| `list` | Ort |
|---|---|
| `category` | Produktliste einer Kategorie (jede Listing-Seite außer der Suche) |
| `search` | Produktliste der Suchergebnisseite (Pfad enthält `search`) |
| `cross_selling` | Cross-Selling der Produktseite (`.product-detail-cross-selling`) |
| `slider` | Produkt-Slider (`.product-slider`, z. B. in Erlebniswelten) |

Steht die Box in keinem dieser Elemente (z. B. ein eigenes Theme-Element), entfällt das Feld. Ein Theme mit anderen CSS-Klassen kann
`data-elbcontext` nicht ersetzen, weil `product click` über `elb()` läuft; es muss dann die Klassen der Tabelle verwenden.
Die Twig-Funktion `wsc_elb_context()` (`data-elbcontext`) bleibt für eigene `data-elb`-Elemente im Theme.

## Shop-Events

Jedes Ereignis hat in der Plugin-Konfiguration einen Schalter (Karte „Ereignisse“, Standard an, wirkt nur bei aktivem Tagging).
Produktfelder (#4): `id` (Artikelnummer), `name`, `price` (Einzelpreis wie angezeigt, siehe Preisbasis), `currency`, `brand`
(Hersteller), `variant` (Code der Variante, nur bei Varianten), `position` und `list` (nur `product click`, Position ab 1, Liste siehe unten). Leere Felder entfallen.
**Nicht umgesetzt:** `category` (braucht Breadcrumb-Logik), Variantenwechsel
(Shopware lädt die Seite neu, also entsteht ein neues `product view`; im Browser noch nicht geprüft).

| Schalter | Event | Auslöser | Felder | Weg | Status |
|---|---|---|---|---|---|
| `product_view` | `product view` | Produktseite beim Laden | Produkt | Twig | ✅ #4 |
| `list_view` | `list view` | Kategorieseite beim Laden | `name` | Twig | ✅ #4 |
| `search` | `search view` | Suchergebnisseite beim Laden | `term`, `hits` | Twig | ✅ #4 |
| `product_impression` | `product impression` | Produktbox in Liste, Suche oder Slider zur Hälfte sichtbar, einmal je Box und Seite (auch nachgeladene Boxen) | Produkt, `position`, `list` | Twig (Daten) + JS | ✅ #29 |
| `product_click` | `product click` | Klick auf einen Link der Produktbox (nicht auf Warenkorb- oder Merkzettel-Knopf) | Produkt, `position`, `list` | Twig (Daten) + JS | ✅ #4 |
| `cart_add` | `product add` | In den Warenkorb (Detailseite und Produktbox) | Produkt, `quantity` | JS | ✅ #5 |
| `cart_remove` | `product remove` | Position entfernt (Warenkorbseite und Offcanvas) | Produkt, `quantity` | JS | ✅ #5 |
| `cart_view` | `cart view` | Warenkorbseite beim Laden und beim Öffnen des Offcanvas | `value`, `currency`, Positionen (verschachtelt) | JS | ✅ #5 |
| `login` | `user login` | Erste Seite nach erfolgreicher Anmeldung, einmal | `method` (`password`) | Twig (Session) | ✅ #26 |
| `sign_up` | `user signup` | Erste Seite nach erfolgreicher Registrierung, einmal | `method` (`password`) | Twig (Session) | ✅ #26 |
| `wishlist` | `product wishlist_add` / `product wishlist_remove` | Klick auf das Herz (Produktbox und Detailseite), je nach Zustand vor dem Klick | Produkt | Twig (Daten) + JS | ✅ #27 |
| `checkout_begin` | `cart checkout` | Klick „Zur Kasse" (Warenkorbseite und Offcanvas) | `value`, `currency`, Positionen (verschachtelt) | JS | ✅ #6 |
| `order_start` | `order start` | Bestätigungsseite beim Laden | `value`, `shipping`, `currency`, Positionen | JS | ✅ #6 |
| `checkout_step` | `checkout step` | Versandart (`shipping`) bzw. Zahlart (`payment`) gewählt | `step`, `method` (Code), `value`, `currency`, Positionen | JS | ✅ #6 |
| `order_complete` | `order complete` | Danke-Seite, einmal pro Bestellnummer und Browser | `id`, `value`, `tax`, `shipping`, `currency`, `coupon`, Positionen | JS | ✅ #6 |
| `order_complete_server` | `order complete` | Bestellabschluss, sofort und unabhängig vom Zahlungsstatus (#10) | wie oben, `id` als Text, zusätzlich `discount` (Rabatt als Betrag) und je Position `category` (Hauptkategorie des Kanals, sonst die erste zugewiesene Kategorie im Navigationsbaum des Kanals, #17) | Server | ✅ #6, #10, Details unten |

> Hinweis: Im Shopware-Checkout gibt es keine feste Trennung „erster Schritt / Zahlungsseite" wie in Sylius. Die
> Zuordnung von `order start` und `checkout step` zu den Shopware-Seiten (Cart, Confirm, Finish) ist in Phase 3 festzulegen
> und mit dem Sulu-Katalog abzustimmen.

## Warenkorb (#5)

Add, Entfernen und Offcanvas laufen per AJAX, beim Laden der Seite gibt es kein Element, das `walker.js` lesen könnte. Deshalb legen die
Templates die Daten in versteckte Elemente (`data-wsc-elb-product` in den Formularen, `data-wsc-elb-cart` im Warenkorb) und
`walkeros-cart.js` sendet die Events über `elb()`; der Stub aus `walkeros-consent.js` reiht sie ein, `walker.js` verarbeitet sie nach der Einwilligung.
Das Skript lädt nur, wenn das Tagging an ist und eine `walker.js`-Adresse gesetzt ist.

- **`product add`:** ein Event pro Absenden des Formulars (Capture-Phase, unabhängig davon, ob das Offcanvas danach aufgeht). `quantity` ist die gewählte Menge, ungültige Werte werden zu 1.
- **`product remove`:** Menge der Position.
- **`cart view`:** Summe = Positionen ohne Versand (Zwischensumme der Zusammenfassung, Preisbasis wie angezeigt). Leerer Warenkorb: kein Event. Beim Offcanvas entsteht **jedes Mal** ein Event, wenn es neu geladen wird, also auch nach dem Entfernen einer Position.
- **Mengenänderung im Warenkorb:** wird **nicht** gezählt (Entscheidung 2026-11-28, einfachste Lösung; eine Differenz als `product add`/`remove` kann später folgen).
- **Offen:** Das Entfernen auf der Warenkorbseite lädt die Seite neu. Ob `walker.js` das Event noch senden kann, bevor die Seite wechselt, hängt von dessen Versandweg ab (nur mit echtem `walker.js` prüfbar).

## Checkout und Bestellung (#6)

Die Seiten legen ihre Daten in versteckte Elemente (`data-wsc-elb-cart`, `data-wsc-elb-order`), `walkeros-cart.js` sendet über `elb()`.
Shopware kennt drei Seiten: Warenkorb (`cart`), Bestätigung (`confirm`), Danke-Seite (`finish`). Zuordnung:

- **`cart checkout`:** Klick auf `.begin-checkout-btn` (Warenkorbseite und Offcanvas). Der Seitenwechsel folgt sofort; ob `walker.js` das Event noch sendet, ist nur mit echtem `walker.js` prüfbar.
- **`order start`:** Bestätigungsseite beim Laden. `value` ist die Gesamtsumme inklusive Versand. Shopware lädt die Seite nach jeder Wahl von Zahl- oder Versandart neu; damit das Event nicht jedes Mal erneut entsteht, wird es je Warenkorb-Inhalt (Artikel und Mengen) einmal pro Browser-Sitzung gesendet (`sessionStorage`), die Bestellung hebt die Sperre auf.
- **Aufruf von `elb()`:** `walker.js` 4.9 kennt nur `elb(name, data)` oder `elb({ name, data, nested })`. Weitere Positionsargumente (Trigger, Kontext, `nested`) werden verworfen, deshalb nutzt `walkeros-cart.js` für Events mit Positionen die Objektform.
- **`page view` und die Adresse:** `walker.js` übernimmt bei `page view` die Query der Adresse als `search` (z. B. `?orderId=<UUID>` auf der Danke-Seite, `?search=…`). Das ist `walker.js`, nicht das Plugin; deshalb laden Seiten mit Geheimnis in der URL gar nichts (siehe `testmatrix.md`).
- **`checkout step`:** `change` auf Zahlart oder Versandart der Bestätigungsseite; `method` ist der Code der Methode (`technicalName`, z. B. `shipping_dhl`), fehlt er bei einer Methode eines Fremdanbieters, steht der Name.
- **`order complete`:** Danke-Seite. `tax` ist die Summe der Steuern der Bestellung, `coupon` der Code der ersten Promotion. Über `localStorage` (`wsc-elb-order-<Nummer>`) einmal pro Bestellnummer und Browser; ohne Speicher sendet ein Reload erneut, der Collector dedupliziert über die Bestell-`id`.
- **Bestell-`id`:** Shopware vergibt standardmäßig reine Ziffern (`10000`). `walker.js` macht daraus eine Zahl, führende Nullen gehen verloren. Das Plugin sendet die Nummer unverändert; der Serverweg muss dieselbe Nummer mit derselben Umwandlung senden.

## Serverweg (#6)

`order complete` geht zusätzlich vom Server an den Collector (Pfad `/purchase` des Stacks `analytics-walkeros`), weil Browser-Events
blockiert oder gefälscht werden können. Der Ablauf:

1. **Bestellabschluss** (`CheckoutOrderPlacedEvent`, der Besucher ist noch im Request): `OrderContextRecorder` liest die Einwilligung
   über den `ConsentReader` des Cookie-Plugins (ab 2026.11.7) und speichert sie mit Geräte-Kennung (`elbDeviceId`), Browser-String, IP
   und Klick-Kennungen (`_fbp`, `_fbc`, `_epik`, nur mit Marketing) als Custom Field `wsc_walkeros` an der Bestellung.
   Ohne Einwilligung (Analyse oder Marketing) wird nichts gespeichert und später nichts gesendet.
2. **Sofort danach (#10):** Der Recorder reiht `SendOrderComplete` mit der Bestell-ID in die Message Queue ein, erst nach dem
   Speichern des Kontexts. Der Zahlungsstatus spielt keine Rolle: Vorkasse und Rechnung zählen wie beim früheren Tag Manager sofort.
   Ein Fehler beim Einreihen stört den Bestellabschluss nie.
3. **Handler:** prüft Schalter, gespeicherte Einwilligung und `sentAt`, sendet `POST <Collector>/purchase` mit
   `Authorization: Bearer <Token>` und markiert die Bestellung als gesendet. Bei einer Antwort ohne 2xx wirft er, die Queue wiederholt.
   Nach dem Senden werden Geräte-Kennung, Browser-String, IP und Klick-Kennungen aus dem Custom Field gelöscht, Einwilligung,
   `consentId` und Zeitpunkt bleiben als Nachweis.
4. **Aufräumen (Datensparsamkeit):** Die geplante Aufgabe `wsc_walkeros.cleanup_order_context` (täglich, Shopware-Scheduled-Task) löscht
   dieselben Angaben aus Bestellungen, die nach **30 Tagen** nicht gesendet wurden (Collector oder Worker war so lange nicht verfügbar),
   und setzt `expiredAt`. Einwilligung, `consentId` und Zeitpunkt bleiben. Danach sendet der Serverweg nichts mehr. Die Frist steht
   als `CleanupOrderContextTaskHandler::RETENTION_DAYS` im Code (keine Einstellung). Die Aufgabe läuft über den Scheduled-Task-Runner des Shops
   (`messenger:consume` bzw. `scheduled-task:run`), nach Installation oder Update ist sie registriert.

**Einrichtung (#13):** In der Plugin-Konfiguration je Verkaufskanal „Serverweg: Adresse des Collectors“ (Basisadresse ohne `/purchase`,
z. B. `https://collect.example.com`; https, http nur für localhost, `*.localhost`, `*.test`, `*.ddev.site`; leer: Host der `walker.js`-Adresse)
und „Serverweg: Purchase-Token“ (Passwortfeld, derselbe Wert wie `PURCHASE_TOKEN` im Stack). Als Rückfall, wenn ein Feld leer ist, gelten
die Umgebungsvariablen `WSC_WALKEROS_COLLECTOR_URL` und `WSC_WALKEROS_PURCHASE_TOKEN` (`.env.local`). Ohne Adresse und Token sendet der Serverweg nichts.
Nie in der Administration oder im Repo. Fehlt eines, ist der Serverweg aus. Der Schalter `eventOrderCompleteServer` (Standard an) wirkt
je Verkaufskanal, `serverMeta` und `serverPinterest` (Standard aus) schalten IP und Browser-String für die Conversions-APIs von Meta und
Pinterest zu (nur mit Marketing-Einwilligung).

**Felder:** wie das Browser-Event, aber `id` als **Text** (der Stack lehnt eine Zahl ab) und mit `user` (`device`, `ip`, `userAgent`,
`fbp`, `fbc`, `epik`, je nach Einwilligung) und `consent` (`analytics`, `marketing`, `metaServer`, `pinterestServer`). IP und Browser-String gehen
mit Analyse-Einwilligung mit (Matomo verwirft Hits ohne Browser-String) oder mit Marketing-Einwilligung, wenn Meta oder Pinterest eingeschaltet sind.
`fbp`/`fbc`/`epik` nur mit Marketing.

**Offen:** Der Browser-`walker.js` macht aus `10000` die Zahl 10000, der Server sendet `"10000"`. Ob der Stack beide als dieselbe Bestellung
zählt, ist im Stack zu prüfen (Entdopplung über `data.id`, Stack #1). Bestellungen ohne Cookie-Plugin-Einwilligung senden nichts.

## Felder

Alle Beträge: Zahl mit Punkt in Einheiten, **brutto**, ohne Tausendertrenner und Währungszeichen. Währung als ISO-Code.
Keine personenbezogenen Daten (keine E-Mail, Namen, Adressen, Kundennummern, Gutschein-Freitext).

| Feld | Shopware-Quelle (Vorschlag, zu bestätigen) |
|---|---|
| Produkt: `id` | `productNumber` |
| Produkt: `name` | Produktname (Übersetzung der Kontextsprache) |
| Produkt: `price` | Einzelpreis brutto |
| Produkt: `variant` | Code der Variante (ihre Produktnummer, gleich `id`), nur wenn das Produkt Optionen hat; bei `product view`, `click`, `add`, `remove`, `cart view`, `order *` und im Serverweg |
| Produkt: `category` | Hauptkategorie des Kanals, sonst die zugewiesene Kategorie mit der kleinsten Ebene (bei gleicher Ebene nach Name), bei Varianten die des Elternprodukts (#17). Dieselbe Regel gilt im Browser (#18): `product view`, `product click`, `product impression`, `add to cart`, `product remove`, `cart view`/`cart checkout`, `wishlist` und `order complete` tragen `category`. Quelle ist der Dienst `ProductCategoryResolver`; die Storefront lädt den Kategoriebaum des Kanals einmal je Seitenaufruf (`StorefrontProductCategories`, Twig-Funktion `wsc_elb_category`), keine Abfrage je Produktbox. Ohne passende Kategorie fehlt das Feld |
| Produkt: `quantity` / `position` | Menge / Platz im Listing ab 1 |
| Bestellung: `id` | Bestellnummer (muss ein Nicht-Ziffern-Zeichen enthalten) |
| `value`, `tax`, `shipping` | Bestellsumme, Steuer, Versandkosten |
| `coupon` | Promotion-**Code**, nur wenn gültig |

## Inhalts-Events (#9)

Entscheidung 2026-12-02: alle Inhalts-Events, die walkerOS unterstützt, mit Ausnahme der Sulu-Theme-Regeln
(`cta click`, `teaser click`, `teaser visible`, `share click`), die es in Shopware nicht gibt. Jedes Event hat einen
Schalter in der Karte „Inhalts-Ereignisse“ der Plugin-Konfiguration (Standard an, **`user data` aus**); sie wirken nur
bei aktivem Tagging. Es gibt keine Template-Änderung: die Skripte `walkeros-content.js`, `walkeros-video.js` und
`walkeros-userdata.js` leiten die Events aus Klicks, Scrollen, Zeit und den Antworten der Storefront-Formulare ab und
rufen `elb()` auf. Die Namen und Felder entsprechen dem Sulu-Katalog.

| Schalter | Event | Auslöser | Felder |
|---|---|---|---|
| `file_download` | `file download` | Klick auf Link zu PDF, ZIP, Office, CSV, TXT, EPUB | `name` (Dateiname ohne Query), `type` |
| `link_outbound` | `link outbound` | Klick auf Link zu fremder Domain (`www.` zählt als gleich) | `host` (ohne Pfad und Query) |
| `contact_click` | `contact click` | Klick auf `mailto:` oder `tel:` | `kind` (`mail`/`tel`), **nie** Adresse oder Nummer |
| `accordion_toggle` | `accordion toggle` | Klick auf `<summary>` oder Bootstrap-Collapse-Knopf | `name` (Beschriftung, höchstens 100 Zeichen) |
| `page_scroll` | `page scroll_25/50/75/100` | Scrolltiefe, einmal je Stufe und Seite; Seite ohne Scrollen sendet nichts | Stufe im Aktionsnamen |
| `engagement` | `page engaged_15/30/60` | sichtbare Zeit auf der Seite (ruht bei verstecktem Tab) | Stufe im Aktionsnamen |
| `video` | `video start` / `progress` / `complete` | `<video>`-Datei, YouTube- und Vimeo-Iframe: Start, 25/50/75 Prozent, Ende (Wiederholung zählt neu) | `provider`, `id`, bei `progress` `percent` |
| `form_submit` | `form submit` | Kontakt- oder Widerrufsformular, Antwort der Storefront voll erfolgreich | `form` (`contact`/`revocation`), **keine** Feldinhalte |
| `newsletter_signup` | `newsletter signup` | Newsletter-Formular, Antwort voll erfolgreich | keine |
| `user_data` | `user data` | siehe unten (Opt-in) | `email`, `phone_number` als SHA-256 |

Hinweise:
- `file download` hat Vorrang vor `link outbound`: ein Download von einer fremden Domain zählt als Download.
- `video`: `provider` ist `youtube`, `vimeo` oder `file`; `id` ist die Video-Kennung (YouTube-Playlist: Listen-Kennung,
  Datei: Dateiname ohne Endung). YouTube meldet Ereignisse nur mit `enablejsapi=1`; fehlt es, hängt das Skript es an die
  Adresse des Iframes an (das Iframe lädt dabei neu). Erscheint die Adresse erst nach Einwilligung (Cookie-Plugin), wird der
  Player erst dann verfolgt.
- `form submit` und `newsletter signup` beruhen auf dem Ereignis `onFormResponse` der CMS-Formulare. Formulare ohne dieses
  Ereignis (z. B. Registrierung, Checkout) senden sie nicht. Die Antwort des Shops muss ausschließlich aus Erfolgsmeldungen bestehen.
- Der Stack muss die Namen kennen (`page scroll_25` usw. tragen die Stufe im Aktionsnamen, ein Trigger kann keine Felder mitgeben).

### Enhanced Conversions (`user data`, Opt-in)

Für GA4 und Google Ads, die E-Mail oder Telefonnummer **gehasht** erwarten (Gegenstück zum Sulu-Bundle).

- **Standard aus**, Schalter `user_data` je Verkaufskanal. Das Skript wird nur dann geladen und ist **nur mit
  Marketing-Einwilligung** aktiv (`window.wscConsent`).
- Beim Absenden eines Formulars werden `input[type=email]` und `input[type=tel]` gelesen und normalisiert (E-Mail:
  trimmen, klein; Telefon: nur mit Ländervorwahl, sonst verworfen) und mit SHA-256 gehasht. **Klartext wird nie
  gespeichert oder gesendet und steht nie in einem Attribut.** Nur der Hash liegt bis zu 10 Minuten im `sessionStorage`.
- Gesendet wird `elb('user data', { email, phone_number })` einmal, sobald die Storefront einen Erfolg meldet: Antwort
  eines AJAX-Formulars (Kontakt, Newsletter) oder Danke-Seite einer Bestellung (Marker `data-wsc-elb-order` mit Ereignis
  `complete`). Ohne Erfolg, nach Widerruf der Einwilligung oder nach Ablauf wird nichts gesendet und der Hash gelöscht.
- Der Hash ist **pseudonymisiert, nicht anonym**. Der Betreiber braucht eine Rechtsgrundlage und eine
  Datenschutzerklärung (keine Rechtsberatung).
- Nicht abgedeckt: Formulare, die ohne Seitenwechsel und ohne `onFormResponse` abgeschickt werden. Serverweg: Der Stack
  kann den E-Mail-Hash zur Geräte-Kennung merken und an Meta/Pinterest hängen (wie im Sulu-Bundle, Sache des Stacks).
