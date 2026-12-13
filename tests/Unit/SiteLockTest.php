<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Jobs\LockStore;
use IndianOpinion\YtToPost\Jobs\SiteLock;
use IndianOpinion\YtToPost\Jobs\WpdbLockStore;
use IndianOpinion\YtToPost\Tests\TestCase;

/** Lock rows carry an owner, and only the owner can refresh or release them. */
final class SiteLockTest extends TestCase
{
    protected function tearDown(): void
    {
        SiteLock::setStore(null);
        parent::tearDown();
    }

    public function testOverrunHolderCannotReleaseOrRefreshATakeover(): void
    {
        $now = 2000000000;
        $a = SiteLock::acquire($now, 600);
        $this->assertNotNull($a);
        $this->assertNull(SiteLock::acquire($now + 10, 600), 'held');

        // A overruns its time; B takes over the expired lock.
        $b = SiteLock::acquire($now + 601, 600);
        $this->assertNotNull($b);
        $this->assertNotSame($a, $b);
        $bRow = get_option(SiteLock::OPTION);

        $this->assertFalse(SiteLock::refresh($a, $now + 602, 600), 'A no longer holds the lock');
        $this->assertSame($bRow, get_option(SiteLock::OPTION), "A's refresh did not touch B's row");
        $this->assertFalse(SiteLock::release($a));
        $this->assertSame($bRow, get_option(SiteLock::OPTION), "A's release did not delete B's row");
        $this->assertNull(SiteLock::acquire($now + 603, 600), 'C is refused while B holds the lock');

        $this->assertTrue(SiteLock::refresh($b, $now + 700, 600));
        $this->assertTrue(SiteLock::release($b));
        $this->assertFalse(get_option(SiteLock::OPTION));
        $this->assertNotNull(SiteLock::acquire($now + 701, 600), 'free again');
    }

    public function testFreeLockHasExactlyOneWinnerEvenWithDifferentExpiries(): void
    {
        // Two racers straddling a second boundary write different values; the store's
        // insert-if-absent must still let only one of them win.
        $this->assertNotNull(SiteLock::acquire(2000000000, 600));
        $this->assertNull(SiteLock::acquire(2000000002, 600));
    }

    public function testVideoLockIsOwnedByTheJob(): void
    {
        $now = 2000000000;
        $this->assertTrue(SiteLock::video(self::VID, 7, $now));
        $this->assertTrue(SiteLock::video(self::VID, 7, $now + 5), 'the holder refreshes');
        $this->assertFalse(SiteLock::video(self::VID, 8, $now + 10), 'another job is refused');
        $this->assertFalse(SiteLock::releaseVideo(self::VID, 8), "another job cannot release it");
        $this->assertTrue(SiteLock::video(self::VID, 8, $now + 5 + SiteLock::VIDEO_TTL + 1), 'expired: taken over');
        $this->assertFalse(SiteLock::releaseVideo(self::VID, 7), 'the old holder cannot release the new one');
        $this->assertTrue(SiteLock::releaseVideo(self::VID, 8));
    }

    public function testStoreRaceBetweenReadAndWriteIsRefused(): void
    {
        // A store whose row changes between SiteLock's read and its conditional write.
        $store = new class implements LockStore {
            /** @var array<string,string> */
            public array $rows = [];
            public ?string $sneak = null;

            public function get(string $name): ?string
            {
                $v = $this->rows[$name] ?? null;
                if ($this->sneak !== null) {
                    $this->rows[$name] = $this->sneak;
                    $this->sneak = null;
                }
                return $v;
            }

            public function insertIfAbsent(string $name, string $value): bool
            {
                if (isset($this->rows[$name])) {
                    return false;
                }
                $this->rows[$name] = $value;
                return true;
            }

            public function replaceIf(string $name, string $expected, string $value): bool
            {
                if (($this->rows[$name] ?? null) !== $expected) {
                    return false;
                }
                $this->rows[$name] = $value;
                return true;
            }

            public function deleteIf(string $name, string $expected): bool
            {
                if (($this->rows[$name] ?? null) !== $expected) {
                    return false;
                }
                unset($this->rows[$name]);
                return true;
            }
        };
        SiteLock::setStore($store);
        $store->rows[SiteLock::OPTION] = '100:old';
        $store->sneak = '2000000600:other';
        $this->assertNull(SiteLock::acquire(2000000000, 600), 'the other runner took over first');
        $this->assertSame('2000000600:other', $store->rows[SiteLock::OPTION]);
    }

    public function testWpdbStoreUsesSingleConditionalStatements(): void
    {
        $db = new class extends \wpdb {
            public int $rows = 1;

            public function query(string $sql): int
            {
                $this->queries[] = $sql;
                return $this->rows;
            }

            public function get_var(string $sql): ?string // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- mirrors wpdb
            {
                $this->queries[] = $sql;
                return '123:tok';
            }
        };
        $store = new WpdbLockStore($db);
        $this->assertTrue($store->insertIfAbsent('n', 'v'));
        $this->assertStringStartsWith("INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES ('n', 'v', 'no')", $db->queries[0]);
        $this->assertTrue($store->replaceIf('n', 'v', 'w'));
        $this->assertSame("UPDATE wp_options SET option_value = 'w' WHERE option_name = 'n' AND option_value = 'v'", $db->queries[1]);
        $this->assertTrue($store->deleteIf('n', 'w'));
        $this->assertSame("DELETE FROM wp_options WHERE option_name = 'n' AND option_value = 'w'", $db->queries[2]);
        $this->assertSame('123:tok', $store->get('n'));
        $db->rows = 0;
        $this->assertFalse($store->insertIfAbsent('n', 'v'), 'zero affected rows: lost the race');
        $this->assertFalse($store->replaceIf('n', 'v', 'w'));
        $this->assertFalse($store->deleteIf('n', 'w'));
        global $wpdb;
        $wpdb = $db;
        $this->assertInstanceOf(WpdbLockStore::class, SiteLock::store(), 'WordPress gets the SQL store');
        $wpdb = null;
    }
}
