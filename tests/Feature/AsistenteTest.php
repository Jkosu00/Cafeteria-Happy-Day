<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AsistenteTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_guia_funciona_sin_clave_y_respeta_los_permisos(): void
    {
        config(['services.groq.key' => null]);
        Http::fake();
        $case = (new DatabaseSeeder)->prepare('real', 'Caso de prueba');
        $actor = User::factory()->create();

        $this->actingAs($actor)->get(route('asistente.index', $case))->assertForbidden();
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $actor->id, 'role' => 'cashier']);

        $this->get(route('asistente.index', $case))->assertOk()
            ->assertSee('Abrir y cerrar caja')->assertDontSee('Registrar un asiento y consultar el mayor')
            ->assertSee('Administración puede activar');
        $url = route('asistente.preguntar', $case);
        $this->post($url, ['tema' => 'contabilidad', 'pregunta' => '¿Cómo publico un asiento?'])->assertSessionHasErrors('tema');
        $this->post($url, ['tema' => 'caja', 'pregunta' => '¿Cómo abro el turno?'])->assertSessionHasErrors('pregunta');
        Http::assertNothingSent();
    }

    public function test_consulta_groq_con_contexto_limitado_y_permite_limpiar_el_chat(): void
    {
        config(['services.groq.key' => 'clave-ficticia', 'services.groq.model' => 'openai/gpt-oss-20b']);
        $endpoint = 'https://api.groq.com/openai/v1/chat/completions';
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::sequence()
            ->push(['choices' => [['message' => ['content' => '**Abre Mi turno** <b>etiqueta</b> ![imagen](https://example.test/imagen.png)']]]])
            ->push(['choices' => [['message' => ['content' => 'Registra el fondo contado.']]]])
            ->pushStatus(429)
            ->push(['choices' => [['message' => ['content' => 'El debe y el haber deben coincidir.']]]])]);

        $case = (new DatabaseSeeder)->prepare('real', 'Nombre privado de prueba');
        $actor = User::factory()->create();
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $actor->id, 'role' => 'cashier']);
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $actor->id, 'role' => 'accounting']);
        $this->actingAs($actor);
        $index = route('asistente.index', $case);
        $ask = route('asistente.preguntar', $case);

        $this->post($ask, ['tema' => 'caja', 'pregunta' => '¿Cómo abro el turno?'])->assertRedirect($index);
        $this->post($ask, ['tema' => 'caja', 'pregunta' => '¿Qué registro al abrir?'])->assertRedirect($index);
        $this->post($ask, ['tema' => 'caja', 'pregunta' => '¿Cómo cierro?'])->assertSessionHasErrors('pregunta');
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->url() === $endpoint
            && $request->hasHeader('Authorization', 'Bearer clave-ficticia')
            && $request['model'] === 'openai/gpt-oss-20b'
            && array_column($request['messages'], 'role') === ['system', 'user', 'assistant', 'user']
            && $request['messages'][3]['content'] === '¿Qué registro al abrir?'
            && !str_contains($request->body(), 'Nombre privado de prueba'));
        $this->get($index)->assertOk()->assertSee('<strong>Abre Mi turno</strong> &lt;b&gt;etiqueta&lt;/b&gt;', false)
            ->assertSee('Registra el fondo contado.')->assertDontSee('clave-ficticia')->assertDontSee('https://example.test/imagen.png');
        $this->post($ask, ['tema' => 'contabilidad', 'pregunta' => '¿Puedo publicar con un centavo de diferencia?'])->assertRedirect($index);
        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], 'descuadre es de USD 0.01')
            && str_contains($request['messages'][0]['content'], 'al publicar')
            && array_column($request['messages'], 'role') === ['system', 'user']);
        $this->delete(route('asistente.limpiar', $case))->assertRedirect($index);
        $this->get($index)->assertDontSee('¿Puedo publicar con un centavo de diferencia?');
    }
}
