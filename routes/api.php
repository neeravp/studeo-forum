<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Studeo\Forum\Http\Controllers\AnswerController;
use Studeo\Forum\Http\Controllers\ChannelController;
use Studeo\Forum\Http\Controllers\CommentController;
use Studeo\Forum\Http\Controllers\DiscoveryController;
use Studeo\Forum\Http\Controllers\ImageController;
use Studeo\Forum\Http\Controllers\InteractionController;
use Studeo\Forum\Http\Controllers\ModerationController;
use Studeo\Forum\Http\Controllers\TagController;
use Studeo\Forum\Http\Controllers\ThreadController;
use Studeo\Forum\Http\Controllers\ThreadStateController;
use Studeo\Forum\Http\Middleware\EnsureForumActorAuthenticated;
use Studeo\Forum\Http\Middleware\EnsureForumGuestReadAllowed;
use Studeo\Forum\Http\Middleware\EnsureForumJsonResponse;

$prefix = trim((string) config('forum.routes.prefix', 'api/forum'), '/');
$configuredMiddleware = config('forum.routes.middleware', ['api']);
$baseMiddleware = array_values(array_unique([
    EnsureForumJsonResponse::class,
    SubstituteBindings::class,
    ...(is_array($configuredMiddleware) ? $configuredMiddleware : [$configuredMiddleware]),
]));

Route::middleware($baseMiddleware)->prefix($prefix)->group(function (): void {
    Route::middleware(EnsureForumGuestReadAllowed::class)->group(function (): void {
        Route::get('/channels', [ChannelController::class, 'index'])->name('forum.api.channels.index');
        Route::get('/tags', [TagController::class, 'index'])->name('forum.api.tags.index');
        Route::get('/threads', [ThreadController::class, 'index'])->name('forum.api.threads.index');
        Route::get('/threads/popular', [DiscoveryController::class, 'popular'])->name('forum.api.threads.popular');
        Route::get('/threads/trending', [DiscoveryController::class, 'trending'])->name('forum.api.threads.trending');
        Route::get('/threads/search', [DiscoveryController::class, 'search'])->name('forum.api.threads.search');
        Route::get('/threads/{slug}', [ThreadController::class, 'show'])->name('forum.api.threads.show');
        Route::get('/threads/{slug}/related', [DiscoveryController::class, 'related'])->name('forum.api.threads.related');
        Route::get('/leaderboard', [DiscoveryController::class, 'leaderboard'])->name('forum.api.leaderboard.index');
    });

    Route::middleware(EnsureForumActorAuthenticated::class)->group(function (): void {
        Route::post('/channels', [ChannelController::class, 'store'])->name('forum.api.channels.store');
        Route::put('/channels/{channel}', [ChannelController::class, 'update'])->name('forum.api.channels.update');
        Route::delete('/channels/{channel}', [ChannelController::class, 'destroy'])->name('forum.api.channels.destroy');
        Route::patch('/channels/{channel}/pin', [ChannelController::class, 'pin'])->name('forum.api.channels.pin');
        Route::patch('/channels/{channel}/enabled', [ChannelController::class, 'enabled'])->name('forum.api.channels.enabled');

        Route::post('/tags', [TagController::class, 'store'])->name('forum.api.tags.store');
        Route::put('/tags/{tag}', [TagController::class, 'update'])->name('forum.api.tags.update');
        Route::delete('/tags/{tag}', [TagController::class, 'destroy'])->name('forum.api.tags.destroy');

        Route::post('/threads', [ThreadController::class, 'store'])->name('forum.api.threads.store');
        Route::put('/threads/{thread}', [ThreadController::class, 'update'])->name('forum.api.threads.update');
        Route::delete('/threads/{thread}', [ThreadController::class, 'destroy'])->name('forum.api.threads.destroy');
        Route::patch('/threads/{thread}/pin', [ThreadStateController::class, 'pin'])->name('forum.api.threads.pin');
        Route::patch('/threads/{thread}/lock', [ThreadStateController::class, 'lock'])->name('forum.api.threads.lock');
        Route::patch('/threads/{thread}/enabled', [ThreadStateController::class, 'enabled'])->name('forum.api.threads.enabled');
        Route::patch('/threads/{thread}/best-answer/{answer}', [ThreadStateController::class, 'markBestAnswer'])->whereNumber('answer')->name('forum.api.threads.best-answer.mark');
        Route::delete('/threads/{thread}/best-answer', [ThreadStateController::class, 'unmarkBestAnswer'])->name('forum.api.threads.best-answer.unmark');

        Route::post('/threads/{thread}/answers', [AnswerController::class, 'store'])->name('forum.api.answers.store');
        Route::put('/answers/{answer}', [AnswerController::class, 'update'])->whereNumber('answer')->name('forum.api.answers.update');
        Route::delete('/answers/{answer}', [AnswerController::class, 'destroy'])->whereNumber('answer')->name('forum.api.answers.destroy');

        Route::post('/comments', [CommentController::class, 'store'])->name('forum.api.comments.store');
        Route::put('/comments/{comment}', [CommentController::class, 'update'])->whereNumber('comment')->name('forum.api.comments.update');
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->whereNumber('comment')->name('forum.api.comments.destroy');

        Route::post('/reactions', [InteractionController::class, 'toggleReaction'])->name('forum.api.reactions.toggle');
        Route::post('/flags', [InteractionController::class, 'storeFlag'])->name('forum.api.flags.store');

        Route::get('/moderation/queue', [ModerationController::class, 'queue'])->name('forum.api.moderation.queue');
        Route::patch('/moderation/{type}/{id}', [ModerationController::class, 'moderate'])->whereNumber('id')->name('forum.api.moderation.moderate');
        Route::get('/suspensions', [ModerationController::class, 'suspensions'])->name('forum.api.suspensions.index');
        Route::post('/suspensions', [ModerationController::class, 'suspend'])->name('forum.api.suspensions.store');
        Route::delete('/suspensions/{userId}', [ModerationController::class, 'unsuspend'])->name('forum.api.suspensions.destroy');

        Route::post('/images', [ImageController::class, 'store'])->name('forum.api.images.store');

        Route::get('/me/bookmarks', [DiscoveryController::class, 'bookmarks'])->name('forum.api.me.bookmarks');
        Route::get('/me/reputation', [DiscoveryController::class, 'reputation'])->name('forum.api.me.reputation');
    });
});
