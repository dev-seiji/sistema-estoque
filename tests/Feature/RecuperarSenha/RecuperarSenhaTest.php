<?php

use App\Filament\Auth\RequestPasswordReset;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordEmail;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as Aviso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification as Avisos;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Exception\TransportException;

uses(RefreshDatabase::class);

const RS_MENSAGEM = 'Se o e-mail estiver cadastrado, enviamos um link para redefinir a senha.';
const RS_NOVA = 'Nova-Senha-Forte-456';
const RS_LINK_INVALIDO = 'Este link de redefinição é inválido ou expirou. Peça um novo.';

/** A mesma notificação verde (título, corpo e cor) para qualquer e-mail. */
function rsAvisoNeutro(): Aviso
{
    return Aviso::make()->title(RS_MENSAGEM)
        ->body(__('filament-panels::auth/pages/password-reset/request-password-reset.notifications.sent.body'))->success();
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    config(['auth.password_reset_timebox' => 0]); // o tempo mínimo de 3 s só atrasaria a suíte
    Avisos::fake();
    $this->usuario = User::factory()->create(['email' => 'operador@example.test', 'password' => 'Senha-Antiga-123'])->assignRole('operator');
});

function rsPedir(string $email)
{
    return Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $email])->call('request');
}

/** Pede o link e devolve o token que foi no e-mail. */
function rsTokenEnviado(User $usuario): string
{
    rsPedir($usuario->email);
    $token = null;
    Avisos::assertSentTo($usuario, ResetPasswordEmail::class, function ($aviso) use (&$token) {
        $token = $aviso->token;

        return true;
    });

    return $token;
}

function rsRedefinir(string $email, string $token, string $senha = RS_NOVA)
{
    return Livewire::test(ResetPassword::class, ['email' => $email, 'token' => $token])
        ->fillForm(['password' => $senha, 'passwordConfirmation' => $senha])
        ->call('resetPassword');
}

it('a tela de login mostra o link "Esqueci a senha" para a página de pedido', function () {
    $this->get('/admin/login')->assertOk()->assertSee(Filament::getRequestPasswordResetUrl(), false);
    $this->get(Filament::getRequestPasswordResetUrl())->assertOk();
});

it('e-mail cadastrado recebe o link; o token fica no banco só com hash', function () {
    $token = rsTokenEnviado($this->usuario);

    $linha = DB::table('password_reset_tokens')->where('email', 'operador@example.test')->sole();
    expect($linha->token)->not->toBe($token)
        ->and(Hash::check($token, $linha->token))->toBeTrue();
    Avisos::assertSentTo($this->usuario, ResetPasswordEmail::class,
        fn ($aviso) => str_contains($aviso->url, $token) && str_contains($aviso->url, '/admin/password-reset/reset'));
});

it('o link do e-mail usa o APP_URL, não o Host do pedido', function () {
    config(['app.url' => 'http://192.168.0.10:8080']);
    URL::setRequest(Request::create('http://site-falso.example/'));

    rsTokenEnviado($this->usuario);

    Avisos::assertSentTo($this->usuario, ResetPasswordEmail::class,
        fn ($aviso) => str_starts_with($aviso->url, 'http://192.168.0.10:8080/admin/password-reset/reset')
            && ! str_contains($aviso->url, 'site-falso'));
    expect(url('/x'))->toBe('http://site-falso.example/x'); // a raiz volta ao normal depois do pedido
});

it('o tempo mínimo do pedido de link não vaza para o login (mesma chave de config)', function () {
    expect(config('auth.timebox_duration'))->toBe(200_000);

    rsPedir('ninguem@example.test');

    expect(config('auth.timebox_duration'))->toBe(200_000);
    Auth::forgetGuards();
    expect(Auth::guard('web'))->not->toBeNull(); // com null na chave o SessionGuard dava TypeError
});

it('SMTP fora do ar: e-mail cadastrado vê a mesma mensagem neutra e o erro vai para o log', function () {
    Exceptions::fake();
    Avisos::swap(new ChannelManager(app())); // o fake do beforeEach ocupa o lugar do ChannelManager no container
    Event::listen(NotificationSending::class, fn () => throw new TransportException('SMTP fora do ar'));

    rsPedir('operador@example.test')->assertNotified(rsAvisoNeutro())->assertSchemaStateSet(['email' => null]);

    Exceptions::assertReported(TransportException::class);
    expect(DB::table('password_reset_tokens')->count())->toBe(0); // o reenvio não cai no throttle de 60 s
});

it('com COMPANY_SUPPORT_WHATSAPP a página mostra o link do WhatsApp; sem ele, não', function () {
    $url = Filament::getRequestPasswordResetUrl();
    $this->get($url)->assertOk()->assertDontSee('wa.me', false);

    config(['company.support_whatsapp' => '+55 (18) 99999-0000']);
    $this->get($url)->assertOk()
        ->assertSee('https://wa.me/5518999990000?text=', false)
        ->assertSee('Fale com o administrador pelo WhatsApp');
});

it('resposta neutra: e-mail desconhecido, desativado ou arquivado vê a mesma mensagem e nada é enviado', function (string $caso) {
    $email = match ($caso) {
        'desconhecido' => 'ninguem@example.test',
        'desativado' => tap('operador@example.test', fn () => $this->usuario->update(['is_active' => false])),
        'arquivado' => tap('operador@example.test', fn () => $this->usuario->delete()),
    };

    rsPedir($email)->assertNotified(rsAvisoNeutro())->assertSchemaStateSet(['email' => null]);

    Avisos::assertNothingSent();
    expect(DB::table('password_reset_tokens')->count())->toBe(0);
})->with(['desconhecido', 'desativado', 'arquivado']);

it('e-mail cadastrado vê a mesma mensagem neutra', function () {
    rsPedir('operador@example.test')->assertNotified(rsAvisoNeutro())->assertSchemaStateSet(['email' => null]);
});

it('o link troca a senha uma única vez e depois deixa de valer', function () {
    $token = rsTokenEnviado($this->usuario);

    rsRedefinir('operador@example.test', $token)->assertHasNoFormErrors()->assertRedirect();
    expect(Hash::check(RS_NOVA, $this->usuario->fresh()->password))->toBeTrue()
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);

    rsRedefinir('operador@example.test', $token, 'Outra-Senha-789')->assertNoRedirect();
    expect(Hash::check(RS_NOVA, $this->usuario->fresh()->password))->toBeTrue();
});

it('o link vale até 30 minutos e expira depois', function () {
    $token = rsTokenEnviado($this->usuario);
    $this->travel(29)->minutes();
    rsRedefinir('operador@example.test', $token, 'Senha-Aos-29-Min')->assertRedirect();
    $this->usuario->update(['password' => 'Senha-Antiga-123']);

    $token = rsTokenEnviado($this->usuario);
    $this->travel(31)->minutes();

    rsRedefinir('operador@example.test', $token)->assertNoRedirect();
    expect(Hash::check('Senha-Antiga-123', $this->usuario->fresh()->password))->toBeTrue();
});

it('token inventado ou de outro e-mail não troca a senha', function () {
    $outro = User::factory()->create(['email' => 'outro@example.test', 'password' => 'Senha-Do-Outro-1'])->assignRole('viewer');
    $token = rsTokenEnviado($this->usuario);

    rsRedefinir('operador@example.test', 'token-inventado')->assertNoRedirect();
    rsRedefinir('outro@example.test', $token)->assertNoRedirect();

    expect(Hash::check('Senha-Antiga-123', $this->usuario->fresh()->password))->toBeTrue()
        ->and(Hash::check('Senha-Do-Outro-1', $outro->fresh()->password))->toBeTrue();
});

it('usuário desativado depois de pedir o link não consegue trocar a senha', function () {
    $token = rsTokenEnviado($this->usuario);
    $this->usuario->update(['is_active' => false]);

    rsRedefinir('operador@example.test', $token)->assertNoRedirect()->assertNotified(RS_LINK_INVALIDO);
    expect(Hash::check('Senha-Antiga-123', $this->usuario->fresh()->password))->toBeTrue();
});

it('o link do e-mail abre a página de nova senha; adulterado ou sem assinatura dá 403', function () {
    rsPedir('operador@example.test');
    $url = null;
    Avisos::assertSentTo($this->usuario, ResetPasswordEmail::class, function ($aviso) use (&$url) {
        $url = $aviso->url;

        return true;
    });

    $this->get($url)->assertOk();
    $this->get(str_replace('operador%40example.test', 'outro%40example.test', $url))->assertForbidden();
    $this->get(preg_replace('/&?signature=[^&]+/', '', $url))->assertForbidden();
});

it('e-mail digitado com maiúsculas também recebe o link', function () {
    rsPedir('Operador@Example.TEST');

    Avisos::assertSentTo($this->usuario, ResetPasswordEmail::class);
});

it('link pendente deixa de valer quando a conta muda', function (string $mudanca) {
    $token = rsTokenEnviado($this->usuario);

    match ($mudanca) {
        'senha trocada pelo admin' => $this->usuario->update(['password' => 'Senha-Do-Admin-1']),
        'e-mail trocado' => $this->usuario->update(['email' => 'novo@example.test']),
        'desativada' => $this->usuario->update(['is_active' => false]),
        'arquivada' => $this->usuario->delete(),
    };

    expect(DB::table('password_reset_tokens')->count())->toBe(0);

    // Recadastro com o mesmo e-mail (o índice único só vale para quem não está arquivado): o link antigo não serve.
    if ($mudanca === 'arquivada') {
        User::factory()->create(['email' => 'operador@example.test'])->assignRole('operator');
        rsRedefinir('operador@example.test', $token)->assertNoRedirect()->assertNotified(RS_LINK_INVALIDO);
    }
})->with(['senha trocada pelo admin', 'e-mail trocado', 'desativada', 'arquivada']);

it('a troca pelo link fica na auditoria como auth.password_reset, sem e-mail, senha nem token', function () {
    $token = rsTokenEnviado($this->usuario);
    rsRedefinir('operador@example.test', $token)->assertRedirect();

    $log = Activity::where('event', 'auth.password_reset')->sole();
    expect($log->subject_id)->toBe($this->usuario->id)
        ->and($log->properties->all())->toEqual(['user_id' => $this->usuario->id, 'ip' => '127.0.0.1'])
        // o 'created' do cadastro já guarda o e-mail (anterior a esta mudança); o resto não pode ter nada
        ->and(Activity::where('event', '!=', 'created')->get()->toJson())->not->toContain(RS_NOVA)->not->toContain($token)->not->toContain('operador@example.test');
});
