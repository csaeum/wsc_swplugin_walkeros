/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

/*
 * Enhanced conversions for walkerOS (#9): e-mail address and phone number from a form are normalized, hashed
 * with SHA-256 and passed on as the event "user data" (fields "email" and "phone_number"). Plain text is never
 * stored or sent, and never put into an attribute.
 *
 * Opt-in: the plugin loads this script only when the switch "user data" of the sales channel is on, and it
 * does nothing without marketing consent (window.wscConsent). It only calls elb().
 *
 * Flow: when a form with an e-mail or phone field is submitted, the hash is computed and kept in sessionStorage
 * (hash only, at most 10 minutes). The event is sent once, when the storefront reports a success: the answer of an
 * AJAX form (contact, newsletter) or the finish page of an order. Without success, after a revocation of the
 * consent or after the time is up, nothing is sent and the hash is removed.
 *
 * A hash is pseudonymised, not anonymous. The operator needs a legal basis and a privacy policy.
 */
(function (root) {
    'use strict';

    var STORAGE_KEY = 'wsc_elb_user_data';
    var MAX_AGE_MS = 10 * 60 * 1000;
    var ORDER_SELECTOR = '[data-wsc-elb-order]';

    var K = [
        0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
        0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
        0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
        0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
        0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
        0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
        0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
        0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2
    ];

    /** UTF-8 bytes of a string, without TextEncoder (kept synchronous and dependency free). */
    function utf8Bytes(text) {
        var bytes = [];
        var encoded = unescape(encodeURIComponent(text));
        for (var i = 0; i < encoded.length; i++) {
            bytes.push(encoded.charCodeAt(i));
        }
        return bytes;
    }

    function rotr(value, bits) {
        return (value >>> bits) | (value << (32 - bits));
    }

    /**
     * SHA-256 as lowercase hex. Synchronous on purpose: a form submit navigates away at once, an
     * asynchronous crypto.subtle call would not finish in time.
     */
    function sha256(text) {
        var bytes = utf8Bytes(text);
        var bitLength = bytes.length * 8;
        bytes.push(0x80);
        while (bytes.length % 64 !== 56) {
            bytes.push(0);
        }
        for (var s = 7; s >= 0; s--) {
            bytes.push(s >= 4 ? 0 : (bitLength >>> (s * 8)) & 0xff);
        }

        var h = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
        var w = new Array(64);

        for (var offset = 0; offset < bytes.length; offset += 64) {
            var i;
            for (i = 0; i < 16; i++) {
                w[i] = (bytes[offset + i * 4] << 24) | (bytes[offset + i * 4 + 1] << 16)
                    | (bytes[offset + i * 4 + 2] << 8) | bytes[offset + i * 4 + 3];
            }
            for (i = 16; i < 64; i++) {
                var s0 = rotr(w[i - 15], 7) ^ rotr(w[i - 15], 18) ^ (w[i - 15] >>> 3);
                var s1 = rotr(w[i - 2], 17) ^ rotr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
                w[i] = (w[i - 16] + s0 + w[i - 7] + s1) | 0;
            }

            var a = h[0], b = h[1], c = h[2], d = h[3], e = h[4], f = h[5], g = h[6], hh = h[7];
            for (i = 0; i < 64; i++) {
                var t1 = (hh + (rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25)) + ((e & f) ^ (~e & g)) + K[i] + w[i]) | 0;
                var t2 = ((rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) | 0;
                hh = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
            }
            h[0] = (h[0] + a) | 0; h[1] = (h[1] + b) | 0; h[2] = (h[2] + c) | 0; h[3] = (h[3] + d) | 0;
            h[4] = (h[4] + e) | 0; h[5] = (h[5] + f) | 0; h[6] = (h[6] + g) | 0; h[7] = (h[7] + hh) | 0;
        }

        return h.map(function (word) {
            return ('00000000' + (word >>> 0).toString(16)).slice(-8);
        }).join('');
    }

    /** E-mail: trimmed and lower case, as Google expects it before hashing. */
    function normalizeEmail(value) {
        var email = String(value || '').trim().toLowerCase();
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ? email : '';
    }

    /**
     * Phone number in international format (+, then digits). A number without country code cannot
     * be matched by Google, so it is dropped instead of hashed.
     */
    function normalizePhone(value) {
        var raw = String(value || '').trim();
        if (raw.indexOf('00') === 0) {
            raw = '+' + raw.slice(2);
        }
        if (raw.charAt(0) !== '+') {
            return '';
        }
        var digits = raw.slice(1).replace(/\D/g, '');
        return digits.length >= 8 && digits.length <= 15 ? '+' + digits : '';
    }

    /** Hashes of the fields found in the form; empty object when there is nothing usable. */
    function hashForm(fields) {
        var result = {};
        var email = normalizeEmail(fields.email);
        var phone = normalizePhone(fields.phone);
        if (email) {
            result.email = sha256(email);
        }
        if (phone) {
            result.phone_number = sha256(phone);
        }
        return result;
    }

    function marketingAllowed() {
        var api = root.wscConsent;
        if (!api) {
            return false;
        }
        try {
            if (typeof api.has === 'function') {
                return api.has('marketing') === true;
            }
            var state = typeof api.get === 'function' ? api.get() : null;
            return !!(state && state.categories && state.categories.marketing === true);
        } catch (error) {
            return false;
        }
    }

    function storage() {
        try {
            return root.sessionStorage;
        } catch (error) {
            return null;
        }
    }

    function remove() {
        var store = storage();
        if (store) {
            try {
                store.removeItem(STORAGE_KEY);
            } catch (error) { /* storage blocked: nothing to remove */ }
        }
    }

    function read() {
        var store = storage();
        if (!store) {
            return null;
        }
        try {
            var entry = JSON.parse(store.getItem(STORAGE_KEY) || 'null');
            if (!entry || typeof entry.t !== 'number' || Date.now() - entry.t > MAX_AGE_MS) {
                remove();
                return null;
            }
            return entry.d && typeof entry.d === 'object' ? entry.d : null;
        } catch (error) {
            remove();
            return null;
        }
    }

    /** The finish page of an order carries the marker of walkeros-cart.js with event "complete". */
    function onOrderComplete(doc) {
        var marker = doc.querySelector(ORDER_SELECTOR);
        if (!marker) {
            return false;
        }
        try {
            return JSON.parse(marker.getAttribute('data-wsc-elb-order')).event === 'complete';
        } catch (error) {
            return false;
        }
    }

    /**
     * True when the answer of an AJAX form (JSON list of {type, alert}) reports a success and no error. The newsletter
     * answer carries an additional "info" entry (privacy note), so "all entries are success" would reject it.
     */
    function successfulAnswer(detail) {
        try {
            var answer = JSON.parse(detail);
            return Array.isArray(answer) && answer.some(function (item) {
                return item && item.type === 'success';
            }) && !answer.some(function (item) {
                return item && (item.type === 'danger' || item.type === 'warning');
            });
        } catch (error) {
            return false;
        }
    }

    function firstValue(form, selector) {
        var inputs = form.querySelectorAll(selector);
        for (var i = 0; i < inputs.length; i++) {
            if (inputs[i].value) {
                return inputs[i].value;
            }
        }
        return '';
    }

    function onSubmit(event) {
        if (!marketingAllowed() || !event.target || typeof event.target.querySelectorAll !== 'function') {
            return;
        }
        var hashes = hashForm({
            email: firstValue(event.target, 'input[type="email"]'),
            phone: firstValue(event.target, 'input[type="tel"], input[name="phone"], input[name$="[phone]"], input[name$="[phoneNumber]"]')
        });
        var store = storage();
        if (store && (hashes.email || hashes.phone_number)) {
            try {
                store.setItem(STORAGE_KEY, JSON.stringify({ t: Date.now(), d: hashes }));
            } catch (error) { /* storage blocked: no enhanced conversion */ }
        }
    }

    /** Sends the event once and removes the hash. Without marketing consent the hash is only removed. */
    function flush() {
        if (typeof root.elb !== 'function') {
            return;
        }
        if (!marketingAllowed()) {
            remove();
            return;
        }
        var hashes = read();
        if (hashes) {
            remove();
            root.elb('user data', hashes);
        }
    }

    function init() {
        var doc = root.document;
        doc.addEventListener('submit', onSubmit, true);
        // The shop publishes onFormResponse on the form (does not bubble), so listen in the capture phase
        doc.addEventListener('onFormResponse', function (event) {
            if (successfulAnswer(event.detail)) {
                flush();
            }
        }, true);

        var check = function () {
            if (onOrderComplete(doc)) {
                flush();
            }
        };
        if (root.wscConsent && typeof root.wscConsent.subscribe === 'function') {
            root.wscConsent.subscribe(check);
        } else {
            check();
        }
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { sha256: sha256, normalizeEmail: normalizeEmail, normalizePhone: normalizePhone, hashForm: hashForm, successfulAnswer: successfulAnswer };
    } else if (root.document) {
        if (root.document.readyState === 'loading') {
            root.document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    }
})(typeof window !== 'undefined' ? window : globalThis);
