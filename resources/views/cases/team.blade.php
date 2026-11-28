@extends('layouts.app')
@section('title','Equipo y auditoría')
@section('content')
<header class="page-head"><div><p class="eyebrow">ADMINISTRACIÓN</p><h1>Equipo y auditoría</h1><p>Gestiona roles y actividad de este expediente.</p></div><a class="btn btn-secondary" href="{{ route('cases.profile',$case) }}">Volver a la ficha</a></header>
@php $roles=['admin'=>'Administración','accounting'=>'Contabilidad','engineering'=>'Ingeniería económica','owner'=>'Responsable de la empresa','reviewer'=>'Revisión','cashier'=>'Caja','stock'=>'Recepción y cocina']; @endphp
<div class="grid-2"><section class="panel"><h2>Accesos</h2><table><tbody>@foreach($members->groupBy('id') as $id=>$items)<tr><th>{{ $items->first()->name }}<br><small>{{ $items->first()->email }}</small></th><td>{{ $items->map(fn($item)=>$roles[$item->role])->implode(', ') }}
@if(auth()->id()!==$id)<form method="post" action="{{ route('cases.revoke',[$case,$id]) }}">@csrf @method('DELETE')<button class="btn btn-danger">Revocar acceso</button></form>@endif</td></tr>@endforeach</tbody></table></section>
<section class="panel"><h2>Asignar acceso</h2><form class="form-stack" method="post" action="{{ route('cases.grant',$case) }}" data-busy>@csrf
<label>Nombre<input name="name" value="{{ old('name') }}" required></label><label>Correo<input name="email" type="email" value="{{ old('email') }}" required></label><label>Contraseña inicial para una cuenta nueva<input name="password" type="password" minlength="12" autocomplete="new-password"></label>
<div>@foreach($roles as $key=>$label)<label class="check"><input type="checkbox" name="roles[]" value="{{ $key }}"> {{ $label }}</label>@endforeach</div><button class="btn btn-primary">Asignar roles</button></form></section></div>
<section class="panel"><h2>Actividad reciente</h2><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Acción</th><th>Registro</th><th>Usuario</th></tr></thead><tbody>@forelse($audit as $event)<tr><td>{{ $event->created_at->format('d/m/Y H:i') }}</td><td>{{ $event->action }}</td><td>{{ $event->resource }} #{{ $event->resource_id }}</td><td>{{ $event->user_id }}</td></tr>@empty<tr><td colspan="4">Sin actividad.</td></tr>@endforelse</tbody></table></div></section>
@endsection

