<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use Composer\Autoload\ClassLoader;
use IndianOpinion\YtToPost\Admin\Notices;
use IndianOpinion\YtToPost\Jobs\JobService;
use IndianOpinion\YtToPost\Jobs\JobState;
use IndianOpinion\YtToPost\Model\LlmJsonCaller;
use IndianOpinion\YtToPost\Plugin;
use IndianOpinion\YtToPost\Services;
use IndianOpinion\YtToPost\Tests\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * A model and key are saved but llm-json-php is not loaded, as happens when
 * the plugin is installed with Composer and the site does not load the
 * library. Jobs and notices must name the missing library, not a missing
 * model.
 */
final class MissingLibraryTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testJobsAndNoticesNameTheMissingLibrary(): void
    {
        foreach (spl_autoload_functions() as $loader) {
            if (is_array($loader) && $loader[0] instanceof ClassLoader) {
                $loader[0]->setPsr4('IndianOpinion\\LlmJson\\', []);
            }
        }
        self::assertFalse(LlmJsonCaller::available());
        $this->useSiteCaller();
        $this->settings(['model_ids' => 'test/model', 'llm_api_key' => 'k-123456', 'max_job_attempts' => 1]);
        $this->ready();

        $notices = implode(' ', (new Notices($this->services))->collect());
        self::assertStringContainsString('llm-json-php library is not loaded', $notices);

        $job = $this->runAll();
        self::assertSame(JobState::FAILED, $job->state);
        self::assertStringContainsString('llm-json-php library is not loaded', (string) $job->lastError);
        self::assertStringNotContainsString('No model is configured', (string) $job->lastError);
    }

    public function testNoModelStillSaysNoModel(): void
    {
        self::assertTrue(LlmJsonCaller::available());
        $this->useSiteCaller();
        $this->settings(['model_ids' => '', 'max_job_attempts' => 1]);
        $this->ready();

        $notices = implode(' ', (new Notices($this->services))->collect());
        self::assertStringNotContainsString('llm-json-php', $notices);

        $job = $this->runAll();
        self::assertSame(JobState::FAILED, $job->state);
        self::assertStringContainsString('No model is configured', (string) $job->lastError);
    }

    /** Use the caller the site would build from settings, not the fake. */
    private function useSiteCaller(): void
    {
        $this->services = new Services($this->repo, $this->clock, $this->http, $this->sleeper, $this->vault);
        Plugin::setServices($this->services);
        $this->jobs = new JobService($this->services, function (int $id, string $v, int $f): void {
            $this->scheduled[] = [$id, $v, $f];
        });
    }

    private function ready(): void
    {
        $this->connect();
        $this->routeVideo($this->item());
        $this->routeCaptions([self::track('t1', 'en')]);
        $this->createJob();
    }
}
