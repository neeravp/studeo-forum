<?php

declare(strict_types=1);

namespace Studeo\Forum\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Studeo\Forum\Rules\ThreadRules;

final class SaveThreadRequest extends FormRequest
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
        return Arr::except(ThreadRules::rules(), ['author_id', 'is_pinned', 'is_locked']);
    }
}
