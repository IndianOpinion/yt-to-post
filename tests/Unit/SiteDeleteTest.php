<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Plugin;
use IndianOpinion\YtToPost\Tests\TestCase;

/** Deleting a site of a network drops the plugin's table for that site. */
final class SiteDeleteTest extends TestCase
{
    public function testDeletedSiteTableIsInTheDropList(): void
    {
        global $wpdb;
        $wpdb = new \wpdb();
        Plugin::boot(dirname(__DIR__, 2) . '/yt-to-post.php');
        $core = ['wp_3_posts', 'wp_3_options'];
        $tables = apply_filters('wpmu_drop_tables', $core, 3);
        $this->assertSame(['wp_3_posts', 'wp_3_options', 'wp_3_yt_to_post_jobs'], $tables);
        $this->assertNotContains('wp_yt_to_post_jobs', $tables, 'the main site table is not touched');
        $this->assertNotContains('wp_2_yt_to_post_jobs', $tables, 'other sites are not touched');
        $this->assertSame(['wp_3_yt_to_post_jobs'], apply_filters('wpmu_drop_tables', ['wp_3_yt_to_post_jobs'], 3), 'no duplicate');
    }
}
