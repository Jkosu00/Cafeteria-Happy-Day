<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_portal_requiere_sesion(): void
    {
        $this->get('/')->assertRedirect('/inicio');
        $this->get('/inicio')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Iniciar sesión');
    }
}
