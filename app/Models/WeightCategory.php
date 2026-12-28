<?php

namespace App\Models;

use App\Enums\Sex;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['age_category_id', 'sex', 'limit_kg', 'is_over', 'active', 'position'])]
class WeightCategory extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sex' => Sex::class, 'limit_kg' => 'integer', 'is_over' => 'boolean', 'active' => 'boolean'];
    }

    /** @return BelongsTo<AgeCategory, $this> */
    public function ageCategory(): BelongsTo
    {
        return $this->belongsTo(AgeCategory::class);
    }

    /** « −73 kg » ou « +100 kg ». @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => ($this->is_over ? '+' : '−').$this->limit_kg.' kg');
    }
}
