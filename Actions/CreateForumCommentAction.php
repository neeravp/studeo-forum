<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Events\ForumCommentCreated;
use Studeo\Forum\Exceptions\ForumContentNotFoundException;
use Studeo\Forum\Exceptions\InvalidCommentTargetException;
use Studeo\Forum\Exceptions\ThreadLockedException;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Services\ForumParticipationGuard;
use Studeo\Forum\Services\ForumProfanityFilterService;

final class CreateForumCommentAction
{
    public function __construct(
        private readonly ForumProfanityFilterService $filter,
        private readonly ForumAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ForumParticipationGuard $participation,
    ) {}

    public function __invoke(ForumCommentInput $data): ForumComment
    {
        $this->authorizeCommentCreation($data);

        return DB::transaction(function () use ($data): ForumComment {
            $this->participation->ensureNotSuspended($data->author_id);
            [$post, $answer] = $this->resolveOpenTargets($data);

            $status = $this->determineInitialStatus($data->body);
            $comment = $this->createCommentRecord($post, $answer, $data, $status);
            $this->finalizeCommentCreation($comment, $post, $answer, $status);

            return $comment;
        });
    }

    private function authorizeCommentCreation(ForumCommentInput $data): void
    {
        $context = new ForumAuthorizationContext(
            actorId: $data->author_id,
            ability: ForumAbility::CommentCreate,
            subject: $data->answer_id ?? $data->post_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create forum comments.');
        }
    }

    /**
     * @return array{0: ForumPost, 1: ?ForumAnswer}
     */
    private function resolveOpenTargets(ForumCommentInput $data): array
    {
        if ($data->answer_id !== null) {
            return $this->resolveAnswerTarget($data->answer_id, $data->post_id);
        }

        if ($data->post_id !== null) {
            return [$this->resolvePostTarget($data->post_id), null];
        }

        throw InvalidCommentTargetException::targetRequired();
    }

    /**
     * @return array{0: ForumPost, 1: ForumAnswer}
     */
    private function resolveAnswerTarget(int $answerId, ?int $expectedPostId): array
    {
        $answer = ForumAnswer::query()->with('thread.post')->find($answerId);

        if ($answer === null) {
            throw ForumContentNotFoundException::answer();
        }

        $post = $this->resolveAnswerRootPost($answer, $expectedPostId);
        $this->guardThreadIsOpen($answer->thread);

        return [$post, $answer];
    }

    private function resolveAnswerRootPost(ForumAnswer $answer, ?int $expectedPostId): ForumPost
    {
        $post = $answer->thread->post;

        if ($post === null) {
            throw ForumContentNotFoundException::post();
        }

        if ($this->postMismatchesExpected($post->id, $expectedPostId)) {
            throw InvalidCommentTargetException::answerPostMismatch();
        }

        return $post;
    }

    private function postMismatchesExpected(int $actualPostId, ?int $expectedPostId): bool
    {
        return $expectedPostId !== null && $actualPostId !== $expectedPostId;
    }

    private function resolvePostTarget(int $postId): ForumPost
    {
        $post = ForumPost::query()->with('thread')->find($postId);

        if ($post === null) {
            throw ForumContentNotFoundException::post();
        }

        $this->guardThreadIsOpen($post->thread);

        return $post;
    }

    private function guardThreadIsOpen(ForumThread $thread): void
    {
        if ($thread->is_locked) {
            throw ThreadLockedException::forComments();
        }
    }

    private function determineInitialStatus(string $body): ForumPostStatus
    {
        return $this->requiresModeration($body)
            ? ForumPostStatus::PendingModeration
            : ForumPostStatus::Active;
    }

    private function requiresModeration(string $body): bool
    {
        return $this->filter->containsProfanity($body) || $this->filter->exceedsLinkLimit($body);
    }

    private function createCommentRecord(
        ForumPost $post,
        ?ForumAnswer $answer,
        ForumCommentInput $data,
        ForumPostStatus $status,
    ): ForumComment {
        return ForumComment::create([
            'post_id' => $post->id,
            'answer_id' => $answer?->id,
            'author_id' => $data->author_id,
            'body' => $data->body,
            'status' => $status,
            'approved_at' => $status === ForumPostStatus::Active ? now() : null,
        ]);
    }

    private function finalizeCommentCreation(
        ForumComment $comment,
        ForumPost $post,
        ?ForumAnswer $answer,
        ForumPostStatus $status,
    ): void {
        $this->incrementTargetCommentCount($post, $answer, $status);
        $this->dispatchCreatedEvent($comment, $status);
    }

    private function incrementTargetCommentCount(ForumPost $post, ?ForumAnswer $answer, ForumPostStatus $status): void
    {
        if ($status !== ForumPostStatus::Active) {
            return;
        }

        if ($answer !== null) {
            ForumAnswer::query()->where('id', $answer->id)->increment('comments_count');

            return;
        }

        ForumPost::query()->where('id', $post->id)->increment('comments_count');
    }

    private function dispatchCreatedEvent(ForumComment $comment, ForumPostStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumCommentCreated(
            commentId: $comment->id,
            postId: $comment->post_id,
            answerId: $comment->answer_id,
            authorId: $comment->author_id,
            status: $status,
        )));
    }
}
