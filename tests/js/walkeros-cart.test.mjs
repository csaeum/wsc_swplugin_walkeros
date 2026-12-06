/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const FILE = new URL('../../src/Resources/public/walkeros-cart.js', import.meta.url);
const { fromForm, fromClick, fromImpression, boxReports, listOf, fromCart, fromCheckout, fromOrder, fromStep, fromWishlist, elbArguments, alreadySent } = createRequire(import.meta.url)(FILE.pathname);

const form = (marker, quantityValue) => ({
    querySelector: (selector) => {
        if (selector === '[data-wsc-elb-product]') {
            return marker;
        }

        return quantityValue === undefined ? null : { value: quantityValue };
    },
});
const marker = (event, data) => ({
    getAttribute: (name) => (name === 'data-wsc-elb-event' ? event : JSON.stringify(data)),
});
const element = (json) => ({ getAttribute: () => json });
const plain = (value) => JSON.parse(JSON.stringify(value));

test('product add: Menge aus dem Formular, leere Felder entfallen', () => {
    const result = fromForm(form(marker('add', { id: 'A-1', name: 'Shirt', price: 19.9, variant: '', brand: null }), '3'));

    assert.deepEqual(plain(result), { name: 'product add', data: { id: 'A-1', name: 'Shirt', price: 19.9, quantity: 3 } });
});

test('product add: ungueltige Menge faellt auf 1 zurueck', () => {
    assert.equal(fromForm(form(marker('add', { id: 'A-1' }), '0')).data.quantity, 1);
    assert.equal(fromForm(form(marker('add', { id: 'A-1' }), 'abc')).data.quantity, 1);
    assert.equal(fromForm(form(marker('add', { id: 'A-1' }))).data.quantity, 1);
});

test('product remove: Menge der Position, nicht aus dem Formular', () => {
    const result = fromForm(form(marker('remove', { id: 'A-1', quantity: 2 }), '9'));

    assert.deepEqual(plain(result), { name: 'product remove', data: { id: 'A-1', quantity: 2 } });
});

test('fromForm: ohne Marker, unbekannte Aktion oder kaputtes JSON kein Event', () => {
    assert.equal(fromForm(form(null)), null);
    assert.equal(fromForm(form(marker('buy', { id: 'A-1' }))), null);
    assert.equal(fromForm(form({ getAttribute: (n) => (n === 'data-wsc-elb-event' ? 'add' : '{kaputt') })), null);
});

test('cart view: Summe, Waehrung und Positionen als verschachtelte Entitaeten', () => {
    const result = fromCart(element(JSON.stringify({
        value: 69.8,
        currency: 'EUR',
        items: [{ id: 'A-1', name: 'Shirt', price: 19.9, quantity: 2, variant: '' }, { id: 'B-2', price: 30 }],
    })));

    assert.deepEqual(plain(result), {
        name: 'cart view',
        data: { value: 69.8, currency: 'EUR' },
        nested: [
            { entity: 'product', data: { id: 'A-1', name: 'Shirt', price: 19.9, quantity: 2 } },
            { entity: 'product', data: { id: 'B-2', price: 30 } },
        ],
    });
    assert.equal(fromCart(element('nope')), null);
});

const order = (data) => element(JSON.stringify(data));

test('cart view: abgeschaltet (view false) sendet nichts, cart checkout bleibt moeglich', () => {
    const json = { value: 9.9, currency: 'EUR', items: [{ id: 'A-1' }], view: false, checkout: true };

    assert.equal(fromCart(element(JSON.stringify(json))), null);
    assert.deepEqual(plain(fromCheckout(element(JSON.stringify(json)))), {
        name: 'cart checkout',
        data: { value: 9.9, currency: 'EUR' },
        nested: [{ entity: 'product', data: { id: 'A-1' } }],
    });
    assert.equal(fromCheckout(element(JSON.stringify({ ...json, checkout: false }))), null);
});

test('order complete: Bestellnummer, Betraege und Positionen, leere Felder entfallen', () => {
    const result = fromOrder(order({
        event: 'complete',
        data: { id: 'SW-10001', value: 29.8, tax: 4.76, shipping: 0, currency: 'EUR', coupon: null },
        items: [{ id: 'A-1', price: 14.9, quantity: 2 }],
    }));

    assert.deepEqual(plain(result), {
        name: 'order complete',
        data: { id: 'SW-10001', value: 29.8, tax: 4.76, shipping: 0, currency: 'EUR' },
        nested: [{ entity: 'product', data: { id: 'A-1', price: 14.9, quantity: 2 } }],
    });
});

test('order start: nur mit Schalter, sonst kein Event; kaputtes JSON kein Event', () => {
    const base = { event: 'start', data: { value: 9.9, currency: 'EUR' }, items: [] };

    assert.equal(fromOrder(order(base)).name, 'order start');
    assert.equal(fromOrder(order({ ...base, start: false })), null);
    assert.equal(fromOrder(element('nope')), null);
    assert.equal(fromOrder(order({ event: 'unknown', data: { id: 'x' } })), null);
});

test('checkout step: Art, Name der Methode aus der Zuordnung, Summe', () => {
    const marker = order({
        event: 'start',
        data: { value: 9.9, currency: 'EUR' },
        items: [],
        payment: { p1: 'Rechnung' },
        shipping: { s1: 'Standard' },
    });

    assert.deepEqual(plain(fromStep(marker, 'payment', 'p1')), {
        name: 'checkout step',
        data: { step: 'payment', method: 'Rechnung', value: 9.9, currency: 'EUR' },
        nested: [],
    });
    assert.equal(fromStep(marker, 'shipping', 's1').data.method, 'Standard');
    assert.equal(fromStep(marker, 'shipping', 'unbekannt').data.method, undefined);
    assert.equal(fromStep(order({ event: 'start', step: false, data: {} }), 'payment', 'p1'), null);
});

test('elb-Aufruf: walker.js 4.9 kennt nur elb(name, data) oder elb({ name, data, nested })', () => {
    assert.deepEqual(plain(elbArguments({ name: 'product add', data: { id: 'A-1' } })), ['product add', { id: 'A-1' }]);

    const nested = [{ entity: 'product', data: { id: 'A-1' } }];
    const args = elbArguments({ name: 'cart view', data: { value: 9.9 }, nested });

    assert.equal(args.length, 1);
    assert.deepEqual(plain(args[0]), { name: 'cart view', data: { value: 9.9 }, nested });
});

const store = () => {
    const map = new Map();

    return { getItem: (k) => (map.has(k) ? map.get(k) : null), setItem: (k, v) => map.set(k, String(v)), removeItem: (k) => map.delete(k) };
};

test('order start: pro Warenkorb-Inhalt einmal je Sitzung, auch wenn die Kassenseite neu laedt', () => {
    const stores = { local: store(), session: store() };
    const start = (items) => order({ event: 'start', data: { value: 9.9, currency: 'EUR' }, items });

    assert.equal(alreadySent(start([{ id: 'A-1', quantity: 1 }]), stores), false);
    assert.equal(alreadySent(start([{ id: 'A-1', quantity: 1 }]), stores), true);
    assert.equal(alreadySent(start([{ id: 'A-1', quantity: 2 }]), stores), false);
});

test('order complete: einmal je Bestellnummer und hebt die Sperre von order start auf', () => {
    const stores = { local: store(), session: store() };
    const items = [{ id: 'A-1', quantity: 1 }];
    const start = order({ event: 'start', data: { value: 9.9 }, items });
    const complete = order({ event: 'complete', data: { id: 'SW-10001' }, items });

    alreadySent(start, stores);
    assert.equal(alreadySent(complete, stores), false);
    assert.equal(alreadySent(complete, stores), true);
    assert.equal(alreadySent(start, stores), false);
});

test('Speicher nicht verfuegbar: es wird gesendet statt verschluckt', () => {
    const broken = { getItem: () => { throw new Error('blocked'); }, setItem: () => { throw new Error('blocked'); }, removeItem: () => { throw new Error('blocked'); } };

    assert.equal(alreadySent(order({ event: 'start', data: { value: 1 }, items: [] }), { local: broken, session: broken }), false);
});

test('product click: Daten der Box, leere Felder entfallen, kaputtes JSON kein Event', () => {
    const result = fromClick(element(JSON.stringify({ id: 'A-1', name: 'Shirt', price: 19.9, currency: 'EUR', brand: 'X', variant: null, position: 2 })));

    assert.deepEqual(plain(result), { name: 'product click', data: { id: 'A-1', name: 'Shirt', price: 19.9, currency: 'EUR', brand: 'X', position: 2 } });
    assert.equal(fromClick(element('nope')), null);
});

const inside = (matching) => ({ closest: (selector) => (matching.some((part) => selector.includes(part)) ? {} : null) });

test('product click: list wird nur angehaengt, wenn bekannt', () => {
    const box = element(JSON.stringify({ id: 'A-1', position: 2 }));

    assert.deepEqual(plain(fromClick(box, 'search')), { name: 'product click', data: { id: 'A-1', position: 2, list: 'search' } });
    assert.deepEqual(plain(fromClick(box, '')), { name: 'product click', data: { id: 'A-1', position: 2 } });
});

test('listOf: Cross-Selling vor Slider, Listing unterscheidet Suche und Kategorie, sonst leer', () => {
    assert.equal(listOf(inside(['product-detail-cross-selling', 'product-slider']), '/Demo/'), 'cross_selling');
    assert.equal(listOf(inside(['product-slider']), '/'), 'slider');
    assert.equal(listOf(inside(['product-listing']), '/search'), 'search');
    assert.equal(listOf(inside(['product-listing']), '/de/search'), 'search');
    assert.equal(listOf(inside(['product-listing']), '/Demo-Kleidung/'), 'category');
    assert.equal(listOf(inside(['product-listing']), '/Research-Kleidung/'), 'category');
    assert.equal(listOf(inside([]), '/'), '');
    assert.equal(listOf(null, '/'), '');
});

const heart = (added, json) => ({
    classList: { contains: (name) => added && name === 'product-wishlist-added' },
    parentElement: { querySelector: () => (json === undefined ? null : { getAttribute: () => json }) },
});

test('wishlist: Klick auf ein leeres Herz meldet add, auf ein volles remove', () => {
    const json = JSON.stringify({ id: 'A-1', name: 'Shirt', price: 19.9, variant: '' });

    assert.deepEqual(plain(fromWishlist(heart(false, json))), { name: 'product wishlist_add', data: { id: 'A-1', name: 'Shirt', price: 19.9 } });
    assert.equal(fromWishlist(heart(true, json)).name, 'product wishlist_remove');
});

test('wishlist: ohne Marker oder mit kaputten Daten kein Ereignis', () => {
    assert.equal(fromWishlist(heart(false, undefined)), null);
    assert.equal(fromWishlist(heart(false, '{kaputt')), null);
});

const box = (events, json) => ({
    getAttribute: (name) => (name === 'data-wsc-elb-events' ? events : json),
});

test('impression: gleiche Daten wie der Klick, Liste und Position bleiben', () => {
    const json = JSON.stringify({ id: 'A-1', name: 'Shirt', price: 19.9, position: 2 });

    assert.deepEqual(plain(fromImpression(box('impression', json), 'category')), { name: 'product impression', data: { id: 'A-1', name: 'Shirt', price: 19.9, position: 2, list: 'category' } });
    assert.equal(fromImpression(box('impression', '{kaputt'), ''), null);
});

test('Box meldet nur, was eingeschaltet ist; ohne Attribut gilt nur der Klick', () => {
    assert.equal(boxReports(box('click impression', '{}'), 'click'), true);
    assert.equal(boxReports(box('impression', '{}'), 'click'), false);
    assert.equal(boxReports(box('click', '{}'), 'impression'), false);
    assert.equal(boxReports(box(null, '{}'), 'click'), true);
    assert.equal(boxReports(box(null, '{}'), 'impression'), false);
});
