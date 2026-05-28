<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemResource extends JsonResource
{
    /**
     * Explicit field list so the API shape never accidentally leaks new
     * columns and is easy to document.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'title'            => $this->title,
            'content'          => $this->content,
            'status'           => $this->status,
            'risk_score'       => $this->risk_score,
            'suggested_action' => $this->suggested_action,
            'flags'            => $this->flags ?? [],
            'reviewer_note'    => $this->reviewer_note,
            'reviewed_at'      => $this->reviewed_at?->toISOString(),
            'created_at'       => $this->created_at->toISOString(),
            'updated_at'       => $this->updated_at->toISOString(),
        ];
    }
}
