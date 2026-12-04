<?php

use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\InventarioPorPeriodoController;
use App\Http\Controllers\Api\MfaController;
use App\Http\Controllers\Api\MovimientoController;
use App\Http\Controllers\Api\PasswordRecoveryController;
use App\Http\Controllers\Api\PresentacionController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ProductoProveedorController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\SesionController;
use App\Http\Controllers\Api\UnidadController;
use App\Http\Controllers\Api\UsuarioController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/mfa/verificar', [MfaController::class, 'verify'])->middleware('throttle:30,1');
Route::post('/cambiar-password-temporal', [AuthController::class, 'cambiarPasswordTemporal'])
    ->middleware('throttle:5,1');

Route::prefix('recuperacion')->group(function () {
    Route::post('/solicitar', [PasswordRecoveryController::class, 'start'])->middleware('throttle:6,1,recuperacion-solicitar');
    Route::post('/restablecer', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:15,1,recuperacion-restablecer');
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('role:administrador')->name('api.user');

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('active')->group(function () {
        Route::get('/sesiones', [SesionController::class, 'index']);
        Route::delete('/sesiones/otras', [SesionController::class, 'destroyOthers']);
        Route::delete('/sesiones/{sesion}', [SesionController::class, 'destroy'])->whereNumber('sesion');

        Route::get('/recuperacion/configuracion', [PasswordRecoveryController::class, 'settings']);
        Route::post('/recuperacion/contactos', [PasswordRecoveryController::class, 'startContact'])->middleware('throttle:5,1');
        Route::post('/recuperacion/contactos/confirmar', [PasswordRecoveryController::class, 'confirmContact'])->middleware('throttle:10,1');
        Route::put('/recuperacion/pregunta', [PasswordRecoveryController::class, 'saveQuestion'])->middleware('throttle:5,1');

        Route::get('/mfa', [MfaController::class, 'status']);
        Route::post('/mfa/configurar', [MfaController::class, 'setup'])->middleware('throttle:5,1');
        Route::post('/mfa/confirmar', [MfaController::class, 'confirm'])->middleware('throttle:5,1');
    });

    Route::get('/reportes/inventario', InventarioPorPeriodoController::class)->middleware('active');

    Route::get('/productos', [ProductoController::class, 'index']);
    Route::get('/productos/{producto}', [ProductoController::class, 'show']);
    Route::apiResource('categorias', CategoriaController::class)->only(['index', 'show'])->parameters(['categorias' => 'categoria']);
    Route::apiResource('unidades', UnidadController::class)->only(['index', 'show'])->parameters(['unidades' => 'unidad']);
    Route::apiResource('proveedores', ProveedorController::class)->only(['index', 'show'])->parameters(['proveedores' => 'proveedor']);
    Route::apiResource('presentaciones', PresentacionController::class)->only(['index', 'show'])->parameters(['presentaciones' => 'presentacion']);
    Route::get('/productos/{producto}/proveedores', [ProductoProveedorController::class, 'proveedores'])->middleware('active');
    Route::get('/proveedores/{proveedor}/productos', [ProductoProveedorController::class, 'productos'])->middleware('active');

    Route::apiResource('movimientos', MovimientoController::class)->only(['index', 'store', 'show']);

    Route::middleware(['active', 'role:administrador'])->group(function () {
        Route::post('/productos', [ProductoController::class, 'store']);
        Route::put('/productos/{producto}', [ProductoController::class, 'update']);
        Route::patch('/productos/{producto}', [ProductoController::class, 'update']);
        Route::delete('/productos/{producto}', [ProductoController::class, 'destroy']);
        Route::put('/productos/{producto}/presentaciones/{presentacion}', [ProductoController::class, 'guardarPresentacion']);

        Route::apiResource('categorias', CategoriaController::class)->except(['index', 'show'])->parameters(['categorias' => 'categoria']);
        Route::apiResource('unidades', UnidadController::class)->except(['index', 'show'])->parameters(['unidades' => 'unidad']);
        Route::apiResource('proveedores', ProveedorController::class)->except(['index', 'show'])->parameters(['proveedores' => 'proveedor']);
        Route::apiResource('presentaciones', PresentacionController::class)->except(['index', 'show'])->parameters(['presentaciones' => 'presentacion']);

        Route::put('/productos/{producto}/proveedores/{proveedor}', [ProductoProveedorController::class, 'store']);
        Route::delete('/productos/{producto}/proveedores/{proveedor}', [ProductoProveedorController::class, 'destroy']);

        Route::get('/roles', [UsuarioController::class, 'roles']);
        Route::apiResource('usuarios', UsuarioController::class);
        Route::apiResource('auditorias', AuditoriaController::class)->only(['index', 'show']);
    });
});
