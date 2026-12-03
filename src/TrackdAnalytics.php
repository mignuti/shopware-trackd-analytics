<?php

declare(strict_types=1);

namespace Mignuti\TrackdAnalytics;

use Shopware\Core\Framework\Plugin;

/**
 * trackd.one for Shopware 6.6 / 6.7.
 *
 * No logic in the plugin class — Shopware loads automatically:
 *  - Resources/config/config.xml    system configuration (per sales channel)
 *  - Resources/config/services.php  subscribers (storefront, purchase, payment status)
 *  - Resources/views                storefront template extension (t.js + shop data in <head>)
 *  - Resources/public               trackd-shop.js (served as bundles/trackdanalytics/trackd-shop.js)
 *
 * Data stored by the plugin: the flag customFields.trackd_reported on orders whose purchase was sent (so a
 * reload of the confirmation page does not send it twice). Uninstalling without "keep data" removes the
 * plugin configuration (Shopware does that itself); the order flag is harmless and stays.
 */
class TrackdAnalytics extends Plugin
{
}
