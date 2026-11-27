<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusquedaController;
use App\Http\Controllers\CargoController;
use App\Http\Controllers\ConvocatoriaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentoNormativoController;
use App\Http\Controllers\EvaluacionController;
use App\Http\Controllers\PostulacionController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VisitaController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/pagos.php';

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/register', [AuthController::class, 'register']);
Route::middleware(['auth:sanctum', 'cuenta.activa', 'auditoria'])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::patch('/auth/preferencias', [AuthController::class, 'preferencias']);
    Route::get('/menu', [AuthController::class, 'menu']);
});

Route::name('fase2.')->group(function (): void {
    Route::get('/convocatorias', [ConvocatoriaController::class, 'index'])->middleware('cuenta.activa:opcional')->name('convocatoria.lista');
    Route::get('/convocatorias/{codigo}', [ConvocatoriaController::class, 'show'])->middleware('cuenta.activa:opcional')->name('convocatoria.detalle');
    Route::get('/documentos', [DocumentoNormativoController::class, 'index'])->name('documento.lista');
    Route::get('/documentos/{codigo}/descargar', [DocumentoNormativoController::class, 'descargar'])->name('documento.descargar');
    Route::get('/visitas', [VisitaController::class, 'index'])->name('visita.lista');
    Route::post('/visitas/registrar', [VisitaController::class, 'registrar'])->name('visita.registrar');

    Route::middleware(['auth:sanctum', 'cuenta.activa'])->group(function (): void {
        Route::middleware('role.menu:MENU_USUARIOS,read')->group(function (): void {
            Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuario.lista');
            Route::get('/usuarios/{ci}', [UsuarioController::class, 'show'])->name('usuario.detalle');
            Route::get('/roles', [UsuarioController::class, 'roles'])->name('usuario.roles');
        });
        Route::middleware('role.menu:MENU_USUARIOS,write')->group(function (): void {
            Route::post('/usuarios', [UsuarioController::class, 'guardar'])->name('usuario.crear');
            Route::put('/usuarios/{ci}', [UsuarioController::class, 'guardar'])->name('usuario.actualizar');
            Route::patch('/usuarios/{ci}/estado', [UsuarioController::class, 'estado'])->name('usuario.estado');
        });
        Route::get('/cargos', [CargoController::class, 'index'])->middleware('role.menu:MENU_CONVOCATORIAS,read')->name('cargo.lista');
        Route::middleware(['cuenta.activa:autoridad', 'role.menu:MENU_CONVOCATORIAS,write'])->group(function (): void {
            Route::post('/convocatorias', [ConvocatoriaController::class, 'guardar'])->name('convocatoria.crear');
            Route::put('/convocatorias/{codigo}', [ConvocatoriaController::class, 'guardar'])->name('convocatoria.actualizar');
            Route::post('/cargos', [CargoController::class, 'guardar'])->name('cargo.crear');
            Route::put('/cargos/{sigla}', [CargoController::class, 'guardar'])->name('cargo.actualizar');
            Route::post('/convocatorias/{codigo}/ofertas', [ConvocatoriaController::class, 'oferta'])->name('oferta.guardar');
            Route::delete('/convocatorias/{codigo}/ofertas/{sigla}', [ConvocatoriaController::class, 'eliminarOferta'])->name('oferta.eliminar');
            Route::post('/convocatorias/{codigo}/ofertas/{sigla}/areas', [ConvocatoriaController::class, 'area'])->name('area.guardar');
            Route::delete('/convocatorias/{codigo}/ofertas/{sigla}/areas/{area}', [ConvocatoriaController::class, 'eliminarArea'])->name('area.eliminar');
        });
        Route::middleware('role.menu:MENU_DOCUMENTOS,write')->group(function (): void {
            Route::post('/documentos', [DocumentoNormativoController::class, 'guardar'])->name('documento.crear');
            Route::post('/documentos/{codigo}/actualizar', [DocumentoNormativoController::class, 'guardar'])->name('documento.actualizar');
        });
        Route::get('/postulaciones', [PostulacionController::class, 'index'])->name('postulacion.lista');
        Route::get('/postulaciones/{id}', [PostulacionController::class, 'show'])->whereNumber('id')->name('postulacion.detalle');
        Route::get('/expedientes/{id}/descargar', [PostulacionController::class, 'descargar'])->whereNumber('id')->name('expediente.descargar');
        Route::middleware('role.menu:MENU_POSTULACIONES,write')->group(function (): void {
            Route::post('/postulaciones', [PostulacionController::class, 'guardar'])->name('postulacion.crear');
            Route::post('/postulaciones/{id}/expedientes', [PostulacionController::class, 'guardar'])->whereNumber('id')->name('expediente.adjuntar');
        });
        Route::get('/evaluacion/asignaciones/{id}', [EvaluacionController::class, 'asignaciones'])->whereNumber('id')
            ->middleware('role.menu:MENU_EVALUACION,read')->name('evaluacion.asignaciones');
        Route::middleware('role.menu:MENU_EVALUACION,write')->group(function (): void {
            Route::post('/evaluacion/asignar', [EvaluacionController::class, 'asignar'])->name('evaluacion.asignar');
            Route::post('/evaluacion/requisitos', [EvaluacionController::class, 'requisito'])->name('evaluacion.requisito');
            Route::patch('/evaluacion/postulaciones/{id}/habilitar', [EvaluacionController::class, 'habilitar'])->whereNumber('id')->name('evaluacion.habilitar');
            Route::post('/evaluacion/meritos', [EvaluacionController::class, 'nota'])->name('evaluacion.merito');
            Route::post('/evaluacion/examenes', [EvaluacionController::class, 'nota'])->name('evaluacion.examen');
        });
        Route::get('/ranking/{codigo}', [RankingController::class, 'show'])->middleware('role.menu:MENU_RANKING,read')->name('ranking.detalle');
        Route::post('/ranking/desempate', [RankingController::class, 'desempate'])->middleware('role.menu:MENU_RANKING,write')->name('ranking.desempate');
        Route::post('/ranking/adjudicar', [RankingController::class, 'adjudicar'])->middleware('role.menu:MENU_RANKING,write')->name('ranking.adjudicar');
        Route::get('/busqueda', [BusquedaController::class, 'index'])->name('busqueda');
        Route::get('/dashboard/estadisticas', [DashboardController::class, 'index'])->middleware('role.menu:MENU_DASHBOARD,read')->name('dashboard');
    });
});
