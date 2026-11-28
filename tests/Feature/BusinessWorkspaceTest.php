<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\User;
use App\Services\Operacion\CobrarSaldo;
use App\Support\BusinessWorkspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class BusinessWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_seats_have_distinct_access_and_keep_other_responsibilities(): void
    {
        $this->seed(DatabaseSeeder::class);
        $path = sys_get_temp_dir().'/happyday-'.Str::uuid().'.json';
        try {
            $this->artisan('happyday:empresa',['access'=>$path])->assertSuccessful();
            $secrets = json_decode(File::get($path),true,512,JSON_THROW_ON_ERROR);
            $this->artisan('happyday:empresa',['access'=>$path])->assertSuccessful();
            $this->assertSame($secrets,json_decode(File::get($path),true,512,JSON_THROW_ON_ERROR));
            $this->assertCount(6,array_unique(array_column($secrets,'contraseña')));
        } finally {
            File::delete($path);
        }
        $case = CaseFile::where('scope','real')->firstOrFail();
        $demo = (new DatabaseSeeder)->prepare('demo','Privado anterior');
        $legacy = User::factory()->create(['email'=>'demo@happyday.local']);
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$legacy->id,'role'=>'owner']);
        app()->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);

        $paths = [
            'owner'=>['pos.overview','Resumen del negocio','periods.index'],
            'cashier'=>['pos.index','Mi turno','stock.catalog'],
            'stock'=>['stock.index','Trabajo de hoy','pos.index'],
            'accounting'=>['accounting.home','Pendientes de conciliación','pos.settings'],
            'engineering'=>['investment.index','Decisiones de inversión','periods.index'],
            'reviewer'=>['reports.index','Expediente de defensa','investment.index'],
        ];
        foreach ($paths as $role=>[$home,$heading,$denied]) {
            $user=User::where('initial_profile',$role)->firstOrFail();
            $this->actingAs($user)->get(route('home'))->assertRedirect(route('cases.show',$case));
            $this->get(route('cases.show',$case))->assertRedirect(route($home,$case));
            $this->get(route($home,$case))->assertOk()->assertSee($heading)->assertDontSee('Cambiar espacio');
            $this->get(route($denied,$case))->assertForbidden();
            $this->get(route('cases.show',$demo))->assertForbidden();
        }
        $owner = User::where('initial_profile','owner')->firstOrFail();
        $this->actingAs($owner)->post(route('pos.simulate',$case),['mode'=>'reject'])->assertForbidden();
        $this->post(route('cases.grant',$case),['name'=>$owner->name,'email'=>$owner->email,'roles'=>['cashier']])->assertSessionHasNoErrors();
        $this->get(route('pos.index',$case))->assertOk();
        $this->get(route('cases.show',$case))->assertRedirect(route('pos.overview',$case));
        $this->delete(route('cases.revoke',[$case,$owner->id,'cashier']))->assertRedirect(route('home'));
        $this->assertDatabaseHas('memberships',['case_id'=>$case->id,'user_id'=>$owner->id,'role'=>'owner']);
        $this->get(route('pos.index',$case))->assertForbidden();
        $this->deleteJson(route('cases.revoke',[$case,$owner->id,'owner']))->assertUnprocessable()->assertJsonValidationErrors('roles');
        $this->actingAs($legacy)->get(route('home'))->assertRedirect(route('login'));
    }

    public function test_pending_credit_after_eighty_paid_sales_is_visible_at_the_counter(): void
    {
        $this->seed(DatabaseSeeder::class);
        $case=CaseFile::where('scope','real')->firstOrFail();
        $cashier=User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$cashier->id,'role'=>'cashier']);
        $day=today()->toDateString();
        $period=$case->periods()->create(['starts_on'=>today()->startOfMonth(),'ends_on'=>today()->endOfMonth()]);
        $register=DB::table('pos_registers')->where('case_id',$case->id)->value('id');
        $shift=DB::table('pos_shifts')->insertGetId(['case_id'=>$case->id,'register_id'=>$register,
            'user_id'=>$cashier->id,'business_on'=>$day,'opening'=>0]);
        $movement = function (string $ref) use ($case,$cashier,$day,$period): array {
            $record=$case->movements()->create(['period_id'=>$period->id,'reference'=>$ref,'type'=>'sale',
                'occurred_on'=>$day,'description'=>$ref,'amount'=>'1.00']);
            $entry=$case->entries()->create(['period_id'=>$period->id,'movement_id'=>$record->id,'user_id'=>$cashier->id,
                'kind'=>'regular','posted_on'=>$day,'description'=>$ref,'status'=>'published']);
            return [$record->id,$entry->id];
        };
        for ($i=1; $i<=81; $i++) {
            [$source,$entry] = $movement('TEST-VENTA-'.$i);
            $credit=DB::table('daily_operations')->insertGetId(['case_id'=>$case->id,'movement_id'=>$source,
                'submission_key'=>Str::uuid(),'kind'=>'sale','payment_mode'=>'credit','party'=>$i===81 ? 'Cliente 81 pendiente' : 'Cliente saldado',
                'due_on'=>$i===81 ? today()->addDay()->toDateString() : $day,'amount'=>'1.00']);
            DB::table('pos_sales')->insert(['case_id'=>$case->id,'user_id'=>$cashier->id,'shift_id'=>$shift,'entry_id'=>$entry,
                'request_key'=>Str::uuid(),'reference'=>'TEST-VENTA-'.$i,'business_on'=>$day,'subtotal'=>100,'tax'=>0,
                'total'=>100,'cost'=>0,'payment_state'=>'credit','inventory_state'=>'complete']);
            if ($i<=80) {
                [$applied] = $movement('TEST-ABONO-'.$i);
                DB::table('daily_operations')->insert(['case_id'=>$case->id,'movement_id'=>$applied,'original_id'=>$credit,
                    'submission_key'=>Str::uuid(),'kind'=>'collect','payment_mode'=>'cash','amount'=>'1.00']);
            }
        }
        $this->assertSame(1,app(CobrarSaldo::class)->documents($case,$cashier->id,false)->count());
        $this->actingAs($cashier)->get(route('pos.index',$case))->assertOk()
            ->assertSee('Cliente 81 pendiente')->assertDontSee('Cliente saldado');
    }
}

