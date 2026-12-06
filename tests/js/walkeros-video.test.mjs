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

const FILE = new URL('../../src/Resources/public/walkeros-video.js', import.meta.url);
const { createTracker, describe, withJsApi } = createRequire(import.meta.url)(FILE.pathname);
const plain = (value) => JSON.parse(JSON.stringify(value));

test('describe: Anbieter und Kennung aus der Adresse des Players', () => {
    assert.deepEqual(plain(describe('https://www.youtube-nocookie.com/embed/abc123?rel=0', false)), { provider: 'youtube', id: 'abc123' });
    assert.deepEqual(plain(describe('https://www.youtube.com/embed/videoseries?list=PL1', false)), { provider: 'youtube', id: 'PL1' });
    assert.deepEqual(plain(describe('https://player.vimeo.com/video/987654?h=xyz', false)), { provider: 'vimeo', id: '987654' });
    assert.deepEqual(plain(describe('/media/clip/Mein%20Film.mp4', true)), { provider: 'file', id: 'Mein Film' });
    assert.equal(describe('https://example.org/embed/1', false), null);
    assert.equal(describe('', false), null);
});

test('withJsApi: YouTube meldet Ereignisse nur mit enablejsapi=1', () => {
    assert.match(withJsApi('https://www.youtube.com/embed/abc'), /enablejsapi=1/);
    const gesetzt = 'https://www.youtube.com/embed/abc?enablejsapi=1';

    assert.equal(withJsApi(gesetzt), gesetzt);
});

test('Tracker: start einmal, 25/50/75 je einmal, complete setzt zurueck', () => {
    const events = [];
    const tracker = createTracker({ provider: 'file', id: 'film' }, (name, data) => events.push([name, plain(data)]));

    tracker.progress(30);
    tracker.play();
    tracker.play();
    tracker.progress(30);
    tracker.progress(80);
    tracker.ended();
    tracker.play();

    assert.deepEqual(events.map((e) => e[0]), ['video start', 'video progress', 'video progress', 'video progress', 'video complete', 'video start']);
    assert.deepEqual(events[1][1], { provider: 'file', id: 'film', percent: 25 });
    assert.deepEqual(events.slice(1, 4).map((e) => e[1].percent), [25, 50, 75]);
});
