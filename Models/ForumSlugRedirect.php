<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Forum\Database\Factories\ForumSlugRedirectFactory;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property string $entity_type
 * @property int $entity_id
 * @property string $old_slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ForumSlugRedirect extends Model
{
    /** @use HasFactory<ForumSlugRedirectFactory> */
    use HasFactory;

    protected $fillable = [
        'entity_type',
        'entity_id',
        'old_slug',
    ];

    public function getTable(): string
    {
        return Tables::name('slug_redirects');
    }

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
        ];
    }

    protected static function newFactory(): ForumSlugRedirectFactory
    {
        return ForumSlugRedirectFactory::new();
    }
}
