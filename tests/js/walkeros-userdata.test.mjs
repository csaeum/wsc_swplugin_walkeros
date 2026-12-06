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
import { createHash } from 'node:crypto';
import { createRequire } from 'node:module';

const FILE = new URL('../../src/Resources/public/walkeros-userdata.js', import.meta.url);
const { sha256, normalizeEmail, normalizePhone, hashForm, successfulAnswer } = createRequire(import.meta.url)(FILE.pathname);
const reference = (text) => createHash('sha256').update(text, 'utf8').digest('hex');

test('sha256 stimmt mit der Referenz ueberein, auch bei Umlauten und langen Texten', () => {
    ['', 'abc', 'max@domain.xx', 'müller@domain.xx', '+4930123456', 'x'.repeat(200), '€'.repeat(40)].forEach((text) => {
        assert.equal(sha256(text), reference(text), text);
    });
});

test('E-Mail: getrimmt und klein geschrieben, ungueltig wird verworfen', () => {
    assert.equal(normalizeEmail('  Max@Domain.XX '), 'max@domain.xx');
    assert.equal(normalizeEmail('kein-email'), '');
    assert.equal(normalizeEmail(''), '');
});

test('Telefon: nur mit Laendervorwahl, sonst verworfen', () => {
    assert.equal(normalizePhone('+49 30 123456'), '+4930123456');
    assert.equal(normalizePhone('0049 30 123456'), '+4930123456');
    assert.equal(normalizePhone('030 123456'), '');
    assert.equal(normalizePhone('+49 1'), '');
});

test('hashForm: nur Hashes, nie Klartext', () => {
    const result = hashForm({ email: 'Max@Domain.XX', phone: '+49 30 123456' });

    assert.deepEqual(Object.keys(result).sort(), ['email', 'phone_number']);
    assert.equal(result.email, reference('max@domain.xx'));
    assert.equal(result.phone_number, reference('+4930123456'));
    assert.deepEqual(hashForm({ email: 'x', phone: '030' }), {});
    assert.ok(!JSON.stringify(result).includes('domain.xx'));
});

test('successfulAnswer: nur eine vollstaendig erfolgreiche Antwort', () => {
    assert.equal(successfulAnswer(JSON.stringify([{ type: 'success', alert: 'x' }])), true);
    assert.equal(successfulAnswer(JSON.stringify([{ type: 'danger' }])), false);
    assert.equal(successfulAnswer(JSON.stringify([{ type: 'success' }, { type: 'info' }])), true);
    assert.equal(successfulAnswer(JSON.stringify([{ type: 'success' }, { type: 'danger' }])), false);
    assert.equal(successfulAnswer('[]'), false);
    assert.equal(successfulAnswer('kaputt'), false);
});
