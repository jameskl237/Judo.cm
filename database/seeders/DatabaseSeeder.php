<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\Licence;
use App\Models\Region;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Federation\LicenceService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Paramètres de départ, puis un compte fictif par rôle, mot de passe « password ». Jamais hors du poste de développement. */
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);

        if (! app()->environment('local', 'testing')) {
            $this->command?->error('Données fictives refusées hors du poste de développement.');

            return;
        }

        // Montants d'exemple des maquettes.
        $amounts = [
            'athlete_licence' => 5000, 'youth_licence' => 3000, 'coach_licence' => 10000,
            'referee_licence' => 10000, 'club_affiliation' => 50000, 'competition_entry' => 5000,
        ];
        foreach ($amounts as $type => $amount) {
            Fee::where(['type' => $type, 'amount' => 0, 'active' => false])->update(['amount' => $amount, 'active' => true]);
        }

        $clubs = [
            ['Club A', 'Douala', 'LIT'], ['Club B', 'Yaoundé', 'CEN'], ['Club C', 'Bafoussam', 'OUE'], ['Club M', 'Garoua', 'NOR'],
        ];
        foreach ($clubs as [$name, $city, $region]) {
            Club::firstOrCreate(['name' => $name], ['city' => $city, 'region_id' => Region::firstWhere('code', $region)->id]);
        }

        // [prénom, nom, club, naissance, sexe, limite de poids, grade]
        $athletes = [
            ['Athlète', 'A', 'Club A', '2001-04-12', 'M', 73, '1er dan'], ['Athlète', 'L', 'Club A', '2003-09-02', 'F', 57, '1er kyu'],
            ['Athlète', 'B', 'Club B', '1999-01-25', 'M', 73, '1er dan'], ['Athlète', 'C', 'Club C', '2000-06-18', 'M', 73, '2e dan'],
            ['Athlète', 'M', 'Club M', today()->subYears(16)->toDateString(), 'M', 66, '1er kyu'],
        ];
        foreach ($athletes as [$first, $last, $club, $birth, $sex, $limit, $grade]) {
            if (Athlete::where(['last_name' => $last, 'first_name' => $first])->doesntExist()) {
                Athlete::factory()->create([
                    'last_name' => $last, 'first_name' => $first, 'birth_date' => $birth, 'sex' => $sex,
                    'club_id' => Club::firstWhere('name', $club)->id,
                    'grade_id' => Grade::firstWhere('name', $grade)->id,
                    'weight_category_id' => WeightCategory::firstWhere(['sex' => $sex, 'limit_kg' => $limit, 'is_over' => false])->id,
                    'guardian_name' => $last === 'M' ? 'Parent M' : null,
                    'guardian_consented_at' => $last === 'M' ? now() : null,
                ]);
            }
        }

        foreach (Role::cases() as $role) {
            $email = str_replace('_', '-', $role->value).'@example.com';

            if (User::where('email', $email)->doesntExist()) {
                User::factory()->role($role)->create(['email' => $email, 'last_name' => $role->label(), 'first_name' => 'Démo']);
            }
        }

        // Le responsable de démonstration dirige le Club A.
        User::firstWhere('email', 'club-manager@example.com')?->roleAssignments()
            ->where('role', Role::ClubManager)->whereNull('scope_id')
            ->update(['scope_id' => Club::firstWhere('name', 'Club A')->id]);

        if (Licence::doesntExist()) {
            $this->seedLicences(app(LicenceService::class), app(PaymentService::class), app(SimulatedGateway::class));
        }
    }

    /** Une licence validée, une payée, une en attente de paiement ; les autres athlètes n'en ont pas. */
    private function seedLicences(LicenceService $licences, PaymentService $payments, SimulatedGateway $gateway): void
    {
        $agent = User::firstWhere('email', 'federation-agent@example.com');
        $request = fn (string $lastName): Licence => $licences->request($agent, [
            'function' => 'athlete', 'athlete_id' => Athlete::firstWhere(['first_name' => 'Athlète', 'last_name' => $lastName])->id,
        ]);
        $pay = fn (Licence $licence) => $payments->handleCallback(
            $gateway->callback($licences->pay($agent, $licence, ['operator' => 'mtn', 'phone' => '670000000']), true)
        );

        $pay($validated = $request('A'));
        $licences->approve($agent, $validated);
        $pay($request('B'));
        $request('L');
    }
}
