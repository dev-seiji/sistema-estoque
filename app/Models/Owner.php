<?php

namespace App\Models;

use App\Enums\OwnerDocumentType;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\ArchiveNotAllowedException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Owner extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /** Texto livre: o log registra so que mudou, nunca o conteudo (docs/lgpd.md). */
    public const FREE_TEXT = ['notes'];

    protected $guarded = ['id'];

    /** Dono com OS aberta não pode ser arquivado; o forceDelete já é barrado pelas FKs. */
    protected static function booted(): void
    {
        static::deleting(function (Owner $owner) {
            if (! $owner->isForceDeleting() && $owner->serviceOrders()->where('status', ServiceOrderStatus::Open)->exists()) {
                throw new ArchiveNotAllowedException('O proprietário tem OS aberta e não pode ser arquivado.');
            }
        });
    }

    /** Mesmo default do banco, para o log não registrar is_active null -> true. */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'document_type' => OwnerDocumentType::class,
            'is_active' => 'boolean',
        ];
    }

    public function firearms(): HasMany
    {
        return $this->hasMany(Firearm::class);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    // Sem dontLogEmptyChanges: mudanca so em campo protegido ou texto livre ainda gera o log "updated".
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->logExcept([
                'document', 'responsible_cpf', 'phone', 'email',
                'address_street', 'address_number', 'address_complement',
                'address_district', 'address_city', 'address_state', 'zip_code',
                'notes',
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
