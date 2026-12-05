<?php

declare(strict_types=1);

namespace Studeo\Forum\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Studeo\Forum\Database\Factories\ForumTagFactory;
use Studeo\Forum\Support\Slugs;
use Studeo\Forum\Support\Tables;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property-read int|null $threads_count
 * @property-read Collection<int, ForumThread> $threads
 */
class ForumTag extends Model
{
    /** @use HasFactory<ForumTagFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
    ];

    public function getTable(): string
    {
        return Tables::name('tags');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsToMany<ForumThread, $this>
     */
    public function threads(): BelongsToMany
    {
        return $this->belongsToMany(ForumThread::class, Tables::name('thread_tag'), 'tag_id', 'thread_id');
    }

    /**
     * Resolve a tag instance by instance, slug, or name, optionally creating it.
     */
    public static function resolve(self|string $tag, bool $createIfMissing = true): ?self
    {
        if ($tag instanceof self) {
            return $tag;
        }

        if (trim($tag) === '') {
            return null;
        }

        $found = static::findByIdentifier($tag);

        return match (true) {
            $found !== null => $found,
            $createIfMissing => static::createFromIdentifier($tag),
            default => null,
        };
    }

    /**
     * Find an existing tag by its slug or name.
     */
    public static function findByIdentifier(string $identifier): ?self
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return null;
        }

        $slug = static::normalizeSlug($trimmed);

        if ($slug === '') {
            return static::query()->where('name', $trimmed)->first();
        }

        return static::query()
            ->where('slug', $slug)
            ->orWhere('name', $trimmed)
            ->first();
    }

    /**
     * Create a new tag from a given string identifier.
     */
    public static function createFromIdentifier(string $identifier): self
    {
        $name = trim($identifier);
        $slug = static::normalizeSlug($name);

        return static::query()->create([
            'slug' => $slug !== '' ? $slug : Slugs::fallback('tag'),
            'name' => $name,
        ]);
    }

    /**
     * Convert an identifier into a normalized URL/database slug.
     */
    public static function normalizeSlug(string $identifier): string
    {
        return Str::slug($identifier);
    }

    protected static function newFactory(): ForumTagFactory
    {
        return ForumTagFactory::new();
    }
}
