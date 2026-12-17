<?php

namespace App\Filament\Widgets;

use App\Policies\Roles;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Estado do backup diário pelo backup.log (contrato da Fase 5, F5-019/F5-021): só o admin. */
class BackupStatusWidget extends StatsOverviewWidget
{
    /** O log cresce uma linha por execução: basta o final dele. */
    public const TAIL_BYTES = 65536;

    protected static ?int $sort = 0;

    // O backup roda poucas vezes por dia: não precisa reler o log a cada 5 s.
    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && Roles::admin($user);
    }

    protected function getStats(): array
    {
        $lines = self::readLines(config('backup.log_path'));
        $lastOk = collect($lines ?? [])->last(fn (array $l) => $l['status'] === 'OK');
        $last = $lines ? end($lines) : null;
        $tz = config('app.timezone');
        // Descrição nunca vazia: o Filament só pinta a cor na descrição, e sem ela o alerta não acende.
        $agendador = 'Confira a tarefa de backup no Agendador';
        $erro = ($last['status'] ?? null) === 'ERRO' && $last['message'] !== '' ? $last['message'] : $agendador;

        [$value, $description, $color] = match (true) {
            $lines === null => ['Log do backup não encontrado', $agendador, 'danger'],
            $lastOk === null => ['Nenhum backup concluído no log', $erro, 'danger'],
            $last['status'] === 'ERRO' => ['O último backup falhou', $erro, 'danger'],
            // Segunda olha a sexta: subWeekday pula sábado e domingo.
            $lastOk['at']->lt(now($tz)->subWeekday()->startOfDay()) => ['Backup atrasado', 'Último backup: '.$lastOk['at']->timezone($tz)->format('d/m/Y H:i'), 'danger'],
            default => ['Último backup: '.$lastOk['at']->timezone($tz)->format('d/m/Y H:i'), $lastOk['message'] !== '' ? $lastOk['message'] : 'Backup em dia', 'success'],
        };

        return [Stat::make('Backup', $value)->description($description)->color($color)];
    }

    /**
     * Linhas válidas do final do log ("<ISO 8601> OK|ERRO <mensagem>"), em ordem; null se o log não existe ou não abre.
     *
     * @return list<array{at: CarbonImmutable, status: string, message: string}>|null
     */
    public static function readLines(?string $path): ?array
    {
        // is_file: no Linux o fopen de uma pasta não falha. Qualquer falha de leitura conta como log ilegível.
        if (! $path || ! is_file($path) || ($handle = @fopen($path, 'rb')) === false) {
            return null;
        }

        try {
            $stat = fstat($handle);
            $offset = $stat === false ? 0 : max(0, $stat['size'] - self::TAIL_BYTES);
            $chunk = $stat !== false && fseek($handle, $offset) === 0 ? stream_get_contents($handle) : false;
        } finally {
            fclose($handle);
        }
        if ($chunk === false) {
            return null;
        }

        $raw = preg_split('/\r?\n/', $chunk);
        if ($offset > 0) {
            array_shift($raw); // a primeira linha do trecho pode estar cortada
        }

        $lines = [];
        foreach ($raw as $line) {
            $line = trim(str_replace("\u{FEFF}", '', $line));
            if (! preg_match('/^(\S+) (OK|ERRO)(?: (.*))?$/', $line, $m)) {
                continue;
            }
            $at = rescue(fn () => CarbonImmutable::createFromFormat(DATE_ATOM, $m[1]), null, false);
            // Ida e volta: o PHP aceita mês 13 ou hora 99 transbordando para outra data.
            if (! $at || $at->format(DATE_ATOM) !== $m[1]) {
                continue;
            }
            $lines[] = ['at' => $at, 'status' => $m[2], 'message' => $m[3] ?? ''];
        }

        return $lines;
    }
}
