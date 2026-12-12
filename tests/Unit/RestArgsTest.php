<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost\Tests\Unit;

use IndianOpinion\YtToPost\Rest\RestController;
use IndianOpinion\YtToPost\Tests\TestCase;

/** REST argument types: a string "false" must never mean yes. */
final class RestArgsTest extends TestCase
{
    private function rest(): RestController
    {
        return new RestController($this->services, $this->jobs);
    }

    public function testRoutesDeclareTypedArgs(): void
    {
        $this->rest()->register();
        $args = \WpStub::$routes[RestController::NS . '/jobs']['args'] ?? null;
        $this->assertIsArray($args);
        foreach (['force', 'allow_unlisted', 'override_limits', 'rights_confirmed'] as $flag) {
            $this->assertSame('boolean', $args[$flag]['type'] ?? null, $flag);
        }
        $this->assertSame('integer', $args['category']['type'] ?? null);
        $this->assertSame('integer', $args['user_id']['type'] ?? null);
        $this->assertSame('string', $args['video']['type'] ?? null);
        $this->assertTrue($args['video']['required'] ?? false);
        $this->assertSame([], array_diff(\IndianOpinion\YtToPost\Jobs\JobService::ARG_KEYS, array_keys($args)), 'every job argument has a schema');
        $this->assertSame('string', \WpStub::$routes[RestController::NS . '/jobs/(?P<id>\d+)/transcript']['args']['transcript']['type'] ?? null);
        $this->assertSame('string', \WpStub::$routes[RestController::NS . '/estimate']['args']['video']['type'] ?? null);
    }

    public function testFalseStringsAreStoredAsFalse(): void
    {
        $this->connect();
        $res = $this->rest()->create(new \WP_REST_Request([
            'video' => self::VID,
            'rights_confirmed' => 'false',
            'override_limits' => 'false',
            'allow_unlisted' => 'false',
            'force' => 'false',
        ]));
        $this->assertInstanceOf(\WP_REST_Response::class, $res);
        $this->assertSame(201, $res->get_status());
        $job = $this->repo->latestForVideo(self::VID);
        $this->assertNotNull($job);
        foreach (['rights_confirmed', 'override_limits', 'allow_unlisted', 'force'] as $flag) {
            $this->assertFalse($job->arg($flag), $flag);
        }
        $this->assertSame(0, $job->arg('rights_user'));
    }

    public function testTrueSpellingsStillMeanYes(): void
    {
        $this->connect();
        $this->rest()->create(new \WP_REST_Request(['video' => self::VID, 'rights_confirmed' => '1', 'allow_unlisted' => 'true', 'override_limits' => true]));
        $job = $this->repo->latestForVideo(self::VID);
        $this->assertNotNull($job);
        $this->assertTrue($job->arg('rights_confirmed'));
        $this->assertSame(1, $job->arg('rights_user'));
        $this->assertTrue($job->arg('allow_unlisted'));
        $this->assertTrue($job->arg('override_limits'));
    }

    public function testArraysWhereIdsBelongAreRefused(): void
    {
        $this->connect();
        $res = $this->rest()->create(new \WP_REST_Request(['video' => self::VID, 'category' => [1, 2]]));
        $this->assertInstanceOf(\WP_Error::class, $res);
        $this->assertSame(400, $res->get_error_data()['status']);
        $this->assertStringContainsString('category', $res->get_error_message());
        $res = $this->rest()->create(new \WP_REST_Request(['video' => self::VID, 'user_id' => []]));
        $this->assertInstanceOf(\WP_Error::class, $res);
        $this->assertStringContainsString('user_id', $res->get_error_message());
        $this->assertNull($this->repo->latestForVideo(self::VID));
    }
}
