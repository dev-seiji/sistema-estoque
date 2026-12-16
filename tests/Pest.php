<?php

use App\Models\User;
use Filament\Auth\Pages\Login;
use Livewire\Features\SupportTesting\Testable;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature', 'Browser');

/**
 * Login pela tela com o 2FA do UserFactory: se o painel pedir o código, responde com o código do momento.
 */
function loginComCodigo(string $email, string $senha): Testable
{
    $tela = Livewire\Livewire::test(Login::class)->fillForm(['email' => $email, 'password' => $senha])->call('authenticate');

    if (filled($tela->get('userUndertakingMultiFactorAuthentication'))) {
        $segredo = User::where('email', $email)->first()->app_authentication_secret;
        $tela->fillForm(['multiFactor' => ['app' => ['code' => (new Google2FA)->getCurrentOtp($segredo)]]])->call('authenticate');
    }

    return $tela;
}
