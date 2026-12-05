<?php

declare(strict_types=1);

namespace Studeo\Forum\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Studeo\Forum\Rules\CustomAbilityRules;
use Studeo\Forum\Support\Tables;

final class CustomForumAbilityService
{
    public function __construct(private readonly ForumAbilityCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): int
    {
        $data = $this->validatedAttributes($attributes);
        $this->ensureKeyIsUnique($data['key']);

        $id = $this->insertCustomAbility($data);
        $this->catalog->forget();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $id, array $attributes): bool
    {
        $existingKey = $this->findKeyById($id);

        if ($existingKey === null) {
            return false;
        }

        $this->ensureKeyIsUnchanged($existingKey, $attributes);
        $data = $this->validatedAttributes([...$attributes, 'key' => $existingKey]);

        return $this->persistUpdatedMetadata($id, $data);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{key: string, label: string, description: ?string, enabled: bool}
     */
    public function validatedAttributes(array $attributes): array
    {
        $validated = Validator::make(
            [...$attributes, 'enabled' => $attributes['enabled'] ?? true],
            CustomAbilityRules::rules(),
        )->validate();

        return $this->normalizeValidatedAttributes($validated);
    }

    /**
     * @param  array{key: string, label: string, description: ?string, enabled: bool}  $data
     */
    private function insertCustomAbility(array $data): int
    {
        $timestamp = now();

        return (int) DB::table(Tables::name('custom_abilities'))->insertGetId([
            ...$data,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    /**
     * @param  array{key: string, label: string, description: ?string, enabled: bool}  $data
     */
    private function persistUpdatedMetadata(int $id, array $data): bool
    {
        $updated = DB::table(Tables::name('custom_abilities'))
            ->where('id', $id)
            ->update([
                'label' => $data['label'],
                'description' => $data['description'],
                'enabled' => $data['enabled'],
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            $this->catalog->forget();
        }

        return $updated > 0;
    }

    private function ensureKeyIsUnique(string $key): void
    {
        if (DB::table(Tables::name('custom_abilities'))->where('key', $key)->exists()) {
            throw ValidationException::withMessages([
                'key' => ["The ability [{$key}] already exists."],
            ]);
        }
    }

    private function findKeyById(int $id): ?string
    {
        $key = DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('key');

        return is_string($key) ? $key : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ensureKeyIsUnchanged(string $existingKey, array $attributes): void
    {
        if ($this->requestsKeyChange($existingKey, $attributes)) {
            throw ValidationException::withMessages([
                'key' => ['Custom ability keys cannot be changed after creation.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function requestsKeyChange(string $existingKey, array $attributes): bool
    {
        return array_key_exists('key', $attributes) && $attributes['key'] !== $existingKey;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{key: string, label: string, description: ?string, enabled: bool}
     */
    private function normalizeValidatedAttributes(array $validated): array
    {
        $key = $validated['key'] ?? null;
        $label = $validated['label'] ?? null;
        $description = $validated['description'] ?? null;

        return [
            'key' => is_string($key) ? $key : '',
            'label' => is_string($label) ? $label : '',
            'description' => is_string($description) ? $description : null,
            'enabled' => (bool) ($validated['enabled'] ?? true),
        ];
    }
}
