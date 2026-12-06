/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

/*
 * Content events for walkerOS (#9): file download, link outbound, contact click, accordion toggle,
 * page scroll_25/50/75/100, page engaged_15/30/60, form submit and newsletter signup.
 *
 * The events are derived from clicks, scrolling and time, so there is nothing to put into the templates;
 * this script sends them through elb() (stub from walkeros-consent.js, walker.js processes the queue after
 * consent). The enabled events come from the script tag (data-events, set by the plugin configuration of the
 * sales channel). No inline JavaScript (CSP without 'unsafe-inline').
 *
 * Privacy: link events carry no path, query, address or number. A mailto: or tel: link sends only its kind,
 * an outbound link only the host.
 */
(function (root) {
    'use strict';

    var FILE_TYPES = ['pdf', 'zip', 'rar', '7z', 'gz', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'odt', 'ods', 'odp', 'epub'];
    var SCROLL_STAGES = [25, 50, 75, 100];
    var ENGAGED_STAGES = [15, 30, 60];

    /** Label of a toggle without line breaks and without unbounded length. */
    function label(text) {
        return String(text || '').replace(/\s+/g, ' ').trim().slice(0, 100);
    }

    function hostOf(hostname) {
        return String(hostname || '').toLowerCase().replace(/^www\./, '');
    }

    function parseUrl(href, base) {
        try {
            return new root.URL(href, base);
        } catch (e) {
            return null;
        }
    }

    /**
     * contact click (mailto:, tel:), file download (known file type) or link outbound (other host).
     *
     * @param {string} href value of the href attribute
     * @param {string} pageUrl address of the current page
     * @param {Object<string, boolean>} enabled switches by event key
     * @returns {{name: string, data: Object}|null}
     */
    function fromLink(href, pageUrl, enabled) {
        var raw = String(href || '').trim();
        var scheme = /^([a-z][a-z0-9+.-]*):/i.exec(raw);
        scheme = scheme ? scheme[1].toLowerCase() : '';

        if (scheme === 'mailto' || scheme === 'tel') {
            return enabled.contact_click ? { name: 'contact click', data: { kind: scheme === 'mailto' ? 'mail' : 'tel' } } : null;
        }

        var url = parseUrl(raw, pageUrl);
        if (!url || (url.protocol !== 'http:' && url.protocol !== 'https:')) {
            return null;
        }

        var segments = url.pathname.split('/');
        var last = segments[segments.length - 1] || '';
        var dot = last.lastIndexOf('.');
        var type = dot > 0 ? last.slice(dot + 1).toLowerCase() : '';
        if (enabled.file_download && FILE_TYPES.indexOf(type) !== -1) {
            var name = last;
            try {
                name = decodeURIComponent(last);
            } catch (e) {
                name = last;
            }

            return { name: 'file download', data: { name: name, type: type } };
        }

        var page = parseUrl(pageUrl, pageUrl);
        if (enabled.link_outbound && page && hostOf(url.hostname) !== hostOf(page.hostname)) {
            return { name: 'link outbound', data: { host: url.hostname.toLowerCase() } };
        }

        return null;
    }

    /**
     * accordion toggle: the label of a summary or of a Bootstrap collapse button.
     *
     * @param {string} text visible text of the element
     * @returns {{name: string, data: Object}|null}
     */
    function fromToggle(text) {
        var name = label(text);

        return name ? { name: 'accordion toggle', data: { name: name } } : null;
    }

    /**
     * Scroll stages reached at the given position that were not sent yet. A page that does not scroll sends none.
     *
     * @param {number} top scroll position
     * @param {number} viewport height of the visible area
     * @param {number} height height of the document
     * @param {Object<number, boolean>} sent stages already sent (is changed)
     * @returns {string[]} action names, e.g. "scroll_25"
     */
    function scrollStages(top, viewport, height, sent) {
        if (!(height > viewport + 1)) {
            return [];
        }
        var percent = (top + viewport) / height * 100;

        return SCROLL_STAGES.filter(function (stage) {
            if (sent[stage] || percent < stage - 0.5) {
                return false;
            }
            sent[stage] = true;

            return true;
        }).map(function (stage) {
            return 'scroll_' + stage;
        });
    }

    /**
     * @param {number} seconds visible time on the page
     * @param {Object<number, boolean>} sent stages already sent (is changed)
     * @returns {string[]} action names, e.g. "engaged_15"
     */
    function engagedStages(seconds, sent) {
        return ENGAGED_STAGES.filter(function (stage) {
            if (sent[stage] || seconds < stage) {
                return false;
            }
            sent[stage] = true;

            return true;
        }).map(function (stage) {
            return 'engaged_' + stage;
        });
    }

    /**
     * form submit / newsletter signup: the CMS forms of the storefront (contact, newsletter, revocation) are sent by
     * AJAX and publish onFormResponse with the answer of the shop (a JSON list of {type, alert}). Only an answer with
     * a success and no error (danger, warning) counts; the newsletter answer also carries an "info" entry. No field contents are sent, only which form it was.
     *
     * @param {string} action action address of the form
     * @param {string} detail answer of the shop (JSON text)
     * @param {Object<string, boolean>} enabled switches by event key
     * @returns {{name: string, data: Object}|null}
     */
    function fromFormResponse(action, detail, enabled) {
        var answer;
        try {
            answer = JSON.parse(detail);
        } catch (e) {
            return null;
        }
        var types = Array.isArray(answer) ? answer.map(function (item) {
            return item && item.type;
        }) : [];
        if (types.indexOf('success') === -1 || types.indexOf('danger') !== -1 || types.indexOf('warning') !== -1) {
            return null;
        }

        var path = String(action || '');
        if (path.indexOf('/form/newsletter') !== -1) {
            return enabled.newsletter_signup ? { name: 'newsletter signup', data: {} } : null;
        }
        var kind = path.indexOf('/form/contact') !== -1 ? 'contact' : (path.indexOf('/form/revocation') !== -1 ? 'revocation' : '');

        return kind && enabled.form_submit ? { name: 'form submit', data: { form: kind } } : null;
    }

    function send(name, data) {
        if (typeof root.elb === 'function') {
            root.elb(name, data || {});
        }
    }

    function init(doc, element) {
        var list = String((element && element.getAttribute('data-events')) || '').split(',');
        var enabled = {};
        list.forEach(function (key) {
            enabled[key.trim()] = true;
        });

        if (enabled.file_download || enabled.link_outbound || enabled.contact_click || enabled.accordion_toggle) {
            doc.addEventListener('click', function (event) {
                var target = event.target;
                if (!target || typeof target.closest !== 'function') {
                    return;
                }
                var anchor = target.closest('a[href]');
                var found = anchor ? fromLink(anchor.getAttribute('href'), root.location.href, enabled) : null;
                if (!found && enabled.accordion_toggle) {
                    var toggle = target.closest('summary, [data-bs-toggle="collapse"]');
                    found = toggle ? fromToggle(toggle.textContent) : null;
                }
                if (found) {
                    send(found.name, found.data);
                }
            }, true);
        }

        if (enabled.form_submit || enabled.newsletter_signup) {
            // Capture phase: the event is sent on the form and does not bubble
            doc.addEventListener('onFormResponse', function (event) {
                var form = event.target;
                var found = form && typeof form.getAttribute === 'function'
                    ? fromFormResponse(form.getAttribute('action'), event.detail, enabled)
                    : null;
                if (found) {
                    send(found.name, found.data);
                }
            }, true);
        }

        if (enabled.page_scroll) {
            var scrolled = {};
            var onScroll = function () {
                var root_ = doc.documentElement;
                var top = root.pageYOffset || root_.scrollTop || 0;
                var height = Math.max(root_.scrollHeight, doc.body ? doc.body.scrollHeight : 0);
                scrollStages(top, root.innerHeight || root_.clientHeight, height, scrolled).forEach(function (action) {
                    send('page ' + action);
                });
            };
            root.addEventListener('scroll', onScroll, { passive: true });
        }

        if (enabled.engagement) {
            var engaged = {};
            var seconds = 0;
            root.setInterval(function () {
                if (doc.visibilityState === 'hidden') {
                    return;
                }
                seconds += 1;
                engagedStages(seconds, engaged).forEach(function (action) {
                    send('page ' + action);
                });
            }, 1000);
        }
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { fromLink: fromLink, fromToggle: fromToggle, fromFormResponse: fromFormResponse, scrollStages: scrollStages, engagedStages: engagedStages };
    } else if (root.document) {
        init(root.document, root.document.currentScript);
    }
})(typeof window !== 'undefined' ? window : globalThis);
