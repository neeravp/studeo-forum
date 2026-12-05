<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Studeo\Forum\Contracts\ForumReactableContract;
use Studeo\Forum\Database\Factories\ForumPostFactory;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property int $thread_id
 * @property string $author_id
 * @property string $body
 * @property ForumPostStatus $status
 * @property int $likes_count
 * @property int $dislikes_count
 * @property int $bookmarks_count
 * @property int $comments_count
 * @property Carbon|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ForumThread $thread
 * @property-read Collection<int, ForumComment> $comments
 * @property-read Collection<int, ForumComment> $allComments
 */
class ForumPost extends Model implements ForumReactableContract
{
    /** @use HasFactory<ForumPostFactory> */
    use HasFactory;

    protected $fillable = [
        'thread_id',
        'author_id',
        'body',
        'status',
        'likes_count',
        'dislikes_count',
        'bookmarks_count',
        'comments_count',
        'approved_at',
    ];

    public function getTable(): string
    {
        return Tables::name('posts');
    }

    protected function casts(): array
    {
        return [
            'thread_id' => 'integer',
            'status' => ForumPostStatus::class,
            'likes_count' => 'integer',
            'dislikes_count' => 'integer',
            'bookmarks_count' => 'integer',
            'comments_count' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getAuthorId(): string
    {
        return $this->author_id;
    }

    public function incrementLikes(): void
    {
        $this->increment('likes_count');
    }

    public function decrementLikes(): void
    {
        $this->decrementCounter('likes_count');
    }

    public function incrementDislikes(): void
    {
        $this->increment('dislikes_count');
    }

    public function decrementDislikes(): void
    {
        $this->decrementCounter('dislikes_count');
    }

    public function incrementBookmarks(): void
    {
        $this->increment('bookmarks_count');
    }

    public function decrementBookmarks(): void
    {
        $this->decrementCounter('bookmarks_count');
    }

    private function decrementCounter(string $column): void
    {
        if (static::query()->whereKey($this->id)->where($column, '>', 0)->decrement($column) > 0) {
            $this->setAttribute($column, max(0, (int) $this->getAttribute($column) - 1));
        }
    }

    /**
     * @return BelongsTo<ForumThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'thread_id');
    }

    /**
     * @return HasMany<ForumComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ForumComment::class, 'post_id')->whereNull('answer_id');
    }

    /**
     * @return HasMany<ForumComment, $this>
     */
    public function allComments(): HasMany
    {
        return $this->hasMany(ForumComment::class, 'post_id');
    }

    /**
     * @param  Builder<ForumPost>  $query
     * @return Builder<ForumPost>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ForumPostStatus::Active->value);
    }

    /**
     * @param  Builder<ForumPost>  $query
     * @return Builder<ForumPost>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ForumPostStatus::PendingModeration->value,
            ForumPostStatus::Flagged->value,
        ]);
    }

    public function isActive(): bool
    {
        return $this->status === ForumPostStatus::Active;
    }

    protected static function newFactory(): ForumPostFactory
    {
        return ForumPostFactory::new();
    }
}
