<?php

declare(strict_types=1);

namespace Mignuti\TrackdAnalytics\Storefront;

use Mignuti\TrackdAnalytics\Order\Purchase;
use Mignuti\TrackdAnalytics\Support\Settings;
use Shopware\Storefront\Event\StorefrontRenderEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Hands the trackd.one configuration to every storefront page as the Twig variable "trackd"
 * (Resources/views/storefront/layout/meta.html.twig renders it in <head>):
 *
 *   trackd.script = { src, attrs }  → <script defer src="…/t.js" data-website="…" …> (not with consent mode)
 *   trackd.data   = JSON            → <script type="application/json" id="trackd-shop-data"> for trackd-shop.js:
 *                                      { script, consent, cart, product?, checkout?, purchase? }
 *
 * The page events (product, checkout confirm / finish) run before StorefrontRenderEvent in the same request and
 * leave their part in $page; kernel.reset clears it for long-running workers. Never breaks the storefront:
 * any error → the page renders without trackd.one.
 */
final class StorefrontSubscriber implements EventSubscriberInterface, ResetInterface
{
    /** JSON for an inline <script type="application/json">: no <, >, &, ', " in clear text. */
    public const JSON_FLAGS = \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    /** @var array<string, mixed> */
    private array $page = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Purchase $purchase,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductPageLoadedEvent::class        => 'onProductPage',
            CheckoutConfirmPageLoadedEvent::class => 'onConfirmPage',
            CheckoutFinishPageLoadedEvent::class  => 'onFinishPage',
            StorefrontRenderEvent::class          => 'onRender',
        ];
    }

    public function reset(): void
    {
        $this->page = [];
    }

    public function onProductPage(ProductPageLoadedEvent $event): void
    {
        try {
            $s = $this->settings->forSalesChannel($event->getSalesChannelContext()->getSalesChannelId());
            if ($s === null || !$s['shopEvents']) {
                return;
            }
            $product = $event->getPage()->getProduct();
            $name    = $product->getTranslation('name') ?? $product->getName();
            $this->page['product'] = [
                'product_id' => (string) $product->getProductNumber(),
                'name'       => \is_string($name) ? self::clean($name) : '',
                'price'      => \round($product->getCalculatedPrice()->getUnitPrice(), 2),
                'currency'   => $event->getSalesChannelContext()->getCurrency()->getIsoCode(),
            ];
        } catch (\Throwable) {
        }
    }

    public function onConfirmPage(CheckoutConfirmPageLoadedEvent $event): void
    {
        try {
            $s = $this->settings->forSalesChannel($event->getSalesChannelContext()->getSalesChannelId());
            if ($s === null || !$s['shopEvents']) {
                return;
            }
            $this->page['checkout'] = [
                'value'    => \round($event->getPage()->getCart()->getPrice()->getTotalPrice(), 2),
                'currency' => $event->getSalesChannelContext()->getCurrency()->getIsoCode(),
            ];
        } catch (\Throwable) {
        }
    }

    public function onFinishPage(CheckoutFinishPageLoadedEvent $event): void
    {
        try {
            $s = $this->settings->forSalesChannel($event->getSalesChannelContext()->getSalesChannelId());
            if ($s === null || !$s['revenue']) {
                return;
            }
            $payload = $this->purchase->once($event->getPage()->getOrder(), $event->getSalesChannelContext(), $s['ignore']);
            if ($payload !== null) {
                $this->page['purchase'] = $payload;
            }
        } catch (\Throwable) {
        }
    }

    public function onRender(StorefrontRenderEvent $event): void
    {
        try {
            $s = $this->settings->forSalesChannel($event->getSalesChannelContext()->getSalesChannelId());
            if ($s === null) {
                return;
            }
            $attrs = ['data-website' => $s['websiteId']];
            if ($s['server'] !== Settings::DEFAULT_SERVER) {
                $attrs['data-host'] = $s['server'];
            }
            if ($s['vitals']) {
                $attrs['data-vitals'] = 'true';
            }
            if ($s['heatmap']) {
                $attrs['data-heatmap'] = 'true';
            }
            $script = ['src' => $s['server'] . '/t.js', 'attrs' => $attrs];

            $data = ['script' => $script, 'consent' => $s['consent'], 'cart' => $s['shopEvents']] + $this->page;
            $json = \json_encode($data, self::JSON_FLAGS);
            if (!\is_string($json)) {
                return;
            }
            $event->setParameter('trackd', [
                'script'  => $s['consent'] ? null : $script,
                'data'    => $json,
            ]);
        } catch (\Throwable) {
        }
    }

    /** Plain text: no tags, entities decoded, whitespace collapsed, max. 200 characters. */
    public static function clean(string $value): string
    {
        $value = \html_entity_decode(\strip_tags($value), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $value = \trim((string) \preg_replace('/\s+/u', ' ', $value));

        return \mb_substr($value, 0, 200);
    }
}
