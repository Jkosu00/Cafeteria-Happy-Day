@extends('layouts.app')
@section('title','Mi contraseña')
@section('content')
<header class="page-head"><div><h1>Mi contraseña</h1><p>Usa una contraseña individual con al menos 12 caracteres.</p></div></header>
<section class="panel"><form class="form-stack" method="post" action="{{ route('account.password',$case) }}">@csrf @method('PATCH')
<label>Contraseña actual<input name="current_password" type="password" autocomplete="current-password" required></label>
<label>Nueva contraseña<input name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
<label>Repite la nueva contraseña<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
<button class="btn btn-primary">Guardar contraseña</button></form></section>
@endsection

