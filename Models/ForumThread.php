<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Studeo\Forum\Database\Factories\ForumThreadFactory;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property int $channel_id
 * @property string $title
 * @property string $slug
 * @property bool $is_pinned
 * @property bool $is_locked
 * @property bool $is_enabled
 * @property int $views_count
 * @property int $answers_count
 * @property int|null $best_answer_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ForumChannel $channel
 * @property-read Collection<int, ForumTag> $tags
 * @property-read ForumPost|null $post
 * @property-read Collection<int, ForumAnswer> $answers
 * @property-read ForumAnswer|null $bestAnswer
 */
class ForumThread extends Model
{
    /** @use HasFactory<ForumThreadFactory> */
    use HasFactory;

    protected $fillable = [
        'channel_id',
        'title',
        'slug',
        'is_pinned',
        'is_locked',
        'is_enabled',
        'views_count',
        'answers_count',
        'best_answer_id',
    ];

    public function getTable(): string
    {
        return Tables::name('threads');
    }

    protected function casts(): array
    {
        return [
            'channel_id' => 'integer',
            'is_pinned' => 'boolean',
            'is_locked' => 'boolean',
            'is_enabled' => 'boolean',
            'views_count' => 'integer',
            'answers_count' => 'integer',
            'best_answer_id' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return BelongsTo<ForumChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(ForumChannel::class, 'channel_id');
    }

    /**
     * @return BelongsToMany<ForumTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ForumTag::class, Tables::name('thread_tag'), 'thread_id', 'tag_id');
    }

    /**
     * @return HasOne<ForumPost, $this>
     */
    public function post(): HasOne
    {
        return $this->hasOne(ForumPost::class, 'thread_id');
    }

    /**
     * @return HasMany<ForumAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(ForumAnswer::class, 'thread_id');
    }

    /**
     * @return BelongsTo<ForumAnswer, $this>
     */
    public function bestAnswer(): BelongsTo
    {
        return $this->belongsTo(ForumAnswer::class, 'best_answer_id');
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->where('is_pinned', true);
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_enabled', true)
            ->whereHas('channel', fn (Builder $channelQuery): Builder => $channelQuery->where('is_enabled', true))
            ->whereHas('post', fn (Builder $postQuery): Builder => $postQuery->where('status', ForumPostStatus::Active->value));
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    public function scopePopular(Builder $query): Builder
    {
        return $query->withAggregate('post', 'likes_count')
            ->orderByDesc('post_likes_count')
            ->orderByDesc('views_count');
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    public function scopeSolved(Builder $query): Builder
    {
        return $query->whereNotNull('best_answer_id');
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    public function scopeUnanswered(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'answers',
            fn (Builder $answerQuery): Builder => $answerQuery->where('status', ForumPostStatus::Active->value),
        );
    }

    public function isSolved(): bool
    {
        return $this->best_answer_id !== null;
    }

    protected static function newFactory(): ForumThreadFactory
    {
        return ForumThreadFactory::new();
    }
}
