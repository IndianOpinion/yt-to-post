<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\LlmJson\Client;
use IndianOpinion\YtToPost\Model\LlmJsonCaller;
use IndianOpinion\YtToPost\Tests\TestCase;
use IndianOpinion\YtToPost\Uninstaller;

/** The model library's cooldown and hold state is this plugin's own. */
final class StorePrefixTest extends TestCase
{
    public function testClientUsesThePluginsOwnStorePrefix(): void
    {
        $caller = new LlmJsonCaller([['kind' => 'openai', 'model' => 'gpt-test', 'base_url' => '', 'token_cap' => 1000, 'temperature' => 0.2]], 'test-key');
        $client = (new \ReflectionMethod($caller, 'buildClient'))->invoke($caller);
        $this->assertInstanceOf(Client::class, $client);
        $this->assertSame('yt_to_post_llm', $client->options()->storeKeyPrefix());
        $this->assertNotSame('llmjson', $client->options()->storeKeyPrefix());
    }

    public function testSingleSiteUninstallPatternCoversThePrefix(): void
    {
        // Uninstaller::site() deletes _transient_yt_to_post_% rows, which include the prefixed library rows.
        $this->assertStringStartsWith('yt_to_post_', LlmJsonCaller::STORE_PREFIX);
    }

    public function testNetworkUninstallDeletesOnlyPrefixedSiteTransients(): void
    {
        $wpdb = new \wpdb();
        Uninstaller::network($wpdb);
        $sql = implode("\n", $wpdb->queries);
        $this->assertStringContainsString('DELETE FROM wp_sitemeta WHERE meta_key LIKE', $sql);
        $this->assertStringContainsString("'" . addcslashes('_site_transient_yt_to_post_llm.', '_') . "%'", $sql);
        $this->assertStringContainsString("'" . addcslashes('_site_transient_timeout_yt_to_post_llm.', '_') . "%'", $sql);
        $this->assertStringNotContainsString('llmjson', $sql);
    }
}
