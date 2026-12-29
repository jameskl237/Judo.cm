<?php

namespace App\Models;

use App\Enums\Sex;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Aucun champ en affectation de masse : tout passe par EventService.
class EventCategory extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sex' => Sex::class, 'min_age' => 'integer', 'max_age' => 'integer', 'limit_kg' => 'integer', 'over_kg' => 'integer', 'is_over' => 'boolean', 'contest_minutes' => 'integer', 'contest_day' => 'immutable_date'];
    }

    /** @return HasMany<Entry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /** L'âge compte l'année de l'événement, pas celle de l'engagement. */
    public function accepts(Athlete $athlete, Event $event): bool
    {
        $age = $event->starts_on->year - $athlete->birth_date->year;

        return $athlete->sex === $this->sex && $age >= $this->min_age && ($this->max_age === null || $age <= $this->max_age);
    }

    /** Au-dessus de la catégorie inférieure, et jusqu'à sa propre limite comprise : 66,00 kg entre en −66 kg, pas en −73 kg. */
    public function fits(float $weight): bool
    {
        return ($this->over_kg === null || $weight > $this->over_kg) && ($this->is_over || $weight <= $this->limit_kg);
    }

    /** « plus de 66 à 73 kg » */
    public function range(): string
    {
        return match (true) {
            $this->is_over => "plus de {$this->limit_kg} kg",
            $this->over_kg === null => "jusqu'à {$this->limit_kg} kg",
            default => "plus de {$this->over_kg} à {$this->limit_kg} kg",
        };
    }

    /** « Hommes −73 kg », pour les écrans de salle. */
    public function weightLabel(): string
    {
        return ($this->sex === Sex::Male ? 'Hommes' : 'Femmes').' '.($this->is_over ? '+' : '−').$this->limit_kg.' kg';
    }

    /** « Seniors · H −73 kg » @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => $this->age_name.' · '.($this->sex === Sex::Male ? 'H' : 'F').' '.($this->is_over ? '+' : '−').$this->limit_kg.' kg');
    }
}
