<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Jobs;

/**
 * Where SiteLock keeps its rows: one value per name, with an insert that
 * only succeeds when the name is free and an update or delete that only
 * succeeds when the stored value is the one the caller wrote.
 */
interface LockStore
{
    public function get(string $name): ?string;

    /** True only for the one caller whose insert created the row. */
    public function insertIfAbsent(string $name, string $value): bool;

    /** True only when the stored value was $expected and is now $value. */
    public function replaceIf(string $name, string $expected, string $value): bool;

    /** True only when the stored value was $expected and the row is gone. */
    public function deleteIf(string $name, string $expected): bool;
}
