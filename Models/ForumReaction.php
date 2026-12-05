<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Forum\Database\Factories\ForumReactionFactory;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string $reactable_type
 * @property int $reactable_id
 * @property string $scope
 * @property ForumReactionType $type
 * @property Carbon|null $created_at
 */
class ForumReaction extends Model
{
    /** @use HasFactory<ForumReactionFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'reactable_type',
        'reactable_id',
        'scope',
        'type',
        'created_at',
    ];

    public function getTable(): string
    {
        return Tables::name('reactions');
    }

    protected function casts(): array
    {
        return [
            'reactable_id' => 'integer',
            'type' => ForumReactionType::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $reaction) {
            $reaction->scope = $reaction->scope ?? $reaction->type->scope();
            $reaction->created_at = $reaction->created_at ?? now();
        });
    }

    protected static function newFactory(): ForumReactionFactory
    {
        return ForumReactionFactory::new();
    }
}
