<?php

namespace App\Http\Resources;

use App\Models\Club;
use App\Models\User;
use App\Services\Identity\AccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Club */
class ClubResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user('sanctum');
        $federal = $user instanceof User && app(AccessService::class)->canManageClubs($user);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'acronym' => $this->acronym,
            'city' => $this->city,
            'region' => ['id' => $this->region->id, 'code' => $this->region->code, 'name' => $this->region->name],
            'address' => $this->address,
            'founded_on' => $this->founded_on?->toDateString(),
            'dojo' => $this->dojo,
            'tatami_count' => $this->tatami_count,
            'logo_url' => $this->logo_url,
            $this->mergeWhen($federal, fn (): array => [
                'active' => $this->active,
                'manager' => $this->manager?->only(['id', 'last_name', 'first_name', 'email', 'phone']),
            ]),
        ];
    }
}
