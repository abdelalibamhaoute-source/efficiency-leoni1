<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ShiftLeaderSeeder extends Seeder
{
    /**
     * Comptes shift leader de démonstration : jamais créés en production.
     * Les mots de passe sont générés aléatoirement et affichés une seule fois.
     * (Les équipes sont rattachées par leur nom réel défini dans TeamSeeder.)
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->info('Comptes de démonstration ignorés en production.');

            return;
        }

        $accounts = [
            ['name' => 'Salma', 'email' => 'salma@leoni.local', 'team' => 'ligne 01'],
            ['name' => 'Shift Leader B', 'email' => 'shift.b@leoni.local', 'team' => 'ligne 02'],
        ];

        foreach ($accounts as $account) {
            if (User::where('email', $account['email'])->exists()) {
                continue;
            }

            $team = Team::where('name', $account['team'])->first();

            if (! $team) {
                $this->command?->warn("Équipe « {$account['team']} » introuvable : compte {$account['email']} ignoré.");

                continue;
            }

            $password = Str::password(16);

            $user = User::create([
                'name' => $account['name'],
                'email' => $account['email'],
                'password' => $password,
                'role' => 'shift_leader',
                'team_id' => $team->id,
                'is_active' => true,
            ]);

            $user->syncRoles(['shift_leader']);

            $this->command?->warn("Compte {$account['email']} créé — mot de passe généré : {$password}");
        }
    }
}
