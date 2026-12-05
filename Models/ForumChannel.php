<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Studeo\Forum\Database\Factories\ForumChannelFactory;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int $order
 * @property bool $is_pinned
 * @property bool $is_enabled
 * @property-read int|null $threads_count
 * @property-read Collection<int, ForumThread> $threads
 */
class ForumChannel extends Model
{
    /** @use HasFactory<ForumChannelFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'order',
        'is_pinned',
        'is_enabled',
    ];

    public function getTable(): string
    {
        return Tables::name('channels');
    }

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'is_pinned' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<ForumThread, $this>
     */
    public function threads(): HasMany
    {
        return $this->hasMany(ForumThread::class, 'channel_id');
    }

    /**
     * @param  Builder<ForumChannel>  $query
     * @return Builder<ForumChannel>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_pinned')->orderBy('order')->orderBy('name');
    }

    /**
     * @param  Builder<ForumChannel>  $query
     * @return Builder<ForumChannel>
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    /**
     * @param  Builder<ForumChannel>  $query
     * @return Builder<ForumChannel>
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->where('is_pinned', true);
    }

    protected static function newFactory(): ForumChannelFactory
    {
        return ForumChannelFactory::new();
    }
}
