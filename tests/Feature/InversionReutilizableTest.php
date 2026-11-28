<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Inversion\FlujoIncremental;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InversionReutilizableTest extends TestCase
{
    use RefreshDatabase;

    public function test_quinta_opcion_como_referencia_y_tres_metodos_sin_lotes(): void
    {
        $case=(new DatabaseSeeder)->prepare('demo','Demostración Happy Day');
        $actor=User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$actor->id,'role'=>'engineering']);
        $this->actingAs($actor);
        $decision=$case->decisions()->firstOrFail();
        $this->post(route('decisions.option',[$case,$decision]),[
            'name'=>'Reparar el congelador actual','package'=>'Reparar y seguir con la capacidad requerida.',
        ])->assertRedirect();
        $repair=$decision->alternatives()->latest('id')->firstOrFail();
        $this->assertSame(5,$decision->alternatives()->count());
        $this->patch(route('decisions.update',[$case,$decision]),[
            'title'=>'Abastecer cocina con capacidad equivalente','required_service'=>'Mantener la capacidad existente',
            'criterion'=>'vpn_before','reference_code'=>$repair->code,
        ])->assertRedirect();

        foreach ($decision->alternatives()->where('zero_baseline',false)->get() as $option) {
            $fields=array_fill_keys(FlujoIncremental::COST_FIELDS,0);
            $fields['days']=365;
            $fields['investment']=$option->id===$repair->id ? 120 : 300;
            $fields['working_capital']=15;
            $fields['recovery']=15;
            $fields['maintenance']=35;
            $this->patch(route('investment.update',[$case,$option]),[
                'version'=>$option->version,'name'=>$option->name,'package'=>$option->package,
                'fields'=>array_map(fn($value)=>['value'=>$value,'nature'=>'estimated'],$fields),
            ])->assertRedirect();
        }
        $manual=['method'=>'monthly','monthly'=>22,'period'=>'2026-10','origin'=>'Registro de evaluación','nature'=>'estimated'];
        $quantity=['method'=>'quantity','avoided_kg'=>6,'avoidable_price'=>5,'period'=>'2026-10','origin'=>'Medición piloto','nature'=>'estimated'];
        foreach ([$repair->code=>$manual,'A'=>$quantity,'C'=>['method'=>'unknown']] as $code=>$savings) {
            $option=$case->alternatives()->where('code',$code)->firstOrFail();
            $this->patch(route('decisions.savings',[$case,$option]),$savings+['version'=>$option->version])->assertRedirect();
        }
        $payload=['decision_id'=>$decision->id,'name'=>'Evaluación reusable','years'=>5,'rate'=>12,'rate_basis'=>'real','perspective'=>'economic'];
        $this->post(route('investment.run',$case),$payload)->assertRedirect();
        $run=$case->runs()->latest('id')->firstOrFail();
        $this->assertDatabaseCount('batches',0);
        $this->assertSame($repair->code,$run->comparison['reference']);
        $this->assertSame('Reparar el congelador actual',$run->scenarioVersion->snapshot['alternatives'][$repair->code]['name']);
        $indicators=$run->indicators()->get()->keyBy('alternative');
        $this->assertEquals(264,$indicators[$repair->code]->data['breakdown']['benefit']);
        $this->assertEquals(360,$indicators['A']->data['breakdown']['benefit']);
        $this->assertNull($indicators['C']->data['before']);
        $this->assertGreaterThan(0,$indicators['C']->data['cost']['monthly_threshold']);
        $this->get(route('investment.compare',[$case,$run]))->assertOk()->assertSee('Reparar el congelador actual')->assertSee('Ahorro todavía desconocido');
        $this->post(route('investment.replacement',[$case,$run]),['title'=>'Reparación a 2 años','investment'=>180,'rows'=>[
            0=>['cost'=>35,'resale'=>90],2=>['cost'=>45,'resale'=>20],
        ]])->assertSessionHasErrors('rows');
        $this->post(route('investment.replacement',[$case,$run]),['title'=>'Reparación a 2 años','investment'=>180,'rows'=>[
            ['cost'=>35,'resale'=>90],['cost'=>45,'resale'=>20],
        ]])->assertRedirect();
        $this->assertSame(1,$run->replacements()->count());
        $this->post(route('reports.store',[$case,$run]),['state'=>'preliminary','audience'=>'internal'])->assertRedirect();
        $report=$case->reports()->firstOrFail();
        $this->assertSame('Reparar el congelador actual',$report->snapshot['source']['alternatives'][$repair->code]['name']);
        $this->assertSame('Reparación a 2 años',$report->snapshot['replacements'][0]['title']);
        $this->get(route('reports.pdf',[$case,$report]))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->get(route('reports.defense',[$case,$run]))->assertOk()->assertSee('Reparar el congelador actual');

        $this->patch(route('decisions.update',[$case,$decision]),[
            'title'=>'Abastecer cocina con capacidad equivalente','required_service'=>'Mantener la capacidad existente',
            'criterion'=>'cost','reference_code'=>$repair->code,
        ])->assertRedirect();
        $this->post(route('investment.run',$case),$payload)->assertRedirect();
        $costRun=$case->runs()->latest('id')->firstOrFail();
        $this->assertSame('cost',$costRun->comparison['criterion']);
        $this->assertArrayHasKey('C',$costRun->comparison['ready']);
        $this->assertSame('vpn_before',$run->fresh()->comparison['criterion']);
    }
}

