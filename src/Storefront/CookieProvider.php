<?php

declare(strict_types=1);

namespace Mignuti\TrackdAnalytics\Storefront;

use Mignuti\TrackdAnalytics\Support\Settings;
use Shopware\Core\PlatformRequest;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Adds trackd.one to the cookie banner (group "Statistics", cookie "trackd-analytics" = 1) — only for sales
 * channels with "Load only after consent" on. trackd.one itself sets no cookie; this entry only stores the
 * visitor's choice, which trackd-shop.js reads before loading t.js.
 */
final class CookieProvider implements CookieProviderInterface
{
    public const COOKIE = 'trackd-analytics';

    public function __construct(
        private readonly CookieProviderInterface $inner,
        private readonly Settings $settings,
        private readonly RequestStack $requests,
    ) {
    }

    public function getCookieGroups(): array
    {
        $groups = $this->inner->getCookieGroups();
        try {
            $channel = $this->requests->getMainRequest()?->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID);
            $s       = $this->settings->forSalesChannel(\is_string($channel) ? $channel : null);
            if ($s === null || !$s['consent']) {
                return $groups;
            }
        } catch (\Throwable) {
            return $groups;
        }

        $entry = [
            'snippet_name'        => 'trackdAnalytics.cookie.name',
            'snippet_description' => 'trackdAnalytics.cookie.description',
            'cookie'              => self::COOKIE,
            'value'               => '1',
            'expiration'          => '30',
        ];
        foreach ($groups as &$group) {
            if (($group['snippet_name'] ?? '') === 'cookie.groupStatistical') {
                $group['entries'][] = $entry;

                return $groups;
            }
        }
        unset($group);
        $groups[] = [
            'snippet_name'        => 'cookie.groupStatistical',
            'snippet_description' => 'cookie.groupStatisticalDescription',
            'entries'             => [$entry],
        ];

        return $groups;
    }
}
