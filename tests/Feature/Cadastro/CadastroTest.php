<?php

use App\Filament\Auth\Register;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    config(['auth.register_timebox' => 0]); // o tempo fixo de 1 s só atrasaria a suíte
});

function caPedir(string $email, string $nome = 'Fulano de Tal')
{
    return Livewire::test(Register::class)->fillForm(['name' => $nome, 'email' => $email])->call('register');
}

/** Títulos e corpos das notificações enviadas (lê como o assertNotified do Filament, que as consome). */
function caAvisos(): string
{
    app(NotificationMailbox::class)->flush();
    $caixa = new Notifications;
    $caixa->mount();
    $caixa->pullNotifications();

    return $caixa->notifications->map(fn ($n) => $n->getTitle().' | '.$n->getBody())->implode("\n");
}

it('a tela de login mostra "Não tem login? Faça aqui" e não tem "Esqueceu sua senha?" (D23)', function () {
    $this->get('/admin/login')->assertOk()
        ->assertSee('Não tem login?')->assertSee('Faça aqui')->assertDontSee('Esqueceu sua senha?')
        ->assertSee(Filament::getRegistrationUrl(), false);
    $this->get(Filament::getRegistrationUrl())->assertOk()->assertSee('Pedir acesso')
        ->assertSee('Usamos seu nome e e-mail para o administrador liberar o seu acesso e no registro de segurança do sistema.')
        ->assertDontSee('Confirmar senha');
});

it('o pedido cria a conta desativada, sem papel, sem autor e com senha que ninguém sabe; não loga', function () {
    caPedir('  Novo@Example.TEST ', '  Fulano de Tal  ')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getLoginUrl());

    $user = User::sole();
    expect($user->email)->toBe('novo@example.test')
        ->and($user->name)->toBe('Fulano de Tal')
        ->and($user->is_active)->toBeFalse()
        ->and($user->roles)->toBeEmpty()
        ->and($user->created_by)->toBeNull()
        ->and(caAvisos())->toContain('Pedido de acesso recebido')->toContain('te passar a senha')->not->toContain('wa.me');
    $this->assertGuest();
});

it('campos extras enviados pelo Livewire não chegam ao banco', function () {
    Livewire::test(Register::class)
        ->set('data.is_active', true)->set('data.role', 'admin')->set('data.password', 'Senha-Do-Atacante-1')
        ->fillForm(['name' => 'Fulano', 'email' => 'novo@example.test'])
        ->call('register');

    $user = User::sole();
    expect($user->is_active)->toBeFalse()->and($user->roles)->toBeEmpty()
        ->and(Hash::check('Senha-Do-Atacante-1', $user->password))->toBeFalse();
});

it('e-mail já cadastrado (ativo, pendente ou arquivado) recebe a mesma resposta e nada muda', function (string $estado) {
    $antigo = User::factory()->create(['email' => 'existe@example.test', 'password' => 'Senha-Original-1', 'app_authentication_secret' => null, 'is_active' => $estado !== 'pendente']);
    if ($estado === 'arquivado') {
        $antigo->delete();
    }

    caPedir('Existe@example.test', 'Outro Nome')->assertHasNoFormErrors()->assertRedirect(Filament::getLoginUrl());

    expect(caAvisos())->toContain('Pedido de acesso recebido')
        ->and(User::withTrashed()->count())->toBe(1)
        ->and(Hash::check('Senha-Original-1', $antigo->fresh()->password))->toBeTrue()
        ->and($antigo->fresh()->name)->not->toBe('Outro Nome');
})->with(['ativo', 'pendente', 'arquivado']);

it('conta ativada sem papel não entra; com papel entra', function () {
    $user = User::factory()->create(['email' => 'novo@example.test', 'password' => 'Senha-Do-Admin-1', 'app_authentication_secret' => null]);

    Livewire::test(Login::class)->fillForm(['email' => 'novo@example.test', 'password' => 'Senha-Do-Admin-1'])
        ->call('authenticate')->assertHasFormErrors(['email']);
    $this->assertGuest();

    $user->assignRole('viewer');
    Livewire::test(Login::class)->fillForm(['email' => 'novo@example.test', 'password' => 'Senha-Do-Admin-1'])
        ->call('authenticate')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
});

it('fluxo completo: pede acesso, o admin libera em Usuários com uma senha e a pessoa entra com ela', function () {
    caPedir('novo@example.test');
    $novo = User::sole();

    $this->actingAs(User::factory()->create()->assignRole('admin'));
    Livewire::test(EditUser::class, ['record' => $novo->id])
        ->fillForm(['role' => 'operator', 'is_active' => true, 'password' => 'Senha-Do-Admin-1'])
        ->call('save')->assertHasNoFormErrors();
    auth()->logout();

    Livewire::test(Login::class)->fillForm(['email' => 'novo@example.test', 'password' => 'Senha-Do-Admin-1'])
        ->call('authenticate')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($novo);
    expect($novo->fresh()->hasRole('operator'))->toBeTrue();
});

it('o aviso traz o link do WhatsApp do admin quando COMPANY_SUPPORT_WHATSAPP está preenchido', function () {
    config(['company.support_whatsapp' => '+55 (11) 99999-0000']);

    caPedir('novo@example.test');

    expect(caAvisos())->toContain('https://wa.me/5511999990000?text=')->toContain('Avise pelo WhatsApp');
});

it('mais de 5 pedidos na hora pelo mesmo IP são barrados', function () {
    foreach (range(1, 5) as $i) {
        caPedir("pessoa{$i}@example.test");
    }
    caPedir('pessoa6@example.test')->assertNoRedirect();

    expect(User::count())->toBe(5)->and(caAvisos())->toContain('Muitas tentativas de cadastro');
});

it('a auditoria do pedido não guarda senha', function () {
    caPedir('novo@example.test');

    $log = Activity::where('event', 'created')->where('subject_type', User::class)->sole();
    expect($log->toJson())->not->toContain('password')->not->toContain(User::sole()->password);
});

it('o aviso de "Pedir acesso" informa arquivamento e só mostra o contato de privacidade quando configurado', function () {
    config(['company.privacy_contact' => 'privacidade@oficina.test']);

    $this->get(Filament::getRegistrationUrl())->assertOk()
        ->assertSee('Pedidos não aprovados são arquivados.')
        ->assertSee('Dúvidas sobre os seus dados: privacidade@oficina.test.');

    config(['company.privacy_contact' => '']);

    $this->get(Filament::getRegistrationUrl())->assertOk()
        ->assertSee('Pedidos não aprovados são arquivados.')
        ->assertDontSee('Dúvidas sobre os seus dados:');
});
