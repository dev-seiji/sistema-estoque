<?php

namespace App\Rules;

use App\Support\Documents;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** CPF (11 dígitos) ou CNPJ (14) com dígito verificador válido, com ou sem máscara. */
final class CpfCnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Máscara aceita: só dígitos, ponto, barra, hífen e espaço.
        $valid = is_string($value) && preg_match('/^[\d.\/\- ]+$/', $value) === 1
            && match (strlen($digits = Documents::digits($value))) {
                11 => Documents::isValidCpf($digits),
                14 => Documents::isValidCnpj($digits),
                default => false,
            };

        if (! $valid) {
            $fail('O campo :attribute não é um CPF ou CNPJ válido.');
        }
    }
}
