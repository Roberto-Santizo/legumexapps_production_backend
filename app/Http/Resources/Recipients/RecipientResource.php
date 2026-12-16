<?php

namespace App\Http\Resources\Recipients;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipientResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'weight' => (float) $this->weight,
            'createdBy' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'createdAt' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
