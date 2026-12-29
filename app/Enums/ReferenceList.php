<?php

namespace App\Enums;

use App\Models\AgeCategory;
use App\Models\CompetitionLevel;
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
    /** Barème du classement national (ATH-06). */
    case CompetitionLevels = 'points-classement';

    public function label(): string
    {
        return match ($this) {
            self::AgeCategories => __('Catégories d\'âge'),
            self::WeightCategories => __('Catégories de poids'),
            self::Grades => __('Grades'),
            self::Regions => __('Régions'),
            self::CompetitionLevels => __('Points du classement'),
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
            self::CompetitionLevels => CompetitionLevel::class,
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
            // Une moins bonne place ne rapporte jamais plus.
            self::CompetitionLevels => [
                'name' => ['required', 'string', 'max:50'],
                'points_1' => ['required', 'integer', 'between:0,10000'],
                'points_2' => ['required', 'integer', 'min:0', 'lte:rows.*.points_1'],
                'points_3' => ['required', 'integer', 'min:0', 'lte:rows.*.points_2'],
                'points_5' => ['required', 'integer', 'min:0', 'lte:rows.*.points_3'],
                'points_7' => ['required', 'integer', 'min:0', 'lte:rows.*.points_5'],
                'valid_months' => ['required', 'integer', 'between:1,60'],
            ],
        };
    }

    /** @return list<list<string>> groupes de colonnes qui doivent rester uniques */
    public function uniqueKeys(): array
    {
        return match ($this) {
            self::AgeCategories, self::Grades, self::CompetitionLevels => [['name']],
            self::WeightCategories => [['age_category_id', 'sex', 'limit_kg', 'is_over']],
            self::Regions => [['code'], ['name']],
        };
    }
}
