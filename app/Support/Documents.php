<?php

namespace App\Support;

/** Normalização e validação de documentos e da identificação da arma (F2-007). */
final class Documents
{
    public static function digits(?string $value): string
    {
        return preg_replace('/\D/', '', $value ?? '');
    }

    public static function isValidCpf(string $cpf): bool
    {
        if (preg_match('/^\d{11}$/', $cpf) !== 1 || preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }

        for ($length = 9; $length <= 10; $length++) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $cpf[$i] * ($length + 1 - $i);
            }
            if ((int) $cpf[$length] !== ($sum * 10) % 11 % 10) {
                return false;
            }
        }

        return true;
    }

    public static function isValidCnpj(string $cnpj): bool
    {
        if (preg_match('/^\d{14}$/', $cnpj) !== 1 || preg_match('/^(\d)\1{13}$/', $cnpj) === 1) {
            return false;
        }

        foreach ([12, 13] as $length) {
            $sum = 0;
            $weight = $length - 7;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $cnpj[$i] * $weight;
                $weight = $weight === 2 ? 9 : $weight - 1;
            }
            $rest = $sum % 11;
            if ((int) $cnpj[$length] !== ($rest < 2 ? 0 : 11 - $rest)) {
                return false;
            }
        }

        return true;
    }

    public static function normalizeBrand(string $brand): string
    {
        return mb_strtoupper(trim($brand));
    }

    public static function normalizeSerial(string $serial): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', $serial));
    }

    public static function isValidSerial(string $serial): bool
    {
        // Exige ao menos uma letra ou dígito: "-", "." ou "/" sozinhos equivalem a série ausente (QA A1).
        // Até 40, o tamanho da coluna: o mb_strtoupper pode crescer o texto ("ß" vira "SS") depois do max:40 do formulário.
        return preg_match('/^(?=.*[A-Z0-9])[A-Z0-9.\/-]{1,40}\z/', $serial) === 1;
    }

    /** Escapa \\, % e _ para o termo de busca valer literal num LIKE/ILIKE (achado 16 da revisão da Fase 3). */
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /** 12345678909 → 123.456.789-09; 14 dígitos → CNPJ formatado; outro valor volta igual. Para documentos impressos. */
    public static function formatDocument(?string $value): ?string
    {
        $d = self::digits($value);

        return match (strlen($d)) {
            11 => substr($d, 0, 3).'.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-'.substr($d, 9),
            14 => substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12),
            default => $value,
        };
    }
}
