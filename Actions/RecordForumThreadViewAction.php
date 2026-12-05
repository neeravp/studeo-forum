<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Support\PublicAction;

#[PublicAction('Records anonymous thread view counts without a host actor.')]
final class RecordForumThreadViewAction
{
    /**
     * Increment views count for a forum thread.
     */
    public function __invoke(ForumThread|int $thread): void
    {
        $this->incrementViews($thread);
    }

    private function incrementViews(ForumThread|int $thread): void
    {
        $threadId = $thread instanceof ForumThread ? $thread->id : $thread;

        ForumThread::query()->where('id', $threadId)->increment('views_count');
    }
}
