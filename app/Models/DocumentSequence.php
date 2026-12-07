<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PK composta (prefix, year): so leitura via query. O incremento e o upsert SQL do SequenceGenerator (Fase 2).
 */
class DocumentSequence extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'last_number' => 'integer',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
