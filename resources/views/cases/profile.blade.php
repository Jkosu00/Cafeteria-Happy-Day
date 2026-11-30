@extends('layouts.app')
@section('title','Ficha del caso')
@section('content')
<header class="page-head"><div><p class="eyebrow">EMPRESA Y EQUIPO</p><h1>Ficha del caso</h1><p>Anexo B · Universidad de El Salvador</p></div>
@can('manage',$case)<a class="btn btn-secondary" href="{{ route('cases.team',$case) }}"><x-icon name="users" /> Administrar accesos</a>@endcan</header>
<div class="grid-2"><section class="panel"><h2>{{ $case->company }}</h2><p>{{ $case->activity }}</p><p>{{ $case->process }}</p><h3 class="form-section">Decisión</h3><p>{{ $case->decision }}</p><p class="meta">Local de Jocoro, Morazán · USD · El Salvador</p></section>
@php
$gallery=[
    [asset('identidad/sala-principal.webp'),'Sala principal','Sala principal · GEM, p. 124'],
    [asset('identidad/sala-secundaria.webp'),'Sala secundaria','Sala secundaria · GEM, pp. 122–125'],
    [asset('identidad/mostrador.webp'),'Mostrador de la cafetería','Mostrador · GEM, pp. 122–125'],
];
@endphp
<section class="panel"><figure data-gallery='{{ json_encode($gallery, JSON_THROW_ON_ERROR) }}'>
<img src="{{ asset('identidad/sala-principal.webp') }}" loading="lazy" decoding="async" alt="Sala principal" style="width:100%;height:250px;object-fit:cover;border-radius:10px"><figcaption class="meta" aria-live="polite">Sala principal · GEM, p. 124</figcaption><button type="button" class="btn btn-secondary form-section">Ver otra foto</button></figure></section></div>
<section class="panel"><h2>Integrantes y responsables</h2><table><thead><tr><th scope="col">Integrante</th><th scope="col">Carrera</th><th scope="col">Responsabilidad</th></tr></thead><tbody>
@forelse($case->team ?? [] as $person)<tr><td>{{ $person['name'] }}</td><td>{{ $person['major'] ?? 'Pendiente' }}</td><td>{{ $person['duty'] ?? 'Pendiente' }}</td></tr>@empty<tr><td colspan="3">Ficha de integrantes pendiente.</td></tr>@endforelse</tbody></table>
<p class="meta form-section">Adjunta la carta de autorización firmada en <a href="{{ route('evidence.index',$case) }}">Evidencias</a>.</p></section>
@can('manage',$case)
<section class="panel"><h2>Editar ficha</h2><form action="{{ route('cases.update',$case) }}" method="post" class="form-stack" data-busy>@csrf @method('PATCH')
<div class="form-row"><label>Empresa<input name="company" required value="{{ old('company',$case->company) }}"></label><label>Giro<input name="activity" required value="{{ old('activity',$case->activity) }}"></label></div>
<div class="form-row"><label>Registro actual<textarea name="process" required>{{ old('process',$case->process) }}</textarea></label><label>Decisión de inversión<textarea name="decision" required>{{ old('decision',$case->decision) }}</textarea></label></div>
<label>Contacto privado<textarea name="contact">{{ old('contact',$case->contact) }}</textarea></label>
@for($i=0;$i<4;$i++)
<div class="form-row"><label>Integrante {{ $i+1 }}<input name="team[{{ $i }}][name]" value="{{ old("team.$i.name",$case->team[$i]['name'] ?? '') }}"></label><label>Carrera<input name="team[{{ $i }}][major]" value="{{ old("team.$i.major",$case->team[$i]['major'] ?? '') }}"></label><label>Responsabilidad<input name="team[{{ $i }}][duty]" value="{{ old("team.$i.duty",$case->team[$i]['duty'] ?? '') }}"></label></div>
@endfor
<button class="btn btn-primary">Guardar ficha</button></form></section>
@endcan
@endsection

