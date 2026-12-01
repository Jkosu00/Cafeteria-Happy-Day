<?php

use App\Http\Controllers\ActivoController;
use App\Http\Controllers\AbastecimientoController;
use App\Http\Controllers\MostradorController;
use App\Http\Controllers\OperacionController;
use App\Http\Controllers\AsientoController;
use App\Http\Controllers\AsistenteController;
use App\Http\Controllers\CasoController;
use App\Http\Controllers\CostoController;
use App\Http\Controllers\CosteoPeriodoController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\EvaluacionController;
use App\Http\Controllers\EvidenciaController;
use App\Http\Controllers\ImportacionController;
use App\Http\Controllers\InformeController;
use App\Http\Controllers\PeriodoController;
use App\Http\Controllers\RegistroDiarioController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/inicio');
Route::get('/estado-local', fn () => response(hash('sha256', (string) config('app.key')))
    ->header('Cache-Control','no-store'));
Route::middleware(['auth', \App\Http\Middleware\ActiveBusinessUser::class])->group(function () {
    Route::get('/inicio', [CasoController::class, 'index'])->name('home');
    Route::prefix('casos/{case}')->middleware('can:view,case')->group(function () {
        Route::get('/', [CasoController::class, 'show'])->name('cases.show');
        Route::get('/asistente', [AsistenteController::class, 'index'])->name('asistente.index');
        Route::post('/asistente', [AsistenteController::class, 'preguntar'])->middleware('throttle:8,1')->name('asistente.preguntar');
        Route::delete('/asistente', [AsistenteController::class, 'limpiar'])->name('asistente.limpiar');
        Route::get('/gerencia',[\App\Http\Controllers\GerenciaController::class,'index'])->middleware('can:stockValue,case')->name('management.index');
        Route::get('/conciliaciones', [OperacionController::class, 'overview'])->middleware('can:account,case')->name('accounting.home');
        Route::controller(\App\Http\Controllers\PedidoClienteController::class)->prefix('pedidos-clientes')->group(function () {
            Route::get('/', 'index')->name('orders.index');
            Route::post('/', 'store')->name('orders.store');
            Route::post('/{order}', 'change')->name('orders.change');
        });
        Route::prefix('mostrador')->group(function () {
            Route::get('/',[MostradorController::class,'index'])->name('pos.index');
            Route::post('/turnos',[MostradorController::class,'open'])->name('pos.open');
            Route::post('/turnos/{shift}/contar',[MostradorController::class,'close'])->name('pos.close');
            Route::post('/turnos/{shift}/aprobar',[MostradorController::class,'approve'])->name('pos.approve');
            Route::post('/efectivo',[MostradorController::class,'movement'])->name('pos.cash');
            Route::post('/cobrar',[MostradorController::class,'charge'])->name('pos.charge');
            Route::post('/abonos',[MostradorController::class,'collect'])->name('pos.collect');
            Route::get('/ventas/{sale}',[MostradorController::class,'ticket'])->name('pos.ticket');
            Route::get('/ventas/{sale}/pdf',[MostradorController::class,'pdf'])->name('pos.pdf');
            Route::get('/ventas/{sale}/documentos/{document}',[MostradorController::class,'json'])->name('pos.json');
            Route::post('/ventas/{sale}/devolver',[MostradorController::class,'returns'])->name('pos.return');
            Route::post('/simular',[MostradorController::class,'simulate'])->name('pos.simulate');
            Route::post('/documentos/{document}/corregir',[MostradorController::class,'correct'])->name('pos.correct');
            Route::get('/resumen',[OperacionController::class,'overview'])->name('pos.overview');
            Route::get('/resumenes-historicos',[OperacionController::class,'history'])->name('pos.history');
            Route::post('/resumenes-historicos',[OperacionController::class,'saveHistory'])->name('pos.history.save');
            Route::get('/configuracion',[OperacionController::class,'settings'])->name('pos.settings');
            Route::post('/configuracion',[OperacionController::class,'saveSettings'])->name('pos.settings.save');
            Route::post('/cajas',[OperacionController::class,'register'])->name('pos.register');
            Route::post('/turnos/{shift}/conciliar', [OperacionController::class,'reviewTender'])->name('pos.tender.review');
            Route::post('/ventas/{sale}/solicitar-devolucion', [MostradorController::class,'requestRefund'])->name('pos.refund.request');
            Route::post('/solicitudes/{refund}/revisar', [MostradorController::class,'reviewRefund'])->name('pos.refund.review');
            Route::post('/conciliar-tarjeta',[OperacionController::class,'reconcile'])->name('pos.reconcile');
        });
        Route::prefix('inventario')->group(function () {
            Route::get('/',[AbastecimientoController::class,'index'])->name('stock.index');
            Route::get('/consignaciones',[AbastecimientoController::class,'consignments'])->name('stock.consignments');
            Route::post('/consignaciones/partidas/{lot}',[AbastecimientoController::class,'terms'])->name('stock.terms');
            Route::post('/consignaciones/proveedores/{supplier}',[AbastecimientoController::class,'settle'])->name('stock.settle');
            Route::get('/historial/{kind}',[AbastecimientoController::class,'history'])->whereIn('kind',['pedidos','partidas','tandas'])->name('stock.history');
            Route::post('/pedidos',[AbastecimientoController::class,'createOrder'])->name('stock.create');
            Route::get('/pedidos/{order}',[AbastecimientoController::class,'order'])->name('stock.order');
            Route::post('/pedidos/{order}/autorizar',[AbastecimientoController::class,'approveOrder'])->name('stock.approve');
            Route::post('/pedidos/{order}/recibir',[AbastecimientoController::class,'receive'])->name('stock.receive');
            Route::post('/recepciones/{receipt}/factura',[AbastecimientoController::class,'invoice'])->name('stock.invoice');
            Route::get('/partidas/{lot}',[AbastecimientoController::class,'trace'])->name('stock.trace');
            Route::post('/partidas/{lot}/{action}',[AbastecimientoController::class,'control'])
                ->whereIn('action',['block','count','supplier','transfer','waste'])->name('stock.control');
            Route::post('/conteos/{count}/aprobar',[AbastecimientoController::class,'approveCount'])->name('stock.count.approve');
            Route::get('/preparaciones/{preparation}',[AbastecimientoController::class,'preparation'])->name('stock.preparation');
            Route::post('/preparaciones/{preparation}/conversion',[AbastecimientoController::class,'conversion'])->name('stock.conversion');
            Route::post('/preparaciones',[AbastecimientoController::class,'start'])->name('stock.start');
            Route::post('/preparaciones/{preparation}/rendimiento',[AbastecimientoController::class,'finish'])->name('stock.finish');
            Route::post('/preparaciones/{preparation}/cerrar',[AbastecimientoController::class,'closePreparation'])->name('stock.preparation.close');
            Route::get('/que-comprar',[AbastecimientoController::class,'suggestions'])->name('stock.suggestions');
            Route::post('/que-comprar',[AbastecimientoController::class,'suggest'])->name('stock.suggest');
            Route::post('/que-comprar/{suggestion}',[AbastecimientoController::class,'decide'])->name('stock.decide');
            Route::get('/catalogo',[AbastecimientoController::class,'catalog'])->name('stock.catalog');
            Route::post('/catalogo/{kind}',[AbastecimientoController::class,'catalogSave'])->whereIn('kind',['item','supplier','location'])->name('stock.catalog.save');
        });
        Route::get('/ficha', [CasoController::class, 'profile'])->middleware('can:profileRead,case')->name('cases.profile');
        Route::patch('/ficha', [CasoController::class, 'update'])->name('cases.update');
        Route::get('/equipo', [CasoController::class, 'team'])->name('cases.team');
        Route::post('/equipo', [CasoController::class, 'grant'])->name('cases.grant');
        Route::delete('/equipo/{member}/{role}', [CasoController::class, 'revoke'])->name('cases.revoke');
        Route::patch('/equipo/{member}/clave', [CasoController::class, 'resetPassword'])->name('cases.password');
        Route::get('/mi-clave', fn (\App\Models\CaseFile $case) => view('cases.password', compact('case')))->name('account.password.form');
        Route::patch('/mi-clave', [CasoController::class, 'changePassword'])->name('account.password');

        Route::get('/evidencias', [EvidenciaController::class, 'index'])->middleware('can:evidenceRead,case')->name('evidence.index');
        Route::post('/evidencias', [EvidenciaController::class, 'store'])->name('evidence.store');
        Route::get('/evidencias/{evidence}/archivo', [EvidenciaController::class, 'download'])->name('evidence.download');
        Route::patch('/evidencias/{evidence}/revision', [EvidenciaController::class, 'visibility'])->name('evidence.visibility');
        Route::patch('/datos/{input}', [EvidenciaController::class, 'updateInput'])->name('inputs.update');

        Route::get('/registro', [RegistroDiarioController::class, 'form'])->name('daily.form');
        Route::post('/registro', [RegistroDiarioController::class, 'store'])->name('daily.store');
        Route::post('/registro/{entry}/confirmar', [RegistroDiarioController::class, 'publish'])->name('daily.publish');
        Route::get('/saldos', [RegistroDiarioController::class, 'balances'])->name('daily.balances');
        Route::post('/movimientos/{movement}/excluir', [RegistroDiarioController::class, 'exclude'])->name('movements.exclude');

        Route::get('/periodos', [PeriodoController::class, 'index'])->middleware('can:bookRead,case')->name('periods.index');
        Route::post('/periodos', [PeriodoController::class, 'store'])->name('periods.store');
        Route::get('/periodos/{period}', [PeriodoController::class, 'show'])->middleware('can:bookRead,case')->name('periods.show');
        Route::get('/periodos/{period}/mayor', [PeriodoController::class, 'ledger'])->middleware('can:bookRead,case')->name('periods.ledger');
        Route::get('/periodos/{period}/estados', [PeriodoController::class, 'worksheet'])->middleware('can:bookRead,case')->name('periods.worksheet');
        Route::get('/periodos/{period}/costos', [CosteoPeriodoController::class, 'show'])->middleware('can:costRead,case')->name('periods.cost');
        Route::post('/periodos/{period}/costos', [CosteoPeriodoController::class, 'store'])->name('periods.cost.store');
        Route::post('/periodos/{period}/conciliaciones', [PeriodoController::class, 'reconcile'])->name('periods.reconcile');
        Route::post('/periodos/{period}/estado', [PeriodoController::class, 'transition'])->name('periods.transition');

        Route::get('/periodos/{period}/operaciones/nueva', [AsientoController::class, 'create'])->name('operations.create');
        Route::post('/periodos/{period}/operaciones', [AsientoController::class, 'store'])->name('operations.store');
        Route::get('/asientos/{entry}', [AsientoController::class, 'show'])->name('entries.show');
        Route::get('/asientos/{entry}/editar', [AsientoController::class, 'edit'])->name('entries.edit');
        Route::patch('/asientos/{entry}', [AsientoController::class, 'update'])->name('entries.update');
        Route::post('/asientos/{entry}/publicar', [AsientoController::class, 'publish'])->name('entries.publish');
        Route::post('/asientos/{entry}/revertir', [AsientoController::class, 'reverse'])->name('entries.reverse');
        Route::delete('/asientos/{entry}', [AsientoController::class, 'discard'])->name('entries.discard');

        Route::get('/periodos/{period}/importar', [ImportacionController::class, 'index'])->name('imports.index');
        Route::post('/periodos/{period}/importar', [ImportacionController::class, 'preview'])->name('imports.preview');
        Route::post('/periodos/{period}/importar/{import}/confirmar', [ImportacionController::class, 'confirm'])->name('imports.confirm');

        Route::get('/movimientos/{movement}/preparar', [AsientoController::class, 'prepare'])->name('movements.prepare');
        Route::post('/movimientos/{movement}/respaldo', [ImportacionController::class, 'attach'])->name('movements.attach');

        Route::get('/costos', [CostoController::class, 'index'])->middleware('can:costRead,case')->name('costs.index');
        Route::post('/costos/recetas', [CostoController::class, 'recipe'])->name('costs.recipe');
        Route::post('/costos/lotes', [CostoController::class, 'store'])->name('costs.store');
        Route::get('/costos/lotes/{batch}', [CostoController::class, 'show'])->middleware('can:costRead,case')->name('costs.show');
        Route::post('/costos/lotes/{batch}/lineas', [CostoController::class, 'line'])->name('costs.line');
        Route::post('/costos/lotes/{batch}/eventos', [CostoController::class, 'event'])->name('costs.event');
        Route::post('/costos/lotes/{batch}/mediciones', [CostoController::class, 'importEvents'])->name('costs.import');

        Route::get('/inversion', [EvaluacionController::class, 'index'])->middleware('can:evaluate,case')->name('investment.index');
        Route::post('/inversion/decisiones', [DecisionController::class, 'store'])->name('decisions.store');
        Route::patch('/inversion/decisiones/{decision}', [DecisionController::class, 'update'])->name('decisions.update');
        Route::post('/inversion/decisiones/{decision}/opciones', [DecisionController::class, 'option'])->name('decisions.option');
        Route::patch('/inversion/alternativas/{alternative}/archivo', [DecisionController::class, 'archive'])->name('decisions.archive');
        Route::patch('/inversion/alternativas/{alternative}/ahorro', [DecisionController::class, 'savings'])->name('decisions.savings');
        Route::patch('/inversion/alternativas/{alternative}', [EvaluacionController::class, 'update'])->name('investment.update');
        Route::patch('/inversion/alternativas/{alternative}/activos', [ActivoController::class, 'update'])->name('investment.assets');
        Route::post('/inversion/corridas', [EvaluacionController::class, 'store'])->name('investment.run');
        Route::get('/comparar/{run?}', [EvaluacionController::class, 'compare'])->middleware('can:decisionRead,case')->name('investment.compare');
        Route::post('/comparar/{run}/aprobar',[EvaluacionController::class,'approve'])->name('investment.approve');
        Route::post('/comparar/{run}/sensibilidad', [EvaluacionController::class, 'sensitivity'])->name('investment.sensitivity');

        Route::post('/comparar/{run}/reemplazo', [EvaluacionController::class, 'replacement'])->name('investment.replacement');

        Route::get('/informes', [InformeController::class, 'index'])->middleware('can:reportRead,case')->name('reports.index');
        Route::post('/corridas/{run}/controles', [InformeController::class, 'control'])->name('reports.control');
        Route::post('/corridas/{run}/informes', [InformeController::class, 'store'])->name('reports.store');
        Route::get('/informes/{report}/pdf', [InformeController::class, 'pdf'])->middleware('can:reportRead,case')->name('reports.pdf');
        Route::get('/corridas/{run}/csv',[InformeController::class, 'csv'])->middleware('can:reportRead,case')->name('reports.csv');
        Route::get('/corridas/{run}/defensa',[InformeController::class, 'defense'])->middleware('can:reportRead,case')->name('reports.defense');
    });
});
