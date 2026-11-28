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
