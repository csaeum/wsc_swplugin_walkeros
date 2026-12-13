# Testmatrix (Entwurf, #7)

Jede Zeile wird im DDEV (`https://sw6-plugin.ddev.site`) mit dem Cookie-Plugin (ab 2026.11.7) durchgespielt, und zwar dreimal:
**mit Einwilligung**, **ohne Einwilligung** und **nach Widerruf**. Die Einwilligung steuert, ob `walker.js` überhaupt lädt und was
`walker consent` meldet (siehe `consent.md`); die Attribute und die `elb()`-Aufrufe des Plugins entstehen davon unabhängig.

**Wie geprüft wird:** Ohne echten Stack steht ein Stand-in für `walker.js` bereit, der nur den `elbLayer` füllt. Die Spalte „Stand“ nennt, was
tatsächlich belegt ist. **Noch nicht belegt** ist alles, was den echten `walker.js` und den Collector des Stacks braucht (Ziel: GA4/Matomo/Meta/
Pinterest). Dafür fehlt ein Lauf mit dem lokalen Stack (`Docker-Stacks/analytics-walkeros`, wie in der Sulu-Testmatrix).

**Stand 2026-11-30:** Ein Lauf mit dem echten Stack (`Docker-Stacks/analytics-walkeros`, lokal, walkerOS 4.9) und der echten `walker.js` ist durch; Spalten und Zeilen sind entsprechend nachgetragen. Mitgeschnitten wurden die Anfragen vom Browser an den Collector mit einem protokollierenden Proxy, den Serverweg beobachteten Proxy und die Attrappe für Meta/Pinterest.

Stand-Werte: **ok** = geprüft, **offen** = noch nicht geprüft, **Stack** = braucht den echten Stack.

## Gemeinsame Bedingungen

| Prüfung | Erwartung | Stand |
|---|---|---|
| Tagging aus (Standard) | HTML identisch mit dem ohne Plugin, kein `data-elb*`, kein Skript | ok (DDEV, HTML-Vergleich 0 Unterschiede, #3) |
| Erstbesuch ohne Entscheidung | kein `walker.js`-Request, kein `walker consent` mit `true` | ok (DDEV, Stand-in, #8) |
| Ohne Einwilligung (nur notwendig) | `walker.js` nicht geladen, `walker consent` `false`/`false` | ok (DDEV, Stand-in, #8) |
| Nur Analyse, Dienst `walkeros` abgewählt | `walker.js` nicht geladen, auch nach Neuladen | ok (DDEV, Stand-in, #8) |
| Nur Marketing | `walker.js` lädt, `marketing: true` | ok (DDEV, Stand-in, #8) |
| Nach Widerruf | `walker consent` `false`/`false`, kein zweites Laden | ok (DDEV, Stand-in, #8) |
| Ohne Einwilligung, echter Stack | kein Request an die Collector-Subdomain | ok (Stack lokal, 2026-11-30: weder `walker.js` noch `/collect`) |
| Nach Widerruf, echter Stack | keine weiteren Requests | ok (Stack lokal, 2026-11-30: nach „Reject all“ kein Abruf von `walker.js`, kein `POST`) |
| Dienst `walkeros` im Verkaufskanal nicht zugeordnet | Kategorie entscheidet, Warnung in der Konsole | ok (Node-Test), Browser **offen** |
| Strenge CSP (ohne `unsafe-inline`) | keine Inline-Skripte, Skripte laden | **offen** |
| Attributwerte | `;`, `'`, `"`, `&`, Umlaute brechen weder HTML noch walkerOS-Syntax | ok (Unit-Tests, DDEV-HTML, Demo-Produkt mit Sonderzeichen) |
| Seiten mit Geheimnis in der URL | Passwort-Reset, Registrierungs-/Newsletter-Bestätigung, Gastbestellung, Gast-Anmeldung, jede Seite mit `hash`/`em`/`deepLinkCode` in der Query: weder `walker.js` noch Warenkorb-Skript | ok (Unit-Tests, DDEV per `curl`, auch bei interner Weiterleitung), Reset/Registrierung/Gast-Anmeldung nur über die Routenliste (ohne Sitzung leiten sie um) |
| Normale Seiten mit Query (Suche, Sortierung) | bleiben getaggt | ok (DDEV per `curl`) |

## Events

| Schalter | Seite | Schritte | Erwartetes Event | Stand |
|---|---|---|---|---|
| (walker.js) | jede Seite | laden | `page view` mit Globals `sales_channel`, `language`, `currency`, `pagetype`, `price_basis` | Globals ok (HTML, #3), Event **Stack** |
| `product_view` | Produktseite | laden | `product view` mit `id`, `name`, `price`, `currency`, `brand`, `variant` | ok (HTML, DDEV, Stand-in); Variantenwechsel **offen** |
| `list_view` | Kategorieseite | laden | `list view` mit `name` | ok (HTML, DDEV) |
| `search` | Suchergebnis | `/search?search=…` | `search view` mit `term`, `hits` | ok (HTML, DDEV) |
| `product_click` | Listing | Produktbox anklicken | `product click` mit Produkt und `position` | ok (DOM-Auflösung, DDEV); echter Klick **Stack** |
| `cart_add` | Detailseite, Produktbox | „In den Warenkorb“, Menge 2 | genau ein `product add` mit `quantity` | Detailseite ok (`elbLayer`, DDEV); Produktbox im Listing **offen** (nur HTML) |
| `cart_remove` | Warenkorbseite, Offcanvas | „Entfernen“ | `product remove` mit Menge | ok (`elbLayer`, DDEV); Verlust beim Seitenwechsel **Stack** |
| `cart_view` | Warenkorbseite, Offcanvas | öffnen | `cart view` mit Summe wie angezeigt und Positionen | ok (`elbLayer`, DDEV) |
| `checkout_begin` | Warenkorb, Offcanvas | „Zur Kasse“ | `cart checkout` | ok (`elbLayer`, DDEV); Verlust beim Seitenwechsel **Stack** |
| `order_start` | Bestätigungsseite | laden | `order start` mit Summe inkl. Versand | ok (`elbLayer`, DDEV, Gast-Bestellung) |
| `checkout_step` | Bestätigungsseite | Zahl-/Versandart wählen | `checkout step` mit `step`, `method` | ok (`elbLayer`, DDEV) |
| `order_complete` | Danke-Seite | Bestellung abschicken, Seite neu laden | ein `order complete`, beim Neuladen keins | ok (`elbLayer`, DDEV); Gutschein (`coupon`) und Netto-Kundengruppe **offen** |
| `order_complete_server` | Server | Zahlung „bezahlt“ | genau eine Anfrage `POST /purchase` mit Token, `id` als Text | ok (Mock-Collector, DDEV, Event von Hand ausgelöst); echter Weg über die `StateMachineRegistry` und Stack **offen** |
| `order_complete_server` | Server | zweites „bezahlt“ (nach #10 kein Auslöser mehr) | keine weitere Anfrage | ok (Unit-Test, `sentAt`) |
| `order_complete_server` | Server | Bestellung aufgeben, Zahlungsstatus „offen“ (Vorkasse) | sofort genau eine Anfrage `POST /purchase`, `discount` und `category` im Event (#10) | ok (DDEV 2026-12-13, Gastbestellung 10065 per Store-API, Vorkasse `open`, Mock-Collector: ein `POST /purchase` mit Token, zweiter Worker-Lauf sendet nichts, Custom Field mit `sentAt` ohne Geräte-Kennung/IP); `discount`/`category` nur per Unit-Test; Live-Test projektleder.de **offen** |
| `order_complete_server` | Server | Bestellung ohne Einwilligung | kein Custom Field, keine Anfrage | ok (DDEV) |
| `order_complete_server` | Server | nach dem Senden | Geräte-Kennung, IP, Browser-String, Klick-Kennungen aus dem Custom Field gelöscht | ok (DDEV) |
| `order_complete_server` | Server | Bestellung 40 Tage alt, nie bezahlt; Aufgabe `wsc_walkeros.cleanup_order_context` | Geräte-Kennung, IP, Browser-String, Klick-Kennungen gelöscht, Einwilligung bleibt, `expiredAt` gesetzt; 5 Tage alte und gesendete Bestellung unberührt; zweiter Lauf ändert nichts | ok (DDEV, `scheduled-task:run-single`) |
| `order_complete_server` | Server | „bezahlt“ nach Ablauf der Frist | nichts gesendet | ok (Unit-Test) |
| `order_complete_server` | Server | Browser-`id` `10000` (Zahl) gegen Server-`id` `"10000"` (Text) | Stack zählt eine Bestellung | **Stack** (Stack #26) |

## Lauf mit echtem Stack und echter `walker.js` (2026-11-30)

Aufbau: Stack lokal (`lokal/lokal.sh`, walkerOS 4.9, Herkunft `https://sw6-plugin.ddev.site`), Shop im DDEV, Meta und Pinterest über die Attrappe `capi-mock`.
Ein protokollierender Proxy vor dem Collector zeigt die vollständigen Events (Browser und `/purchase`).

| Prüfung | Ergebnis |
|---|---|
| `page view`, `list view` | ok: Globals `sales_channel`, `language`, `currency`, `pagetype`, `price_basis` und `consent` an jedem Event. `list view` und `product click` haben **keinen** `list`-Kontext (offen in #3). |
| `product click` → `product view` | ok: das Klick-Event kommt trotz Seitenwechsel an, `product view` mit `id`, `name`, `price`, `currency`, `brand`. |
| `product add`, `cart view`, `cart checkout`, `order start` | ok **nach Fix** (`fix/elb-objektform`): `walker.js` 4.9 verwirft Positionsargumente von `elb()`, die Produkte (`nested`) kamen leer an. Jetzt Objektform. |
| `checkout step` | ok (Zahlart; Versandart im ersten Lauf). Shopware lädt die Kassenseite nach jeder Wahl neu. |
| `order start` bei Neuladen | gefunden: kam bei jedem Neuladen erneut (3× je Kasse). Jetzt einmal je Warenkorb-Inhalt und Sitzung. |
| `order complete` (Browser) | ok: `id` `"10003"` als Text, Beträge, Position; beim Neuladen der Danke-Seite kein zweites Event. |
| Serverweg `/purchase` | ok: Token angenommen, `order complete` mit `user` (Geräte-Kennung, IP, Browser-String) und `consent`, bei den Attrappen Meta `Purchase` und Pinterest `checkout` mit `order_id`; Custom Field danach bereinigt, `sentAt` gesetzt. `serverMeta` und `serverPinterest` damit gegen die Attrappe geprüft. |
| `page view` und Query | `walker.js` übernimmt die Query als `search` (z. B. `?orderId=<UUID>`). Ist `walker.js`-Verhalten; Seiten mit Geheimnis laden nichts. |
| `product click` | gefunden: das Klick-Attribut sass am ganzen Container, auch ein Klick auf „In den Warenkorb“ zählte als Produktklick. Jetzt nur noch Klick auf einen Link der Box (`fix/product-click-nur-links`); im Echtlauf: Warenkorb-Knopf nur `product add`, Produktlink `product click` mit `position`. |
| `product add` aus der Produktbox im Listing | ok (Stack lokal, 2026-11-30): `product add` mit `quantity`, danach `cart view` mit Summe 76,49 € (= 49 + 14,50 + 12,99) und drei Positionen. |
| `product remove` | ok (Stack lokal, 2026-11-30): Warenkorbseite, „Entfernen“ → `product remove` mit `quantity`, danach `cart view` mit neuer Summe; kommt trotz Neuladen der Seite an. |
| Netto-Kundengruppe (`display_gross` aus) | ok (Stack lokal, 2026-11-30): Global `price_basis: net`, `product view` 41,18 € (49 € brutto bei 19 %), `cart view` 53,36 € = 41,18 + 12,18, Preise der Positionen netto. Bestellung in der Netto-Gruppe nicht abgeschickt. |
| Gutschein | ok (Stack lokal, 2026-11-30): Code `TEST10` (10 %), `order complete` mit `coupon: "TEST10"`, `value` 57,15 € (nach Rabatt), `tax` 9,13 €, Positionen mit Einzelpreisen vor Rabatt. |
| Matomo (Ziel im Stack) | ok (Stack lokal, 2026-11-30): Site 12 zeigt die Besuche mit den `page view`-Aufrufen. Die Adresse der Danke-Seite steht mit `?orderId=<UUID>` in Matomo (kommt von `walker.js`, siehe oben). Die Shop-Ereignisse selbst bildet Matomo im Stack nicht ab. |
| Noch nicht im Echtlauf | Variantenwechsel (der Demo-Bestand hat keine Variantenprodukte), Offcanvas-Warenkorb mit „Entfernen“, echte Meta-/Pinterest-APIs, `list`-Kontext (fehlt noch, #3). |

## Inhalts-Events (Lauf 2026-12-02, DDEV, Chrome, `elbLayer`-Warteschlange)

Geprüft mit Testelementen und Testereignissen auf der Startseite, **nicht** mit echtem `walker.js`, Stack oder echten Formularen.

| Event | Ergebnis |
|---|---|
| `file download`, `link outbound`, `contact click`, `accordion toggle` | ok: richtige Felder, interne Links senden nichts, Query und Adresse fehlen |
| `page scroll_25/50/75/100`, `page engaged_15` | ok (Scrollen, 15 Sekunden gewartet; `engaged_30/60` nur per Unit-Test) |
| `video start/progress/complete` | ok mit `<video>`-Datei (Ereignisse von Hand ausgelöst); YouTube und Vimeo **offen** (nur Adress-Erkennung per Unit-Test) |
| `form submit`, `newsletter signup` | ok mit nachgestelltem `onFormResponse` (Erfolg sendet, Fehler nicht); echtes CMS-Formular **offen** (Demo-Shop hat keins) |
| `user data` | ok: nur Hashes im `sessionStorage`, Senden erst bei Erfolg, danach gelöscht, bei Fehler nichts; Danke-Seite (`order complete`) und Fall ohne Marketing-Einwilligung **offen** |
| Schalter `eventUserData` | ok: ohne gespeicherten Wert aus (Unit-Test), per DB eingeschaltet lädt das Skript; Administration per Klick **offen** |

### Nachlauf mit Demo-Testseite (2026-12-05, DDEV, Chrome, `elbLayer`)

Testseite `/wsc-walkeros-test` (Landing Page mit CMS-Layout: Text mit Links, YouTube-Block, Kontakt- und Newsletter-Formular), Aufruf mit Test-Adresse für `walker.js` (nicht erreichbar, daher nur `elbLayer`, **kein** echtes `walker.js`).

| Event | Ergebnis |
|---|---|
| `form submit` (echtes CMS-Kontaktformular) | ok: `{form: contact}`, danach `user data` mit `email` und `phone_number` (nur Hashes) |
| `newsletter signup` (echtes CMS-Formular) | **Fehler gefunden und behoben:** die Antwort enthält `success` **und** `info`; die Prüfung „alle Einträge `success`“ verwarf sie. Jetzt zählt „mindestens ein `success`, kein `danger`/`warning`“. Danach ok |
| `video start/progress/complete` (echtes YouTube, `youtube-nocookie`) | **Fehler gefunden und behoben:** `progress` fehlte, weil YouTube `duration` und `currentTime` in getrennten Nachrichten sendet. Jetzt ok: 25, 50, 75, complete |
| `file download`, `link outbound`, `contact click` | ok auch aus dem CMS-Text |
| `user data`, Telefon | **Fehler gefunden und behoben:** nur `input[type=tel]` wurde gelesen, das Shopware-Kontaktformular nutzt ein Textfeld `phone`. Jetzt auch `name=phone`, `[phone]`, `[phoneNumber]` |
| noch offen | Vimeo, Danke-Seite, Fall ohne Marketing-Einwilligung |

### Lauf mit echter `walker.js` und Stack `walkeros-swplugin` (2026-12-05)

Stack `analytics-walkeros` (Version 4.9.0) als eigene lokale Instanz `walkeros-swplugin` (Ports 18090 Collector, 18091 `walker.js`, Herkunft `https://sw6-plugin.ddev.site`, ohne Matomo/Meta/Pinterest). Start siehe `docs/setup.md`. Die Requests wurden im Browser mitgeschnitten (`fetch`/`sendBeacon`), der Event Logger des Stacks zeigt nur `name`, `data.title` und `timestamp`.

| Prüfung | Ergebnis |
|---|---|
| Collector empfängt `file download`, `link outbound`, `contact click`, `form submit`, `newsletter signup`, `user data`, `page scroll_25/50/75/100`, `page engaged_15` | ok, jedes Event mit den Feldern aus `docs/events.md` |
| `video start`, `progress` 25/50/75, `complete` (echtes YouTube) | ok |
| `consent` im Event | `analytics: true`, `marketing: true` bei erteilter Einwilligung |
| `user data` | nur SHA-256-Hashes (`email`, `phone_number`), kein Klartext |

### Administration und Varianten (2026-12-05, Abend)

Mit eingeloggtem Admin und neuem Demo-Produkt `WSC-DEMO-020` „T-Shirt Polarlicht“ (Größe S/M/L × Farbe Blau/Schwarz, 6 Varianten, `WSC-DEMO-020-<Größe>-<Farbe>`, L kostet 24 statt 20).

| Prüfung | Ergebnis |
|---|---|
| Plugin-Konfiguration im Admin per Klick: Tagging, `walker.js`-Adresse, Einzelschalter (`file download` aus, `user data` an) | ok: gespeichert (`system_config`), Wirkung im HTML (`data-events`, Skripte) |
| Verkaufskanal „Storefront“: „Vererbung trennen“, Video aus | ok: Zeile nur für den Kanal, Video-Skript fehlt im HTML |
| Variantenwechsel (Option anklicken) | ok: Seite lädt neu, `product view` mit neuer `id`, neuem Preis und `variant` |
| **Fehler gefunden und behoben:** `variant` fehlte bei `product add` (Produktseite, Karte), `product remove`, `cart view`, `order start/complete` und im Serverweg | jetzt überall `Blau / L` (Optionen mit „ / “); Unit-Test für den Serverweg |
| AJAX-Liste (Sortierung) | ok: danach `product click` mit `position`, `product add` aus der Karte mit `variant` |
| `list` bei `product click` (neu) | ok mit echten Listen: Kategorie `category`, Suche `search`, Cross-Selling am Hoodie `cross_selling`, Produkt-Slider auf der Testseite `slider` (Demo-Daten dafür angelegt) |
| noch offen | strikte CSP, Scheduled-Task-Runner im Zielshop, echte Matomo-/Meta-/Pinterest-Ziele |

### Gesamtlauf mit echter `walker.js` und Stack (2026-12-05, Nachmittag)

Lokale Prüfungen vorab: PHPUnit 115 Tests, PHPStan Level 8, php-cs-fixer, Node-Tests 38, alle grün.

| Bereich | Ergebnis |
|---|---|
| Kaufweg als Gast (Liste → Produkt → Warenkorb → Checkout → Bestellung) | ok: `list view`, `product click`, `product view`, `product add`, `cart view` (Offcanvas und Seite), `cart checkout`, `order start`, `checkout step` (Zahlart), `order complete`, `page view` je Seite, Felder wie in `docs/events.md` |
| `user data` auf der Danke-Seite | ok: wird nach `order complete` gesendet (nur mit Marketing-Einwilligung) |
| Serverweg `order complete` (Stack `/purchase`, Bearer-Token) | ok: Zahlung über die Admin-API auf „bezahlt“, Queue abgearbeitet, genau ein Server-Event; danach bleiben am Bestell-Custom-Field nur Einwilligungsnachweis und `sentAt` |
| Nur „Analyse“ eingewilligt | ok: `form submit` mit `consent: {analytics: true}`, **kein** `user data` gespeichert oder gesendet |
| „Alle ablehnen“ | ok: nichts wird gesendet |
| Vimeo (`1084537`) | ok: `video start`, `progress` 25. Ein Video mit gesperrter Einbettung zeigt „Problem mit Berechtigungen“ (Video-Einstellung, kein Plugin-Fehler) |
| „Entfernen“ im Offcanvas | ok: `product remove` mit Menge der Position |
| Schalter je Verkaufskanal | ok: Wert des Kanals gewinnt gegen die globale Einstellung (`file_download` und `user_data` aus, Tagging aus: keine Skripte im HTML); per Konsole/API geprüft, **nicht** per Klick in der Administration |
| noch offen | Administration per Klick, strikte CSP, Variantenwechsel und AJAX-Listen (Demo-Daten ohne Varianten), `data-elbcontext` (`list`), Scheduled-Task-Runner im Zielshop, echte Meta-/Pinterest-/Matomo-Ziele |

## Wiederholung und neue Events (2026-12-06, DDEV `sw6-blanko`, echter Stack lokal, Matomo Site 12)

| Event / Prüfung | Ergebnis |
|---|---|
| `search view`, `product view`, `product add` (Detailseite), `product remove`, `cart view` | ok, alle im Collector |
| `product add` aus der Produktbox im Listing | ok: `product add` und danach `cart view` (Offcanvas) |
| Variantenwechsel (Option „XL“ anklicken) | ok: Seite lädt neu, genau ein `product view` mit `id` `SWDEMO10007.4` und `variant` `XL`, `product add`-Marker passend |
| `checkout step` (Versandart, Zahlart) | ok: je Wechsel ein Event |
| `file download`, `link outbound`, `contact click` (Mail, Telefon), `page scroll_*`, `page engaged_15` | ok |
| `user data` mit Marketing-Einwilligung | ok: einmalig, danach ist der Hash aus dem Speicher entfernt (Formular im Browser nachgestellt) |
| `user signup` (neu, #26) | ok: Registrierung meldet genau ein Event, **kein** zusätzliches `user login` |
| `user login` (neu, #26) | ok: erste Seite nach der Anmeldung, einmal |
| `product wishlist_add` / `product wishlist_remove` (neu, #27) | ok, eingeloggt: das Herz unterscheidet nach seinem Zustand; als Gast ändert sich das Herz nicht (Login nötig) |
| `product impression` (neu, #29) | ok: Suchseite mit 8 Boxen, 8 Events, Zurückscrollen sendet nichts erneut |
| Serverweg: `user.language` | ok: im echten Request `language: "de-DE"` neben `device`, `ip`, `userAgent` (Mitschnitt-Listener, Bestellung 10002) |
| Serverweg: Zahlung auf „bezahlt“ | ok mit Datenbank plus Event (Bestellungen 10001 und 10002) und **echt über den Admin-Klick** (Bestellung 10003: State-Machine, Queue, `POST /purchase` an den echten Collector mit 200, `sentAt` gesetzt, Geräte-, IP- und Browser-Angaben danach gelöscht, Matomo-Conversion 19,99 €) |
| Unit-Tests, PHPStan 8, php-cs-fixer, Node-Tests | 122 PHPUnit, 44 Node, alle grün |
| Nicht gewünscht | Erstattung (`refund`) |
| Nur im Zielshop prüfbar, **bewusst im Live-Betrieb** | strikte CSP (#22), Message-Queue-Worker und Scheduled-Task-Runner (#23) |

## Schalter

| Prüfung | Erwartung | Stand |
|---|---|---|
| Jedes Ereignis einzeln ausschalten | Attribut bzw. `elb()`-Aufruf entfällt | ok (Unit-Tests der Schalter), per Klick in der Administration **offen** |
| Überschreibung pro Verkaufskanal | Einstellung des Kanals gewinnt | **offen** (nur Konsole/DB) |
| Serverweg ohne Collector-Adresse und Token (Felder und Umgebung leer) | nichts gespeichert, nichts gesendet | ok (Unit-Tests) |
| Position ohne Hauptkategorie, Variante mit Kategorien am Elternprodukt (#17) | `category` = zugewiesene Kategorie mit kleinster Ebene („Jewelry, Shoes & Kids“, Ebene 4 von 4/5/6) | ok (DDEV 2026-12-13, Bestellung 10070) |
| Browser-Marker mit `category` (#18): Startseite, Produktseite | alle 9 Produktboxen der Startseite (auch die Variante) haben `category` im `data-wsc-elb-click`, die Produktseite im `view`-Marker und im `add`-Marker | ok (DDEV 2026-12-13, Tagging kurz eingeschaltet) |
| Kategoriebaum je Seitenaufruf nur einmal laden (#18) | 25 Produkte lösen je eine Abfrage für Baum und Hauptkategorien aus | ok (Unit-Test) |
| Browser-Events mit `category` im Live-Shop, Matomo `itemCategory` bei view, Impression, Klick, add und Bestellung (#18) | je Event dieselbe Kategorie wie im Serverweg | **offen** (nach Release im Live-Shop) |
| Serverweg mit den Plugin-Feldern `serverCollectorUrl`/`serverPurchaseToken`, ohne Umgebungsvariablen (#13) | Bestellung 10066 (Vorkasse `open`): ein `POST /purchase` mit `Bearer <Feldwert>` nach dem Abarbeiten der Queue | ok (DDEV 2026-12-13, Mock-Collector) |

## Datenschutz-Check (Stand 2026-11-30)

| Prüfung | Ergebnis |
|---|---|
| Attribute und `elb()`-Aufrufe | Nur Produkt-, Warenkorb- und Bestelldaten (Nummer, Beträge, Positionen, Gutscheincode) und Inhalts-Events ohne Personenbezug (Link-Host, Dateiname, Beschriftung, Videokennung). Keine E-Mail, Namen, Adressen, Kundennummern, Formularinhalte (Code-Review der Templates und der Skripte). **Einzige Ausnahme:** `user data` (Opt-in, SHA-256, nur mit Marketing-Einwilligung, nie im Klartext, nie in Attributen; pseudonymisiert, nicht anonym). |
| Server-Event | Keine Namen, E-Mail, Anschrift. `user` enthält Geräte-Kennung, IP, Browser-String und Klick-Kennungen **nur** nach gespeicherter Einwilligung (IP und Browser-String nur mit Analyse bzw. Marketing mit Meta-/Pinterest-Option). |
| Speicherdauer im Shop | Nach dem Senden werden die Angaben gelöscht. Nie bezahlte Bestellungen verlieren sie nach 30 Tagen durch die tägliche Aufgabe `wsc_walkeros.cleanup_order_context` (im DDEV geprüft). Ob der Scheduled-Task-Runner im Zielshop läuft, ist dort zu prüfen. |
| URLs mit persönlichen Parametern | Seiten mit Geheimnis oder Hash der E-Mail-Adresse in der URL laden keinen `walker.js` (siehe oben). Die Danke-Seite trägt `?orderId=<UUID>` (kein Personenbezug, aber ein Bestell-Kennzeichen); sie bleibt getaggt, weil dort `order complete` entsteht. Was `walker.js` bei `page view` aus der Adresse übernimmt, ist mit dem echten `walker.js` zu prüfen. |
| Einwilligungs-Cookie | nicht fälschungssicher (siehe `php-api.md` im Cookie-Plugin); `consentId` und Zeitpunkt bleiben an der Bestellung als Nachweis. |
| Doppelbelieferung | `wsc_swplugin_datalayerga4matomo`, GTM-Container und Theme-Skripte dürfen für dieselben Ziele nicht zusätzlich laufen. Im Testshop ist das Plugin nicht aktiv. Im Zielshop **offen**. |
