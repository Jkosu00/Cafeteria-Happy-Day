<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvidenceVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_documentos_vistas_descarga_y_edicion_respetan_la_misma_visibilidad(): void
    {
        $this->seed(DatabaseSeeder::class);
        $case = CaseFile::where('scope', 'real')->firstOrFail();
        $other = (new DatabaseSeeder)->prepare('demo', 'Otro expediente');
        $users = collect(['accounting','engineering','reviewer','cashier'])->mapWithKeys(function ($role) use ($case) {
            $user = User::factory()->create();
            DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$user->id,'role'=>$role]);
            return [$role=>$user];
        });
        Storage::fake('local');
        $add = function ($target, string $title, string $kind, bool $restricted, User $uploader) {
            $path = 'evidence/'.$target->id.'/'.$title.'.txt';
            Storage::disk('local')->put($path, $title);
            return $target->evidence()->create([
                'user_id'=>$uploader->id,'kind'=>$kind,'title'=>$title,'origin'=>'origen-'.$title,
                'locator'=>'folio-'.$title,'path'=>$path,'sha256'=>hash('sha256',$title),
                'mime'=>'text/plain','restricted'=>$restricted,
            ]);
        };
        $private = $add($case, 'privado-contable','invoice',true,$users['accounting']);
        $manual = $add($case, 'memoria-reservada','manual',true,$users['accounting']);
        $own = $add($case, 'anexo-propio','other',true,$users['engineering']);
        $shared = $add($case, 'anexo-compartido','measurement',false,$users['accounting']);
        $cross = $add($other, 'anexo-de-otro-caso','invoice',false,$users['accounting']);
        $datum = $case->inputs()->where('key','not like','alt.%')->firstOrFail();
        $datum->evidence()->syncWithPivotValues([$private->id,$shared->id],['case_id'=>$case->id,'confirms'=>$datum->label]);

        app()->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $index = route('evidence.index',$case);
        $download = fn ($file) => route('evidence.download',[$case,$file->id]);

        $this->actingAs($users['engineering'])->get($index)->assertOk()
            ->assertSee('anexo-compartido')->assertSee('anexo-propio')->assertDontSee('privado-contable')
            ->assertDontSee('memoria-reservada')->assertDontSee('folio-privado-contable');
        $this->get(route('costs.index',$case))->assertOk()->assertDontSee('privado-contable');
        $this->get($download($private))->assertForbidden();
        $this->get($download($manual))->assertForbidden();
        $this->get($download($cross))->assertNotFound();
        $this->get($download($shared))->assertDownload('anexo-'.$shared->id.'.txt');
        $this->get($download($own))->assertDownload('anexo-'.$own->id.'.txt');

        $form = ['version'=>$datum->version,'nature'=>'estimated','value'=>'1','sources'=>[$private->id]];
        $this->patchJson(route('inputs.update',[$case,$datum]),$form)->assertUnprocessable()->assertJsonValidationErrors('sources.0');
        $form['sources']=[$own->id];
        $this->patch(route('inputs.update',[$case,$datum]),$form)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$own->id,$private->id],$datum->evidence()->pluck('evidence.id')->all());
        $this->patch(route('evidence.visibility',[$case,$private]),['share'=>'1'])->assertForbidden();

        $this->actingAs($users['reviewer'])->get($index)->assertOk()->assertSee('memoria-reservada')->assertDontSee('privado-contable');
        $this->get($download($manual))->assertDownload('anexo-'.$manual->id.'.txt');
        $this->actingAs($users['cashier'])->get($download($shared))->assertForbidden();
        $this->actingAs($users['accounting'])->get($download($private))->assertDownload('anexo-'.$private->id.'.txt');
        $this->patch(route('evidence.visibility',[$case,$private]),['share'=>'1'])->assertSessionHasNoErrors();
        $this->actingAs($users['engineering'])->get($index)->assertOk()->assertSee('folio-privado-contable');
        $this->get($download($private))->assertDownload('anexo-'.$private->id.'.txt');
    }
}
