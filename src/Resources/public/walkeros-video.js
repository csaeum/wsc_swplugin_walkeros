/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

/*
 * Video events for walkerOS (#9): "video start", "video progress" (25/50/75 %) and "video complete".
 *
 * The script only calls elb() (stub from walkeros-consent.js). It follows <video> files, YouTube iframes
 * (postMessage, needs enablejsapi=1, added to the address if missing) and Vimeo iframes (postMessage).
 * The templates stay unchanged: provider and id are taken from the address of the player. An embed that
 * only gets its address after consent (cookie plugin) is picked up when the address appears.
 * Sent fields: provider (youtube/vimeo/file), id (video id, for files the file name without extension)
 * and, for progress, percent.
 */
(function (root) {
    'use strict';

    var STEPS = [25, 50, 75];

    /**
     * Keeps the state of one player and decides which events to emit.
     * Pure logic, no DOM: the player adapters feed it.
     */
    function createTracker(data, emit) {
        var started = false;
        var done = {};

        function send(name, extra) {
            var payload = { provider: data.provider, id: data.id };
            if (extra) {
                payload.percent = extra;
            }
            emit('video ' + name, payload);
        }

        return {
            play: function () {
                if (!started) {
                    started = true;
                    send('start');
                }
            },
            progress: function (percent) {
                if (!started || typeof percent !== 'number' || !isFinite(percent)) {
                    return;
                }
                STEPS.forEach(function (step) {
                    if (percent >= step && !done[step]) {
                        done[step] = true;
                        send('progress', step);
                    }
                });
            },
            ended: function () {
                if (started) {
                    send('complete');
                }
                // A replay counts as a new view
                started = false;
                done = {};
            }
        };
    }

    /**
     * Provider and id of a player from its address.
     *
     * @param {string} address src of the iframe or video
     * @param {boolean} isFile true for <video> elements
     * @returns {{provider: string, id: string}|null}
     */
    function describe(address, isFile) {
        var url;
        try {
            url = new URL(String(address || ''), 'https://shop.invalid/');
        } catch (e) {
            return null;
        }
        var host = url.hostname.toLowerCase();
        var parts = url.pathname.split('/').filter(Boolean);

        if (host === 'www.youtube.com' || host === 'www.youtube-nocookie.com') {
            var list = url.searchParams.get('list');
            var id = parts[0] === 'embed' && parts[1] && parts[1] !== 'videoseries' ? parts[1] : (list || '');

            return id ? { provider: 'youtube', id: id } : null;
        }
        if (host === 'player.vimeo.com' && parts[0] === 'video' && parts[1]) {
            return { provider: 'vimeo', id: parts[1] };
        }
        if (isFile && parts.length) {
            var file = parts[parts.length - 1];
            var dot = file.lastIndexOf('.');
            var name = dot > 0 ? file.slice(0, dot) : file;
            try {
                name = decodeURIComponent(name);
            } catch (e) {
                // keep the raw name
            }

            return { provider: 'file', id: name };
        }

        return null;
    }

    /** YouTube only reports player events when the address has enablejsapi=1. */
    function withJsApi(address) {
        try {
            var url = new URL(address, 'https://shop.invalid/');
            if (url.searchParams.get('enablejsapi') === '1') {
                return address;
            }
            url.searchParams.set('enablejsapi', '1');

            return /^https?:/i.test(address) ? url.toString() : address;
        } catch (e) {
            return address;
        }
    }

    function emit(name, data) {
        if (typeof root.elb === 'function') {
            root.elb(name, data);
        }
    }

    function watchFile(video, tracker) {
        video.addEventListener('play', tracker.play);
        video.addEventListener('timeupdate', function () {
            if (video.duration > 0) {
                tracker.progress((video.currentTime / video.duration) * 100);
            }
        });
        video.addEventListener('ended', tracker.ended);
    }

    function parseMessage(raw) {
        if (typeof raw === 'string') {
            try {
                return JSON.parse(raw);
            } catch (e) {
                return null;
            }
        }

        return raw && typeof raw === 'object' ? raw : null;
    }

    function frameOrigin(iframe) {
        try {
            return new URL(iframe.getAttribute('src') || '', root.location.href).origin;
        } catch (e) {
            return '';
        }
    }

    function watchYouTube(iframe, tracker) {
        var origins = ['https://www.youtube.com', 'https://www.youtube-nocookie.com'];
        // infoDelivery sends duration and currentTime in separate messages, so the duration is remembered
        var duration = 0;

        function listen() {
            var origin = frameOrigin(iframe);
            if (iframe.contentWindow && origins.indexOf(origin) !== -1) {
                iframe.contentWindow.postMessage(JSON.stringify({ event: 'listening', id: 1, channel: 'widget' }), origin);
            }
        }

        root.addEventListener('message', function (event) {
            if (event.source !== iframe.contentWindow || origins.indexOf(event.origin) === -1) {
                return;
            }
            var message = parseMessage(event.data);
            if (!message) {
                return;
            }
            var info = message.info || {};
            if (message.event === 'onStateChange') {
                // 1 = playing, 0 = ended
                if (info === 1) {
                    tracker.play();
                } else if (info === 0) {
                    tracker.ended();
                }
            } else if (message.event === 'infoDelivery') {
                if (info.duration > 0) {
                    duration = info.duration;
                }
                if (info.playerState === 1) {
                    tracker.play();
                }
                if (info.playerState === 0) {
                    tracker.ended();
                } else if (duration > 0 && typeof info.currentTime === 'number') {
                    tracker.progress((info.currentTime / duration) * 100);
                }
            }
        });

        iframe.addEventListener('load', listen);
        listen();
    }

    function watchVimeo(iframe, tracker) {
        function subscribe() {
            if (!iframe.contentWindow) {
                return;
            }
            ['play', 'timeupdate', 'playProgress', 'finish'].forEach(function (name) {
                iframe.contentWindow.postMessage(JSON.stringify({ method: 'addEventListener', value: name }), 'https://player.vimeo.com');
            });
        }

        root.addEventListener('message', function (event) {
            if (event.source !== iframe.contentWindow || event.origin !== 'https://player.vimeo.com') {
                return;
            }
            var message = parseMessage(event.data);
            if (!message) {
                return;
            }
            if (message.event === 'ready') {
                subscribe();
            } else if (message.event === 'play') {
                tracker.play();
            } else if ((message.event === 'timeupdate' || message.event === 'playProgress') && message.data) {
                tracker.progress(message.data.percent * 100);
            } else if (message.event === 'finish') {
                tracker.ended();
            }
        });

        iframe.addEventListener('load', subscribe);
        subscribe();
    }

    function attach(element) {
        if (element.getAttribute('data-wsc-video-bound')) {
            return;
        }
        var isVideo = element.tagName === 'VIDEO';
        var address = isVideo ? (element.currentSrc || element.getAttribute('src') || (element.querySelector('source') || { getAttribute: function () { return ''; } }).getAttribute('src')) : element.getAttribute('src');
        var data = describe(address, isVideo);
        if (!data) {
            return;
        }
        // The frame of an embed has no address until consent is given: wait for it
        element.setAttribute('data-wsc-video-bound', '1');
        var tracker = createTracker(data, emit);

        if (isVideo) {
            watchFile(element, tracker);
        } else if (data.provider === 'youtube') {
            var withApi = withJsApi(address);
            if (withApi !== address) {
                element.setAttribute('src', withApi);
            }
            watchYouTube(element, tracker);
        } else if (data.provider === 'vimeo') {
            watchVimeo(element, tracker);
        }
    }

    function scan() {
        Array.prototype.forEach.call(root.document.querySelectorAll('video, iframe[src]'), attach);
    }

    function init() {
        scan();
        if (typeof root.MutationObserver === 'function') {
            new root.MutationObserver(scan).observe(root.document.documentElement, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['src']
            });
        }
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { createTracker: createTracker, describe: describe, withJsApi: withJsApi };
    } else if (root.document) {
        if (root.document.readyState === 'loading') {
            root.document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    }
})(typeof window !== 'undefined' ? window : globalThis);
