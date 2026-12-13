<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Jobs;

use IndianOpinion\YtToPost\Support\Options;

/**
 * The same contract through the options API, for code paths without a
 * database handle (tests, unusual bootstraps). Each step is check then
 * write, so it is not atomic across processes; WordPress itself always
 * gets WpdbLockStore.
 */
final class OptionLockStore implements LockStore
{
    public function get(string $name): ?string
    {
        $v = Options::fresh($name, null);
        return is_scalar($v) ? (string) $v : null;
    }

    public function insertIfAbsent(string $name, string $value): bool
    {
        return $this->get($name) === null && add_option($name, $value, '', false);
    }

    public function replaceIf(string $name, string $expected, string $value): bool
    {
        if ($this->get($name) !== $expected) {
            return false;
        }
        update_option($name, $value, false);
        return true;
    }

    public function deleteIf(string $name, string $expected): bool
    {
        return $this->get($name) === $expected && delete_option($name);
    }
}
