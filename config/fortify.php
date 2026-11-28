<?php

return [
    'guard' => 'web', 'middleware' => ['web'], 'auth_middleware' => 'auth',
    'username' => 'email', 'email' => 'email', 'lowercase_usernames' => true,
    'home' => '/inicio', 'views' => true, 'prefix' => '', 'domain' => null,
    'limiters' => ['login' => 'login'], 'features' => [],
];
