<?php

namespace App\Http\Requests;

use App\Enums\ReviewAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'action' => ['required', 'string', Rule::in(ReviewAction::values())],
            'note'   => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get the validated action as a ReviewAction enum.
     */
    public function getAction(): ReviewAction
    {
        return ReviewAction::from($this->validated('action'));
    }
}
