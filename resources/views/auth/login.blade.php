@extends('layouts.app')
@section('title','Iniciar sesión')
@section('content')
<div class="login">
    <section class="login-form">
        <x-theme-toggle class="login-theme" />
        <div class="login-inner">
            <img src="{{ asset('identidad/logo-original.webp') }}" class="login-logo" alt="Logo de Cafetería Happy Day">
            <p class="eyebrow">GESTIÓN DE CAFETERÍA</p>
            <h1>Iniciar sesión</h1>
            <p class="muted">Accede a tus periodos, costos y análisis de inversión.</p>
            @include('layouts.messages')
            <form action="{{ route('login.store') }}" method="post" class="form-stack">
                @csrf
                <label>Correo electrónico<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required placeholder="correo@ejemplo.com"></label>
                <label>Contraseña<input type="password" name="password" autocomplete="current-password" required placeholder="Tu contraseña"></label>
                <button class="btn btn-primary">Entrar <x-icon name="log-in" /></button>
            </form>
            <p class="login-foot"><x-icon name="lock-keyhole" /> Acceso privado · Jocoro, El Salvador</p>
        </div>
    </section>
    <section class="login-photo" aria-label="Sala principal de Cafetería Happy Day">
        <div><p class="eyebrow">JOCORO, MORAZÁN</p><h2>Cafetería<br>Happy Day</h2><p>Contabilidad, producción y evaluación de inversión.</p></div>
    </section>
</div>
@endsection

