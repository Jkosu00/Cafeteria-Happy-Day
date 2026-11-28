<?php

namespace Tests\Feature;

use App\Models\DailyOperation;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Contabilidad\Libro;
use App\Services\Inversion\GuardarCorrida;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class JornadaContableTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(array $roles): array
    {
        $case=(new DatabaseSeeder)->prepare('demo','Demostración Happy Day');
        $actor=User::factory()->create();
        foreach ($roles as $role) DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$actor->id,'role'=>$role]);
        $this->actingAs($actor);
        return [$case,$actor];
    }

    private function record($case,array $values)
    {
        $values+=['submission_key'=>(string)Str::uuid(),'date'=>'2026-11-06','description'=>'Movimiento para la jornada','payment_mode'=>'cash','party'=>'Proveedor de referencia'];
        $before=$case->entries()->count();
        $result=$this->post(route('daily.store',$case),$values)->assertRedirect();
        $entry=$case->entries()->latest('id')->firstOrFail();
        $result->assertRedirect(route('entries.show',[$case,$entry]));
        $this->post(route('daily.store',$case),$values)->assertRedirect(route('entries.show',[$case,$entry]));
        $this->assertSame($before+1,$case->entries()->count());
        $this->post(route('daily.publish',[$case,$entry]),['version'=>1])->assertRedirect();
        $this->post(route('daily.publish',[$case,$entry]),['version'=>1])->assertRedirect();
        return $entry->fresh();
    }

    public function test_cajero_compra_a_credito_paga_en_dos_partes_y_concilia_el_mayor(): void
    {
        [$case]=$this->cashier(['cashier']);
        $period=$case->periods()->create(['starts_on'=>'2026-11-01','ends_on'=>'2026-11-30']);
        $this->get(route('daily.form',[$case,'tipo'=>'purchase']))->assertOk()->assertSee('Registrar compra');
        $bill=$this->record($case,['kind'=>'purchase','payment_mode'=>'credit','amount'=>'100.00','due_on'=>'2026-11-23']);
        $op=$bill->movement->dailyOperation;
        $this->assertSame('100.00',$op->balance());
        $this->get(route('entries.edit',[$case,$bill]))->assertForbidden();
        $this->get(route('daily.balances',[$case,'tipo'=>'pay','q'=>'referencia']))->assertOk()->assertSee('100.00');
        $first=$this->record($case,['kind'=>'pay','amount'=>'40.00','original_id'=>$op->id,'description'=>'Abono 40']);
        $this->assertSame('60.00',$op->fresh()->balance());
        $this->get(route('entries.show',[$case,$first]))->assertOk()->assertSee('Ver documento original')->assertSee('60.00');
        $this->record($case,['kind'=>'pay','amount'=>'60.00','original_id'=>$op->id,'description'=>'Abono 60']);
        $this->assertSame('0.00',$op->fresh()->balance());
        $this->assertSame(1,DailyOperation::where('case_id',$case->id)->where('kind','purchase')->count());
        $book=app(Libro::class);
        $account=fn($code)=>$case->accounts()->where('code',$code)->value('id');
        $this->assertSame('0.00',$book->mayor($case,$period,$account('2101'))['balance']);
        $this->assertSame('-100.00',$book->mayor($case,$period,$account('1101'))['balance']);
        $this->assertSame('100.00',$book->mayor($case,$period,$account('1104'))['balance']);
        $this->postJson(route('daily.store',$case),[
            'kind'=>'pay','date'=>'2026-11-10','description'=>'Sobrepago','payment_mode'=>'cash','amount'=>'1.00',
            'original_id'=>$op->id,'submission_key'=>(string)Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->record($case,['kind'=>'loan','amount'=>'500.00','payment_mode'=>'bank','description'=>'Préstamo recibido']);
        $this->assertSame('500.00',$book->worksheet($case,$period)['reports']['Flujo de efectivo']['Financiación']);
        $this->assertSame('-100.00',$book->cashFlow($case,$period)['operation']);
    }

    public function test_cierre_detecta_importado_descartado_y_admite_exclusion_documentada(): void
    {
        [$case,$actor]=$this->cashier(['accounting']);
        $period=$case->periods()->create(['starts_on'=>'2026-11-01','ends_on'=>'2026-11-30']);
        $this->record($case,['kind'=>'sale','amount'=>'10.00']);
        $csv="ID asiento,Fecha,Código cuenta,Concepto,Debe USD,Haber USD,ID movimiento,Evidencia\nI1,2026-11-10,1101,Importada,100.00,,MER-1,\nI1,2026-11-10,4101,Importada,,100.00,MER-1,\n";
        $this->post(route('imports.preview',[$case,$period]),[
            'sheet'=>'Diario','file'=>UploadedFile::fake()->createWithContent('diario.csv',$csv),
        ])->assertRedirect();
        $import=ImportBatch::latest('id')->firstOrFail();
        $this->post(route('imports.confirm',[$case,$period,$import]))->assertRedirect();
        $entry=$case->entries()->where('external_key','I1')->firstOrFail();
        $this->delete(route('entries.discard',[$case,$entry]))->assertRedirect();
        $this->get(route('periods.show',[$case,$period]))->assertOk()->assertSee('Movimientos sin asiento')->assertSee('Importada');
        $period->reconciliations()->create(['case_id'=>$case->id,'account_id'=>$case->accounts()->where('code','1101')->value('id'),
            'user_id'=>$actor->id,'observed'=>'10.00','note'=>'Arqueo demo']);
        $action=route('periods.transition',[$case,$period]);
        $this->post($action,['action'=>'review','revision'=>1])->assertRedirect();
        $this->postJson($action,['action'=>'close','revision'=>1])->assertUnprocessable()->assertJsonValidationErrors('periodo');
        $this->post(route('movements.exclude',[$case,$entry->movement]),['reason'=>'Duplicado de documento confirmado'])->assertRedirect();
        $this->post($action,['action'=>'close','revision'=>1])->assertRedirect();
        $this->assertSame('closed',$period->fresh()->status);
        $this->assertSame('Duplicado de documento confirmado',$entry->movement->fresh()->exclusion_reason);
    }

    public function test_correccion_anterior_identifica_cierres_y_escenarios_posteriores(): void
    {
        [$case,$actor]=$this->cashier(['accounting','engineering']);
        $prior=$case->periods()->create(['starts_on'=>'2026-11-01','ends_on'=>'2026-11-30']);
        $original=$this->record($case,['kind'=>'sale','amount'=>'10.00']);
        $later=$case->periods()->create(['starts_on'=>'2026-12-01','ends_on'=>'2026-12-31','status'=>'closed']);
        $run=app(GuardarCorrida::class)->base($case,['name'=>'Cierre de diciembre','period_id'=>$later->id,'years'=>5,
            'perspective'=>'cash','rate'=>.12,'tax_rate'=>null],$actor->id);
        $prior->update(['status'=>'closed']);
        $this->post(route('periods.transition',[$case,$prior]),['action'=>'reopen','revision'=>1,'reason'=>'Corregir la venta original'])->assertRedirect();
        $this->post(route('entries.reverse',[$case,$original]),['reason'=>'Corrección del comprobante'])->assertRedirect();
        $this->assertTrue($later->fresh()->review_required);
        $this->assertSame(1,$later->impacts()->count());
        $this->get(route('periods.show',[$case,$later]))->assertOk()->assertSee('Revisa los saldos arrastrados');
        $this->get(route('investment.compare',[$case,$run]))->assertOk()->assertSee('Revisión anterior del periodo');
        $this->assertSame(1,$run->scenarioVersion->period_revision);
    }
}

