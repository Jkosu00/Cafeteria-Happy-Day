<?php

namespace Tests\Unit;

use App\Services\Operacion\Dinero;
use PHPUnit\Framework\TestCase;

class ComisionConsignadaTest extends TestCase
{
    public function test_tres_devoluciones_parciales_agotan_ambos_importes_al_centavo(): void
    {
        foreach ([0,1,63,106,132,133] as $supplier) {
            $due = $commission = 0;
            foreach ([1=>44,2=>45,3=>44] as $units=>$netRefund) {
                $refund = Dinero::supplierRefund($netRefund,$supplier,133-$supplier,$due,$commission,(string)$units,'3');
                $due += $refund;
                $commission += $netRefund-$refund;
                self::assertGreaterThanOrEqual(0,$refund);
                self::assertLessThanOrEqual($supplier,$due);
                self::assertLessThanOrEqual(133-$supplier,$commission);
            }
            self::assertSame($supplier,$due);
            self::assertSame(133-$supplier,$commission);
        }
    }
}
