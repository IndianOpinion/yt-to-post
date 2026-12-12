<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Jobs\Scheduler;
use IndianOpinion\YtToPost\Plugin;
use IndianOpinion\YtToPost\Tests\TestCase;

/** Multisite lifecycle: what network deactivation leaves on each site. */
final class MultisiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \WpStub::$multisite = true;
        \WpStub::$sites = [1, 2, 3];
        foreach (\WpStub::$sites as $site) {
            switch_to_blog($site);
            Scheduler::ensureHousekeeping();
            Scheduler::kick();
            restore_current_blog();
        }
    }

    /** @return array<int,list<string>> */
    private function hooksPerSite(): array
    {
        $out = [];
        foreach (\WpStub::$sites as $site) {
            switch_to_blog($site);
            $out[$site] = array_keys(array_filter(\WpStub::$cron));
            restore_current_blog();
        }
        return $out;
    }

    public function testNetworkDeactivationClearsCronOnEverySite(): void
    {
        $this->assertContains(Scheduler::HOUSEKEEPING_HOOK, $this->hooksPerSite()[2]);
        Plugin::deactivate(true);
        $this->assertSame([1 => [], 2 => [], 3 => []], $this->hooksPerSite());
        $this->assertSame(1, get_current_blog_id(), 'back on the main site');
    }

    public function testSiteDeactivationLeavesOtherSitesAlone(): void
    {
        switch_to_blog(2);
        Plugin::deactivate(false);
        restore_current_blog();
        $hooks = $this->hooksPerSite();
        $this->assertSame([], $hooks[2]);
        $this->assertContains(Scheduler::HOUSEKEEPING_HOOK, $hooks[1]);
        $this->assertContains(Scheduler::HOUSEKEEPING_HOOK, $hooks[3]);
    }
}
