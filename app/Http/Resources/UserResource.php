<?php

namespace App\Http\Resources;

use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'last_name' => $this->last_name,
            'first_name' => $this->first_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'position' => $this->position,
            'locale' => $this->locale,
            'roles' => $this->roleAssignments->map(fn (RoleAssignment $assignment) => [
                'role' => $assignment->role->value,
                'label' => $assignment->role->label(),
                'scope_type' => $assignment->scope_type->value,
                'scope_id' => $assignment->scope_id,
            ])->all(),
        ];
    }
}
