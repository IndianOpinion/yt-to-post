<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Exception\YtToPostException;
use IndianOpinion\YtToPost\Jobs\JobState;
use IndianOpinion\YtToPost\Settings;
use IndianOpinion\YtToPost\Tests\TestCase;

/** default_author and default_category must name things that exist. */
final class DefaultIdsTest extends TestCase
{
    public function testSaveRefusesIdsThatDoNotExist(): void
    {
        \WpStub::$missingUsers = [999999999999];
        [$v, $errors] = Settings::validate(
            ['default_author' => '999999999999', 'default_category' => '999999999999'],
            ['default_author' => 2, 'default_category' => 5]
        );
        $this->assertCount(2, $errors);
        $this->assertStringContainsString('no user with id 999999999999', $errors[0]);
        $this->assertStringContainsString('no category with id 999999999999', $errors[1]);
        $this->assertSame(2, $v['default_author'], 'old value kept');
        $this->assertSame(5, $v['default_category'], 'old value kept');
    }

    public function testSaveAcceptsRealIdsAndZero(): void
    {
        [$v, $errors] = Settings::validate(['default_author' => '3', 'default_category' => '1'], []);
        $this->assertSame([], $errors);
        $this->assertSame(3, $v['default_author']);
        $this->assertSame(1, $v['default_category']);
        [$v, $errors] = Settings::validate(['default_author' => '0', 'default_category' => '0'], ['default_author' => 3]);
        $this->assertSame([], $errors);
        $this->assertSame(0, $v['default_author']);
    }

    public function testStaleStoredIdFallsBackToNone(): void
    {
        \WpStub::$missingUsers = [6];
        [$v, $errors] = Settings::validate(['default_author' => '6'], ['default_author' => 6]);
        $this->assertCount(1, $errors);
        $this->assertSame(0, $v['default_author']);
    }

    public function testDeletingTheDefaultAuthorReassignsOrClears(): void
    {
        $this->settings(['default_author' => 6]);
        \IndianOpinion\YtToPost\Plugin::boot(dirname(__DIR__, 2) . '/yt-to-post.php');
        do_action('deleted_user', 7, null);
        $this->assertSame(6, Settings::int('default_author'), 'another user: unchanged');
        do_action('deleted_user', 6, 2);
        $this->assertSame(2, Settings::int('default_author'), 'reassigned');
        $this->settings(['default_author' => 6]);
        do_action('deleted_user', 6, null);
        $this->assertSame(0, Settings::int('default_author'), 'cleared');
    }

    public function testJobForADeletedUserIsRefused(): void
    {
        $this->connect();
        \WpStub::$missingUsers = [6];
        $this->expectException(YtToPostException::class);
        $this->expectExceptionMessage('no user with id 6');
        $this->jobs->create(self::VID, ['user_id' => 6], 0, true);
    }

    public function testDraftForAUserDeletedMidJobGoesToTheDefaultAuthor(): void
    {
        $this->connect();
        $this->settings(['default_author' => 2]);
        $this->routeVideo($this->item());
        $this->routeCaptions([self::track('t1', 'en')]);
        $this->answerArticle();
        $this->createJob(self::VID, [], 3);
        \WpStub::$missingUsers = [3];
        $job = $this->runAll();
        $this->assertSame(JobState::DONE, $job->state);
        $this->assertSame(2, \WpStub::$posts[$job->postId]->post_author);
    }
}
