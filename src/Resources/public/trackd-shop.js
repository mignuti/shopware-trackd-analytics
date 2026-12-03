/*!
 * trackd.one for Shopware — shop events (served as bundles/trackdanalytics/trackd-shop.js).
 * Reads <script type="application/json" id="trackd-shop-data"> (rendered by the plugin) and sends:
 *   view_item (product page), add_to_cart (any "add to cart" form), begin_checkout (confirm page),
 *   purchase (confirmation page, once per order — the server hands it out only once).
 * With "Load only after consent" it loads t.js only after the cookie banner entry trackd-analytics was accepted.
 * No cookies, no storage: events wait in memory until t.js is ready.
 */
(function () {
	'use strict';
	var el = document.getElementById('trackd-shop-data');
	if (!el) { return; }
	var cfg;
	try { cfg = JSON.parse(el.textContent || '{}'); } catch (e) { return; }
	if (!cfg || !cfg.script) { return; }

	var queue = [];
	function ready() { return window.trackd && typeof window.trackd.track === 'function'; }
	function flush() {
		if (!ready()) { return false; }
		while (queue.length) { var q = queue.shift(); window.trackd.track(q[0], q[1]); }
		return true;
	}
	function send(name, data) {
		queue.push([name, data]);
		if (!flush()) { wait(); }
	}
	var waiting = false;
	function wait() {
		if (waiting) { return; }
		waiting = true;
		var n = 0;
		var timer = setInterval(function () {
			if (flush() || ++n > 150) { clearInterval(timer); waiting = false; }
		}, 100);
	}

	function load() {
		if (document.querySelector('script[data-website][src="' + cfg.script.src + '"]')) { return; }
		var s = document.createElement('script');
		s.defer = true;
		s.src = cfg.script.src;
		var attrs = cfg.script.attrs || {};
		for (var k in attrs) { if (Object.prototype.hasOwnProperty.call(attrs, k)) { s.setAttribute(k, attrs[k]); } }
		s.onload = function () { flush(); };
		document.head.appendChild(s);
	}

	if (cfg.consent) {
		var accepted = function () { return /(?:^|;\s*)trackd-analytics=1(?:;|$)/.test(document.cookie); };
		if (accepted()) {
			load();
		} else {
			// Shopware's cookie banner emits CookieConfiguration_Update with { cookieName: true|false }
			var subscribe = function () {
				if (document.$emitter && typeof document.$emitter.subscribe === 'function') {
					document.$emitter.subscribe('CookieConfiguration_Update', function (e) {
						if ((e && e.detail && e.detail['trackd-analytics']) || accepted()) { load(); }
					});
					return true;
				}
				return false;
			};
			if (!subscribe()) { document.addEventListener('DOMContentLoaded', subscribe); }
		}
	}

	if (cfg.product) { send('view_item', cfg.product); }
	if (cfg.checkout) { send('begin_checkout', cfg.checkout); }
	if (cfg.purchase && cfg.purchase.amount > 0) { send('purchase', cfg.purchase); }

	if (cfg.cart) {
		// every "add to cart" form posts to …/checkout/line-item/add (product page, listings, cross-selling)
		document.addEventListener('submit', function (e) {
			var f = e.target;
			if (!f || !f.getAttribute || (f.getAttribute('action') || '').indexOf('/checkout/line-item/add') === -1) { return; }
			var qty = 1;
			var q = f.querySelector('[name$="[quantity]"]');
			if (q) { qty = Math.max(1, parseInt(q.value, 10) || 1); }
			var nameInput = f.querySelector('input[name="product-name"]');
			var data = { quantity: qty };
			var idInput = f.querySelector('input[name$="[id]"]');
			if (cfg.product && (!idInput || f.closest('.product-detail-buy, .product-detail'))) {
				data.product_id = cfg.product.product_id;
				data.name = cfg.product.name;
				data.price = cfg.product.price;
				data.currency = cfg.product.currency;
			} else {
				if (nameInput && nameInput.value) { data.name = String(nameInput.value).slice(0, 200); }
				var numberInput = f.querySelector('input[name="trackd-product-number"]');
				var pid = (numberInput && numberInput.value) || (idInput && idInput.value) || '';
				if (pid) { data.product_id = String(pid).slice(0, 100); }
			}
			send('add_to_cart', data);
		}, true);
	}
})();
