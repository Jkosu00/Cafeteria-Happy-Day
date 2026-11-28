<?php

use App\Models\CaseFile;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$project = realpath($argv[1] ?? '');
if (! $project || ! is_file($project.'/.runtime/portable.flag') || ! is_file($project.'/.runtime/defensa-privada.flag')) {
    throw new RuntimeException('Usa una instalación portátil independiente reservada para la defensa.');
}
require $project.'/vendor/autoload.php';
$app = require $project.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$case = CaseFile::where('scope','real')->firstOrFail();
$hasTransactions = $case->movements()->exists() || $case->runs()->exists()
    || DB::table('pos_sales')->where('case_id',$case->id)->exists();
if ($hasTransactions || CaseFile::count() !== 1) {
    throw new RuntimeException('Selecciona una instalación vacía, con acceso y datos privados propios.');
}
foreach (['MUSLO','FRITO','BEBIDA','EST-FRITO-B'] as $sku) {
    DB::table('stock_items')->where('case_id',$case->id)->where('sku',$sku)->update(['active'=>true,
        'tax_kind'=>'exempt','tax_bps'=>0,'purchase_unit'=>'unidad',
        'source'=>'Parámetros del ejercicio privado de defensa. Precios del combo de referencia GEM p. 68.']);
}
echo 'Catálogo habilitado en la copia privada. La operación se registra desde los puestos de trabajo.',PHP_EOL;

