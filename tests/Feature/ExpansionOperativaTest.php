<?php

namespace Tests\Feature;

use App\Models\DailyOperation;
use App\Models\User;
use App\Services\Contabilidad\Libro;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MostradorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpansionOperativaTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-27 12:30:00','America/El_Salvador'));
        config(['happyday.demo_password'=>'HappyDay-2026!']);
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->seed(MostradorDemoSeeder::class);
        $case=\App\Models\CaseFile::where('scope','demo')->firstOrFail();
        $owner=User::where('email',config('happyday.demo_email'))->firstOrFail();
        DB::table('memberships')->insertOrIgnore(['case_id'=>$case->id,'user_id'=>$owner->id,'role'=>'accounting']);
        $this->actingAs($owner);
        $drawer=DB::table('pos_registers')->where('case_id',$case->id)->value('id');
        $this->post(route('pos.open',$case),['register'=>$drawer,'opening'=>'20.00'])->assertSessionHasNoErrors();
        $shift=DB::table('pos_shifts')->where('case_id',$case->id)->value('id');
        return [$case,$owner,$drawer,$shift];
    }

    private function item($case,string $sku): int
    {
        return DB::table('stock_items')->where('case_id',$case->id)->where('sku',$sku)->value('id');
    }

    private function purchase($case,int $shift,string $sku,array $payment,array $extra=[]): array
    {
        $data=['shift'=>$shift,'key'=>(string)Str::uuid(),'lines'=>[['item'=>$this->item($case,$sku),'version'=>1,'quantity'=>'1']],
            'payments'=>$payment]+$extra;
        $response=$this->post(route('pos.charge',$case),$data)->assertSessionHasNoErrors();
        $record=DB::table('pos_sales')->where('request_key',$data['key'])->first();
        $this->assertNotNull($record);
        $response->assertRedirect(route('pos.ticket',[$case,$record->id]));
        return [$record,$data];
    }

    public function test_cancelacion_y_vencimiento_liberan_reservas_sin_mutar_existencia(): void
    {
        [$case] = $this->fixture();
        $item = $this->item($case,'BEB');
        $stock = app(\App\Services\Operacion\Kardex::class);
        $lots = DB::table('stock_lots')->where('item_id',$item);
        $before = $lots->sum('quantity');
        $moves = DB::table('stock_moves')->count();
        foreach (['cancel','expire'] as $mode) {
            $this->post(route('orders.store',$case),['key'=>(string)Str::uuid(),'lines'=>[['item'=>$item,'quantity'=>'1']]])->assertSessionHasNoErrors();
            $order = DB::table('customer_orders')->latest('id')->first();
            $route = route('orders.change',[$case,$order->id]);
            $this->post($route,['status'=>'confirmed'])->assertSessionHasNoErrors();
            $this->assertEquals(1,$stock->reserved($case)->sum('r.quantity'));
            if ($mode === 'expire') {
                $this->travel(121)->minutes();
                $this->post($route,['status'=>'preparing'])->assertSessionHasErrors('status');
                app(\App\Services\Operacion\PedidosClientes::class)->expire();
            } else {
                $this->post($route,['status'=>'cancelled'])->assertSessionHasNoErrors();
            }
            $this->assertDatabaseHas('customer_orders',['id'=>$order->id,'status'=>'cancelled']);
            $this->assertEquals(0,$stock->reserved($case)->sum('r.quantity'));
            $this->assertEquals($before,$lots->sum('quantity'));
            $this->assertDatabaseCount('stock_moves',$moves);
        }
    }

    public function test_consignacion_liquidada_y_devuelta_genera_credito_compensable(): void
    {
        [$case,$owner,,$shift] = $this->fixture();
        $item = $this->item($case,'BEB');
        $supplier = DB::table('stock_suppliers')->where('case_id',$case->id)->value('id');
        $location = DB::table('stock_locations')->where('case_id',$case->id)->value('id');
        $lot = app(\App\Services\Operacion\Kardex::class)->receive($case,$owner->id,$item,$location,'2',0,
            today()->toDateString(),'receipt','CON-SYN',['supplier_id'=>$supplier,'ownership'=>'consignment']);
        $this->post(route('stock.terms',[$case,$lot]),['commission'=>'20'])->assertSessionHasNoErrors();
        $this->get(route('stock.consignments',$case))->assertOk()->assertSee('Comisión 20.00');
        $this->post(route('pos.charge',$case),['key'=>(string)Str::uuid(),'shift'=>$shift,'lines'=>[
            ['item'=>$item,'version'=>1,'lot'=>$lot,'consigned'=>1,'quantity'=>'1']],
            'payments'=>[['method'=>'cash','applied'=>'1.50']]])->assertSessionHasNoErrors();
        $line = DB::table('pos_sale_lines')->sole();
        $this->assertDatabaseHas('consignment_activity',['sale_line_id'=>$line->id,'commission'=>27,'due'=>106]);
        $data = ['key'=>(string)Str::uuid(),'due_on'=>today()->toDateString()];
        foreach ([1,2] as $attempt) $this->post(route('stock.settle',[$case,$supplier]),$data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('consignment_settlements',1);
        $this->post(route('pos.return',[$case,$line->sale_id]),['shift'=>$shift,'key'=>(string)Str::uuid(),
            'line'=>$line->id,'quantity'=>'1','method'=>'cash','disposition'=>'stock','reason'=>'Reintegro de control'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('consignment_activity',['settlement_id'=>null,'due'=>-106,'commission'=>-27]);
        $this->assertDatabaseHas('stock_lots',['origin_id'=>$lot,'quantity'=>1,'value'=>0,'ownership'=>'consignment','commission_bps'=>2000]);
        $this->get(route('stock.consignments',$case))->assertSee('-1.06');
        $returnedLot = DB::table('stock_lots')->where('origin_id',$lot)->value('id');
        foreach ([$lot,$returnedLot] as $source) {
            $this->post(route('pos.charge',$case),['key'=>(string)Str::uuid(),'shift'=>$shift,'lines'=>[
                ['item'=>$item,'version'=>1,'lot'=>$source,'consigned'=>1,'quantity'=>'1']],
                'payments'=>[['method'=>'cash','applied'=>'1.50']]])->assertSessionHasNoErrors();
        }
        $this->post(route('stock.settle',[$case,$supplier]),['key'=>(string)Str::uuid(),'due_on'=>$data['due_on']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('consignment_settlements',2);
        $this->assertEquals(212,DB::table('consignment_settlements')->sum('amount'));
        $panel = $this->get(route('management.index',[$case,'item'=>$item]))->assertOk();
        $this->assertSame(54,$panel->viewData('rows')->sole()->revenue);
        $this->assertSame(0,$panel->viewData('gap'));
        $this->assertEquals(212,-$panel->viewData('debts')->get('2101'));
        $this->assertFalse(DB::table('consignment_activity')->whereNull('settlement_id')->exists());
    }

    public function test_tanda_conserva_estandar_y_explica_variacion(): void
    {
        [$case] = $this->fixture();
        $ingredient = $this->item($case,'BEB');
        $location = DB::table('stock_lots')->where('item_id',$ingredient)->value('location_id');
        $data = ['output'=>$this->item($case,'ALM'),'location'=>$location,'label'=>'Tanda de prueba',
            'ingredients'=>[['item'=>$ingredient,'quantity'=>'1']]];
        $this->post(route('stock.start',$case),$data+['expected_yield'=>4])->assertSessionHasNoErrors();
        $recipe = DB::table('recipes')->where('output_item_id',$data['output'])->sole();
        $data['ingredients'][0]['quantity'] = '0.5';
        $this->post(route('stock.start',$case),$data+['recipe_id'=>$recipe->id])->assertSessionHasNoErrors();
        $batch = DB::table('stock_preparations')->latest('id')->first();
        $page = $this->get(route('stock.preparation',[$case,$batch->id]))->assertOk();
        $this->assertSame('0.5000',$page->viewData('variance')[$ingredient]['actual']);
        $this->assertSame('1.0000',$page->viewData('variance')[$ingredient]['quantity']);
        $this->assertEquals(25,$batch->material_cost);
    }

    public function test_partida_inmovilizada_impide_entrega_y_caja_no_puede_fijar_comision(): void
    {
        [$case,$owner,,$shift] = $this->fixture();
        $this->post(route('orders.store',$case),['key'=>(string)Str::uuid(),'lines'=>[['item'=>$this->item($case,'BEB'),'quantity'=>'1']]])->assertSessionHasNoErrors();
        $order = DB::table('customer_orders')->sole();
        $route = route('orders.change',[$case,$order->id]);
        foreach (['confirmed','preparing','ready'] as $state) $this->post($route,['status'=>$state])->assertSessionHasNoErrors();
        $lot = DB::table('order_reservations')->sole()->lot_id;
        app(\App\Services\Operacion\Kardex::class)->block($case,$owner->id,$lot,'Control de calidad');
        $this->post($route,['status'=>'delivered','shift'=>$shift,'method'=>'cash'])->assertSessionHasErrors('stock');
        $this->assertDatabaseCount('pos_sales',0);
        $this->assertDatabaseHas('customer_orders',['id'=>$order->id,'status'=>'ready']);
        $cashier = User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$cashier->id,'role'=>'cashier']);
        $this->actingAs($cashier)->post(route('stock.terms',[$case,$lot]),['commission'=>'50'])->assertForbidden();
        $this->post($route,['status'=>'ready'])->assertForbidden();
    }

    public function test_cola_de_cocina_prioriza_activos_y_filtra_estados(): void
    {
        [$case,$actor] = $this->fixture();
        $orders = app(\App\Services\Operacion\PedidosClientes::class);
        $line = ['item'=>$this->item($case,'BEB'),'quantity'=>'1'];
        $active = $orders->create($case,$actor->id,['key'=>(string)Str::uuid(),'lines'=>[$line]]);
        $cancelled = $orders->create($case,$actor->id,['key'=>(string)Str::uuid(),'lines'=>[$line]]);
        $orders->transition($case,$actor->id,$cancelled,'cancelled');
        $all = $this->get(route('orders.index',$case))->assertOk()->viewData('orders');
        $this->assertSame([$active,$cancelled],$all->pluck('id')->all());
        $filtered = $this->get(route('orders.index',[$case,'status'=>'cancelled']))->assertOk();
        $this->assertSame($cancelled,$filtered->viewData('orders')->sole()->id);
        $this->get(route('orders.index',[$case,'status'=>'ready']))->assertOk()->assertSee('No hay pedidos para esta selección');
    }

    public function test_pedido_reserva_sin_movimiento_y_entrega_una_sola_vez(): void
    {
        [$case,,,$shift] = $this->fixture();
        $item = $this->item($case,'BEB');
        $data = ['key'=>(string)Str::uuid(),'customer'=>'Mesa 2','lines'=>[['item'=>$item,'quantity'=>'1']]];
        foreach ([1,2] as $attempt) $this->post(route('orders.store',$case),$data)->assertSessionHasNoErrors();
        $id = DB::table('customer_orders')->sole()->id;
        $route = route('orders.change',[$case,$id]);
        $this->post($route,['status'=>'ready'])->assertSessionHasErrors('status');
        $moves = DB::table('stock_moves')->count();
        $this->post($route,['status'=>'confirmed'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('order_reservations',1);
        $this->assertDatabaseCount('stock_moves',$moves);
        foreach (['preparing','ready'] as $state) $this->post($route,['status'=>$state])->assertSessionHasNoErrors();
        $this->get(route('orders.index',$case))->assertOk()->assertSee('Mesa 2');
        foreach ([1,2] as $attempt) $this->post($route,['status'=>'delivered','shift'=>$shift,'method'=>'cash'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pos_sales',1);
        $this->assertDatabaseCount('pos_tenders',1);
        $this->assertDatabaseCount('academic_documents',1);
        $this->assertDatabaseCount('stock_moves',$moves+1);
        $this->assertDatabaseCount('order_events',5);
    }

    public function test_rastrea_tres_generaciones_en_ambos_sentidos_y_rechaza_origen_circular(): void
    {
        [$case, $owner,,$shift] = $this->fixture();
        $stock = app(\App\Services\Operacion\Kardex::class);
        $item = $this->item($case, 'BEB');
        $root = DB::table('stock_lots')->where('case_id', $case->id)->where('item_id', $item)->first();
        $parent = $root->id;
        $chain = [$parent];
        foreach (range(1, 3) as $level) {
            $parent = $stock->receive($case, $owner->id, $item, $root->location_id, '1', 50,
                today()->toDateString(), 'transfer_in', "TRACE-$level", ['origin_id'=>$parent]);
            $chain[] = $parent;
        }
        $this->assertSame($chain, $stock->relatedLots($case, $root->id));
        $this->assertSame($chain, $stock->relatedLots($case, $parent, true));
        $this->post(route('pos.charge',$case),['key'=>(string)Str::uuid(),'shift'=>$shift,
            'lines'=>[['item'=>$item,'version'=>1,'quantity'=>'1','lot'=>$parent]],
            'payments'=>[['method'=>'cash','applied'=>'1.50']]])->assertSessionHasNoErrors();
        $sale = DB::table('pos_sales')->sole();
        $this->get(route('stock.trace',[$case,$root->id]))->assertOk()->assertSee('Venta #'.$sale->id)->assertSee('Asiento #'.$sale->entry_id);
        $this->get(route('stock.trace', [$case, $root->id]))->assertOk()->assertSee("Partida derivada #$parent");
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->expectExceptionMessage('lot_origin_precedes_child');
        DB::table('stock_lots')->where('id', $root->id)->update(['origin_id'=>$parent]);
    }

    public function test_equilibrio_ponderado_con_gasto_publicado_y_filtros_sin_repartir_costos_dos_veces(): void
    {
        [$case,$actor,,$shift] = $this->fixture();
        $drink = $this->item($case,'BEB');
        $meal = $this->item($case,'ALM');
        $this->post(route('pos.charge',$case),['key'=>(string)Str::uuid(),'shift'=>$shift,
            'lines'=>[['item'=>$drink,'version'=>1,'quantity'=>'3'],['item'=>$meal,'version'=>1,'quantity'=>'1']],
            'payments'=>[['method'=>'cash','applied'=>'9']]])->assertSessionHasNoErrors();
        DB::transaction(fn()=>app(\App\Services\Operacion\MayorOperativo::class)->post($case,$actor->id,today()->toDateString(),
            'ALQUILER-P4','Alquiler del período','expense',['5103'=>263],['1101'=>263],'expense'));
        $view = $this->get(route('management.index',[$case,'item'=>$drink]))->assertOk();
        $this->assertCount(1,$view->viewData('rows'));
        $this->assertCount(1,$view->viewData('documents'));
        $this->assertSame(796,$view->viewData('ledger')['sales']);
        $this->assertSame(263,$view->viewData('ledger')['operating']);
        $scenario = $view->viewData('scenario');
        $this->assertSame('398',$scenario['money']);
        $this->assertSame('2',$scenario['units']);
        $this->assertSame('1.3150',$scenario['unitMargin']);
        $this->assertSame(263,$scenario['points'][2]['result']);
        $estimate = $this->get(route('management.index',[$case,'fixed_estimate'=>'5.26']))->assertOk();
        $this->assertSame('4',$estimate->viewData('scenario')['units']);
        $this->assertSame(263,$estimate->viewData('ledger')['operating']);
        $invalid = $this->get(route('management.index',[$case,'mixed'=>'2.64']))->assertOk();
        $this->assertNull($invalid->viewData('scenario')['units']);
    }

    public function test_panel_concilia_descuento_devolucion_y_costo_historico(): void
    {
        [$case,,,$shift] = $this->fixture();
        $item = $this->item($case,'BEB');
        $data = ['key'=>(string)Str::uuid(),'shift'=>$shift,'lines'=>[['item'=>$item,'version'=>1,'quantity'=>'3','discount'=>'1.11']],
            'payments'=>[['method'=>'cash','applied'=>'3.39']]];
        $this->post(route('pos.charge',$case),$data)->assertSessionHasNoErrors();
        $line = DB::table('pos_sale_lines')->sole();
        $this->post(route('pos.return',[$case,$line->sale_id]),['key'=>(string)Str::uuid(),'shift'=>$shift,'line'=>$line->id,
            'quantity'=>'1','method'=>'cash','disposition'=>'waste','reason'=>'Control financiero'])->assertSessionHasNoErrors();
        DB::table('stock_items')->where('id',$item)->update(['price'=>900]);
        DB::table('stock_lots')->where('item_id',$item)->update(['value'=>12000]);
        $page = $this->get(route('management.index',[$case,'item'=>$item]))->assertOk()->assertSee('Panel gerencial');
        $row = $page->viewData('rows')->sole();
        // 3.39 less 0.39 tax; refund 1.13 less 0.13 tax. Waste reclassifies 0.50 of cost.
        $this->assertSame([200,100,100,50,111,113],[$row->revenue,$row->cost,$row->gross,$row->contribution,$row->discount,$row->refund]);
        $this->assertSame('50.00',$row->percent);
        $this->assertSame(0,$page->viewData('gap'));
        $this->assertSame(0,$page->viewData('costGap'));
        $this->assertSame(200,$page->viewData('ledger')['sales']);
        $this->assertSame(100,$page->viewData('ledger')['gross']);
        $this->assertSame(50,$page->viewData('ledger')['operating']);
        $this->assertSame(226,$page->viewData('ledger')['cash']);
        $this->get(route('management.index',[$case,'family'=>'Inexistente']))->assertOk()->assertSee('Sin productos para esta selección');
        $cashier = User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$cashier->id,'role'=>'cashier']);
        $this->actingAs($cashier)->get(route('management.index',$case))->assertForbidden();
    }

    public function test_margen_usa_fecha_contable_y_distingue_dinero_reintegro_y_merma(): void
    {
        [$case,,$drawer,$shift]=$this->fixture();
        $item = $this->item($case, 'BEB');
        $sale = ['shift'=>$shift,'key'=>(string)Str::uuid(),
            'lines'=>[['item'=>$item,'version'=>1,'quantity'=>'3']],
            'payments'=>[['method'=>'card','applied'=>'4.50']]];
        $this->post(route('pos.charge',$case), $sale)->assertSessionHasNoErrors();
        $saleId = DB::table('pos_sales')->where('request_key',$sale['key'])->value('id');
        $line = DB::table('pos_sale_lines')->where('sale_id',$saleId)->first();

        $refund = function (string $disposition, int $shift, string $quantity = '1') use ($case, $saleId, $line) {
            $this->post(route('pos.return',[$case,$saleId]),['shift'=>$shift,'key'=>(string)Str::uuid(),
                'line'=>$line->id,'quantity'=>$quantity,'method'=>'card','disposition'=>$disposition,
                'reason'=>'Devolución sintética de control'])->assertSessionHasNoErrors();
        };
        $refund('money', $shift);
        $this->post(route('pos.close',[$case,$shift]),['cash'=>'20','card'=>'3','transfer'=>'0'])->assertSessionHasNoErrors();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-28 12:30:00','America/El_Salvador'));
        $this->post(route('pos.open',$case),['register'=>$drawer,'opening'=>'20'])->assertSessionHasNoErrors();
        $newShift = DB::table('pos_shifts')->where('case_id',$case->id)->where('status','open')->value('id');
        $refund('stock', $newShift);
        $refund('waste', $newShift);

        foreach (['2026-11-27'=>[2,265,150,0,150], '2026-11-28'=>[-2,-265,-100,50,300]] as $day=>$expected) {
            $page = $this->get(route('pos.overview',[$case,'on'=>$day]))->assertOk();
            $row = $page->viewData('items')->sole();
            $this->assertEquals($expected, [$row->sold,$row->revenue,$row->cost,$row->waste,$page->viewData('returns')]);
            $totals = DB::table('lines as l')->join('entries as e','e.id','=','l.entry_id')
                ->join('accounts as a','a.id','=','l.account_id')->where('e.case_id',$case->id)->where('e.posted_on',$day)
                ->whereIn('a.code',['4101','5101','5106'])->groupBy('a.code')
                ->selectRaw('a.code, sum((l.debit-l.credit)*100) as net')->pluck('net','code');
            $this->assertSame([(int)$row->revenue,(int)$row->cost,(int)$row->waste],[-(int)$totals['4101'],(int)$totals['5101'],(int)($totals['5106'] ?? 0)]);
        }
        $this->assertDatabaseCount('pos_returns', 3);
        $this->assertEquals(1,DB::table('stock_moves')->where('kind','sale_return')->sum('quantity'));
    }

    public function test_margen_y_kardex_quedan_en_cero_al_reingresar_una_venta_completa(): void
    {
        [$case,,,$shift]=$this->fixture();
        [$sale]=$this->purchase($case,$shift,'BEB',[['method'=>'cash','applied'=>'1.50']]);
        $line=DB::table('pos_sale_lines')->where('sale_id',$sale->id)->first();
        $this->post(route('pos.return',[$case,$sale->id]),[
            'shift'=>$shift,'key'=>(string)Str::uuid(),'line'=>$line->id,'quantity'=>'1','method'=>'cash',
            'disposition'=>'stock','reason'=>'Bebida sellada y apta',
        ])->assertSessionHasNoErrors();
        $page=$this->get(route('pos.overview',$case))->assertOk();
        $row=$page->viewData('items')->sole();
        $this->assertEquals([0,0,0,0,150],[$row->sold,$row->revenue,$row->cost,$row->waste,$page->viewData('returns')]);
        $this->assertEquals(48, DB::table('stock_lots')->where('item_id',$line->item_id)->sum('quantity'));
    }

    public function test_disponibilidad_de_combo_y_articulo_compartido_usa_solo_partidas_aptas(): void
    {
        [$case,,,$shift]=$this->fixture();
        $item=$this->item($case,'BEB');
        $combo=$this->item($case,'COMB');
        $original=DB::table('stock_lots')->where('item_id',$item)->first();
        DB::table('stock_lots')->where('id',$original->id)->update(['quantity'=>'1','value'=>50,'expires_on'=>null]);
        $lot = fn (array $fields) => DB::table('stock_lots')->insertGetId($fields + [
            'case_id'=>$case->id,'item_id'=>$item,'location_id'=>$original->location_id,
            'quantity'=>'10','value'=>500,'received_on'=>'2026-11-26',
        ]);
        $soon=$lot(['expires_on'=>'2026-11-27','quantity'=>'2','value'=>100]);
        $expired=$lot(['expires_on'=>'2026-11-26']);
        $blocked=$lot(['blocked_at'=>now()]);
        $future=$lot(['received_on'=>'2026-11-28']);
        $consigned=$lot(['ownership'=>'consignment']);
        $availability=$this->get(route('pos.index',$case))->assertOk()->viewData('availability');
        $this->assertSame('3.0000',$availability[$item]['available']);
        $this->assertSame('3.0000',$availability[$combo]['available']);
        $this->assertSame('3.0000',$availability[$combo]['balances'][$item]);

        $sale=['shift'=>$shift,'key'=>(string)Str::uuid(),
            'lines'=>[['item'=>$combo,'version'=>1,'quantity'=>'2'],['item'=>$item,'version'=>1,'quantity'=>'2']],
            'payments'=>[['method'=>'card','applied'=>'14.30']]];
        $this->postJson(route('pos.charge',$case),$sale)->assertUnprocessable()->assertJsonValidationErrors('stock');
        $this->assertDatabaseCount('pos_sales',0);
        $this->assertDatabaseHas('stock_lots',['id'=>$soon,'quantity'=>'2']);
        $sale['lines'][1]['quantity']='1';
        $sale['payments'][0]['applied']='12.80';
        $this->post(route('pos.charge',$case),$sale)->assertSessionHasNoErrors();
        $this->assertSame([$soon,$original->id],DB::table('stock_moves')->where('item_id',$item)
            ->where('kind','sale')->orderBy('id')->pluck('lot_id')->all());
        foreach ([$expired,$blocked,$future,$consigned] as $id) {
            $this->assertDatabaseHas('stock_lots',['id'=>$id,'quantity'=>'10']);
        }
        $this->assertSame('0.0000',$this->get(route('pos.index',$case))->assertOk()->viewData('availability')[$combo]['available']);
    }

    public function test_disponibilidad_distingue_stock_periodico_y_respeta_partida_elegida(): void
    {
        [$case,,,$shift]=$this->fixture();
        $beverage=$this->item($case,'BEB');
        $lunch=$this->item($case,'ALM');
        DB::table('stock_items')->where('id',$lunch)->update(['policy'=>'periodic']);
        $combo=$this->item($case,'COMB');
        $availability=$this->get(route('pos.index',$case))->assertOk()->viewData('availability');
        $this->assertTrue($availability[$combo]['periodic']);
        $this->assertSame('48.0000',$availability[$combo]['available']);
        $this->assertNull($availability[$lunch]['available']);

        $first=DB::table('stock_lots')->where('item_id',$beverage)->first();
        DB::table('stock_lots')->where('id',$first->id)->update(['quantity'=>'1','value'=>50,'expires_on'=>'2026-11-27']);
        $other=DB::table('stock_lots')->insertGetId([
            'case_id'=>$case->id,'item_id'=>$beverage,'location_id'=>$first->location_id,
            'quantity'=>'1','value'=>50,'received_on'=>'2026-11-27',
        ]);
        $sale=['shift'=>$shift,'key'=>(string)Str::uuid(),
            'lines'=>[['item'=>$combo,'version'=>1,'quantity'=>'1'],['item'=>$beverage,'version'=>1,'quantity'=>'1','lot'=>$first->id]],
            'payments'=>[['method'=>'card','applied'=>'7.15']]];
        $this->post(route('pos.charge',$case),$sale)->assertSessionHasNoErrors();
        $lines=DB::table('pos_sale_lines')->orderBy('id')->get();
        $this->assertSame($combo,$lines[0]->item_id);
        $this->assertSame($other,json_decode($lines[0]->snapshot,true)['allocations'][0]['lot']);
        $this->assertSame($first->id,json_decode($lines[1]->snapshot,true)['allocations'][0]['lot']);
        $this->assertSame('partial',json_decode($lines[0]->snapshot,true)['cost_state']);

        DB::table('stock_items')->where('id',$lunch)->update(['active'=>false]);
        $this->assertFalse($this->get(route('pos.index',$case))->viewData('availability')[$combo]['valid']);
        $sale['key']=(string)Str::uuid();
        $sale['lines']=[$sale['lines'][0]];
        $sale['payments'][0]['applied']='5.65';
        $this->postJson(route('pos.charge',$case),$sale)->assertUnprocessable()->assertJsonValidationErrors('stock');
    }

    public function test_receta_agrupa_ingredientes_repetidos_y_no_redondea_el_consumo_a_cero(): void
    {
        [$case,,,$shift]=$this->fixture();
        $beverage=$this->item($case,'BEB');
        $product=$this->item($case,'ALM');
        DB::table('stock_lots')->where('item_id',$beverage)->update(['quantity'=>'0.0001','value'=>10]);
        DB::table('stock_items')->where('id',$product)->update([
            'price'=>10000000,'components'=>json_encode([
                ['item'=>$beverage,'quantity'=>'0.3333'],['item'=>$beverage,'quantity'=>'0.3333'],
            ],JSON_THROW_ON_ERROR),
        ]);
        $availability=$this->get(route('pos.index',$case))->assertOk()->viewData('availability');
        $this->assertSame('0.6666',$availability[$product]['tracked'][$beverage]);
        $this->assertSame('0.0001',$availability[$product]['available']);
        $sale=['shift'=>$shift,'key'=>(string)Str::uuid(),
            'lines'=>[['item'=>$product,'version'=>1,'quantity'=>'0.0001']],
            'payments'=>[['method'=>'card','applied'=>'10.00']]];
        $this->post(route('pos.charge',$case),$sale)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_moves',['item_id'=>$beverage,'kind'=>'sale','quantity'=>'-0.0001']);
        $sale['key']=(string)Str::uuid();
        $this->postJson(route('pos.charge',$case),$sale)->assertUnprocessable()->assertJsonValidationErrors('stock');
        $this->assertDatabaseCount('pos_sales',1);
    }

    public function test_vencimientos_en_conversion_recepcion_historial_y_cierre_de_tanda(): void
    {
        [$case,,$drawer,$shift]=$this->fixture();
        $item=$this->item($case,'BEB');
        $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->where('name','like','Distribuidor%')->value('id');
        $location=DB::table('stock_locations')->where('case_id',$case->id)->where('name','Mostrador')->value('id');
        $this->post(route('stock.create',$case),['supplier'=>$supplier,'expected_on'=>'2026-11-27',
            'lines'=>[['item'=>$item,'quantity'=>'2','price'=>'12']]])->assertSessionHasNoErrors();
        $order=DB::table('stock_orders')->value('id');
        $this->post(route('stock.approve',[$case,$order]))->assertSessionHasNoErrors();
        $receipt=['key'=>(string)Str::uuid(),'on'=>'2026-11-27','location'=>$location,'lines'=>[
            ['item'=>$item,'accepted'=>'1','expires_on'=>'2026-11-26','external_lot'=>'BEB-VENCE'],
        ]];
        $this->postJson(route('stock.receive',[$case,$order]),$receipt)->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->assertDatabaseCount('stock_receipts',0);
        $receipt['lines'][0]['expires_on']='2026-11-27';
        $this->post(route('stock.receive',[$case,$order]),$receipt)->assertSessionHasNoErrors();
        $this->get(route('stock.history',[$case,'partidas','status'=>'soon']))->assertOk()->assertSee('BEB-VENCE');
        $this->get(route('stock.history',[$case,'partidas','status'=>'available']))->assertOk()->assertDontSee('BEB-VENCE');

        $raw=$this->item($case,'POL');
        $this->post(route('stock.start',$case),['label'=>'Tanda con fecha de control','output'=>$this->item($case,'ALM'),
            'location'=>$location,'ingredients'=>[['item'=>$raw,'quantity'=>'1']]])->assertSessionHasNoErrors();
        $prep=DB::table('stock_preparations')->value('id');
        $finish=['portions'=>'2','expires_on'=>'2026-11-26'];
        $this->postJson(route('stock.finish',[$case,$prep]),$finish)->assertUnprocessable()->assertJsonValidationErrors('expires_on');
        $this->assertDatabaseHas('stock_preparations',['id'=>$prep,'status'=>'preparing']);
        $finish['expires_on']='2026-11-27';
        $this->post(route('stock.finish',[$case,$prep]),$finish)->assertSessionHasNoErrors();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-28 12:30:00','America/El_Salvador'));
        $expired=$this->get(route('stock.history',[$case,'partidas','status'=>'expired']))->assertOk();
        $this->assertCount(2,$expired->viewData('rows'));
        $this->assertEmpty($this->get(route('stock.index',$case))->assertOk()->viewData('usableLots')
            ->where('expires_on','2026-11-27'));
        $close=['counted'=>'0','disposal'=>'2','destination'=>'courtesy','reason'=>'Cierre de prueba'];
        $this->postJson(route('stock.preparation.close',[$case,$prep]),$close)->assertUnprocessable()->assertJsonValidationErrors('disposal');
        $close['destination']='waste';
        $this->post(route('stock.preparation.close',[$case,$prep]),$close)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_preparations',['id'=>$prep,'status'=>'closed']);
    }

    public function test_caja_combo_mixto_idempotente_y_cierre_con_revision(): void
    {
        [$case,$owner,$drawer,$shift]=$this->fixture();
        $bySku=fn($sku)=>DB::table('stock_lots')->where('item_id',$this->item($case,$sku))->sum('quantity');
        [$sale,$data]=$this->purchase($case,$shift,'COMB',[
            ['method'=>'cash','applied'=>'3.00','received'=>'5.00'],['method'=>'card','applied'=>'2.65'],
        ]);
        $this->post(route('pos.charge',$case),$data)->assertRedirect(route('pos.ticket',[$case,$sale->id]));
        $changed = $data;
        $changed['payments'][0]['received'] = '6.00';
        $this->post(route('pos.charge',$case),$changed)->assertSessionHasErrors('key');
        $this->assertDatabaseCount('pos_sales',1);
        $this->assertDatabaseCount('academic_documents',1);
        $this->assertEquals(47,$bySku('BEB'));
        $this->assertEquals(19,$bySku('ALM'));
        $this->assertDatabaseHas('pos_tenders',['sale_id'=>$sale->id,'method'=>'cash','change'=>200,'applied'=>300]);
        $this->assertDatabaseHas('entries',['id'=>$sale->entry_id,'status'=>'published']);
        $this->assertDatabaseHas('academic_documents',['sale_id'=>$sale->id,'status'=>'accepted']);
        $this->get(route('pos.ticket',[$case,$sale->id]))->assertOk()->assertSee('Vuelto USD 2.00')->assertSee('Ver partida');
        $this->get(route('pos.overview',$case))->assertOk()->assertSee('Efectivo esperado USD 23.00');
        $this->post(route('pos.close',[$case,$shift]),['cash'=>'22','card'=>'2.65','transfer'=>'0','note'=>'Prueba de diferencia'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pos_shifts',['id'=>$shift,'status'=>'review']);
        $this->post(route('pos.open',$case),['register'=>$drawer,'opening'=>'0'])->assertConflict();
        $this->post(route('pos.approve',[$case,$shift]),['reason'=>'Diferencia investigada y autorizada'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pos_shifts',['id'=>$shift,'status'=>'closed','approved_by'=>$owner->id]);
        $this->post(route('pos.reconcile',$case),['key'=>(string)Str::uuid(),'on'=>'2026-11-27','gross'=>'2.65',
            'fee'=>'0.10','note'=>'Liquidación de prueba'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pos_sales',1);
        $period=$case->periods()->whereDate('starts_on','2026-11-01')->first();
        $card=$case->accounts()->where('code','1109')->value('id');
        $this->assertSame('0.00',app(Libro::class)->mayor($case,$period,$card)['balance']);
        $this->post(route('pos.close',[$case,$shift]),['cash'=>'23','card'=>'2.65','transfer'=>'0'])->assertConflict();
    }

    public function test_simulador_total_iva_demora_rechazo_correccion_e_invalidacion_sin_red(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        [$case,,$drawer,$shift]=$this->fixture();
        $pay=[['method'=>'cash','applied'=>'11.30']];
        $this->post(route('pos.simulate',$case),['mode'=>'delay'])->assertSessionHasNoErrors();
        [$first]=$this->purchase($case,$shift,'IVA-DEMO',$pay);
        $deferred=DB::table('academic_documents')->where('sale_id',$first->id)->first();
        $this->assertEquals([1000,130,1130],[$first->subtotal,$first->tax,$first->total]);
        $this->assertSame('deferred',$deferred->status);
        $this->post(route('pos.correct',[$case,$deferred->id]),['action'=>'resume','reason'=>'Consultar respuesta demorada']);
        $this->assertDatabaseHas('academic_documents',['id'=>$deferred->id,'status'=>'accepted']);
        $this->post(route('pos.simulate',$case),['mode'=>'reject'])->assertSessionHasNoErrors();
        [$second]=$this->purchase($case,$shift,'IVA-DEMO',$pay,['document'=>'credit_fiscal','receiver'=>[
            'name'=>'Comercio ficticio','registration'=>'FICT-002','activity'=>'Práctica','address'=>'Jocoro ficticio',
        ]]);
        $rejected=DB::table('academic_documents')->where('sale_id',$second->id)->first();
        $this->assertSame('rejected',$rejected->status);
        $this->post(route('pos.correct',[$case,$rejected->id]),['action'=>'correct','reason'=>'Corregir el supuesto del receptor',
            'receiver'=>'Receptor ficticio corregido'])->assertSessionHasNoErrors();
        $correction=DB::table('academic_documents')->where('original_id',$rejected->id)->first();
        $this->assertSame('accepted',$correction->status);
        $this->post(route('pos.correct',[$case,$correction->id]),['action'=>'invalidate','reason'=>'Fin del caso de prueba'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academic_documents',['id'=>$correction->id,'status'=>'invalidated']);
        $this->get(route('pos.json',[$case,$second->id,$correction->id]))->assertOk()
            ->assertJsonPath('academic.notice','Simulación académica · sin validez fiscal')
            ->assertJsonPath('academic.receiver.name','Receptor ficticio corregido');
        $pdf=$this->get(route('pos.pdf',[$case,$second->id]))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertStringStartsWith('%PDF-',$pdf->getContent());
        $this->assertDatabaseCount('pos_sales',2);
        Http::assertNothingSent();
    }

    public function test_pedido_recepcion_factura_y_conteo_no_duplican_existencias(): void
    {
        [$case]=$this->fixture();
        $item=$this->item($case,'BEB');
        $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->where('name','like','Distribuidor%')->value('id');
        $location=DB::table('stock_locations')->where('case_id',$case->id)->where('name','Almacén')->value('id');
        $this->post(route('stock.create',$case),['supplier'=>$supplier,'expected_on'=>'2026-11-28',
            'lines'=>[['item'=>$item,'quantity'=>'2','price'=>'12']]])->assertSessionHasNoErrors();
        $order=DB::table('stock_orders')->where('case_id',$case->id)->value('id');
        $this->post(route('stock.approve',[$case,$order]))->assertSessionHasNoErrors();
        $this->post(route('stock.receive', [$case, $order]), [
            'key' => (string) Str::uuid(), 'on' => '2026-11-27', 'location' => $location,
            'lines' => [
                ['item' => $item, 'accepted' => '0', 'rejected' => '2', 'reason' => 'Empaque roto'],
                ['item' => $item, 'accepted' => '1', 'rejected' => '0'],
            ],
        ])->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('stock_receipts', 0);
        $this->assertDatabaseHas('stock_order_lines', ['order_id' => $order, 'accepted' => 0]);
        $receipt=['key'=>(string)Str::uuid(),'on'=>'2026-11-27','location'=>$location,'lines'=>[
            ['item'=>$item,'accepted'=>'1','rejected'=>'1','reason'=>'Empaque roto','external_lot'=>'BEB-008'],
        ]];
        $this->post(route('stock.receive',[$case,$order]),$receipt)->assertSessionHasNoErrors();
        $this->post(route('stock.receive',[$case,$order]),$receipt)->assertSessionHasNoErrors();
        $changed = $receipt;
        $changed['lines'][0]['accepted'] = '2';
        $changed['lines'][0]['rejected'] = '0';
        $this->post(route('stock.receive',[$case,$order]),$changed)->assertSessionHasErrors('key');
        $this->assertDatabaseCount('stock_receipts',1);
        $this->assertDatabaseHas('stock_orders',['id'=>$order,'status'=>'partial']);
        $id=DB::table('stock_receipts')->value('id');
        $lot=DB::table('stock_lots')->where('receipt_id',$id)->first();
        $this->assertEquals('24.0000',$lot->quantity);
        $this->get(route('stock.order',[$case,$order]))->assertOk()->assertSee('Empaque roto');
        $this->post(route('stock.invoice',[$case,$id]),['on'=>'2026-11-27','due_on'=>'2026-12-02','total'=>'12.00','folio'=>'PRUEBA-12'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_invoices',['receipt_id'=>$id,'total'=>1200]);
        $this->assertEquals(12,DailyOperation::where('case_id',$case->id)->where('kind','purchase')->first()->balance());
        $this->post(route('stock.control',[$case,$lot->id,'count']),['reason'=>'Un envase dañado','quantity'=>'23'])->assertSessionHasNoErrors();
        $count=DB::table('stock_counts')->value('id');
        $this->post(route('stock.count.approve',[$case,$count]))->assertSessionHasNoErrors();
        $this->post(route('stock.count.approve',[$case,$count]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_lots',['id'=>$lot->id,'quantity'=>23,'value'=>1150]);
        $this->get(route('stock.trace',[$case,$lot->id]))->assertOk()->assertSee('Un envase dañado');
        $this->post(route('stock.control',[$case,$lot->id,'count']),[
            'reason'=>'Segundo conteo físico','quantity'=>'22',
        ])->assertSessionHasNoErrors();
        $staleCount = DB::table('stock_counts')->where('lot_id', $lot->id)->max('id');
        $wasteUrl = route('stock.control', [$case,$lot->id,'waste']);
        $waste = ['key'=>(string) Str::uuid(),'reason'=>'Daño posterior al conteo','quantity'=>'2'];
        $this->post($wasteUrl, $waste)->assertSessionHasNoErrors();
        $this->post($wasteUrl, $waste)->assertSessionHasNoErrors();
        $this->post($wasteUrl, array_replace($waste, ['quantity'=>'3']))->assertSessionHasErrors('key');
        $this->post(route('stock.count.approve',[$case,$staleCount]))->assertSessionHasErrors('count');
        $this->assertDatabaseHas('stock_counts',['id'=>$staleCount,'status'=>'stale']);
        $this->assertDatabaseHas('stock_lots',['id'=>$lot->id,'quantity'=>21]);
    }

    public function test_cocina_toma_dos_partidas_y_la_inmovilizacion_alcanza_las_porciones(): void
    {
        [$case,$actor,,$shift]=$this->fixture();
        $stock=app(\App\Services\Operacion\Kardex::class);
        $raw=$this->item($case,'POL');
        $portions=$this->item($case,'ALM');
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->pluck('id','name');
        [$a,$b]=DB::transaction(fn()=>[
            $stock->receive($case,$actor->id,$raw,$locations['Congelador'],'8',2400,'2026-11-27','opening','A'),
            $stock->receive($case,$actor->id,$raw,$locations['Congelador'],'6',1800,'2026-11-27','opening','B'),
        ]);
        $preparation = ['preparation_key'=>(string) Str::uuid(), 'label'=>'Pollo de control',
            'output'=>$portions,'location'=>$locations['Mostrador'],
            'ingredients'=>[['item'=>$raw,'lot'=>$a,'quantity'=>'5'],['item'=>$raw,'lot'=>$b,'quantity'=>'1']]];
        $this->post(route('stock.start',$case),$preparation)->assertSessionHasNoErrors();
        $this->post(route('stock.start',$case),$preparation)->assertSessionHasNoErrors();
        $preparation['ingredients'][0]['quantity'] = '4';
        $this->post(route('stock.start',$case),$preparation)->assertSessionHasErrors('preparation_key');
        $this->assertDatabaseCount('stock_preparations', 1);
        $this->assertDatabaseHas('stock_lots', ['id'=>$a,'quantity'=>3]);
        $this->assertDatabaseHas('stock_lots', ['id'=>$b,'quantity'=>5]);
        $prep=DB::table('stock_preparations')->value('id');
        $this->post(route('stock.finish',[$case,$prep]),['portions'=>'0'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_preparations',['id'=>$prep,'status'=>'yield_pending']);
        $this->post(route('stock.finish',[$case,$prep]),['portions'=>'20','conversion'=>'6.00'])->assertSessionHasNoErrors();
        $this->post(route('stock.finish',[$case,$prep]),['portions'=>'20.0000','conversion'=>'6'])->assertSessionHasNoErrors();
        $this->post(route('stock.finish',[$case,$prep]),['portions'=>'21','conversion'=>'6.00'])->assertSessionHasErrors('portions');
        $this->assertSame(1, DB::table('stock_lots')->where('preparation_id',$prep)->count());
        $this->assertSame(1, $case->movements()->where('reference','TANDA-'.$prep.'-PT')->count());
        $served=DB::table('stock_lots')->where('preparation_id',$prep)->first();
        $this->assertEquals(2400,$served->value);
        $this->post(route('pos.charge',$case),['shift'=>$shift,'key'=>(string)Str::uuid(),
            'lines'=>[['item'=>$portions,'version'=>1,'quantity'=>'15','lot'=>$served->id]],
            'payments'=>[['method'=>'transfer','applied'=>'67.50']]])->assertSessionHasNoErrors();
        $this->post(route('stock.control',[$case,$served->id,'waste']),['key'=>(string)Str::uuid(),'reason'=>'Sobrante de mostrador','quantity'=>'2'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_lots',['id'=>$served->id,'quantity'=>3,'value'=>360]);
        $this->assertDatabaseHas('stock_lots',['id'=>$a,'quantity'=>3]);
        $this->assertDatabaseHas('stock_lots',['id'=>$b,'quantity'=>5]);
        $this->post(route('stock.control',[$case,$b,'block']),['reason'=>'Proveedor avisó de incidencia'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('stock_lots')->find($served->id)->blocked_at);
        $this->get(route('stock.trace',[$case,$b]))->assertOk()->assertSee('Venta #')->assertSee('Inmovilizada');
        $this->assertDatabaseHas('pos_sale_lines',['item_id'=>$portions,'cost'=>1800]);
    }

    public function test_credito_mixto_abono_devolucion_y_conteo_exactos(): void
    {
        [$case,,$drawer,$shift]=$this->fixture();
        [$sale]=$this->purchase($case,$shift,'BEB',[['method'=>'cash','applied'=>'0.50'],['method'=>'credit','applied'=>'1.00']],
            ['customer'=>'Cliente ficticio de la prueba','due_on'=>'2026-12-02']);
        $original=DailyOperation::where('case_id',$case->id)->where('party','Cliente ficticio de la prueba')->firstOrFail();
        $this->assertSame('1.00',$original->balance());
        $abono=['shift'=>$shift,'original'=>$original->id,'method'=>'cash','amount'=>'0.60','key'=>(string)Str::uuid()];
        $this->post(route('pos.collect',$case),$abono)->assertSessionHasNoErrors();
        $this->post(route('pos.collect',$case),$abono)->assertSessionHasNoErrors();
        $this->post(route('pos.collect',$case),array_replace($abono,['amount'=>'0.70']))
            ->assertSessionHasErrors('key');
        $this->assertSame('0.40',$original->fresh()->balance());
        $line=DB::table('pos_sale_lines')->where('sale_id',$sale->id)->value('id');
        $this->postJson(route('pos.return',[$case,$sale->id]),['shift'=>$shift,'line'=>$line,'key'=>(string)Str::uuid(),
            'quantity'=>'2','method'=>'cash','disposition'=>'money','reason'=>'El importe excede la venta'])->assertUnprocessable();
        $this->post(route('pos.close',[$case,$shift]),['cash'=>'21.10','card'=>'0','transfer'=>'0'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pos_shifts',['id'=>$shift,'status'=>'closed']);
        $this->post(route('pos.open',$case),['register'=>$drawer,'opening'=>'20'])->assertSessionHasNoErrors();
        $new=DB::table('pos_shifts')->latest('id')->value('id');
        [$cash]=$this->purchase($case,$new,'BEB',[['method'=>'cash','applied'=>'1.50']]);
        $line=DB::table('pos_sale_lines')->where('sale_id',$cash->id)->value('id');
        $return=['shift'=>$new,'line'=>$line,'key'=>(string)Str::uuid(),'quantity'=>'1','method'=>'cash',
            'disposition'=>'stock','reason'=>'Envase sellado, condición comprobada'];
        $this->post(route('pos.return',[$case,$cash->id]),$return)->assertSessionHasNoErrors();
        $this->post(route('pos.return',[$case,$cash->id]),$return)->assertSessionHasNoErrors();
        $changed = $return;
        $changed['disposition'] = 'money';
        $this->post(route('pos.return',[$case,$cash->id]),$changed)->assertSessionHasErrors('key');
        $this->assertDatabaseCount('pos_returns',1);
        $this->assertDatabaseHas('stock_moves',['kind'=>'sale_return','quantity'=>1,'value'=>50]);
    }

    public function test_catalogo_impide_convertir_en_combo_un_articulo_que_ya_es_componente(): void
    {
        [$case] = $this->fixture();
        $component = DB::table('stock_items')->find($this->item($case, 'BEB'));

        $this->post(route('stock.catalog.save', [$case, 'item']), [
            'sku' => $component->sku,
            'name' => $component->name,
            'family' => $component->family,
            'unit' => $component->unit,
            'pack' => '1',
            'policy' => $component->policy,
            'tax_kind' => 'exempt',
            'price' => '1.50',
            'active' => true,
            'favorite' => false,
            'source' => 'Prueba de edición del catálogo',
            'component' => [['item' => $this->item($case, 'ALM'), 'quantity' => '1']],
        ])->assertSessionHasErrors('component');

        $this->assertDatabaseHas('stock_items', [
            'id' => $component->id,
            'components' => null,
            'version' => $component->version,
        ]);
    }

    public function test_reintento_de_solicitud_de_devolucion_valida_los_datos_originales(): void
    {
        [$case,,, $shift] = $this->fixture();
        [$sale] = $this->purchase($case, $shift, 'BEB', [['method'=>'cash','applied'=>'1.50']]);
        $line = DB::table('pos_sale_lines')->where('sale_id', $sale->id)->value('id');
        $url = route('pos.refund.request', [$case, $sale->id]);
        $request = [
            'line' => $line, 'key' => (string) Str::uuid(), 'quantity' => '1',
            'method' => 'cash', 'disposition' => 'money', 'reason' => 'Solicitud de prueba',
        ];

        $this->post($url, $request)->assertSessionHasNoErrors();
        $this->post($url, array_replace($request, ['quantity'=>'1.0000']))->assertSessionHasNoErrors();
        $this->post($url, array_replace($request, ['disposition'=>'stock']))->assertSessionHasErrors('key');
        $this->assertDatabaseCount('pos_refund_requests', 1);
        $this->assertDatabaseHas('pos_refund_requests', ['request_key'=>$request['key'],'disposition'=>'money']);
    }

    public function test_reintento_de_retiro_no_depende_del_saldo_resultante(): void
    {
        [$case,,$drawer,$shift] = $this->fixture();
        $retiro = [
            'shift' => $shift,
            'key' => (string) Str::uuid(),
            'kind' => 'withdraw',
            'amount' => '15.00',
            'reason' => 'Retiro de prueba',
        ];

        $this->post(route('pos.cash', $case), $retiro)->assertSessionHasNoErrors();
        $this->post(route('pos.cash', $case), $retiro)->assertSessionHasNoErrors();
        $this->post(route('pos.cash', $case), array_replace($retiro, ['amount' => '16.00']))
            ->assertSessionHasErrors('key');
        $this->assertDatabaseCount('pos_tenders', 1);
        $this->assertDatabaseHas('pos_tenders', ['shift_id' => $shift, 'applied' => -1500]);
    }

    public function test_relevo_y_aprobacion_de_inversion_quedan_fechados_por_cuenta(): void
    {
        [$case,$owner,$drawer,$shift]=$this->fixture();
        $receiver=User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$receiver->id,'role'=>'cashier']);
        $this->post(route('pos.close',[$case,$shift]),['cash'=>'20','card'=>'0','transfer'=>'0','receiver'=>$receiver->id])
            ->assertSessionHasNoErrors();
        $this->postJson(route('pos.open',$case),['register'=>$drawer,'opening'=>'20'])->assertUnprocessable();
        $this->actingAs($receiver)->postJson(route('pos.open',$case),['register'=>$drawer,'opening'=>'19'])->assertUnprocessable();
        $this->post(route('pos.open',$case),['register'=>$drawer,'opening'=>'20'])->assertSessionHasNoErrors();
        $signed=json_decode(DB::table('pos_shifts')->find($shift)->closing,true)['handover'];
        $this->assertSame($owner->id,$signed['signed_by']);
        $this->assertSame($receiver->id,$signed['accepted_by']);
        $this->seed(\Database\Seeders\DemoInversionSeeder::class);
        $run=$case->runs()->latest('id')->firstOrFail();
        $choice=['alternative'=>'C','decision'=>'hold','reason'=>'Medir rendimiento antes de aprobar'];
        $this->post(route('investment.approve',[$case,$run]),$choice)->assertForbidden();
        $this->actingAs($owner)->post(route('investment.approve',[$case,$run]),$choice)->assertSessionHasNoErrors();
        $this->post(route('investment.approve',[$case,$run]),$choice)->assertConflict();
        $this->get(route('investment.compare',[$case,$run]))->assertOk()->assertSee('Medir rendimiento antes de aprobar');
    }

    public function test_resumen_historico_rechaza_solapamiento_y_no_emite_comprobantes(): void
    {
        [$case]=$this->fixture();
        $file=$case->evidence()->firstOrFail();
        $data=['key'=>(string)Str::uuid(),'start'=>'2026-11-02','end'=>'2026-11-04','total'=>'90','tax'=>'0',
            'method'=>'cash','coverage'=>'Cuaderno del turno de almuerzo','evidence'=>$file->id];
        $this->post(route('pos.history.save',$case),$data)->assertSessionHasNoErrors();
        $this->postJson(route('pos.history.save',$case),array_replace($data,['key'=>(string)Str::uuid(),'start'=>'2026-11-04','end'=>'2026-11-05']))
            ->assertUnprocessable();
        $this->get(route('pos.history',$case))->assertOk()->assertSee('Cuaderno del turno de almuerzo');
        $this->assertDatabaseCount('pos_historical_summaries',1);
        $this->assertDatabaseCount('pos_sales',0);
        $this->assertDatabaseCount('academic_documents',0);
    }

    public function test_reposicion_con_pedido_a_tiempo_y_atrasado_y_permisos(): void
    {
        [$case,$owner]=$this->fixture();
        $item=$this->item($case,'POL');
        $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->where('name','like','Despensa%')->value('id');
        $this->post(route('stock.create',$case),['supplier'=>$supplier,'expected_on'=>'2026-11-28',
            'lines'=>[['item'=>$item,'quantity'=>'1.5','price'=>'6']]])->assertSessionHasNoErrors();
        $order=DB::table('stock_orders')->value('id');
        $this->post(route('stock.approve',[$case,$order]))->assertSessionHasNoErrors();
        $params=['item'=>$item,'supplier'=>$supplier,'arrival'=>'2026-11-28','end'=>'2026-11-30','daily'=>'4','safety'=>'2',
            'price'=>'6','source'=>'Caso numérico del encargo, dato sintético'];
        $this->post(route('stock.suggest',$case),$params)->assertSessionHasNoErrors();
        $first=DB::table('stock_suggestions')->first();
        $this->assertSame(3,json_decode($first->snapshot,true)['final_packs']);
        DB::table('stock_orders')->where('id',$order)->update(['expected_on'=>'2026-12-01']);
        $this->post(route('stock.suggest',$case),$params)->assertSessionHasNoErrors();
        $second=DB::table('stock_suggestions')->latest('id')->first();
        $this->assertSame(5,json_decode($second->snapshot,true)['final_packs']);
        $this->post(route('stock.decide',[$case,$second->id]),['status'=>'accepted','packs'=>4,'reason'=>'Se ajustó según capacidad']);
        $this->assertDatabaseHas('stock_suggestions',['id'=>$second->id,'status'=>'accepted']);
        $cashier=User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$cashier->id,'role'=>'cashier']);
        $this->actingAs($cashier)->get(route('cases.show',$case))->assertRedirect(route('pos.index',$case));
        $this->get(route('stock.index',$case))->assertForbidden();
        $this->get(route('pos.overview',$case))->assertForbidden();
        $this->get(route('reports.index',$case))->assertForbidden();
        $this->post(route('pos.simulate',$case),['mode'=>'delay'])->assertForbidden();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$cashier->id,'role'=>'stock']);
        $this->get(route('stock.index',$case))->assertOk()->assertDontSee('Catálogo y proveedores');
        $this->actingAs($owner)->get(route('stock.catalog',$case))->assertOk()->assertSee('Combo pollo con bebida');
    }
}
