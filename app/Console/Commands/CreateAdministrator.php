<?php

namespace App\Console\Commands;

use App\Services\Identity\AccountService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateAdministrator extends Command
{
    protected $signature = 'compte:creer-admin {email} {--nom=Administrateur} {--prenom=Judo.cm}';

    protected $description = "Crée un administrateur et affiche son lien d'activation";

    public function handle(AccountService $accounts): int
    {
        try {
            $url = $accounts->bootstrapAdministrator([
                'email' => $this->argument('email'),
                'last_name' => $this->option('nom'),
                'first_name' => $this->option('prenom'),
            ]);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Compte créé. Lien d'activation, valable 72 heures :");
        $this->line($url);

        return self::SUCCESS;
    }
}
