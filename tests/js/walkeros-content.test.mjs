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

const FILE = new URL('../../src/Resources/public/walkeros-content.js', import.meta.url);
const { fromLink, fromToggle, fromFormResponse, scrollStages, engagedStages } = createRequire(import.meta.url)(FILE.pathname);

const PAGE = 'https://shop.example.com/Demo/';
const ALL = { file_download: true, link_outbound: true, contact_click: true };
const plain = (value) => JSON.parse(JSON.stringify(value));

test('contact click: nur die Art, nie Adresse oder Nummer', () => {
    assert.deepEqual(plain(fromLink('mailto:max@domain.xx?subject=Hallo', PAGE, ALL)), { name: 'contact click', data: { kind: 'mail' } });
    assert.deepEqual(plain(fromLink('tel:+4912345', PAGE, ALL)), { name: 'contact click', data: { kind: 'tel' } });
    assert.equal(fromLink('mailto:max@domain.xx', PAGE, { ...ALL, contact_click: false }), null);
});

test('file download: Dateiname und Typ, ohne Query', () => {
    assert.deepEqual(plain(fromLink('/media/Preis%20Liste.PDF?token=geheim', PAGE, ALL)), { name: 'file download', data: { name: 'Preis Liste.PDF', type: 'pdf' } });
    assert.equal(fromLink('/media/bild.jpg', PAGE, ALL), null);
    assert.equal(fromLink('/media/a.pdf', PAGE, { ...ALL, file_download: false }), null);
});

test('link outbound: nur der Host, ohne Pfad und Query; eigene Domain und www zaehlen nicht', () => {
    assert.deepEqual(plain(fromLink('https://Partner.example.org/pfad?x=1#a', PAGE, ALL)), { name: 'link outbound', data: { host: 'partner.example.org' } });
    assert.equal(fromLink('https://www.shop.example.com/x', PAGE, ALL), null);
    assert.equal(fromLink('/detail/abc', PAGE, ALL), null);
    assert.equal(fromLink('#anker', PAGE, ALL), null);
    assert.equal(fromLink('javascript:void(0)', PAGE, ALL), null);
    assert.equal(fromLink('https://partner.example.org/', PAGE, { ...ALL, link_outbound: false }), null);
});

test('file download auf fremder Domain ist ein Download, kein outbound', () => {
    assert.equal(fromLink('https://cdn.example.org/a.zip', PAGE, ALL).name, 'file download');
});

test('accordion toggle: Beschriftung ohne Umbrueche und begrenzt, leer sendet nichts', () => {
    assert.deepEqual(plain(fromToggle('  Versand\n   und  Zahlung ')), { name: 'accordion toggle', data: { name: 'Versand und Zahlung' } });
    assert.equal(fromToggle('x'.repeat(300)).data.name.length, 100);
    assert.equal(fromToggle('  \n '), null);
});

test('page scroll: jede Stufe einmal, Seite ohne Scrollen sendet nichts', () => {
    const sent = {};

    assert.deepEqual(scrollStages(0, 400, 2000, sent), []);
    assert.deepEqual(scrollStages(100, 400, 2000, sent), ['scroll_25']);
    assert.deepEqual(scrollStages(100, 400, 2000, sent), []);
    assert.deepEqual(scrollStages(1600, 400, 2000, sent), ['scroll_50', 'scroll_75', 'scroll_100']);
    assert.deepEqual(scrollStages(0, 500, 500, {}), []);
});

test('page engaged: 15, 30 und 60 Sekunden je einmal', () => {
    const sent = {};

    assert.deepEqual(engagedStages(14, sent), []);
    assert.deepEqual(engagedStages(15, sent), ['engaged_15']);
    assert.deepEqual(engagedStages(40, sent), ['engaged_30']);
    assert.deepEqual(engagedStages(61, sent), ['engaged_60']);
    assert.deepEqual(engagedStages(99, sent), []);
});

test('form submit und newsletter signup: nur bei voll erfolgreicher Antwort, ohne Feldinhalte', () => {
    const on = { form_submit: true, newsletter_signup: true };
    const ok = JSON.stringify([{ type: 'success', alert: 'Danke Max' }]);

    assert.deepEqual(plain(fromFormResponse('/form/contact', ok, on)), { name: 'form submit', data: { form: 'contact' } });
    assert.deepEqual(plain(fromFormResponse('https://shop.example.com/form/newsletter', ok, on)), { name: 'newsletter signup', data: {} });
    assert.equal(fromFormResponse('/form/contact', JSON.stringify([{ type: 'danger', alert: 'x' }]), on), null);
    assert.equal(fromFormResponse('/form/contact', JSON.stringify([{ type: 'success' }, { type: 'danger' }]), on), null);
    assert.equal(fromFormResponse('/form/newsletter', JSON.stringify([{ type: 'success' }, { type: 'info' }]), on).name, 'newsletter signup');
    assert.equal(fromFormResponse('/form/contact', '[]', on), null);
    assert.equal(fromFormResponse('/form/contact', 'kaputt', on), null);
    assert.equal(fromFormResponse('/andere', ok, on), null);
    assert.equal(fromFormResponse('/form/contact', ok, { newsletter_signup: true }), null);
    assert.equal(fromFormResponse('/form/newsletter', ok, { form_submit: true }), null);
});
