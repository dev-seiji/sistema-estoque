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

        [$value, $description, $color] = match (true) {
            $lines === null => ['Log do backup não encontrado', 'Confira a tarefa de backup no Agendador', 'danger'],
            $lastOk === null => ['Nenhum backup concluído no log', 'Confira a tarefa de backup no Agendador', 'danger'],
            $last['status'] === 'ERRO' => ['O último backup falhou', $last['message'], 'danger'],
            // Segunda olha a sexta: subWeekday pula sábado e domingo.
            $lastOk['at']->lt(now()->subWeekday()->startOfDay()) => ['Backup atrasado', 'Último backup: '.$lastOk['at']->timezone($tz)->format('d/m/Y H:i'), 'danger'],
            default => ['Último backup: '.$lastOk['at']->timezone($tz)->format('d/m/Y H:i'), $lastOk['message'], 'success'],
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
        $handle = $path ? @fopen($path, 'rb') : false;
        if ($handle === false) {
            return null;
        }

        $size = fstat($handle)['size'];
        $offset = max(0, $size - self::TAIL_BYTES);
        fseek($handle, $offset);
        $chunk = (string) stream_get_contents($handle);
        fclose($handle);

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
