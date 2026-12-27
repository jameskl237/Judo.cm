<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Un compte fictif par rôle, mot de passe « password ». Jamais hors du poste de développement. */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('Données fictives refusées hors du poste de développement.');

            return;
        }

        foreach (Role::cases() as $role) {
            $email = str_replace('_', '-', $role->value).'@example.com';

            if (User::where('email', $email)->doesntExist()) {
                User::factory()->role($role)->create(['email' => $email, 'last_name' => $role->label(), 'first_name' => 'Démo']);
            }
        }
    }
}
