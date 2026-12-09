<?php

namespace App\Actions\Custody;

use Illuminate\Support\Facades\DB;

/** Numeração da OS por upsert atômico; chamar por último na transação (seção 3.1). */
final readonly class SequenceGenerator
{
    public function next(string $prefix = 'OS', ?int $year = null): string
    {
        $year ??= now()->year;

        $row = DB::selectOne(
            'INSERT INTO document_sequences (prefix, year, last_number, updated_at)
             VALUES (?, ?, 1, NOW())
             ON CONFLICT (prefix, year)
             DO UPDATE SET last_number = document_sequences.last_number + 1, updated_at = NOW()
             RETURNING last_number',
            [$prefix, $year],
            false, // sempre na conexão de escrita
        );

        return sprintf('%s-%d-%06d', $prefix, $year, $row->last_number);
    }
}
