<?php

namespace App\Models;

use App\Enums\ServiceOrderStatus;
use App\Enums\TransitDocType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ServiceOrder extends Model
{
    use LogsActivity;

    /** Texto livre: o log registra so que mudou, nunca o conteudo (docs/lgpd.md). */
    public const FREE_TEXT = ['service_requested', 'service_performed', 'reference_notes', 'dpa_base_fix_notes'];

    protected $guarded = ['id'];

    /** Mesmos defaults do banco, para o log não registrar null -> valor. */
    protected $attributes = ['status' => 'open', 'dpa_base_fix_pending' => false];

    protected function casts(): array
    {
        return [
            'owner_snapshot' => 'array',
            'firearm_snapshot' => 'array',
            'craf_valid_until' => 'immutable_date',
            'transit_doc_type' => TransitDocType::class,
            'transit_doc_valid_until' => 'immutable_date',
            'transit_doc_archived' => 'boolean',
            'status' => ServiceOrderStatus::class,
            'received_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'return_transit_doc_valid_until' => 'immutable_date',
            'dpa_base_entry_at' => 'immutable_datetime',
            'dpa_base_exit_at' => 'immutable_datetime',
            'dpa_base_fix_pending' => 'boolean',
        ];
    }

    public function firearm(): BelongsTo
    {
        return $this->belongsTo(Firearm::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by')->withTrashed();
    }

    public function dpaBaseEntryBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dpa_base_entry_by')->withTrashed();
    }

    public function dpaBaseExitBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dpa_base_exit_by')->withTrashed();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FirearmMovement::class);
    }

    // Sem dontLogEmptyChanges: mudanca so em campo protegido ou texto livre ainda gera o log "updated".
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->logExcept([
                'delivered_to_document', 'delivered_to_id_doc', 'craf_number',
                'transit_doc_number', 'return_transit_doc_number',
                'owner_snapshot', 'firearm_snapshot',
                'service_requested', 'service_performed', 'reference_notes', 'dpa_base_fix_notes',
            ]);
    }

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        if ($eventName !== 'updated') {
            return;
        }

        $changed = array_values(array_intersect(self::FREE_TEXT, array_keys($this->getChanges())));

        if ($changed !== []) {
            $activity->properties = $activity->properties->put('free_text_changed', $changed);
        }
    }
}
