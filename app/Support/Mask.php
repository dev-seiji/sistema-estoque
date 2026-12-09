<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Máscara da "Lista única de campos protegidos" (docs/lgpd.md) para quem não é admin nem operator.
 * Aplicar antes do valor chegar à tela (estado do Livewire), nunca só na formatação.
 */
final class Mask
{
    public const CPF_FIELDS = ['responsible_cpf', 'delivered_to_document'];

    public const TAIL_FIELDS = [
        'serial_number', 'registry_number', 'craf_number', 'transit_doc_number',
        'return_transit_doc_number', 'delivered_to_id_doc',
    ];

    public const HIDDEN_FIELDS = [
        'phone', 'email', 'address_street', 'address_number', 'address_complement',
        'address_district', 'address_city', 'address_state', 'zip_code',
    ];

    public const SNAPSHOT_FIELDS = ['owner_snapshot', 'firearm_snapshot', 'delivery_snapshot'];

    public const HIDDEN = '(oculto)';

    /** Mascara para todo papel que não seja admin ou operator (viewer, sem papel ou sem login). */
    public static function active(?User $user = null): bool
    {
        $user ??= auth()->user();

        return ! ($user instanceof User && $user->hasAnyRole([UserRole::Admin->value, UserRole::Operator->value]));
    }

    /** 12345678909 → ***.456.789-** */
    public static function cpf(?string $value): ?string
    {
        if (blank($value)) {
            return $value;
        }
        $digits = Documents::digits($value);

        return strlen($digits) === 11
            ? '***.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-**'
            : self::tail($value);
    }

    /** Só os 4 últimos caracteres; com 4 ou menos, nada aparece. */
    public static function tail(?string $value): ?string
    {
        if (blank($value)) {
            return $value;
        }

        return mb_strlen($value) <= 4 ? '****' : '****'.mb_substr($value, -4);
    }

    public static function hidden(mixed $value): ?string
    {
        return blank($value) ? null : self::HIDDEN;
    }

    /** owners.document: CPF ou CNPJ, decidido pelo tamanho. */
    public static function document(?string $value): ?string
    {
        return strlen(Documents::digits($value)) === 11 ? self::cpf($value) : self::tail($value);
    }

    /** Mascara pelo nome da coluna; campos fora da lista voltam sem mudança. */
    public static function field(string $field, mixed $value): mixed
    {
        if (is_array($value) && in_array($field, self::SNAPSHOT_FIELDS, true)) {
            return self::snapshot($value);
        }
        if (! is_string($value) && ! is_numeric($value)) {
            return $value;
        }

        return match (true) {
            $field === 'document' => self::document((string) $value),
            in_array($field, self::CPF_FIELDS, true) => self::cpf((string) $value),
            in_array($field, self::TAIL_FIELDS, true) => self::tail((string) $value),
            in_array($field, self::HIDDEN_FIELDS, true) => self::hidden($value),
            default => $value,
        };
    }

    /** Snapshot JSONB (owner_snapshot, firearm_snapshot, delivery_snapshot) com cada campo protegido mascarado. */
    public static function snapshot(?array $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }
        foreach ($snapshot as $key => $value) {
            $snapshot[$key] = self::field((string) $key, $value);
        }

        return $snapshot;
    }

    /** Atalho para telas: mascara só quando o usuário logado precisa. */
    public static function forCurrentUser(string $field, mixed $value): mixed
    {
        return self::active() ? self::field($field, $value) : $value;
    }
}
