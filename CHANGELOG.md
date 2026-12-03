# 1.0.1

* Fix: a boolean setting saved as text (e.g. via `system:config:set`) caused a fatal error, so trackd.one was missing in that sales channel. Payment status sync only reacts to the latest transaction of an order (a late webhook for an abandoned payment method no longer cancels a paid order), reports chargebacks as cancelled and partial refunds with the refunded amount (sum of completed refunds). Orders whose payment is still open, in progress or unconfirmed (PayPal, SEPA, Klarna, cash on delivery …) are reported as pending instead of paid. Order lines are reported with gross prices also for customer groups with net prices.

# 1.0.0

* First release for Shopware 6.6 and 6.7: cookieless tracking script (Web Vitals and heatmaps optional), revenue on the order confirmation page once per order (total, currency, order number, order lines, payment status — no customer data), shop funnel (product viewed, added to cart incl. listings, checkout started), ignored test orders by e-mail or @domain, payment status sync via the trackd.one API (paid, cancelled, refunded), optional "load only after consent" with an entry in the cookie banner.
