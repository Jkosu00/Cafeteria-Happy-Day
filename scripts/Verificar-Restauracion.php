<?php

use App\Models\CaseFile;
use App\Services\Contabilidad\Libro;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$base=realpath($argv[1] ?? '');
if ($base===false || pathinfo($base,PATHINFO_EXTENSION)!=='zip') throw new RuntimeException('Indica un respaldo ZIP de Happy Day.');
$zip=new ZipArchive;
if ($zip->open($base)!==true) throw new RuntimeException('No se pudo abrir el respaldo.');
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'happyday-restore-'.bin2hex(random_bytes(8));
mkdir($dir,0700,true);
$localName='happy_day_restore_'.bin2hex(random_bytes(4));
$config=DB::connection()->getConfig();
$created=false;
try {
    if (!$zip->extractTo($dir,['base.dump'])) throw new RuntimeException('No hay copia de la base.');
    DB::statement('CREATE DATABASE '.$localName);
    $created=true;
    $restore=new Process([
        config('happyday.pg_restore'),'--host='.$config['host'],'--port='.$config['port'],'--username='.$config['username'],
        '--no-owner','--exit-on-error','--no-password','--dbname='.$localName,$dir.DIRECTORY_SEPARATOR.'base.dump',
    ],base_path(),['PGPASSWORD'=>$config['password'] ?? '']);
    $restore->setTimeout(120)->mustRun();
    config(['database.connections.restore_check'=>array_replace($config,['database'=>$localName])]);
    DB::setDefaultConnection('restore_check');
    if (in_array('--migrate',$argv,true)) {
        $tables=['cases','users','memberships','periods','entries','lines','evidence','batches','runs','reports'];
        $counts=fn()=>collect($tables)->mapWithKeys(fn($table)=>[$table=>DB::table($table)->count()])->all();
        $before=$counts();
        $migrate=new Process([PHP_BINARY,base_path('artisan'),'migrate','--force','--no-ansi'],base_path(),
            ['DB_DATABASE'=>$localName]);
        $migrate->setTimeout(120)->mustRun();
        $applied=DB::table('migrations')->where('migration','like','2026_01_03_%')->count();
        if($applied<2 || $before!==$counts()) throw new RuntimeException('La migración alteró el inventario de registros históricos o no se registró en la base restaurada.');
        printf("Migración en base restaurada verificada en %d tablas históricas.
",count($before));
    }
    $case=CaseFile::where('scope','demo')->firstOrFail();
    $evidence=$case->evidence()->where('origin','05-control.md')->firstOrFail();
    $body=$zip->getFromName('private/'.$evidence->path);
    if ($body===false || !hash_equals($evidence->sha256,hash('sha256',$body))) throw new RuntimeException('La evidencia restaurada no coincide con su huella.');
    $period=$case->periods()->whereDate('starts_on','2026-09-01')->firstOrFail();
    $cash=$case->accounts()->where('code','1101')->value('id');
    $balance=app(Libro::class)->mayor($case,$period,$cash)['balance'];
    $run=$case->runs()->whereHas('scenarioVersion',fn($q)=>$q->where('name','Caso base del dossier'))->latest('id')->firstOrFail();
    $vpn=$run->indicators()->where('alternative','A')->firstOrFail()->data['before']['vpn'];
    if ($balance!=='860.00' || round($vpn,2)!==228.31) throw new RuntimeException('El asiento o el indicador no coincide con el caso de control.');
    printf("Restauración verificada. Evidencia SHA-256 coincide, saldo de Caja USD %s y VPN de A USD %.2f.\n",$balance,$vpn);
} finally {
    DB::setDefaultConnection('pgsql');
    DB::purge('restore_check');
    if ($created) DB::statement('DROP DATABASE '.$localName);
    $zip->close();
    $dump=$dir.DIRECTORY_SEPARATOR.'base.dump';
    if (is_file($dump)) unlink($dump);
    rmdir($dir);
}

