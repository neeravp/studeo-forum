<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Forum\Database\Factories\ForumFlagFactory;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string $flaggable_type
 * @property int $flaggable_id
 * @property ForumFlagReason $reason
 * @property string|null $notes
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 */
class ForumFlag extends Model
{
    /** @use HasFactory<ForumFlagFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'flaggable_type',
        'flaggable_id',
        'reason',
        'notes',
        'resolved_at',
        'created_at',
    ];

    public function getTable(): string
    {
        return Tables::name('flags');
    }

    protected function casts(): array
    {
        return [
            'flaggable_id' => 'integer',
            'reason' => ForumFlagReason::class,
            'resolved_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $flag) {
            $flag->created_at = $flag->created_at ?? now();
        });
    }

    /**
     * @param  Builder<ForumFlag>  $query
     * @return Builder<ForumFlag>
     */
    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    protected static function newFactory(): ForumFlagFactory
    {
        return ForumFlagFactory::new();
    }
}
