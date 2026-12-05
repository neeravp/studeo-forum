<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Studeo\Forum\Contracts\ForumReactableContract;
use Studeo\Forum\Database\Factories\ForumCommentFactory;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property int $post_id
 * @property int|null $answer_id
 * @property string $author_id
 * @property string $body
 * @property ForumPostStatus $status
 * @property int $likes_count
 * @property int $dislikes_count
 * @property int $bookmarks_count
 * @property Carbon|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ForumPost $post
 * @property-read ForumAnswer|null $answer
 */
class ForumComment extends Model implements ForumReactableContract
{
    /** @use HasFactory<ForumCommentFactory> */
    use HasFactory;

    protected $fillable = [
        'post_id',
        'answer_id',
        'author_id',
        'body',
        'status',
        'likes_count',
        'dislikes_count',
        'bookmarks_count',
        'approved_at',
    ];

    public function getTable(): string
    {
        return Tables::name('comments');
    }

    protected function casts(): array
    {
        return [
            'post_id' => 'integer',
            'answer_id' => 'integer',
            'status' => ForumPostStatus::class,
            'likes_count' => 'integer',
            'dislikes_count' => 'integer',
            'bookmarks_count' => 'integer',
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
     * @return BelongsTo<ForumPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'post_id');
    }

    /**
     * @return BelongsTo<ForumAnswer, $this>
     */
    public function answer(): BelongsTo
    {
        return $this->belongsTo(ForumAnswer::class, 'answer_id');
    }

    /**
     * @param  Builder<ForumComment>  $query
     * @return Builder<ForumComment>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ForumPostStatus::Active->value);
    }

    /**
     * @param  Builder<ForumComment>  $query
     * @return Builder<ForumComment>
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

    public function isOnAnswer(): bool
    {
        return $this->answer_id !== null;
    }

    public function isOnQuestion(): bool
    {
        return $this->answer_id === null;
    }

    protected static function newFactory(): ForumCommentFactory
    {
        return ForumCommentFactory::new();
    }
}
