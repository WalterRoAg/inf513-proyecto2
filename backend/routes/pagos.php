<?php

use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\PagoController;
use Illuminate\Support\Facades\Route;

Route::post('/pagos/stripe/webhook', [PagoController::class, 'webhookStripe'])->name('pagos.stripe.webhook');

Route::name('fase3.')->middleware(['auth:sanctum', 'cuenta.activa'])->group(function (): void {
    Route::prefix('pagos')->group(function (): void {
        Route::middleware('role.menu:MENU_PAGOS,read')->group(function (): void {
            Route::get('/configuracion', [PagoController::class, 'configuracion'])->name('pago.configuracion');
            Route::get('/metodos', [PagoController::class, 'metodos'])->name('metodo.lista');
            Route::get('/planes', [PagoController::class, 'planes'])->name('plan.lista');
            Route::get('/transacciones', [PagoController::class, 'transacciones'])->name('pago.lista');
            Route::get('/transacciones/{id}/comprobante', [PagoController::class, 'comprobante'])->whereNumber('id')->name('pago.comprobante');
        });
        Route::middleware('role.menu:MENU_PAGOS,write')->group(function (): void {
            Route::post('/metodos', [PagoController::class, 'crearMetodo'])->name('metodo.crear');
            Route::patch('/metodos/{id}/predeterminado', [PagoController::class, 'predeterminado'])->whereNumber('id')->name('metodo.predeterminado');
            Route::delete('/metodos/{id}', [PagoController::class, 'eliminarMetodo'])->whereNumber('id')->name('metodo.eliminar');
            Route::post('/planes', [PagoController::class, 'guardarPlan'])->name('plan.crear');
            Route::put('/planes/{codigo}', [PagoController::class, 'guardarPlan'])->name('plan.actualizar');
            Route::post('/procesar', [PagoController::class, 'procesar'])->name('pago.procesar');
            Route::post('/checkout/{intento}/verificar', [PagoController::class, 'verificarCheckout'])
                ->whereUuid('intento')->name('pago.checkout.verificar');
            Route::post('/cuotas/{id}/pagar', [PagoController::class, 'pagarCuota'])->whereNumber('id')->name('cuota.pagar');
        });
    });

    Route::middleware('role.menu:MENU_AUDITORIA,read')->group(function (): void {
        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.lista');
        Route::get('/auditoria/resumen', [AuditoriaController::class, 'resumen'])->name('auditoria.resumen');
    });
});
