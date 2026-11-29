<?php

namespace App\Services\Operacion;

final class Dinero
{
    public static function cents(string|int|float $decimal): int
    {
        return (int) bcmul((string) $decimal, '100', 0);
    }

    public static function decimal(int $cents): string
    {
        return bcdiv((string) $cents, '100', 2);
    }

    public static function quantityCents(int $price, string $quantity): int
    {
        return self::rounded(bcmul((string) $price, $quantity, 8));
    }

    public static function fraction(int $total, string $quantity, string $base): int
    {
        return self::rounded(bcdiv(bcmul((string) $total, $quantity, 8), $base, 8));
    }

    public static function rounded(string $positive): int
    {
        return (int) bcadd($positive, '0.5', 0);
    }

    public static function supplierRefund(int $netRefund, int $supplierTotal, int $commissionTotal,
        int $supplierRefunded, int $commissionRefunded, string $cumulativeUnits, string $soldUnits): int
    {
        $minimum = max(0,$netRefund-($commissionTotal-$commissionRefunded));
        $target = self::fraction($supplierTotal,$cumulativeUnits,$soldUnits)-$supplierRefunded;
        return max($minimum,min($netRefund,$supplierTotal-$supplierRefunded,$target));
    }

    public static function tax(int $gross, int $basisPoints): int
    {
        return intdiv($gross * $basisPoints + intdiv(10000 + $basisPoints, 2), 10000 + $basisPoints);
    }
}
