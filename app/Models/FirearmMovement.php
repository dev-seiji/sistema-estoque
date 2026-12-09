<?php

namespace App\Models;

use App\Enums\MovementDirection;
use App\Observers\FirearmMovementObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** O livro de entrada e saida: imutavel (observer + trigger no banco). */
#[ObservedBy(FirearmMovementObserver::class)]
class FirearmMovement extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** Mesmo default do banco. */
    protected $attributes = ['is_reversal' => false];

    protected function casts(): array
    {
        return [
            'direction' => MovementDirection::class,
            'is_reversal' => 'boolean',
            'delivery_snapshot' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function firearm(): BelongsTo
    {
        return $this->belongsTo(Firearm::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function reversedMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_movement_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_movement_id');
    }
}
