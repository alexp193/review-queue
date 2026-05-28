<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewItemRequest extends FormRequest
{
    /**
     * No authentication — any reviewer can act on an item.
     */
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
            'action' => ['required', 'string', 'in:approve,reject'],
            'note'   => ['nullable', 'string', 'max:1000'],
        ];
    }
}
