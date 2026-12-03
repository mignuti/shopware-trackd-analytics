<?php

declare(strict_types=1);

namespace Mignuti\TrackdAnalytics\Support;

use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Validated plugin configuration per sales channel (TrackdAnalytics.config.*). Invalid values are treated as
 * "not set" — the storefront then renders without trackd.one instead of with a broken tag.
 */
final class Settings implements ResetInterface
{
    public const DEFAULT_SERVER = 'https://trackd.one';
    private const PREFIX        = 'TrackdAnalytics.config.';
    private const UUID          = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
    private const API_KEY       = '/^tp_[0-9a-f]{40}$/';

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(private readonly SystemConfigService $config)
    {
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @return array{websiteId: string, server: string, vitals: bool, heatmap: bool, consent: bool, revenue: bool,
     *   shopEvents: bool, ignore: list<string>, apiKey: string}|null  null = not configured for this sales channel
     */
    public function forSalesChannel(?string $salesChannelId): ?array
    {
        $key = $salesChannelId ?? '';
        if (!\array_key_exists($key, $this->cache)) {
            $this->cache[$key] = $this->load($salesChannelId);
        }
        /** @var array{websiteId: string, server: string, vitals: bool, heatmap: bool, consent: bool, revenue: bool, shopEvents: bool, ignore: list<string>, apiKey: string}|null */
        return $this->cache[$key] ?: null;
    }

    /** @return array<string, mixed> */
    private function load(?string $salesChannelId): array
    {
        $get = fn (string $name) => $this->config->get(self::PREFIX . $name, $salesChannelId);

        $websiteId = \strtolower(\trim((string) $get('websiteId')));
        if (\preg_match(self::UUID, $websiteId) !== 1) {
            return [];
        }
        $apiKey = \trim((string) $get('apiKey'));

        return [
            'websiteId'  => $websiteId,
            'server'     => self::serverUrl((string) $get('serverUrl')),
            'vitals'     => self::flag($get('vitals'), false),
            'heatmap'    => self::flag($get('heatmap'), false),
            'consent'    => self::flag($get('consent'), false),
            // revenue / shop events default to on (config.xml); null = never saved
            'revenue'    => self::flag($get('revenue'), true),
            'shopEvents' => self::flag($get('shopEvents'), true),
            'ignore'     => self::lines((string) $get('ignoreEmails')),
            'apiKey'     => \preg_match(self::API_KEY, $apiKey) === 1 ? $apiKey : '',
        ];
    }

    /** Boolean from the system config; also accepts "true"/"false"/"1"/"0" strings (CLI, imports). */
    public static function flag(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (\is_string($value)) {
            return \in_array(\strtolower(\trim($value)), ['1', 'true', 'on', 'yes'], true);
        }

        return (bool) $value;
    }

    /** https:// server without trailing slash; http:// only for localhost / 127.0.0.1; otherwise the default. */
    public static function serverUrl(string $value): string
    {
        $value = \rtrim(\trim($value), '/');
        if ($value === '') {
            return self::DEFAULT_SERVER;
        }
        $parts = \parse_url($value);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])) {
            return self::DEFAULT_SERVER;
        }
        $scheme = \strtolower($parts['scheme']);
        $local  = \in_array(\strtolower($parts['host']), ['localhost', '127.0.0.1'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
            return self::DEFAULT_SERVER;
        }

        return $value;
    }

    /** @return list<string> lower-case e-mail addresses / @domains, one per line */
    public static function lines(string $value): array
    {
        $out = [];
        foreach (\preg_split('/[\r\n,]+/', \strtolower($value)) ?: [] as $line) {
            $line = \trim($line);
            if ($line !== '' && \str_contains($line, '@') && \strlen($line) <= 254) {
                $out[] = $line;
            }
        }

        return \array_values(\array_unique($out));
    }

    /** @param list<string> $ignore */
    public static function isIgnoredEmail(string $email, array $ignore): bool
    {
        $email = \strtolower(\trim($email));
        if ($email === '') {
            return false;
        }
        foreach ($ignore as $entry) {
            if ($email === $entry || ($entry[0] === '@' && \str_ends_with($email, $entry))) {
                return true;
            }
        }

        return false;
    }
}
