<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MostradorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CierreQaTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-27 12:30:00', 'America/El_Salvador'));
        config(['happyday.demo_password' => 'HappyDay-2026!']);
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->seed(MostradorDemoSeeder::class);
        $case = \App\Models\CaseFile::where('scope', 'demo')->firstOrFail();
        $owner = User::where('email', config('happyday.demo_email'))->firstOrFail();
        DB::table('memberships')->insertOrIgnore(['case_id' => $case->id, 'user_id' => $owner->id, 'role' => 'accounting']);
        $this->actingAs($owner);
        $drawer = DB::table('pos_registers')->where('case_id', $case->id)->value('id');
        $this->post(route('pos.open', $case), ['register' => $drawer, 'opening' => '20.00'])->assertSessionHasNoErrors();
        $shift = DB::table('pos_shifts')->where('case_id', $case->id)->value('id');

        return [$case, $owner, $drawer, $shift];
    }

    private function item($case, string $sku): int
    {
        return DB::table('stock_items')->where('case_id', $case->id)->where('sku', $sku)->value('id');
    }

    private function price(int $item): string
    {
        return number_format(DB::table('stock_items')->where('id', $item)->value('price') / 100, 2, '.', '');
    }

    public function test_tres_devoluciones_parciales_reingresan_exactamente_lo_asignado(): void
    {
        [$case, , , $shift] = $this->fixture();
        $beb = $this->item($case, 'BEB');
        // Artículo de un solo componente que consume 0.5 de BEB por unidad vendida.
        $base = (array) DB::table('stock_items')->where('id', $this->item($case, 'COMB'))->first();
        unset($base['id']);
        $medio = DB::table('stock_items')->insertGetId(array_replace($base, [
            'sku' => 'MED', 'name' => 'Media bebida',
            'components' => json_encode([['item' => $beb, 'quantity' => '0.5']]),
        ]));

        $this->post(route('pos.charge', $case), ['shift' => $shift, 'key' => (string) Str::uuid(),
            'lines' => [['item' => $medio, 'version' => 1, 'quantity' => '1']],
            'payments' => [['method' => 'cash', 'applied' => $this->price($medio)]]])->assertSessionHasNoErrors();
        $line = DB::table('pos_sale_lines')->sole();
        $assigned = collect(json_decode($line->snapshot, true)['allocations'])->sum('quantity');
        $this->assertEquals('0.5', (string) $assigned);

        foreach (['0.3333', '0.3333', '0.3334'] as $quantity) {
            $this->post(route('pos.return', [$case, $line->sale_id]), ['shift' => $shift, 'key' => (string) Str::uuid(),
                'line' => $line->id, 'quantity' => $quantity, 'method' => 'cash', 'disposition' => 'stock',
                'reason' => 'Devolución parcial acumulada'])->assertSessionHasNoErrors();
        }

        $returned = DB::table('stock_moves')->where('kind', 'sale_return')->orderBy('id')->pluck('quantity')
            ->map(fn ($value) => bcadd((string) $value, '0', 4))->all();
        $this->assertSame(['0.1666', '0.1667', '0.1667'], $returned);
        $this->assertSame('0.5000', bcadd((string) array_sum(array_map(fn ($v) => (float) $v, $returned)), '0', 4));
        $this->assertSame(3, DB::table('pos_returns')->count());
    }

    public function test_traslado_reenviado_es_idempotente_y_rechaza_otro_destino(): void
    {
        [$case] = $this->fixture();
        $lot = DB::table('stock_lots')->where('case_id', $case->id)->where('quantity', '>', 5)->first();
        $others = DB::table('stock_locations')->where('case_id', $case->id)->where('id', '<>', $lot->location_id)->pluck('id');
        $this->assertGreaterThanOrEqual(2, $others->count());
        $transfer = ['key' => (string) Str::uuid(), 'reason' => 'Reposición del mostrador', 'quantity' => '2', 'location' => $others[0]];
        $url = route('stock.control', [$case, $lot->id, 'transfer']);

        $this->post($url, $transfer)->assertSessionHasNoErrors();
        $this->post($url, $transfer)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('stock_moves')->where('kind', 'transfer_out')->count());
        $this->assertSame(1, DB::table('stock_moves')->where('kind', 'transfer_in')->count());

        $this->post($url, array_replace($transfer, ['location' => $others[1]]))->assertSessionHasErrors('key');
        $this->post($url, array_replace($transfer, ['reason' => 'Otro motivo distinto']))->assertSessionHasErrors('key');
        $this->assertSame(1, DB::table('stock_moves')->where('kind', 'transfer_out')->count());
    }

    public function test_conversion_se_rechaza_si_la_tanda_ya_tuvo_salidas_y_devolucion(): void
    {
        [$case, , , $shift] = $this->fixture();
        $output = $this->item($case, 'ALM');
        $raw = $this->item($case, 'POL');
        $locations = DB::table('stock_locations')->where('case_id', $case->id)->pluck('id', 'name');
        app(\App\Services\Operacion\Kardex::class)->receive($case, auth()->id(), $raw, $locations['Congelador'], '8', 2400, '2026-11-27', 'opening', 'POL-QA');

        $this->post(route('stock.start', $case), ['preparation_key' => (string) Str::uuid(), 'label' => 'Tanda con salida',
            'output' => $output, 'location' => $locations['Mostrador'],
            'ingredients' => [['item' => $raw, 'quantity' => '5']]])->assertSessionHasNoErrors();
        $prep = DB::table('stock_preparations')->value('id');
        $this->post(route('stock.finish', [$case, $prep]), ['portions' => '10'])->assertSessionHasNoErrors();
        $served = DB::table('stock_lots')->where('preparation_id', $prep)->first();

        $this->post(route('pos.charge', $case), ['shift' => $shift, 'key' => (string) Str::uuid(),
            'lines' => [['item' => $output, 'version' => 1, 'quantity' => '1', 'lot' => $served->id]],
            'payments' => [['method' => 'cash', 'applied' => $this->price($output)]]])->assertSessionHasNoErrors();
        $line = DB::table('pos_sale_lines')->sole();
        $this->post(route('pos.return', [$case, $line->sale_id]), ['shift' => $shift, 'key' => (string) Str::uuid(),
            'line' => $line->id, 'quantity' => '1', 'method' => 'cash', 'disposition' => 'stock',
            'reason' => 'Porción intacta devuelta'])->assertSessionHasNoErrors();

        $this->post(route('stock.conversion', [$case, $prep]), ['amount' => '6.00', 'evidence' => 999])->assertConflict();
        $this->assertDatabaseHas('stock_preparations', ['id' => $prep, 'conversion_cost' => null]);
    }

    private function pedidoRecibido(): array
    {
        [$case] = $this->fixture();
        $item = $this->item($case, 'BEB');
        $supplier = DB::table('stock_suppliers')->where('case_id', $case->id)->where('name', 'like', 'Distribuidor%')->value('id');
        $location = DB::table('stock_locations')->where('case_id', $case->id)->where('name', 'Almacén')->value('id');
        $this->post(route('stock.create', $case), ['supplier' => $supplier, 'expected_on' => '2026-11-28',
            'lines' => [['item' => $item, 'quantity' => '2', 'price' => '12']]])->assertSessionHasNoErrors();
        $order = DB::table('stock_orders')->where('case_id', $case->id)->value('id');
        $this->post(route('stock.approve', [$case, $order]))->assertSessionHasNoErrors();
        $this->post(route('stock.receive', [$case, $order]), ['key' => (string) Str::uuid(), 'on' => '2026-11-27',
            'location' => $location, 'lines' => [['item' => $item, 'accepted' => '1', 'rejected' => '0']]])->assertSessionHasNoErrors();
        $receipt = DB::table('stock_receipts')->value('id');

        return [$case, $order, $receipt, $supplier, $item];
    }

    public function test_factura_reenviada_confirma_la_existente_y_rechaza_cambios(): void
    {
        [$case, , $receipt] = $this->pedidoRecibido();
        $invoice = ['on' => '2026-11-27', 'due_on' => '2026-12-02', 'total' => '12.00', 'folio' => 'F-100'];
        $url = route('stock.invoice', [$case, $receipt]);

        $this->post($url, $invoice)->assertSessionHasNoErrors();
        $this->post($url, $invoice)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('stock_invoices')->count());
        $this->assertSame(1, \App\Models\DailyOperation::where('case_id', $case->id)->where('kind', 'purchase')->count());

        $this->post($url, array_replace($invoice, ['due_on' => '2026-12-09']))->assertSessionHasErrors('folio');
        $this->post($url, array_replace($invoice, ['total' => '11.00']))->assertSessionHasErrors('folio');
        $this->assertSame(1, DB::table('stock_invoices')->count());
        $this->assertDatabaseHas('stock_invoices', ['receipt_id' => $receipt, 'due_on' => '2026-12-02', 'total' => 1200]);
    }

    public function test_factura_historica_rechaza_un_cambio_en_la_fecha_contable(): void
    {
        [$case, , $receipt] = $this->pedidoRecibido();
        $invoice = ['on' => '2026-11-27', 'due_on' => '2026-12-02', 'total' => '12.00', 'folio' => 'F-HIST'];
        $url = route('stock.invoice', [$case, $receipt]);

        $this->post($url, $invoice)->assertSessionHasNoErrors();
        DB::table('stock_invoices')->where('receipt_id', $receipt)->update(['request_fingerprint' => null]);

        $this->post($url, $invoice)->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->post($url, array_replace($invoice, ['on' => '2026-11-28']))->assertSessionHasErrors('folio');
        $this->assertSame(1, DB::table('stock_invoices')->where('receipt_id', $receipt)->count());
    }

    public function test_proveedor_desactivado_permite_facturar_pero_no_crear_pedidos(): void
    {
        [$case, , $receipt, $supplier, $item] = $this->pedidoRecibido();
        DB::table('stock_suppliers')->where('id', $supplier)->update(['active' => false]);

        $this->post(route('stock.invoice', [$case, $receipt]),
            ['on' => '2026-11-27', 'due_on' => '2026-12-02', 'total' => '12.00', 'folio' => 'F-DESACT'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_invoices', ['receipt_id' => $receipt, 'folio' => 'F-DESACT']);

        $this->post(route('stock.create', $case), ['supplier' => $supplier, 'expected_on' => '2026-11-29',
            'lines' => [['item' => $item, 'quantity' => '1', 'price' => '12']]])->assertNotFound();
        $this->assertSame(1, DB::table('stock_orders')->count());
    }

    public function test_autorizacion_reenviada_solo_la_confirma_quien_autorizo(): void
    {
        [$case, $order] = $this->pedidoRecibido();
        $this->assertDatabaseHas('stock_orders', ['id' => $order, 'status' => 'partial']);

        $this->post(route('stock.approve', [$case, $order]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_orders', ['id' => $order, 'status' => 'partial']);

        $other = User::factory()->create();
        DB::table('stock_orders')->where('id', $order)->update(['approved_by' => $other->id]);
        $this->post(route('stock.approve', [$case, $order]))->assertConflict();
    }

    public function test_devolucion_a_proveedor_reenviada_avisa_si_cambia_la_cantidad(): void
    {
        [$case, , $receipt] = $this->pedidoRecibido();
        $lot = DB::table('stock_lots')->where('receipt_id', $receipt)->value('id');
        $return = ['key' => (string) Str::uuid(), 'on' => '2026-11-27', 'quantity' => '2', 'reason' => 'Envases dañados en entrega'];
        $url = route('stock.control', [$case, $lot, 'supplier']);

        $this->post($url, $return)->assertSessionHasNoErrors();
        $this->post($url, $return)->assertSessionHasNoErrors();
        $this->post($url, array_replace($return, ['quantity' => '3']))->assertSessionHasErrors('key');
        $this->assertSame(1, DB::table('stock_moves')->where('kind', 'supplier_return')->count());
    }

    public function test_las_respuestas_incluyen_cabeceras_de_seguridad(): void
    {
        $response = $this->get('/login');
        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_las_tablas_declaran_el_alcance_de_sus_encabezados(): void
    {
        $sin = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            if (preg_match('/<th(?![^>]*scope=)(\s|>)/', file_get_contents($file->getPathname()))) {
                $sin[] = $file->getFilename();
            }
        }
        $this->assertSame([], $sin, 'Encabezados <th> sin scope en: '.implode(', ', $sin));
    }
}
