<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** CPF (`pf`) ou CNPJ (`pj`) válido pelos dígitos verificadores. Aceita pontuação. */
class DocumentoDoTipo implements ValidationRule
{
    public function __construct(private readonly string $tipo)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digitos = preg_replace('/\D/', '', is_string($value) ? $value : '') ?? '';
        $valido  = $this->tipo === 'pf' ? self::cpf($digitos) : self::cnpj($digitos);

        if (! $valido) {
            $fail($this->tipo === 'pf' ? 'Informe um CPF válido.' : 'Informe um CNPJ válido.');
        }
    }

    public static function cpf(string $d): bool
    {
        return strlen($d) === 11 && ! preg_match('/^(\d)\1{10}$/', $d) && self::digito($d, 9, range(10, 2)) === (int) $d[9] && self::digito($d, 10, range(11, 2)) === (int) $d[10];
    }

    public static function cnpj(string $d): bool
    {
        return strlen($d) === 14 && ! preg_match('/^(\d)\1{13}$/', $d)
            && self::digito($d, 12, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]) === (int) $d[12]
            && self::digito($d, 13, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]) === (int) $d[13];
    }

    /** @param list<int> $pesos */
    private static function digito(string $d, int $quantos, array $pesos): int
    {
        $soma = 0;

        for ($i = 0; $i < $quantos; $i++) {
            $soma += (int) $d[$i] * $pesos[$i];
        }

        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    }
}
