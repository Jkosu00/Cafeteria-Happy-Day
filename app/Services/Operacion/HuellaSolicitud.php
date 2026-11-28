<?php

namespace App\Services\Operacion;

use Illuminate\Validation\ValidationException;

final class HuellaSolicitud
{
    public static function calcular(array $datos): string
    {
        return hash('sha256', json_encode(self::ordenar($datos), JSON_THROW_ON_ERROR));
    }

    public static function comprobar(?string $guardada, string $actual, string $campo = 'key'): void
    {
        if ($guardada !== null && !hash_equals($guardada, $actual)) {
            throw ValidationException::withMessages([
                $campo => 'Esta operación ya se registró con otros datos. Consulta el registro anterior o inicia una operación nueva.',
            ]);
        }
    }

    private static function ordenar(array $datos): array
    {
        if (!array_is_list($datos)) {
            ksort($datos);
        }

        foreach ($datos as &$valor) {
            if (is_array($valor)) {
                $valor = self::ordenar($valor);
            }
        }

        return $datos;
    }
}
