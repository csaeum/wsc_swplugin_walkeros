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
 *
 * GA4: a measurement ID in data-ga4 is appended to the walker.js address as ?ga4= (the stack puts it
 * into the script). The key "ga4" switches the GA4 target on: analytics consent, a valid ID and the
 * service "googleanalytics4" not deselected in the banner. With a valid ID the loader also queues
 * gtag('js', date): walkerOS skips it if window.gtag already exists (Google Consent Mode), and gtag.js
 * holds back every hit until it has seen that command.
 */
(function (root) {
    'use strict';

    var SERVICE = 'walkeros';
    var GA4_SERVICE = 'googleanalytics4';

    /**
     * @param {{categories: Object<string, boolean>, services: Object<string, boolean>}|null} state
     * @returns {{analytics: boolean, marketing: boolean, ga4: boolean, serviceMissing: boolean}}
     */
    function decide(state) {
        var categories = (state && state.categories) || {};
        var services = (state && state.services) || {};
        var serviceMissing = !Object.prototype.hasOwnProperty.call(services, SERVICE);

        var analytics = categories.analytics === true && services[SERVICE] !== false;

        return {
            analytics: analytics,
            marketing: categories.marketing === true,
            ga4: analytics && services[GA4_SERVICE] !== false,
            serviceMissing: serviceMissing,
        };
    }

    /**
     * @param {string|null} id
     * @returns {boolean}
     */
    function isGa4Id(id) {
        return typeof id === 'string' && /^G-[A-Z0-9]{4,20}$/.test(id);
    }

    /**
     * Appends the GA4 measurement ID to the walker.js address. Anything that does not look like an ID
     * is ignored, so the parameter never carries free text.
     *
     * @param {string} url
     * @param {string|null} id
     * @returns {string}
     */
    function withGa4(url, id) {
        if (!isGa4Id(id)) {
            return url;
        }

        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'ga4=' + encodeURIComponent(id);
    }

    // Only queues the command, nothing is sent before gtag.js is loaded. gtag.js reads the arguments
    // object, an array would be ignored.
    function startGtag() {
        root.dataLayer = root.dataLayer || [];
        (function () {
            root.dataLayer.push(arguments);
        })('js', new Date());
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

        var ga4 = element.getAttribute('data-ga4');
        var hasGa4 = isGa4Id(ga4);
        walkerUrl = withGa4(walkerUrl, ga4);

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
                ga4: consent.ga4 && hasGa4,
            });

            if (loaded || !(consent.analytics || consent.marketing)) {
                return;
            }
            loaded = true;
            if (hasGa4) {
                startGtag();
            }
            addScript(walkerUrl);
        });
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { decide: decide, withGa4: withGa4 };
    } else if (root.document) {
        init(root.document.currentScript);
    }
})(typeof window !== 'undefined' ? window : globalThis);
