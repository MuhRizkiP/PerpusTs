<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReadingStatusUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['want', 'reading', 'finished', 'none'])],
            'title' => ['required_unless:status,none', 'nullable', 'string', 'max:500'],
            'cover' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
