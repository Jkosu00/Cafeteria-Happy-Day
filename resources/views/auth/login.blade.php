@extends('layouts.app')
@section('title','Iniciar sesión')
@section('content')
<div class="login">
    <section class="login-form">
        <x-theme-toggle class="login-theme" />
        <div class="login-inner">
            <img src="{{ asset('identidad/logo-original.webp') }}" class="login-logo" alt="Logo de Cafetería Happy Day">
            <p class="eyebrow">GESTIÓN DE CAFETERÍA</p>
            @if(config('happyday.instance_label'))
                <p class="instance-label">{{ config('happyday.instance_label') }}</p>
            @endif
            <h1>Iniciar sesión</h1>
            <p class="muted">Ingresa con tu cuenta para abrir tu puesto de trabajo.</p>
            @include('layouts.messages')
            <form action="{{ route('login.store') }}" method="post" class="form-stack">
                @csrf
                <div class="login-field">
                    <label for="login-email">Correo electrónico</label>
                    <input id="login-email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required placeholder="correo@ejemplo.com" @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                    @error('email')<span id="login-email-error" class="login-field-error">{{ $message }}</span>@enderror
                </div>
                <div class="login-field">
                    <label for="login-password">Contraseña</label>
                    <div class="login-password">
                        <input id="login-password" type="password" name="password" autocomplete="current-password" required @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                        <button type="button" class="btn btn-secondary" data-toggle-password aria-controls="login-password" hidden>Mostrar</button>
                    </div>
                    @error('password')<span id="login-password-error" class="login-field-error">{{ $message }}</span>@enderror
                </div>
                <button type="submit" class="btn btn-primary">Entrar <x-icon name="log-in" /></button>
            </form>
            <p class="login-foot"><x-icon name="lock-keyhole" /> Acceso privado · Jocoro, El Salvador</p>
        </div>
    </section>
    <section class="login-photo" aria-label="Sala principal de Cafetería Happy Day">
        <div><p class="eyebrow">JOCORO, MORAZÁN</p><h2>Cafetería<br>Happy Day</h2><p>Gestión de la cafetería.</p></div>
    </section>
</div>
@endsection

