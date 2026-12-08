<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PositionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'base_salary' => $this->when($request->user()?->isAdmin(), fn () => $this->base_salary),
            'hourly_rate' => $this->when($request->user()?->isAdmin(), fn () => $this->hourly_rate),
            'description' => $this->description,
            'is_active' => $this->is_active,
            'employee_count' => $this->whenLoaded('employees', fn () => $this->employees->count()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
