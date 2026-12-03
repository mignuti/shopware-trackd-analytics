<?php

declare(strict_types=1);

/*
 * trackd.one for Shopware: services (PHP format — XML service configuration is deprecated since Symfony 7.4 /
 * Shopware 6.7). No autowiring or directory scan: every class is listed. kernel.reset clears per-request state
 * in long-running workers.
 */

use Mignuti\TrackdAnalytics\Order\PaymentStatusSubscriber;
use Mignuti\TrackdAnalytics\Order\Purchase;
use Mignuti\TrackdAnalytics\Storefront\CookieProvider;
use Mignuti\TrackdAnalytics\Storefront\StorefrontSubscriber;
use Mignuti\TrackdAnalytics\Support\Settings;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(Settings::class)
        ->args([service(SystemConfigService::class)])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(Purchase::class)
        ->args([service('order.repository')]);

    $services->set(StorefrontSubscriber::class)
        ->args([service(Settings::class), service(Purchase::class)])
        ->tag('kernel.event_subscriber')
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(PaymentStatusSubscriber::class)
        ->args([service(Settings::class), service('order_transaction.repository'), service('logger')])
        ->tag('kernel.event_subscriber');

    // "Load only after consent": trackd.one in the cookie banner, group "Statistics"
    if (interface_exists(CookieProviderInterface::class)) {
        $services->set(CookieProvider::class)
            ->decorate(CookieProviderInterface::class)
            ->args([service('.inner'), service(Settings::class), service('request_stack')]);
    }
};
