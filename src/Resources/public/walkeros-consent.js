/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

/*
 * Loads walker.js after consent and passes the consent state on to walkerOS (#8).
 *
 * Rendered as <script defer> with the address in data-walker (no inline JavaScript, works under a CSP
 * without 'unsafe-inline'). window.wscConsent comes from the plugin "WSC | CookieConsent v3".
 *
 * Same rule as the Sulu bundle (decision there: #27): walker.js starts with analytics OR marketing
 * consent. The service "walkeros" is listed under analytics in the banner; if the visitor deselected
 * it there, analytics does not count for walkerOS. A missing service (not assigned to the sales
 * channel) does not block, but warns.
 *
 * elb('walker consent', ...) is called on every state, also with false, so a withdrawal reaches walkerOS.
 */
(function (root) {
    'use strict';

    var SERVICE = 'walkeros';

    /**
     * @param {{categories: Object<string, boolean>, services: Object<string, boolean>}|null} state
     * @returns {{analytics: boolean, marketing: boolean, serviceMissing: boolean}}
     */
    function decide(state) {
        var categories = (state && state.categories) || {};
        var services = (state && state.services) || {};
        var serviceMissing = !Object.prototype.hasOwnProperty.call(services, SERVICE);

        return {
            analytics: categories.analytics === true && services[SERVICE] !== false,
            marketing: categories.marketing === true,
            serviceMissing: serviceMissing,
        };
    }

    function addScript(src) {
        var script = root.document.createElement('script');
        script.async = true;
        script.src = src;
        root.document.head.appendChild(script);
    }

    function init(element) {
        var walkerUrl = element && element.getAttribute('data-walker');
        if (!walkerUrl) {
            return;
        }

        // Stub: calls before walker.js has loaded are queued and replayed by walker.js
        root.elbLayer = root.elbLayer || [];
        root.elb = root.elb || function () {
            root.elbLayer.push(arguments);
        };

        var api = root.wscConsent;
        if (!api || typeof api.subscribe !== 'function') {
            root.console.warn('WSC WalkerOS: window.wscConsent is missing, walker.js is not loaded. Is the plugin "WSC | CookieConsent v3" active?');
            return;
        }

        var loaded = false;
        var warned = false;

        api.subscribe(function (state) {
            var consent = decide(state);
            if (consent.serviceMissing && !warned) {
                warned = true;
                root.console.warn('WSC WalkerOS: the banner has no service "' + SERVICE + '", analytics consent counts for walkerOS. Assign the service to this sales channel in the cookie plugin.');
            }

            root.elb('walker consent', {
                analytics: consent.analytics,
                marketing: consent.marketing,
            });

            if (loaded || !(consent.analytics || consent.marketing)) {
                return;
            }
            loaded = true;
            addScript(walkerUrl);
        });
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { decide: decide };
    } else if (root.document) {
        init(root.document.currentScript);
    }
})(typeof window !== 'undefined' ? window : globalThis);
