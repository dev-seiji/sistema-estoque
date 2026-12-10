<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Resposta neutra: e-mail desconhecido recebe a mesma mensagem (e o mesmo formulário limpo)
 * de um e-mail cadastrado, para a tela não revelar quem tem conta.
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    public function request(): void
    {
        // O Apache aceita qualquer Host; sem isto o link do e-mail usaria o Host do pedido (envenenamento do link).
        URL::forceRootUrl(config('app.url'));
        // Só aqui (o login usa a mesma chave): o envio por SMTP é síncrono e não pode revelar pelo tempo quem tem conta.
        $timebox = config('auth.timebox_duration');
        config(['auth.timebox_duration' => config('auth.password_reset_timebox', 3_000_000)]);

        try {
            parent::request();
        } catch (TransportExceptionInterface $e) {
            // SMTP fora do ar: registra e responde igual, senão o erro só aparece para e-mail cadastrado.
            report($e);
            // O token foi gravado antes do envio; sem apagar, o novo pedido cairia no throttle de 60 s sem e-mail.
            DB::table(config('auth.passwords.users.table'))->where('email', $this->getCredentialsFromFormData($this->data)['email'])->delete();
            $this->getSentNotification(Password::RESET_LINK_SENT)?->send();
            $this->form->fill();
        } finally {
            URL::forceRootUrl(null);
            config(['auth.timebox_duration' => $timebox]);
        }
    }

    /** O cadastro grava o e-mail em minúsculas e o PostgreSQL compara com maiúsculas e minúsculas. */
    protected function getCredentialsFromFormData(array $data): array
    {
        return ['email' => mb_strtolower(trim((string) $data['email']))];
    }

    protected function getFailureNotification(string $status): ?Notification
    {
        $this->form->fill();

        return $this->getSentNotification(Password::RESET_LINK_SENT);
    }

    /** Igual ao do Filament, mais o contato do administrador no WhatsApp quando COMPANY_SUPPORT_WHATSAPP está no .env. */
    public function content(Schema $schema): Schema
    {
        $whatsapp = preg_replace('/\D/', '', (string) config('company.support_whatsapp'));

        return $schema->components(array_filter([
            RenderHook::make(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_BEFORE),
            $this->getFormContentComponent(),
            RenderHook::make(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_AFTER),
            $whatsapp === '' ? null : Text::make(new HtmlString(
                'Não recebeu o e-mail? <a href="https://wa.me/'.$whatsapp.'?text='.rawurlencode('Preciso trocar minha senha do sistema.')
                .'" target="_blank" rel="noopener noreferrer" class="underline">Fale com o administrador pelo WhatsApp</a>.'
            )),
        ]));
    }
}
