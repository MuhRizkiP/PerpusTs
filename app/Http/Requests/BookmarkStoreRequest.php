<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookmarkStoreRequest extends FormRequest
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
            'book_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:500'],
            'cover' => ['nullable', 'string', 'max:1000'],
            'authors' => ['nullable', 'string', 'max:500'],
        ];
    }
}
