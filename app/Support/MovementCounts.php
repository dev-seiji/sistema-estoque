<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Entradas e saídas reais do livro por dia ou mês, no fuso da aplicação (tela Movimentação).
 * Real = nem estorno (is_reversal) nem movimento que foi estornado (há linha com reverses_movement_id apontando para ele).
 */
final class MovementCounts
{
    /**
     * Um item por dia/mês de [$from, $to), em ordem, com zero onde não houve movimento.
     *
     * @param  'day'|'month'  $unit
     * @return array<string, array{date: CarbonImmutable, in: int, out: int}> chave Y-m-d do início do dia/mês
     */
    public static function series(string $unit, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = config('app.timezone');
        // occurred_at é TIMESTAMPTZ: AT TIME ZONE dá a hora local, sem depender do fuso da sessão do PostgreSQL.
        $rows = DB::select(<<<'SQL'
            SELECT to_char(date_trunc(?, m.occurred_at AT TIME ZONE ?), 'YYYY-MM-DD') AS bucket, m.direction, count(*) AS total
            FROM firearm_movements m
            WHERE NOT m.is_reversal
              AND NOT EXISTS (SELECT 1 FROM firearm_movements r WHERE r.reverses_movement_id = m.id)
              AND m.occurred_at >= ? AND m.occurred_at < ?
            GROUP BY 1, 2
            SQL, [$unit, $tz, $from->format('Y-m-d H:i:sP'), $to->format('Y-m-d H:i:sP')]);

        $series = [];
        for ($d = $from; $d->lt($to); $d = $d->add(1, $unit)) {
            $series[$d->format('Y-m-d')] = ['date' => $d, 'in' => 0, 'out' => 0];
        }
        foreach ($rows as $row) {
            if (isset($series[$row->bucket])) {
                $series[$row->bucket][$row->direction] = (int) $row->total;
            }
        }

        return $series;
    }
}
