<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Jobs\Scheduler;
use IndianOpinion\YtToPost\Jobs\SchemaInstaller;
use IndianOpinion\YtToPost\Plugin;
use IndianOpinion\YtToPost\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** admin_init writes nothing for visitors and low roles. */
final class AdminInitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $wpdb;
        $wpdb = new \wpdb();
        delete_option(SchemaInstaller::VERSION_OPTION);
        \WpStub::$cron = [];
    }

    /** @return list<array{0:int}> */
    public static function lowUsers(): array
    {
        return [[0], [2], [3]]; // logged out (admin-ajax.php), editor, subscriber
    }

    #[DataProvider('lowUsers')]
    public function testNoSchemaOrCronWritesWithoutTheSettingsCapability(int $user): void
    {
        global $wpdb;
        \WpStub::$userId = $user;
        Plugin::adminInit();
        $this->assertFalse(get_option(SchemaInstaller::VERSION_OPTION));
        $this->assertFalse(wp_next_scheduled(Scheduler::HOUSEKEEPING_HOOK));
        $this->assertSame([], $wpdb->queries);
    }

    public function testAdministratorStillRepairs(): void
    {
        \WpStub::$userId = 1;
        Plugin::adminInit();
        $this->assertSame(SchemaInstaller::VERSION, (int) get_option(SchemaInstaller::VERSION_OPTION));
        $this->assertNotFalse(wp_next_scheduled(Scheduler::HOUSEKEEPING_HOOK));
    }
}
