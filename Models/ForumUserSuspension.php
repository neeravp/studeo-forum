<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Forum\Database\Factories\ForumUserSuspensionFactory;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string $reason
 * @property Carbon|null $suspended_until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ForumUserSuspension extends Model
{
    /** @use HasFactory<ForumUserSuspensionFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'reason',
        'suspended_until',
    ];

    public function getTable(): string
    {
        return Tables::name('user_suspensions');
    }

    protected function casts(): array
    {
        return [
            'suspended_until' => 'datetime',
        ];
    }

    /**
     * @param  Builder<ForumUserSuspension>  $query
     * @return Builder<ForumUserSuspension>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(function (Builder $sub) {
            $sub->whereNull('suspended_until')
                ->orWhere('suspended_until', '>', now());
        });
    }

    public function isCurrentlySuspended(): bool
    {
        return $this->suspended_until === null || $this->suspended_until->isFuture();
    }

    protected static function newFactory(): ForumUserSuspensionFactory
    {
        return ForumUserSuspensionFactory::new();
    }
}
