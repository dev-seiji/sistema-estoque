<?php

namespace Database\Factories;

use App\Models\Owner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Owner>
 */
class OwnerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_type' => 'cpf',
            'document' => self::gerarCpf(),
            'name' => fake()->name(),
            'is_active' => true,
        ];
    }

    public function cnpj(): static
    {
        return $this->state(fn () => [
            'document_type' => 'cnpj',
            'document' => self::gerarCnpj(),
            'name' => fake()->company(),
            'responsible_name' => fake()->name(),
            'responsible_cpf' => self::gerarCpf(),
        ]);
    }

    public static function gerarCpf(): string
    {
        return self::comDigitos((string) fake()->unique()->numberBetween(100000001, 999999998), 11);
    }

    public static function gerarCnpj(): string
    {
        return self::comDigitos(fake()->unique()->numerify('########').'0001', 14);
    }

    // DV módulo 11: pesos 2, 3, 4... da direita (CPF) ou 2 a 9 em ciclo (CNPJ).
    private static function comDigitos(string $base, int $tamanho): string
    {
        while (strlen($base) < $tamanho) {
            $soma = 0;
            foreach (str_split(strrev($base)) as $i => $digito) {
                $soma += (int) $digito * ($tamanho === 14 ? $i % 8 + 2 : $i + 2);
            }
            $base .= $soma % 11 < 2 ? 0 : 11 - $soma % 11;
        }

        return $base;
    }
}
