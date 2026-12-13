<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Http;

/**
 * Refuses a model base URL whose host is, or resolves to, a loopback,
 * private, link-local or reserved address. The request carries the API key,
 * so a settings user must not be able to point it at the server's own
 * network. A self-hosted model on such an address needs the server
 * operator's opt-in: define('YT_TO_POST_MODEL_ALLOW_LOCAL', true) in
 * wp-config.php. There is no settings field for it on purpose.
 */
final class UrlGuard
{
    public const ALLOW_LOCAL_CONSTANT = 'YT_TO_POST_MODEL_ALLOW_LOCAL';

    /** @var (callable(string): list<string>)|null */
    private static $resolver = null;

    /** For tests: a resolver that never touches DNS. Null restores the default. */
    public static function setResolver(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    public static function allowLocal(): bool
    {
        return defined(self::ALLOW_LOCAL_CONSTANT) && constant(self::ALLOW_LOCAL_CONSTANT) === true;
    }

    /** Null when the URL may be used, else the reason it may not. */
    public static function problem(string $url): ?string
    {
        if (self::allowLocal()) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return 'the URL has no host';
        }
        $host = strtolower(rtrim(trim($host, '[]'), '.'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return sprintf('%s is a local address', $host);
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        foreach ($ips as $ip) {
            if (!self::isPublic($ip)) {
                return sprintf('%s is or resolves to a private, loopback, link-local or reserved address (%s)', $host, $ip);
            }
        }
        return null;
    }

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $lower = strtolower($ip);
        if (str_starts_with($lower, '::ffff:') && filter_var(substr($lower, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return self::isPublic(substr($lower, 7));
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $n = (int) ip2long($ip);
            // 100.64.0.0/10 shared address space, 198.18.0.0/15 benchmarking.
            if (($n & 0xFFC00000) === (int) ip2long('100.64.0.0') || ($n & 0xFFFE0000) === (int) ip2long('198.18.0.0')) {
                return false;
            }
        } elseif (str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd') || str_starts_with($lower, 'fe8') || str_starts_with($lower, 'fe9') || str_starts_with($lower, 'fea') || str_starts_with($lower, 'feb')) {
            return false;
        }
        return true;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $ips = gethostbynamel($host);
        return is_array($ips) ? $ips : [];
    }
}
