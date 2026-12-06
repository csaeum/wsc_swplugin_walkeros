/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

/*
 * Cart events for walkerOS (#5): product add, product remove, cart view.
 *
 * Add to cart, removing a line item and the offcanvas cart run through AJAX, so there is no element
 * on page load that walker.js could read. The templates therefore put the data into hidden elements
 * (data-wsc-elb-product in the forms, data-wsc-elb-cart in the cart) and this script sends the events
 * through elb() (stub from walkeros-consent.js, walker.js processes the queue after consent).
 * No inline JavaScript (CSP without 'unsafe-inline'); the data is the same for every visitor with the
 * same cart, no personal data.
 *
 * Checkout (#6): cart checkout (click on "proceed to checkout"), order start (confirm page), checkout step
 * (payment/shipping method chosen) and order complete (finish page, once per order number per browser).
 *
 * A change of quantity in the cart is not counted (decision in docs/events.md).
 */
(function (root) {
    'use strict';

    function parse(json) {
        try {
            var data = JSON.parse(json);

            return data && typeof data === 'object' && !Array.isArray(data) ? data : null;
        } catch (e) {
            return null;
        }
    }

    /** Drops empty values so that no "variant:" without content is sent. */
    function clean(data) {
        var out = {};
        Object.keys(data).forEach(function (key) {
            var value = data[key];
            if (value !== null && value !== undefined && value !== '') {
                out[key] = value;
            }
        });

        return out;
    }

    function quantityOf(form, fallback) {
        var field = form.querySelector('[name$="[quantity]"]');
        var quantity = field ? Number(field.value) : NaN;

        return quantity > 0 ? quantity : fallback;
    }

    /**
     * @param {Element} form
     * @returns {{name: string, data: Object}|null}
     */
    function fromForm(form) {
        var marker = form.querySelector('[data-wsc-elb-product]');
        if (!marker) {
            return null;
        }

        var action = marker.getAttribute('data-wsc-elb-event');
        var data = parse(marker.getAttribute('data-wsc-elb-product'));
        if ((action !== 'add' && action !== 'remove') || !data) {
            return null;
        }

        data = clean(data);
        data.quantity = action === 'add' ? quantityOf(form, data.quantity || 1) : (data.quantity || 1);

        return { name: 'product ' + action, data: data };
    }

    /**
     * @param {Element} element
     * @returns {{name: string, data: Object, nested: Array}|null}
     */
    function fromCart(element) {
        var data = parse(element.getAttribute('data-wsc-elb-cart'));
        if (!data) {
            return null;
        }

        if (data.view === false) {
            return null;
        }

        var items = Array.isArray(data.items) ? data.items : [];

        return {
            name: 'cart view',
            data: clean({ value: data.value, currency: data.currency }),
            nested: items.map(function (item) {
                return { entity: 'product', data: clean(item) };
            })
        };
    }

    function nestedItems(data) {
        return (Array.isArray(data.items) ? data.items : []).map(function (item) {
            return { entity: 'product', data: clean(item) };
        });
    }

    /**
     * cart checkout: the same cart data as cart view, sent on the click on "proceed to checkout".
     *
     * @param {Element} element data-wsc-elb-cart
     * @returns {{name: string, data: Object, nested: Array}|null}
     */
    function fromCheckout(element) {
        var data = parse(element.getAttribute('data-wsc-elb-cart'));
        if (!data || data.checkout === false) {
            return null;
        }

        return {
            name: 'cart checkout',
            data: clean({ value: data.value, currency: data.currency }),
            nested: nestedItems(data)
        };
    }

    /**
     * The list a product box belongs to, taken from the surrounding storefront element: cross_selling, slider,
     * search (listing on the search page) or category (any other listing). Cross-selling is checked first because
     * it contains a slider. Empty if the box is in none of them.
     *
     * @param {Element} node an element inside the product box
     * @param {string} path path of the current page
     * @returns {string}
     */
    function listOf(node, path) {
        if (!node || typeof node.closest !== 'function') {
            return '';
        }
        if (node.closest('.product-detail-cross-selling, [data-cross-selling]')) {
            return 'cross_selling';
        }
        if (node.closest('.cms-element-product-slider, .product-slider')) {
            return 'slider';
        }
        if (node.closest('.cms-element-product-listing, .product-listing')) {
            return /(^|\/)search(\/|$)/.test(String(path || '')) ? 'search' : 'category';
        }

        return '';
    }

    /**
     * product click: a click on a link inside a product box (not on the add-to-cart or wishlist button).
     *
     * @param {Element} box data-wsc-elb-click
     * @param {string} [list] list of the box (see listOf), left out if empty
     * @returns {{name: string, data: Object}|null}
     */
    function fromClick(box, list) {
        var data = parse(box.getAttribute('data-wsc-elb-click'));
        if (!data) {
            return null;
        }
        data = clean(data);
        if (list) {
            data.list = list;
        }

        return { name: 'product click', data: data };
    }

    /**
     * Which events a product box reports: "click", "impression" or both. Without the attribute (older markup): click.
     *
     * @param {Element} box data-wsc-elb-click
     * @param {string} name click|impression
     * @returns {boolean}
     */
    function boxReports(box, name) {
        var events = box && typeof box.getAttribute === 'function' ? box.getAttribute('data-wsc-elb-events') : null;
        if (events === null || events === undefined) {
            return name === 'click';
        }

        return String(events).split(/\s+/).indexOf(name) !== -1;
    }

    /**
     * product impression: a product box is half visible. Same data as product click.
     *
     * @param {Element} box data-wsc-elb-click
     * @param {string} [list]
     * @returns {{name: string, data: Object}|null}
     */
    function fromImpression(box, list) {
        var event = fromClick(box, list);

        return event ? { name: 'product impression', data: event.data } : null;
    }

    /**
     * order start (confirm page) and order complete (finish page).
     *
     * @param {Element} element data-wsc-elb-order
     * @returns {{name: string, data: Object, nested: Array}|null}
     */
    function fromOrder(element) {
        var data = parse(element.getAttribute('data-wsc-elb-order'));
        if (!data || !data.data) {
            return null;
        }
        if (data.event === 'complete') {
            return { name: 'order complete', data: clean(data.data), nested: nestedItems(data) };
        }
        if (data.event === 'start' && data.start !== false) {
            return { name: 'order start', data: clean(data.data), nested: nestedItems(data) };
        }

        return null;
    }

    /**
     * checkout step: payment or shipping method chosen on the confirm page.
     *
     * @param {Element} element data-wsc-elb-order (event start)
     * @param {string} step payment|shipping
     * @param {string} methodId
     * @returns {{name: string, data: Object, nested: Array}|null}
     */
    function fromStep(element, step, methodId) {
        var data = parse(element.getAttribute('data-wsc-elb-order'));
        if (!data || data.event !== 'start' || data.step === false || !data.data) {
            return null;
        }
        var names = data[step];
        var method = names && typeof names === 'object' ? names[methodId] : '';

        return {
            name: 'checkout step',
            data: clean({
                step: step,
                method: method,
                value: data.data.value,
                currency: data.data.currency
            }),
            nested: nestedItems(data)
        };
    }

    /**
     * product wishlist_add / wishlist_remove: click on the heart button. The marker (data-wsc-elb-wishlist) sits
     * next to the button and carries the product; the button state before the click tells add from remove.
     *
     * @param {Element} button the element with data-add-to-wishlist
     * @returns {{name: string, data: Object}|null}
     */
    function fromWishlist(button) {
        var scope = button && button.parentElement;
        var marker = scope && scope.querySelector ? scope.querySelector('[data-wsc-elb-wishlist]') : null;
        var data = marker ? parse(marker.getAttribute('data-wsc-elb-wishlist')) : null;
        if (!data) {
            return null;
        }
        var added = !!(button.classList && button.classList.contains('product-wishlist-added'));

        return { name: added ? 'product wishlist_remove' : 'product wishlist_add', data: clean(data) };
    }

    var START_KEY = 'wsc-elb-order-start';

    /** Cart content as a string: product ids and quantities, independent of shipping and payment method. */
    function startSignature(data) {
        return (Array.isArray(data.items) ? data.items : []).map(function (item) {
            return item.id + ':' + (item.quantity || 1);
        }).join('|');
    }

    /**
     * order complete only once per order number and browser (reload of the finish page).
     * order start only once per cart content and browser session: Shopware reloads the confirm page after every
     * change of payment or shipping method, which would send it again each time. An order clears the lock.
     *
     * @param {Element} element data-wsc-elb-order
     * @param {{local: Storage, session: Storage}} [stores]
     * @returns {boolean}
     */
    function alreadySent(element, stores) {
        var data = parse(element.getAttribute('data-wsc-elb-order'));
        if (!data || !data.data) {
            return false;
        }
        try {
            stores = stores || { local: root.localStorage, session: root.sessionStorage };
            if (data.event === 'complete' && data.data.id) {
                stores.session.removeItem(START_KEY);
                var key = 'wsc-elb-order-' + data.data.id;
                if (stores.local.getItem(key)) {
                    return true;
                }
                stores.local.setItem(key, '1');
            } else if (data.event === 'start') {
                var signature = startSignature(data);
                if (stores.session.getItem(START_KEY) === signature) {
                    return true;
                }
                stores.session.setItem(START_KEY, signature);
            }
        } catch (e) {
            // without storage the event is sent again on reload; the collector deduplicates by order id
        }

        return false;
    }

    /**
     * Arguments for elb(). walker.js 4.9 takes only elb(name, data) or elb({ name, data, nested, ... }); further
     * positional arguments (trigger, context, nested) are dropped, so events with nested products use the object form.
     *
     * @param {{name: string, data: Object, nested?: Array}} event
     * @returns {Array}
     */
    function elbArguments(event) {
        if (event.nested) {
            return [{ name: event.name, data: event.data, nested: event.nested }];
        }

        return [event.name, event.data];
    }

    function send(event) {
        if (!event || typeof root.elb !== 'function') {
            return;
        }
        root.elb.apply(root, elbArguments(event));
    }

    var observer = null;

    /** Watches product boxes (once each) and reports the impression when half of the box is visible. */
    function watchBoxes(node) {
        if (typeof root.IntersectionObserver !== 'function' || !node.querySelectorAll) {
            return;
        }
        if (!observer) {
            observer = new root.IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) {
                        return;
                    }
                    observer.unobserve(entry.target);
                    send(fromImpression(entry.target, listOf(entry.target, root.location.pathname)));
                });
            }, { threshold: 0.5 });
        }
        var boxes = Array.prototype.slice.call(node.querySelectorAll('[data-wsc-elb-click]'));
        if (node.hasAttribute('data-wsc-elb-click')) {
            boxes.push(node);
        }
        boxes.forEach(function (box) {
            if (box.getAttribute('data-wsc-elb-seen') === '1' || !boxReports(box, 'impression')) {
                return;
            }
            box.setAttribute('data-wsc-elb-seen', '1');
            observer.observe(box);
        });
    }

    function scan(node) {
        if (!node || node.nodeType !== 1) {
            return;
        }
        watchBoxes(node);
        var found = [];
        if (node.hasAttribute('data-wsc-elb-cart') || node.hasAttribute('data-wsc-elb-order')) {
            found.push(node);
        }
        Array.prototype.push.apply(found, node.querySelectorAll('[data-wsc-elb-cart],[data-wsc-elb-order]'));
        found.forEach(function (element) {
            if (element.getAttribute('data-wsc-elb-sent') === '1') {
                return;
            }
            element.setAttribute('data-wsc-elb-sent', '1');
            if (element.hasAttribute('data-wsc-elb-cart')) {
                send(fromCart(element));
            } else if (!alreadySent(element)) {
                send(fromOrder(element));
            }
        });
    }

    function init(doc) {
        // Capture phase: also fires if the storefront plugin stops the event or sends the form via AJAX.
        doc.addEventListener('submit', function (event) {
            if (event.target && event.target.querySelector) {
                send(fromForm(event.target));
            }
        }, true);

        doc.addEventListener('click', function (event) {
            var anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
            var box = anchor ? anchor.closest('[data-wsc-elb-click]') : null;
            if (box && boxReports(box, 'click')) {
                send(fromClick(box, listOf(box, root.location.pathname)));
            }
        }, true);

        doc.addEventListener('click', function (event) {
            var heart = event.target && event.target.closest ? event.target.closest('[data-add-to-wishlist]') : null;
            if (heart) {
                send(fromWishlist(heart));
            }
        }, true);

        doc.addEventListener('click', function (event) {
            var link = event.target && event.target.closest ? event.target.closest('.begin-checkout-btn') : null;
            var marker = link ? doc.querySelector('[data-wsc-elb-cart]') : null;
            if (marker) {
                send(fromCheckout(marker));
            }
        }, true);

        doc.addEventListener('change', function (event) {
            var input = event.target;
            var step = input && input.name === 'paymentMethodId' ? 'payment'
                : (input && input.name === 'shippingMethodId' ? 'shipping' : '');
            var marker = step ? doc.querySelector('[data-wsc-elb-order]') : null;
            if (marker) {
                send(fromStep(marker, step, input.value));
            }
        }, true);

        scan(doc.body);
        if (typeof root.MutationObserver === 'function') {
            new root.MutationObserver(function (mutations) {
                mutations.forEach(function (mutation) {
                    Array.prototype.forEach.call(mutation.addedNodes, scan);
                });
            }).observe(doc.body, { childList: true, subtree: true });
        }
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            fromForm: fromForm,
            fromClick: fromClick,
            fromImpression: fromImpression,
            boxReports: boxReports,
            listOf: listOf,
            fromCart: fromCart,
            fromCheckout: fromCheckout,
            fromOrder: fromOrder,
            fromStep: fromStep,
            fromWishlist: fromWishlist,
            elbArguments: elbArguments,
            alreadySent: alreadySent
        };
    } else if (root.document) {
        init(root.document);
    }
})(typeof window !== 'undefined' ? window : globalThis);
