@extends('layouts.app')
@section('title','Accesos del equipo')
@section('content')
<header class="page-head"><div><h1>Accesos del equipo</h1><p>Asigna responsabilidades a personas y consulta la actividad registrada.</p></div></header>
@php($roles=['admin'=>'Administración anterior']+\App\Support\BusinessWorkspace::ROLES)
<div class="grid-2"><section class="panel"><h2>Personas y responsabilidades</h2>
@foreach($members->groupBy('id') as $id=>$items)
<article class="datum"><h3>{{ $items->first()->name }}</h3><p>{{ $items->first()->email }}</p>
@foreach($items as $item)
<form class="form-row" method="post" action="{{ route('cases.revoke',[$case,$id,$item->role]) }}">@csrf @method('DELETE')
<span>{{ $roles[$item->role] }}</span> <button class="btn btn-secondary" aria-label="Retirar {{ $roles[$item->role] }} a {{ $item->name }}">Retirar rol</button></form>
@endforeach
<details><summary>Restablecer contraseña</summary>
<form class="form-stack" method="post" action="{{ route('cases.password',[$case,$id]) }}">@csrf @method('PATCH')
<label>Contraseña de quien autoriza<input name="current_password" type="password" autocomplete="current-password" required></label>
<label>Nueva contraseña para esta persona<input name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
<label>Confirma la nueva contraseña<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
<button class="btn btn-secondary">Actualizar contraseña</button></form></details>
</article>
@endforeach
</section>
<section class="panel"><h2>Asignar acceso</h2><form class="form-stack" method="post" action="{{ route('cases.grant',$case) }}" data-busy>@csrf
<label>Nombre<input name="name" value="{{ old('name') }}" required></label><label>Correo<input name="email" type="email" value="{{ old('email') }}" required></label><label>Contraseña inicial para una cuenta nueva<input name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password"></label>
<div>@foreach(\App\Support\BusinessWorkspace::ROLES as $key=>$label)<label class="check"><input type="checkbox" name="roles[]" value="{{ $key }}"> {{ $label }}</label>@endforeach</div><button class="btn btn-primary">Asignar responsabilidades</button></form></section></div>
<section class="panel"><h2>Actividad reciente</h2><div class="table-wrap"><table><thead><tr><th scope="col">Fecha</th><th scope="col">Acción</th><th scope="col">Registro</th><th scope="col">Usuario</th></tr></thead><tbody>@forelse($audit as $event)<tr><td>{{ $event->created_at->format('d/m/Y H:i') }}</td><td>{{ $event->action }}</td><td>{{ $event->resource }} #{{ $event->resource_id }}</td><td>{{ $event->user_id }}</td></tr>@empty<tr><td colspan="4">Sin actividad.</td></tr>@endforelse</tbody></table></div></section>
@endsection

