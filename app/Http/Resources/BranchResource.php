<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Branch
 */
class BranchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'code'        => $this->code,
            'status'      => $this->status,
            'tills'       => TillResource::collection($this->whenLoaded('tills')),
            'tills_count' => $this->whenCounted('tills'),
            'staff_count' => $this->whenCounted('staff'),
            'created_at'  => $this->created_at?->toISOString(),
        ];
    }
}
