@extends('layouts.app')
@section('title','Asistente')
@section('content')
<header class="page-head">
    <div><h1>Asistente de Happy Day</h1><p>Consulta cómo realizar una tarea o abre la pantalla de trabajo desde su guía.</p></div>
</header>

<div class="grid-2">
    <section class="panel form-stack">
        <h2>Guías rápidas</h2>
        @forelse($temas as $clave => [$titulo, , $ruta, $pantalla, $pasos])
            <details @if($clave === $tema || $loop->first) open @endif>
                <summary>{{ $titulo }}</summary>
                <ol>
                    @foreach($pasos as $paso)<li>{{ $paso }}</li>@endforeach
                </ol>
                <a href="{{ route($ruta, $case) }}">{{ $pantalla }}</a>
            </details>
        @empty
            <p>Solicita a Administración que revise las responsabilidades asignadas a tu cuenta.</p>
        @endforelse
    </section>

    <section class="panel form-stack">
        <h2>Chat de ayuda</h2>
        @if(!$disponible)
            <p>Las guías rápidas están disponibles. Administración puede activar el chat en línea.</p>
        @elseif($temas)
            <p class="meta" id="aviso-chat">La pregunta y el contexto reciente se envían a Groq. Escribe consultas generales y evita incluir datos personales, contraseñas, importes reales o contenido de documentos.</p>
            @if($mensajes)
                <ol class="list-unstyled form-stack" aria-label="Conversación reciente">
                    @foreach($mensajes as $mensaje)
                        <li class="datum text-break">
                            <strong>{{ $mensaje['role'] === 'user' ? 'Tú' : 'Asistente' }}</strong>
                            @if($mensaje['role'] === 'user')
                                <p>{!! nl2br(e($mensaje['content'])) !!}</p>
                            @else
                                <div>{!! strip_tags(\Illuminate\Support\Str::markdown($mensaje['content'], ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 8]), '<p><strong><em><ol><ul><li><code><pre><blockquote><br>') !!}</div>
                            @endif
                        </li>
                    @endforeach
                </ol>
                <form method="post" action="{{ route('asistente.limpiar', $case) }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-secondary">Limpiar conversación</button>
                </form>
            @endif
            <form class="form-stack" method="post" action="{{ route('asistente.preguntar', $case) }}" data-busy>
                @csrf
                <label>Tema
                    <select name="tema" required>
                        @foreach($temas as $clave => [$titulo])
                            <option value="{{ $clave }}" @selected(old('tema', $tema) === $clave)>{{ $titulo }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Pregunta
                    <textarea name="pregunta" rows="3" maxlength="700" required aria-describedby="aviso-chat" placeholder="¿Cómo empiezo o qué debo comprobar?"></textarea>
                </label>
                <div><button class="btn btn-primary" data-busy-label="Consultando…">Preguntar</button></div>
            </form>
        @else
            <p>El chat muestra los temas disponibles para las responsabilidades de tu cuenta.</p>
        @endif
    </section>
</div>
@endsection
