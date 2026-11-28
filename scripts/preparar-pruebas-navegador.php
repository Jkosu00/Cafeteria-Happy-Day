<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::getDriverName()!=='pgsql' || config('app.env')!=='local') {
    fwrite(STDERR,"Se requiere PostgreSQL local.\n");
    exit(1);
}
$database=$argv[1] ?? 'happy_day_browser';
if(!in_array($database,['happy_day_browser','happy_day_pos_browser'],true)) exit(1);
if (!DB::selectOne('SELECT 1 FROM pg_database WHERE datname = ?', [$database])) {
    DB::statement('CREATE DATABASE '.$database);
}

