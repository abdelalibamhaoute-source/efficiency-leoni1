<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    /**
     * Crée le compte administrateur initial.
     *
     * Aucun identifiant n'est versionné : le mot de passe vient de ADMIN_INITIAL_PASSWORD
     * ou, à défaut, est généré aléatoirement et affiché une seule fois dans la console.
     */
    public function run(): void
    {
        $email = env('ADMIN_INITIAL_EMAIL', 'admin@leoni.local');

        $admin = User::where('email', $email)->first();

        if ($admin) {
            if (! $admin->hasRole('admin')) {
                $admin->syncRoles(['admin']);
            }

            return;
        }

        $configuredPassword = env('ADMIN_INITIAL_PASSWORD');
        $password = $configuredPassword ?: Str::password(20);

        $admin = User::create([
            'name' => 'Administrateur LEONI',
            'email' => $email,
            'password' => $password,
            'role' => 'admin',
            'team_id' => null,
            'is_active' => true,
        ]);

        $admin->syncRoles(['admin']);

        if (! $configuredPassword) {
            $this->command?->warn("Compte administrateur créé : {$email} — mot de passe généré : {$password}");
            $this->command?->warn('Changez ce mot de passe immédiatement après la première connexion.');
        }
    }
}
