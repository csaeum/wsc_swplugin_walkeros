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
import fs from 'node:fs';
import vm from 'node:vm';
import { createRequire } from 'node:module';

const FILE = new URL('../../src/Resources/public/walkeros-consent.js', import.meta.url);
const { decide, withGa4 } = createRequire(import.meta.url)(FILE.pathname);

const state = (categories, services = {}) => ({ categories, services });

test('decide: Marketing allein reicht, Analyse zaehlt nur mit Dienst', () => {
    assert.deepEqual(decide(state({ marketing: true })), { analytics: false, marketing: true, ga4: false, serviceMissing: true });
    assert.equal(decide(state({ analytics: true }, { walkeros: true })).analytics, true);
    assert.equal(decide(state({ analytics: true }, { walkeros: false })).analytics, false);
    assert.equal(decide(state({ analytics: true })).analytics, true, 'fehlender Dienst blockiert nicht');
    assert.equal(decide(state({ analytics: true })).serviceMissing, true);
    assert.deepEqual(decide(null), { analytics: false, marketing: false, ga4: false, serviceMissing: true });
});

/** Objekte aus dem vm-Kontext haben einen anderen Prototyp, strikte Vergleiche brauchen eine Kopie. */
const plain = (value) => JSON.parse(JSON.stringify(value));

/** Fuehrt das Skript in einem Fake-Browser aus und liefert dessen Spuren. */
function run({ wscConsent, walker = 'https://collect.example.com/walker.js', ga4 = null, dataLayer, gtag }) {
    const calls = [];
    const added = [];
    const warnings = [];
    const win = {
        console: { warn: (m) => warnings.push(m) },
        wscConsent,
        dataLayer,
        gtag,
        document: {
            currentScript: { getAttribute: (n) => ({ 'data-walker': walker, 'data-ga4': ga4 })[n] ?? null },
            createElement: () => ({}),
            head: { appendChild: (s) => added.push(s.src) },
        },
    };
    win.window = win;
    vm.runInNewContext(fs.readFileSync(FILE, 'utf8'), win);
    // elb ist ohne walker.js der Stub; Aufrufe stehen in elbLayer
    win.elbLayer?.forEach((c) => calls.push(Array.from(c)));
    return { win, calls, added, warnings };
}

function api() {
    let listener = null;
    return {
        subscribe(fn) { listener = fn; },
        send(s) { listener(s); },
    };
}

test('ohne Entscheidung: nichts laden, kein Consent-Aufruf', () => {
    const a = api();
    const r = run({ wscConsent: a });
    assert.deepEqual(plain(r.added), []);
    assert.deepEqual(r.calls, []);
});

test('Zustimmung Analyse (Dienst ja): laedt walker.js einmal, Consent geht mit', () => {
    const a = api();
    const r = run({ wscConsent: a });
    a.send(state({ analytics: true }, { walkeros: true }));
    a.send(state({ analytics: true }, { walkeros: true }));
    assert.deepEqual(plain(r.added), ['https://collect.example.com/walker.js']);
    assert.deepEqual(plain(r.win.elbLayer.map((c) => c[1])), [
        { analytics: true, marketing: false, ga4: false },
        { analytics: true, marketing: false, ga4: false },
    ]);
});

test('Analyse, aber Dienst abgewaehlt: laedt nicht, Consent false/false', () => {
    const a = api();
    const r = run({ wscConsent: a });
    a.send(state({ analytics: true }, { walkeros: false }));
    assert.deepEqual(plain(r.added), []);
    assert.deepEqual(plain(r.win.elbLayer.map((c) => c[1])), [{ analytics: false, marketing: false, ga4: false }]);
});

test('Widerruf nach dem Laden: neuer Stand erreicht walkerOS, kein zweites Laden', () => {
    const a = api();
    const r = run({ wscConsent: a });
    a.send(state({ marketing: true }));
    a.send(state({ marketing: false }));
    assert.equal(r.added.length, 1);
    assert.deepEqual(plain(r.win.elbLayer.at(-1)[1]), { analytics: false, marketing: false, ga4: false });
});

test('fehlt window.wscConsent: warnt, laedt nichts', () => {
    const r = run({ wscConsent: undefined });
    assert.deepEqual(plain(r.added), []);
    assert.equal(r.warnings.length, 1);
});

test('fehlt data-walker: tut nichts', () => {
    const r = run({ wscConsent: api(), walker: null });
    assert.deepEqual(plain(r.added), []);
    assert.equal(r.win.elbLayer, undefined);
});

test('fehlender Dienst im Banner: warnt genau einmal', () => {
    const a = api();
    const r = run({ wscConsent: a });
    a.send(state({ analytics: true }));
    a.send(state({ analytics: true }));
    assert.equal(r.warnings.length, 1);
});

test('GA4: ID geht an die walker.js-Adresse, ga4 nur mit Analyse', () => {
    const a = api();
    const r = run({ wscConsent: a, ga4: 'G-WSCTEST01' });
    a.send(state({ marketing: true }));
    a.send(state({ analytics: true, marketing: true }));
    a.send(state({ marketing: true }));
    assert.deepEqual(plain(r.added), ['https://collect.example.com/walker.js?ga4=G-WSCTEST01']);
    assert.deepEqual(plain(r.win.elbLayer.map((c) => c[1].ga4)), [false, true, false]);
});

test('GA4: Dienst googleanalytics4 oder walkeros abgewaehlt heisst ga4 false', () => {
    const a = api();
    const r = run({ wscConsent: a, ga4: 'G-WSCTEST01' });
    a.send(state({ analytics: true }, { walkeros: true, googleanalytics4: false }));
    a.send(state({ analytics: true, marketing: true }, { walkeros: false, googleanalytics4: true }));
    a.send(state({ analytics: true }, { walkeros: true, googleanalytics4: true }));
    assert.deepEqual(plain(r.win.elbLayer.map((c) => c[1].ga4)), [false, false, true]);
});

test('GA4: ohne oder mit ungueltiger ID bleibt die Adresse unveraendert und ga4 false', () => {
    for (const ga4 of [null, '', 'G-abc', 'UA-12345-1', 'G-WSC&x=1']) {
        const a = api();
        const r = run({ wscConsent: a, ga4 });
        a.send(state({ analytics: true }));
        assert.deepEqual(plain(r.added), ['https://collect.example.com/walker.js'], String(ga4));
        assert.equal(r.win.elbLayer[0][1].ga4, false, String(ga4));
    }
});

test('GA4: haengt an vorhandene Parameter an', () => {
    assert.equal(withGa4('/walker.js?v=1', 'G-WSCTEST01'), '/walker.js?v=1&ga4=G-WSCTEST01');
});

/** gtag.js wertet nur arguments-Objekte aus, keine Arrays. */
const commands = (win) => Array.from(win.dataLayer ?? [], (c) => [Object.prototype.toString.call(c), c[0]]);

test('GA4: gtag("js") geht vor walker.js in den dataLayer, auch wenn ein Consent-Mode-Skript gtag schon angelegt hat', () => {
    const dataLayer = [['consent', 'default']];
    const a = api();
    const r = run({ wscConsent: a, ga4: 'G-WSCTEST01', dataLayer, gtag: () => {} });
    a.send(state({ analytics: true }));
    a.send(state({ analytics: true }));
    assert.deepEqual(commands(r.win), [['[object Array]', 'consent'], ['[object Arguments]', 'js']], 'genau einmal, vorhandene Eintraege bleiben');
    assert.equal(Object.prototype.toString.call(r.win.dataLayer[1][1]), '[object Date]');
    assert.equal(r.added.length, 1);
});

test('GA4: gtag("js") steht schon beim Laden mit Marketing da, damit eine spaetere Analyse-Einwilligung wirkt', () => {
    const a = api();
    const r = run({ wscConsent: a, ga4: 'G-WSCTEST01' });
    a.send(state({ marketing: true }));
    assert.deepEqual(commands(r.win), [['[object Arguments]', 'js']]);
});

test('GA4: ohne Einwilligung oder ohne gueltige ID bleibt der dataLayer unberuehrt', () => {
    for (const [ga4, categories] of [['G-WSCTEST01', {}], [null, { analytics: true }], ['UA-12345-1', { analytics: true }]]) {
        const a = api();
        const r = run({ wscConsent: a, ga4 });
        a.send(state(categories));
        assert.equal(r.win.dataLayer, undefined, String(ga4));
    }
});
