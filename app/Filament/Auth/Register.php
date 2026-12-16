<?php

namespace App\Filament\Auth;

use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

/**
 * "Não tem login? Faça aqui" (D22): pede só nome e e-mail. A conta nasce desativada, sem papel e com senha
 * aleatória; o admin libera em Usuários (ativa, escolhe o papel e define a senha) e passa a senha à pessoa.
 * Sem senha no pedido, ninguém deixa uma conta "plantada" com o e-mail de outro. A resposta é a mesma
 * exista o e-mail ou não, e ninguém é logado aqui.
 */
class Register extends BaseRegister
{
    public function register(): ?RegistrationResponse
    {
        if ($this->hasRegisteredUser) {
            return null;
        }

        try {
            $this->rateLimit(5, 3600); // 5 pedidos por hora por IP: ninguém precisa de mais para pedir acesso
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();
        $this->hasRegisteredUser = true;

        // Tempo fixo: criar a conta não pode demorar mais que achar o e-mail já cadastrado.
        app(Timebox::class)->call(function () use ($data) {
            if (User::withTrashed()->where('email', $data['email'])->exists()) {
                return;
            }
            try {
                DB::transaction(fn () => User::create([
                    'name' => $data['name'], 'email' => $data['email'], 'password' => Str::password(32), 'is_active' => false,
                ]));
            } catch (UniqueConstraintViolationException) {
                // Clique duplo: o outro pedido criou a mesma conta; a resposta continua igual.
            }
        }, (int) config('auth.register_timebox', 1_000_000));

        Notification::make()
            ->title('Pedido de acesso recebido')
            ->body($this->getAvisoAoAdmin())
            ->success()
            ->persistent()
            ->send();

        $this->redirect(filament()->getLoginUrl());

        return null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([$this->getNameFormComponent(), $this->getEmailFormComponent()]);
    }

    protected function getNameFormComponent(): Component
    {
        return parent::getNameFormComponent()->trim();
    }

    /** Sem ->unique(): o erro "e-mail já cadastrado" revelaria quem tem conta. */
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/register.form.email.label'))
            ->trim()
            ->email()
            ->notRegex('/[<>]/')
            ->required()
            ->maxLength(255)
            // Para que servem os dados, arquivamento e canal de privacidade (LGPD, art. 9º, II, IV e VII).
            ->helperText($this->getAvisoPrivacidade())
            ->dehydrateStateUsing(fn (string $state) => mb_strtolower($state));
    }

    private function getAvisoPrivacidade(): string
    {
        $texto = 'Usamos seu nome e e-mail para o administrador liberar o seu acesso e no registro de segurança do sistema. Pedidos não aprovados são arquivados.';
        $canal = trim((string) config('company.privacy_contact'));

        return $canal === '' ? $texto : $texto." Dúvidas sobre os seus dados: {$canal}.";
    }

    private function getAvisoAoAdmin(): string
    {
        $texto = 'O administrador vai liberar seu acesso e te passar a senha.';
        $whatsapp = preg_replace('/\D/', '', (string) config('company.support_whatsapp'));

        return $whatsapp === '' ? $texto : $texto.' <a href="https://wa.me/'.$whatsapp.'?text='
            .rawurlencode('Pedi acesso ao sistema, pode liberar?').'" target="_blank" rel="noopener noreferrer" class="underline">Avise pelo WhatsApp</a>.';
    }
}
