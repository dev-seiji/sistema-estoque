<?php

namespace App\Support;

/**
 * Resolve e valida o caminho do logo da oficina a partir de config('company.logo_path').
 * Aceita apenas arquivos reais dentro de public/, rejeitando URLs, caminhos absolutos,
 * caracteres de controle e path traversal (..).
 */
final class CompanyLogo
{
    /**
     * Caminho relativo normalizado com '/' dentro de public/ (para asset()), ou null.
     */
    public static function publicRelativePath(?string $path = null): ?string
    {
        return self::resolve($path)['relative'] ?? null;
    }

    /**
     * Caminho absoluto real no disco (para Dompdf), ou null.
     */
    public static function absolutePath(?string $path = null): ?string
    {
        return self::resolve($path)['absolute'] ?? null;
    }

    /**
     * @return array{relative: string, absolute: string}|null
     */
    private static function resolve(?string $path): ?array
    {
        $raw = $path ?? config('company.logo_path');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            return null;
        }

        // Rejeita caracteres de controle e byte NUL.
        if (preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return null;
        }

        // Rejeita URLs com scheme (http:, https:, data:, file:, etc.) e letras de drive (C:\, C:/).
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $trimmed) === 1) {
            return null;
        }

        // Rejeita caminhos absolutos ou protocol-relative (/, \, //).
        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '\\')) {
            return null;
        }

        $normalized = str_replace('\\', '/', $trimmed);

        if (in_array('..', explode('/', $normalized), true)) {
            return null;
        }

        $publicRoot = realpath(public_path());

        if ($publicRoot === false) {
            return null;
        }

        $real = realpath(public_path($normalized));

        if ($real === false || ! is_file($real)) {
            return null;
        }

        $rootPrefix = rtrim(str_replace('\\', '/', $publicRoot), '/').'/';
        $realNormalized = str_replace('\\', '/', $real);

        $insidePublic = PHP_OS_FAMILY === 'Windows'
            ? str_starts_with(mb_strtolower($realNormalized, 'UTF-8'), mb_strtolower($rootPrefix, 'UTF-8'))
            : str_starts_with($realNormalized, $rootPrefix);

        if (! $insidePublic) {
            return null;
        }

        $relative = substr($realNormalized, strlen($rootPrefix));

        if ($relative === '' || $relative === false) {
            return null;
        }

        return [
            'relative' => $relative,
            'absolute' => $real,
        ];
    }
}
