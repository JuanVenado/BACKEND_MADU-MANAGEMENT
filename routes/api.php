<?php

use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\MfaController;
use App\Http\Controllers\Api\MovimientoController;
use App\Http\Controllers\Api\PresentacionController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\UnidadController;
use App\Http\Controllers\Api\UsuarioController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/mfa/verificar', [MfaController::class, 'verify'])->middleware('throttle:30,1');
Route::post('/cambiar-password-temporal', [AuthController::class, 'cambiarPasswordTemporal'])
    ->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware(['active', 'role:administrador'])->name('api.user');

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('active')->group(function () {
        Route::get('/mfa', [MfaController::class, 'status']);
        Route::post('/mfa/configurar', [MfaController::class, 'setup'])->middleware('throttle:5,1');
        Route::post('/mfa/confirmar', [MfaController::class, 'confirm'])->middleware('throttle:5,1');
    });
    Route::apiResource('productos', ProductoController::class);
    Route::put('/productos/{producto}/presentaciones/{presentacion}', [ProductoController::class, 'guardarPresentacion']);
    Route::apiResource('movimientos', MovimientoController::class)->only(['index', 'store', 'show']);
    Route::apiResource('categorias', CategoriaController::class)->parameters(['categorias' => 'categoria']);
    Route::apiResource('unidades', UnidadController::class)->parameters(['unidades' => 'unidad']);
    Route::apiResource('proveedores', ProveedorController::class)->parameters(['proveedores' => 'proveedor']);
    Route::apiResource('presentaciones', PresentacionController::class)->parameters(['presentaciones' => 'presentacion']);

    Route::middleware(['active', 'role:administrador'])->group(function () {
        Route::get('/roles', [UsuarioController::class, 'roles']);
        Route::apiResource('usuarios', UsuarioController::class);
        Route::apiResource('auditorias', AuditoriaController::class)->only(['index', 'show']);
    });
});
