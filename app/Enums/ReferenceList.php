<?php

namespace App\Enums;

use App\Models\AgeCategory;
use App\Models\Grade;
use App\Models\Region;
use App\Models\WeightCategory;
use Illuminate\Database\Eloquent\Model;

/** Listes de référence que l'administrateur modifie sans toucher au code (ADM-09). */
enum ReferenceList: string
{
    case AgeCategories = 'categories-age';
    case WeightCategories = 'categories-poids';
    case Grades = 'grades';
    case Regions = 'regions';

    public function label(): string
    {
        return match ($this) {
            self::AgeCategories => __('Catégories d\'âge'),
            self::WeightCategories => __('Catégories de poids'),
            self::Grades => __('Grades'),
            self::Regions => __('Régions'),
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::AgeCategories => AgeCategory::class,
            self::WeightCategories => WeightCategory::class,
            self::Grades => Grade::class,
            self::Regions => Region::class,
        };
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return match ($this) {
            self::AgeCategories => [
                'name' => ['required', 'string', 'max:50'],
                'min_age' => ['required', 'integer', 'between:3,120'],
                'max_age' => ['nullable', 'integer', 'between:3,120', 'gte:rows.*.min_age'],
                'ranked' => ['boolean'],
            ],
            self::WeightCategories => [
                'age_category_id' => ['required', 'string', 'exists:age_categories,id'],
                'sex' => ['required', 'in:M,F'],
                'limit_kg' => ['required', 'integer', 'between:15,250'],
                'is_over' => ['boolean'],
            ],
            self::Grades => [
                'name' => ['required', 'string', 'max:30'],
                'belt' => ['required', 'string', 'max:30'],
            ],
            self::Regions => [
                'code' => ['required', 'string', 'alpha_num:ascii', 'max:5'],
                'name' => ['required', 'string', 'max:50'],
            ],
        };
    }

    /** @return list<list<string>> groupes de colonnes qui doivent rester uniques */
    public function uniqueKeys(): array
    {
        return match ($this) {
            self::AgeCategories, self::Grades => [['name']],
            self::WeightCategories => [['age_category_id', 'sex', 'limit_kg', 'is_over']],
            self::Regions => [['code'], ['name']],
        };
    }
}
