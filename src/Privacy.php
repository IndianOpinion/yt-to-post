<?php

declare(strict_types=1);

namespace IndianOpinion\YtToPost;

use IndianOpinion\YtToPost\Jobs\Job;
use IndianOpinion\YtToPost\Jobs\JobRepository;
use IndianOpinion\YtToPost\Jobs\JobState;

/**
 * Personal data export and erasure (Tools > Export / Erase Personal Data)
 * for the jobs a user created. A job holds the user's id and the
 * transcript, which can contain personal data about the people speaking.
 *
 * Erasure deletes the user's finished jobs. A job that is still queued,
 * running or held is kept and reported, because deleting it under a
 * running worker would break that run; erase again once it has finished
 * or been cancelled. Drafts are posts and are left to WordPress.
 */
final class Privacy
{
    public const ID = 'yt-to-post';
    public const PAGE = 50;

    public function __construct(private readonly JobRepository $jobs)
    {
    }

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public static function exporters(mixed $exporters): mixed
    {
        if (is_array($exporters)) {
            $exporters[self::ID] = [
                'exporter_friendly_name' => __('YouTube to draft jobs', 'yt-to-post'),
                'callback' => static fn (string $email, int $page = 1): array => (new self(Plugin::services()->jobs))->export($email, $page),
            ];
        }
        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public static function erasers(mixed $erasers): mixed
    {
        if (is_array($erasers)) {
            $erasers[self::ID] = [
                'eraser_friendly_name' => __('YouTube to draft jobs', 'yt-to-post'),
                'callback' => static fn (string $email, int $page = 1): array => (new self(Plugin::services()->jobs))->erase($email, $page),
            ];
        }
        return $erasers;
    }

    /**
     * @return array{data: list<array{group_id:string,group_label:string,item_id:string,data:list<array{name:string,value:string}>}>, done: bool}
     */
    public function export(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['data' => [], 'done' => true];
        }
        $page = max(1, $page);
        $jobs = $this->jobs->list(['user_id' => $userId], self::PAGE, ($page - 1) * self::PAGE);
        $data = [];
        foreach ($jobs as $job) {
            $data[] = [
                'group_id' => 'yt-to-post-jobs',
                'group_label' => __('YouTube to draft jobs', 'yt-to-post'),
                'item_id' => 'yt-to-post-job-' . $job->id,
                'data' => self::fields($job),
            ];
        }
        return ['data' => $data, 'done' => count($jobs) < self::PAGE];
    }

    /**
     * Erases in pages. Deleted rows leave the list, so every page reads
     * from the start and skips the jobs it keeps.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        $out = ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        if ($userId === 0) {
            return $out;
        }
        $kept = 0;
        $offset = 0;
        $deleted = 0;
        do {
            $jobs = $this->jobs->list(['user_id' => $userId], self::PAGE, $offset);
            foreach ($jobs as $job) {
                if (!JobState::isTerminal($job->state)) {
                    $kept++;
                    $offset++;
                    continue;
                }
                $this->jobs->delete($job->id);
                $deleted++;
            }
        } while (count($jobs) === self::PAGE && $deleted < 10 * self::PAGE);
        $out['items_removed'] = $deleted > 0;
        $out['done'] = count($jobs) < self::PAGE;
        if ($kept > 0) {
            $out['items_retained'] = true;
            $out['messages'][] = sprintf(
                /* translators: %d: number of jobs */
                __('%d YouTube to draft job(s) are still queued, running or held and were kept. Cancel them or let them finish, then erase again.', 'yt-to-post'),
                $kept
            );
        }
        return $out;
    }

    /** @return list<array{name:string,value:string}> */
    private static function fields(Job $job): array
    {
        $meta = $job->metadata ?? [];
        $transcript = $job->decodedTranscript()?->text() ?? (string) ($job->source ?? '');
        $fields = [
            ['name' => __('Job', 'yt-to-post'), 'value' => (string) $job->id],
            ['name' => __('Video id', 'yt-to-post'), 'value' => $job->videoId],
            ['name' => __('Video title', 'yt-to-post'), 'value' => (string) ($meta['title'] ?? '')],
            ['name' => __('State', 'yt-to-post'), 'value' => $job->state],
            ['name' => __('Draft', 'yt-to-post'), 'value' => $job->postId > 0 ? (string) $job->postId : ''],
            ['name' => __('Created', 'yt-to-post'), 'value' => $job->createdAt > 0 ? gmdate('Y-m-d H:i:s', $job->createdAt) . ' UTC' : ''],
            ['name' => __('Rights confirmed', 'yt-to-post'), 'value' => $job->arg('rights_confirmed') === true ? __('yes', 'yt-to-post') : __('no', 'yt-to-post')],
            ['name' => __('Transcript', 'yt-to-post'), 'value' => $transcript],
        ];
        return array_values(array_filter($fields, static fn (array $f): bool => $f['value'] !== ''));
    }

    private static function userId(string $email): int
    {
        if (!function_exists('get_user_by')) {
            return 0;
        }
        $user = get_user_by('email', $email);
        return $user instanceof \WP_User ? (int) $user->ID : 0;
    }
}
