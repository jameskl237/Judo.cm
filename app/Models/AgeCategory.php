<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'min_age', 'max_age', 'ranked', 'active', 'position'])]
class AgeCategory extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['min_age' => 'integer', 'max_age' => 'integer', 'ranked' => 'boolean', 'active' => 'boolean', 'contest_rules' => 'array'];
    }
}
