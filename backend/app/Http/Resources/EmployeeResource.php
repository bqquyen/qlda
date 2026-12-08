<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'name' => $this->user?->name,
            'email' => $this->user?->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'date_of_birth' => $this->date_of_birth,
            'hire_date' => $this->hire_date,
            'is_active' => $this->is_active,
            'store' => $this->whenLoaded('store'),
            'position' => $this->whenLoaded('position', fn () => new PositionResource($this->position)),
            'pay_basis' => $this->when($request->user()?->isAdmin(), fn () => $this->pay_basis),
            'user' => $this->whenLoaded('user'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
