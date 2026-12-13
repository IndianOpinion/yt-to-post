<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Jobs\Job;
use IndianOpinion\YtToPost\Jobs\JobState;
use IndianOpinion\YtToPost\Plugin;
use IndianOpinion\YtToPost\Tests\TestCase;

/** Tools > Export / Erase Personal Data covers the jobs a user created. */
final class PrivacyTest extends TestCase
{
    private function seed(int $user, string $state, string $video, string $transcript): Job
    {
        return $this->repo->insert(new Job([
            'videoId' => $video,
            'state' => $state,
            'userId' => $user,
            'source' => $transcript,
            'sourceKind' => 'transcript',
            'createdAt' => 1797100000,
            'metadata' => ['title' => 'Talk ' . $video],
        ]));
    }

    /** @return array<string,array{callback:callable}> */
    private function registered(string $hook): array
    {
        Plugin::boot(dirname(__DIR__, 2) . '/yt-to-post.php');
        $list = apply_filters($hook, []);
        $this->assertIsArray($list);
        $this->assertArrayHasKey('yt-to-post', $list);
        return $list;
    }

    public function testExporterReturnsTheUsersJobsWithTranscript(): void
    {
        $mine = $this->seed(2, JobState::DONE, 'h5victim001', 'victim transcript words');
        $this->seed(3, JobState::DONE, 'otheruser01', 'someone else');
        $export = $this->registered('wp_privacy_personal_data_exporters')['yt-to-post']['callback'];
        $out = $export('user2@example.test', 1);
        $this->assertTrue($out['done']);
        $this->assertCount(1, $out['data']);
        $this->assertSame('yt-to-post-job-' . $mine->id, $out['data'][0]['item_id']);
        $values = array_column($out['data'][0]['data'], 'value', 'name');
        $this->assertSame('h5victim001', $values['Video id']);
        $this->assertSame('victim transcript words', $values['Transcript']);
        $this->assertSame(['data' => [], 'done' => true], $export('nobody@example.org', 1));
    }

    public function testEraserDeletesFinishedJobsAndReportsRunningOnes(): void
    {
        $this->seed(2, JobState::DONE, 'h5victim001', 'victim transcript words');
        $this->seed(2, JobState::FAILED, 'h5victim002', 'more words');
        $running = $this->seed(2, JobState::QUEUED, 'h5victim003', 'still queued');
        $other = $this->seed(3, JobState::DONE, 'otheruser01', 'someone else');
        $erase = $this->registered('wp_privacy_personal_data_erasers')['yt-to-post']['callback'];
        $out = $erase('user2@example.test', 1);
        $this->assertTrue($out['items_removed']);
        $this->assertTrue($out['items_retained']);
        $this->assertTrue($out['done']);
        $this->assertStringContainsString('1 YouTube to draft job(s) are still queued', $out['messages'][0]);
        $left = array_map(static fn (Job $j): int => $j->id, $this->repo->list([], 100));
        sort($left);
        $this->assertSame([$running->id, $other->id], $left, "only the running job and the other user's job remain");
    }

    public function testEraserPagesThroughManyJobs(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->seed(2, JobState::DONE, sprintf('v%010d', $i), 'words');
        }
        $erase = $this->registered('wp_privacy_personal_data_erasers')['yt-to-post']['callback'];
        $out = $erase('user2@example.test', 1);
        $this->assertTrue($out['done']);
        $this->assertSame(0, $this->repo->count(['user_id' => 2]));
    }
}
