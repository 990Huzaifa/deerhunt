<?php

namespace App\Services;

use App\Models\Post;
use App\Models\PostRescoreReminder;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class PostRescoreReminderService
{
    protected const BATCH_LIMIT = 50;

    protected PostRescoreReminderSchedule $schedule;

    protected NotificationService $notificationService;

    public function __construct(
        PostRescoreReminderSchedule $schedule,
        NotificationService $notificationService
    ) {
        $this->schedule = $schedule;
        $this->notificationService = $notificationService;
    }

    public function defaults(): array
    {
        return PostRescoreReminderSchedule::DEFAULTS;
    }

    /**
     * @throws Exception
     */
    public function getForUserPost(User $user, int $postId): array
    {
        [$post, $root, $latest] = $this->resolveOwnedScoredPost($user, $postId);
        $reminder = $this->findReminder($user->id, $root->id);

        if (!$reminder) {
            throw new Exception('Reminder not found', 404);
        }

        return $this->toArray($reminder, $post, $root, $latest);
    }

    /**
     * @throws Exception
     */
    public function create(User $user, int $postId, array $input): array
    {
        [$post, $root, $latest] = $this->resolveOwnedScoredPost($user, $postId);

        if ($this->findReminder($user->id, $root->id)) {
            throw new Exception('Reminder already exists for this post', 400);
        }

        $config = $this->validatedConfig($input);
        $next = $this->schedule->nextEvent($config);

        $reminder = PostRescoreReminder::create([
            'user_id' => $user->id,
            'root_post_id' => $root->id,
            'frequency' => $config['frequency'],
            'growth_start_month' => $config['growth_start_month'],
            'growth_end_month' => $config['growth_end_month'],
            'hard_antler_month' => $config['hard_antler_month'],
            'hard_antler_day' => $config['hard_antler_day'],
            'is_active' => true,
            'next_fire_at' => $next['fire_at'],
            'next_kind' => $next['kind'],
        ]);

        return $this->toArray($reminder, $post, $root, $latest);
    }

    /**
     * @throws Exception
     */
    public function update(User $user, int $postId, array $input): array
    {
        [$post, $root, $latest] = $this->resolveOwnedScoredPost($user, $postId);
        $reminder = $this->findReminder($user->id, $root->id);

        if (!$reminder) {
            throw new Exception('Reminder not found', 404);
        }

        $config = $this->validatedConfig(array_merge($this->configFromReminder($reminder), $input));
        $next = $this->schedule->nextEvent($config);

        $reminder->fill([
            'frequency' => $config['frequency'],
            'growth_start_month' => $config['growth_start_month'],
            'growth_end_month' => $config['growth_end_month'],
            'hard_antler_month' => $config['hard_antler_month'],
            'hard_antler_day' => $config['hard_antler_day'],
        ]);

        if ($reminder->is_active) {
            $reminder->next_fire_at = $next['fire_at'];
            $reminder->next_kind = $next['kind'];
        }

        $reminder->save();

        return $this->toArray($reminder->fresh(), $post, $root, $latest);
    }

    /**
     * @throws Exception
     */
    public function turnOn(User $user, int $postId): array
    {
        [$post, $root, $latest] = $this->resolveOwnedScoredPost($user, $postId);
        $reminder = $this->findReminder($user->id, $root->id);

        if (!$reminder) {
            throw new Exception('Reminder not found', 404);
        }

        $next = $this->schedule->nextEvent($this->configFromReminder($reminder));

        $reminder->update([
            'is_active' => true,
            'next_fire_at' => $next['fire_at'],
            'next_kind' => $next['kind'],
        ]);

        return $this->toArray($reminder->fresh(), $post, $root, $latest);
    }

    /**
     * @throws Exception
     */
    public function turnOff(User $user, int $postId): array
    {
        [$post, $root, $latest] = $this->resolveOwnedScoredPost($user, $postId, false);
        $reminder = $this->findReminder($user->id, $root->id);

        if (!$reminder) {
            throw new Exception('Reminder not found', 404);
        }

        $reminder->update([
            'is_active' => false,
            'next_fire_at' => null,
            'next_kind' => null,
        ]);

        return $this->toArray($reminder->fresh(), $post, $root, $latest);
    }

    /**
     * @throws Exception
     */
    public function preview(User $user, int $postId, array $input = []): array
    {
        [$post, $root, $latest] = $this->resolveOwnedScoredPost($user, $postId);
        $reminder = $this->findReminder($user->id, $root->id);
        $base = $reminder ? $this->configFromReminder($reminder) : $this->defaults();
        $config = $this->validatedConfig(array_merge($base, $input));

        return [
            'post_id' => $post->id,
            'root_post_id' => $root->id,
            'latest_post_id' => $latest->id,
            'config' => $config,
            'events' => $this->schedule->preview($config),
        ];
    }

    public function deactivateForPost(Post $post): void
    {
        $root = $post->getRootPost();

        PostRescoreReminder::where('root_post_id', $root->id)
            ->update([
                'is_active' => false,
                'next_fire_at' => null,
                'next_kind' => null,
            ]);
    }

    public function deactivateForPostIds(array $postIds): void
    {
        $posts = Post::whereIn('id', $postIds)->get();

        foreach ($posts as $post) {
            $this->deactivateForPost($post);
        }
    }

    public function deactivateForUser(int $userId): void
    {
        PostRescoreReminder::where('user_id', $userId)
            ->update([
                'is_active' => false,
                'next_fire_at' => null,
                'next_kind' => null,
            ]);
    }

    public function processDueReminders(): int
    {
        $sent = 0;

        $reminders = PostRescoreReminder::query()
            ->with(['user', 'rootPost'])
            ->where('is_active', true)
            ->whereNotNull('next_fire_at')
            ->where('next_fire_at', '<=', now())
            ->orderBy('next_fire_at')
            ->limit(self::BATCH_LIMIT)
            ->get();

        foreach ($reminders as $reminder) {
            if ($this->dispatchDueReminder($reminder->id)) {
                $sent++;
            }
        }

        return $sent;
    }

    protected function dispatchDueReminder(int $reminderId): bool
    {
        return (bool) DB::transaction(function () use ($reminderId) {
            $reminder = PostRescoreReminder::query()
                ->with(['user', 'rootPost'])
                ->where('id', $reminderId)
                ->lockForUpdate()
                ->first();

            if (!$reminder || !$reminder->is_active || !$reminder->next_fire_at || $reminder->next_fire_at->gt(now())) {
                return false;
            }

            $user = $reminder->user;
            $root = $reminder->rootPost;

            if (!$this->canSend($user, $root)) {
                $reminder->update([
                    'is_active' => false,
                    'next_fire_at' => null,
                    'next_kind' => null,
                ]);

                return false;
            }

            $latest = $root->getLatestInChain();
            $kind = $reminder->next_kind ?: PostRescoreReminder::KIND_GROWTH;

            try {
                $this->sendPush($user, $root, $latest, $kind);
            } catch (Throwable $e) {
                Log::error('Rescore reminder push failed', [
                    'reminder_id' => $reminder->id,
                    'user_id' => $user->id,
                    'root_post_id' => $root->id,
                    'error' => $e->getMessage(),
                ]);

                return false;
            }

            $next = $this->schedule->nextEvent($this->configFromReminder($reminder), now('UTC'));

            $reminder->update([
                'last_sent_at' => now(),
                'last_sent_kind' => $kind,
                'next_fire_at' => $next['fire_at'],
                'next_kind' => $next['kind'],
            ]);

            return true;
        });
    }

    protected function sendPush(User $user, Post $root, Post $latest, string $kind): void
    {
        if ($kind === PostRescoreReminder::KIND_HARD_ANTLER) {
            $title = 'Antlers are hard';
            $body = 'Get his final score for this year.';
        } else {
            $title = 'Time to rescore';
            $body = 'Check how this rack has grown.';
        }

        $this->notificationService->send(
            $user->id,
            $user->id,
            'rescore_reminder',
            $title,
            $body,
            [
                'type' => 'rescore_reminder',
                'kind' => $kind,
                'root_post_id' => (string) $root->id,
                'latest_post_id' => (string) $latest->id,
                'post_id' => (string) $latest->id,
                'screen' => 'rescore',
            ]
        );
    }

    protected function canSend(?User $user, ?Post $root): bool
    {
        if (!$user || $user->is_delete || $user->is_active !== 'active') {
            return false;
        }

        if (!$root || $root->is_delete || $root->user_id !== $user->id || $root->ref_id) {
            return false;
        }

        $latest = $root->getLatestInChain();

        return !$latest->is_delete && $this->hasScore($latest);
    }

    /**
     * @throws Exception
     * @return array{0:Post,1:Post,2:Post}
     */
    protected function resolveOwnedScoredPost(User $user, int $postId, bool $requireScore = true): array
    {
        $post = Post::where('id', $postId)
            ->where('user_id', $user->id)
            ->whereNull('ref_id')
            ->first();

        if (!$post || $post->is_delete) {
            throw new Exception('Post not found', 404);
        }

        $root = $post->getRootPost();
        $latest = $root->getLatestInChain();

        if ($root->is_delete || $latest->is_delete) {
            throw new Exception('Post not found', 404);
        }

        if ($requireScore && !$this->hasScore($latest) && !$this->hasScore($root) && !$this->hasScore($post)) {
            throw new Exception('Reminder can only be set on a scored post', 400);
        }

        return [$post, $root, $latest];
    }

    protected function hasScore(Post $post): bool
    {
        return $post->score !== null && $post->score !== '';
    }

    protected function findReminder(int $userId, int $rootPostId): ?PostRescoreReminder
    {
        return PostRescoreReminder::where('user_id', $userId)
            ->where('root_post_id', $rootPostId)
            ->first();
    }

    /**
     * @throws Exception
     */
    protected function validatedConfig(array $input): array
    {
        try {
            return $this->schedule->normalize($input);
        } catch (InvalidArgumentException $e) {
            throw new Exception($e->getMessage(), 422);
        }
    }

    protected function configFromReminder(PostRescoreReminder $reminder): array
    {
        return [
            'frequency' => $reminder->frequency,
            'growth_start_month' => $reminder->growth_start_month,
            'growth_end_month' => $reminder->growth_end_month,
            'hard_antler_month' => $reminder->hard_antler_month,
            'hard_antler_day' => $reminder->hard_antler_day,
        ];
    }

    protected function toArray(PostRescoreReminder $reminder, Post $post, Post $root, Post $latest): array
    {
        return [
            'id' => $reminder->id,
            'post_id' => $post->id,
            'root_post_id' => $root->id,
            'latest_post_id' => $latest->id,
            'frequency' => $reminder->frequency,
            'growth_start_month' => $reminder->growth_start_month,
            'growth_end_month' => $reminder->growth_end_month,
            'hard_antler_month' => $reminder->hard_antler_month,
            'hard_antler_day' => $reminder->hard_antler_day,
            'is_active' => $reminder->is_active,
            'next_fire_at' => optional($reminder->next_fire_at)?->utc()->toIso8601String(),
            'next_kind' => $reminder->next_kind,
            'last_sent_at' => optional($reminder->last_sent_at)?->utc()->toIso8601String(),
            'last_sent_kind' => $reminder->last_sent_kind,
            'growth_reminder' => [
                'frequency' => $reminder->frequency,
                'growth_start_month' => $reminder->growth_start_month,
                'growth_end_month' => $reminder->growth_end_month,
            ],
            'hard_antler_reminder' => [
                'once_a_year' => true,
                'month' => $reminder->hard_antler_month,
                'day' => $reminder->hard_antler_day,
                'title' => 'Antlers are hard. Get his final score for this year.',
            ],
        ];
    }
}
