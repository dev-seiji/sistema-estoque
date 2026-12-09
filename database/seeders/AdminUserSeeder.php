<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

// Cria o primeiro admin com dados digitados no console. A senha nunca fica no código.
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        if (User::role(UserRole::Admin->value)->exists()) {
            $this->command?->info('Já existe um usuário admin. Nada a fazer.');

            return;
        }

        // Mesmo critério do Laravel (ConfiguresPrompts): sem terminal, o ask() devolve null e o laço não termina.
        if (! $this->command || $this->command->option('no-interaction') || ! defined('STDIN') || ! stream_isatty(STDIN)) {
            throw new RuntimeException(
                'Nenhum usuário admin existe e o console não é interativo. '
                .'Rode php artisan db:seed num console interativo para digitar nome, e-mail e senha do admin.'
            );
        }

        do {
            $name = trim((string) $this->command->ask('Nome do admin'));
        } while ($name === '');

        while (true) {
            $email = mb_strtolower(trim((string) $this->command->ask('E-mail do admin')));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->command->error('E-mail inválido.');
            } elseif (User::where('email', $email)->exists()) {
                $this->command->error('Já existe um usuário com esse e-mail.');
            } else {
                break;
            }
        }

        while (true) {
            $password = (string) $this->command->secret('Senha do admin (mínimo 12 caracteres)', false);

            if (mb_strlen($password) < 12) {
                $this->command->error('A senha precisa ter pelo menos 12 caracteres.');
            } elseif ($password !== (string) $this->command->secret('Repita a senha', false)) {
                $this->command->error('As senhas não conferem.');
            } else {
                break;
            }
        }

        // created_by fica nulo: o seeder não tem autor (docs/modelo-de-dados.md).
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password, // o cast 'hashed' do model gera o hash
        ]);

        $user->assignRole(UserRole::Admin->value);

        $this->command->info("Usuário admin {$email} criado.");
    }
}
