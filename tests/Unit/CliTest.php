<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Cli\Command;
use IndianOpinion\YtToPost\Jobs\Runner;
use IndianOpinion\YtToPost\Tests\TestCase;

/** WP-CLI commands, called the way WP-CLI calls them. */
final class CliTest extends TestCase
{
    private Command $cli;

    protected function setUp(): void
    {
        parent::setUp();
        \WP_CLI::reset();
        $this->connect();
        $this->settings(['default_author' => 1]);
        $this->cli = new Command($this->services, $this->jobs, new Runner($this->services));
    }

    public function testCreateAuthorFlagSetsTheJobUser(): void
    {
        \WpStub::$userId = 0;
        $this->cli->create([self::VID], ['author' => '2']);
        $job = $this->repo->latestForVideo(self::VID);
        $this->assertNotNull($job);
        $this->assertSame(2, $job->userId);
    }

    public function testCreateHonoursWpCliGlobalUser(): void
    {
        // WP-CLI's global --user=2 switches the current user before the command runs.
        \WpStub::$userId = 2;
        $this->cli->create([self::VID], []);
        $job = $this->repo->latestForVideo(self::VID);
        $this->assertNotNull($job);
        $this->assertSame(2, $job->userId);
    }

    public function testCreateFallsBackToDefaultAuthor(): void
    {
        \WpStub::$userId = 0;
        $this->cli->create([self::VID], []);
        $job = $this->repo->latestForVideo(self::VID);
        $this->assertNotNull($job);
        $this->assertSame(1, $job->userId);
    }

    public function testNoSubcommandDeclaresWpCliGlobalArguments(): void
    {
        // WP-CLI warns on, and then swallows, any subcommand argument that shares a global's name.
        $globals = ['user', 'url', 'path', 'ssh', 'http', 'skip-plugins', 'skip-themes', 'skip-packages', 'require', 'exec', 'context', 'color', 'no-color', 'debug', 'prompt', 'quiet'];
        foreach ((new \ReflectionClass(Command::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $doc = (string) $method->getDocComment();
            foreach ($globals as $g) {
                $this->assertDoesNotMatchRegularExpression('/^\s*\*\s*\[--' . preg_quote($g, '/') . '[=\]]/m', $doc, $method->getName() . ' declares --' . $g);
            }
        }
    }
}
