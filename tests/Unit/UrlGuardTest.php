<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Exception\ConfigurationException;
use IndianOpinion\YtToPost\Http\UrlGuard;
use IndianOpinion\YtToPost\Model\LlmJsonCaller;
use IndianOpinion\YtToPost\Model\ModelRequest;
use IndianOpinion\YtToPost\Settings;
use IndianOpinion\YtToPost\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** The model base URL must not reach the server's own network. */
final class UrlGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UrlGuard::setResolver(static fn (string $host): array => match ($host) {
            'internal.example' => ['10.0.0.5'],
            'rebind.example' => ['93.184.216.34', '127.0.0.1'],
            default => ['93.184.216.34'],
        });
    }

    protected function tearDown(): void
    {
        UrlGuard::setResolver(null);
        parent::tearDown();
    }

    /** @return list<array{0:string}> */
    public static function refused(): array
    {
        return [
            ['https://127.0.0.1:8956/yt-to-post'],
            ['https://127.0.0.2/v1'],
            ['https://169.254.169.254/yt'],
            ['https://10.1.2.3/v1'],
            ['https://192.168.0.10/v1'],
            ['https://172.16.0.1/v1'],
            ['https://100.64.0.1/v1'],
            ['https://0.0.0.0/v1'],
            ['https://[::1]/v1'],
            ['https://[fd00::1]/v1'],
            ['https://[fe80::1]/v1'],
            ['https://[::ffff:127.0.0.1]/v1'],
            ['https://localhost/v1'],
            ['https://api.localhost/v1'],
            ['https://internal.example/v1'],
            ['https://rebind.example/v1'],
        ];
    }

    #[DataProvider('refused')]
    public function testSettingsRefusePrivateAddresses(string $url): void
    {
        [$v, $errors] = Settings::validate(['model_base_url' => $url], ['model_base_url' => 'https://api.example.com/v1']);
        $this->assertCount(1, $errors, $url);
        $this->assertStringContainsString('refused', $errors[0]);
        $this->assertSame('https://api.example.com/v1', $v['model_base_url'], 'old value kept');
    }

    public function testPublicAddressesAreAccepted(): void
    {
        foreach (['https://api.example.com/v1', 'https://93.184.216.34/v1', 'https://[2606:4700::1111]/v1', ''] as $url) {
            [$v, $errors] = Settings::validate(['model_base_url' => $url], []);
            $this->assertSame([], $errors, $url);
            $this->assertSame($url, $v['model_base_url']);
        }
    }

    public function testCallTimeRefusalBeforeAnyRequest(): void
    {
        // A value stored before this check existed, or set through the yt_to_post_model_routes filter.
        foreach (['generic', 'openai'] as $kind) {
            $caller = new LlmJsonCaller([['kind' => $kind, 'model' => 'm', 'base_url' => 'https://127.0.0.1:8956/yt', 'token_cap' => 1000, 'temperature' => 0.2]], 'secret-key');
            try {
                $caller->call(new ModelRequest('article', 'article', ['type' => 'object'], 'system', 'input'));
                $this->fail('a loopback base URL must be refused for ' . $kind);
            } catch (ConfigurationException $e) {
                $this->assertStringContainsString('refused', $e->getMessage());
            }
        }
    }

    #[RunInSeparateProcess]
    public function testOperatorCanAllowALocalModel(): void
    {
        define('YT_TO_POST_MODEL_ALLOW_LOCAL', true);
        [$v, $errors] = Settings::validate(['model_base_url' => 'https://127.0.0.1:8443/v1'], []);
        $this->assertSame([], $errors);
        $this->assertSame('https://127.0.0.1:8443/v1', $v['model_base_url']);
    }
}
