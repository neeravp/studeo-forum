<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Studeo\Forum\Enums\ForumPostStatus;

final class ModerateContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ForumPostStatus::class)],
        ];
    }
}
