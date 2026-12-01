<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Services\AsistenteGroq;
use App\Support\GuiaAsistente;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AsistenteController extends Controller
{
    public function index(Request $request, CaseFile $case, GuiaAsistente $guia, AsistenteGroq $groq)
    {
        $temas = $guia->temas($case);
        $chat = $request->session()->get($this->clave($request, $case), []);
        $tema = $chat['tema'] ?? null;
        $mensajes = isset($temas[$tema]) ? $chat['mensajes'] : [];
        $disponible = $groq->disponible();

        return response()->view('asistente.index', compact('case', 'temas', 'tema', 'mensajes', 'disponible'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preguntar(Request $request, CaseFile $case, GuiaAsistente $guia, AsistenteGroq $groq)
    {
        $temas = $guia->temas($case);
        $datos = $request->validate([
            'tema' => ['required', 'string', Rule::in(array_keys($temas))],
            'pregunta' => ['required', 'string', 'max:700'],
        ]);
        $destino = redirect()->route('asistente.index', $case);
        if (!$groq->disponible()) {
            return $destino->withErrors(['pregunta' => 'El chat en línea todavía no está configurado. Puedes consultar las guías rápidas.']);
        }

        $clave = $this->clave($request, $case);
        $chat = $request->session()->get($clave, []);
        $tema = $datos['tema'];
        $historial = ($chat['tema'] ?? null) === $tema ? array_slice($chat['mensajes'], -4) : [];
        $historial[] = ['role' => 'user', 'content' => $datos['pregunta']];
        [$titulo, , , , $pasos] = $temas[$tema];
        $respuesta = $groq->responder($titulo."\n".implode("\n", $pasos), $historial);
        if ($respuesta === null) {
            return $destino->withErrors(['pregunta' => 'El chat en línea no pudo responder. Intenta más tarde o consulta la guía rápida.']);
        }

        $historial[] = ['role' => 'assistant', 'content' => $respuesta];
        $request->session()->put($clave, ['tema' => $tema, 'mensajes' => $historial]);

        return $destino;
    }

    public function limpiar(Request $request, CaseFile $case)
    {
        $request->session()->forget($this->clave($request, $case));

        return redirect()->route('asistente.index', $case);
    }

    private function clave(Request $request, CaseFile $case): string
    {
        return 'asistente.'.$request->user()->id.'.'.$case->id;
    }
}
