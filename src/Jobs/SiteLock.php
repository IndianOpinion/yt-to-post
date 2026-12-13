<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Jobs;

/**
 * One runner per site, and one job per video.
 *
 * The site lock is an options row holding "expiry:token". Taking a free
 * lock is a single INSERT IGNORE; taking over an expired one is an UPDATE
 * conditional on the value that was read; refresh and release only touch
 * the row when it still holds this runner's token, so a runner that
 * overran its time cannot shorten, extend or delete a newer runner's lock.
 * The daily caps and the pipeline's quota reservations are only written
 * under this lock.
 *
 * The per-video lock works the same way with "expiry:job id" in a row
 * named after the video, with a 15 minute time-to-live refreshed each step.
 */
final class SiteLock
{
    public const OPTION = 'yt_to_post_runner_lock';
    public const VIDEO_PREFIX = 'yt_to_post_vlock_';
    public const VIDEO_TTL = 900;

    private static ?LockStore $store = null;

    /** For tests and for sites with their own store. Null restores the default. */
    public static function setStore(?LockStore $store): void
    {
        self::$store = $store;
    }

    public static function store(): LockStore
    {
        if (self::$store !== null) {
            return self::$store;
        }
        global $wpdb;
        // The test stand-in for wpdb has no get_var() and runs no SQL: it gets the options store.
        if ($wpdb instanceof \wpdb && is_callable([$wpdb, 'get_var'])) {
            return new WpdbLockStore($wpdb);
        }
        return new OptionLockStore();
    }

    /** The new holder's token, or null when another runner holds the lock. */
    public static function acquire(int $now, int $ttl): ?string
    {
        $token = bin2hex(random_bytes(8));
        $value = ($now + $ttl) . ':' . $token;
        return self::take(self::OPTION, $value, $now, null) ? $token : null;
    }

    /** Extends the lock; false when this runner no longer holds it. */
    public static function refresh(string $token, int $now, int $ttl): bool
    {
        $store = self::store();
        $current = $store->get(self::OPTION);
        if ($current === null || self::owner($current) !== $token) {
            return false;
        }
        return $store->replaceIf(self::OPTION, $current, ($now + $ttl) . ':' . $token);
    }

    /** Releases the lock only if it still holds this runner's token. */
    public static function release(string $token): bool
    {
        $store = self::store();
        $current = $store->get(self::OPTION);
        return $current !== null && self::owner($current) === $token && $store->deleteIf(self::OPTION, $current);
    }

    /** Takes or refreshes the per-video lock for this job. */
    public static function video(string $videoId, int $jobId, ?int $now = null): bool
    {
        $now ??= time();
        return self::take(self::VIDEO_PREFIX . $videoId, ($now + self::VIDEO_TTL) . ':' . $jobId, $now, (string) $jobId);
    }

    /** Releases the per-video lock only if this job holds it. */
    public static function releaseVideo(string $videoId, int $jobId): bool
    {
        $store = self::store();
        $name = self::VIDEO_PREFIX . $videoId;
        $current = $store->get($name);
        return $current !== null && self::owner($current) === (string) $jobId && $store->deleteIf($name, $current);
    }

    /**
     * Insert when free; otherwise replace the exact value read, if it is
     * expired or (when $owner is given) already ours.
     */
    private static function take(string $name, string $value, int $now, ?string $owner): bool
    {
        $store = self::store();
        if ($store->insertIfAbsent($name, $value)) {
            return true;
        }
        $current = $store->get($name);
        if ($current === null) {
            // Released between our insert and our read: one more insert.
            return $store->insertIfAbsent($name, $value);
        }
        $mine = $owner !== null && self::owner($current) === $owner;
        if (!$mine && self::expiry($current) > $now) {
            return false;
        }
        return $store->replaceIf($name, $current, $value);
    }

    private static function expiry(string $value): int
    {
        $head = explode(':', $value, 2)[0];
        return is_numeric($head) ? (int) $head : 0;
    }

    private static function owner(string $value): string
    {
        return explode(':', $value, 2)[1] ?? '';
    }
}
