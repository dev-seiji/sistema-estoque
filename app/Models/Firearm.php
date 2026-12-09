<?php

namespace App\Models;

use App\Enums\FirearmType;
use App\Enums\RegistrySystem;
use App\Exceptions\ArchiveNotAllowedException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Firearm extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /** open_service_order_id só muda pelas Actions, por atribuição direta (docs/modelo-de-dados.md). */
    protected $guarded = ['id', 'open_service_order_id'];

    /** Arma presente na oficina não pode ser arquivada; o forceDelete já é barrado pelas FKs. */
    protected static function booted(): void
    {
        static::deleting(function (Firearm $firearm) {
            if (! $firearm->isForceDeleting() && $firearm->newQuery()->whereKey($firearm->id)->value('open_service_order_id') !== null) {
                throw new ArchiveNotAllowedException('A arma está na oficina com uma OS aberta e não pode ser arquivada.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => FirearmType::class,
            'registry_system' => RegistrySystem::class,
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class)->withTrashed();
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FirearmMovement::class);
    }

    public function openServiceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'open_service_order_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->logExcept(['serial_number', 'registry_number']);
    }
}
