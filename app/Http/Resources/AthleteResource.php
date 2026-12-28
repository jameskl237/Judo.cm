<?php

namespace App\Http\Resources;

use App\Models\Athlete;
use App\Models\User;
use App\Services\Athletes\AthleteService;
use App\Services\Identity\AccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Athlete */
class AthleteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user('sanctum');
        $access = app(AccessService::class);
        $manages = $user instanceof User
            && ($access->canManageAthletes($user, $this->club_id) || $access->canManageOwnPhoto($user, $this->user_id));

        return [
            'id' => $this->id,
            'last_name' => $this->last_name,
            'first_name' => $this->first_name,
            'sex' => $this->sex->value,
            'age_category' => app(AthleteService::class)->ageCategory($this->resource)?->name,
            'weight_category' => $this->weightCategory?->only(['id', 'label']),
            'grade' => $this->grade->only(['id', 'name', 'belt']),
            'club' => $this->club->only(['id', 'name', 'city']),
            'region' => $this->club->region->only(['code', 'name']),
            'photo_url' => $manages ? $this->photo_url : $this->public_photo_url,
            $this->mergeWhen($manages, fn (): array => [
                'birth_date' => $this->birth_date->toDateString(),
                'consented_at' => $this->consented_at->toIso8601String(),
                'guardian_name' => $this->guardian_name,
                'guardian_consented_at' => $this->guardian_consented_at?->toIso8601String(),
            ]),
        ];
    }
}
