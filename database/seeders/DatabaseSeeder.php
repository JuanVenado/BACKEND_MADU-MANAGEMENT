<?php

namespace Database\Seeders;

use App\Models\Auditoria;
use App\Models\Categoria;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\ProductoPresentacion;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Unidad;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->call(AdminCloudSeeder::class);

            return;
        }

        if (! app()->environment(['local', 'testing']) || config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')) {
            throw new RuntimeException('Los datos de prueba requieren una base SQLite local.');
        }

        DB::transaction(function (): void {
            $this->call(AdminLocalSeeder::class);
            $admin = Usuario::where('correo_institucional', 'admin-prueba@madu.example')->firstOrFail();
            $this->usuario('inventario-prueba', 'inventario');

            $categoria = Categoria::firstOrCreate(['nombre' => 'Ferretería de prueba']);
            $unidad = Unidad::firstOrCreate(['nombre' => 'Pieza de prueba'], ['abreviatura' => 'pza']);
            $presentacion = Presentacion::firstOrCreate(['nombre' => 'Caja de prueba']);
            $proveedor = Proveedor::firstOrCreate(['rfc' => 'PRU240101AB1'], ['nombre' => 'Proveedor de prueba']);
            $producto = Producto::firstOrCreate(
                ['coding' => 'MADU-SEED-001'],
                ['nombre' => 'Tornillo de prueba', 'unidad' => $unidad->id, 'categoria' => $categoria->id],
            );

            $producto->proveedores()->syncWithoutDetaching([$proveedor->id]);
            ProductoPresentacion::firstOrCreate(
                ['producto' => $producto->id, 'presentacion' => $presentacion->id],
                ['factor_conversion' => 12],
            );
            Auditoria::firstOrCreate([
                'operacion' => 'alta',
                'usuario' => $admin->id,
                'registro_afectado' => $producto->id,
                'tabla_afectada' => 'productos',
            ], ['fecha' => now()]);
        });
    }

    private function usuario(string $nombre, string $rol): Usuario
    {
        $role = Rol::firstOrCreate(['nombre' => $rol]);

        $perfil = [
            'correo_institucional' => $nombre.'@madu.example',
            'cargo' => $rol === 'administrador' ? 'Administración de prueba' : 'Inventario de prueba',
        ];
        $usuario = Usuario::where('nombre', $nombre)->first();

        if ($usuario) {
            $usuario->fill($perfil)->save();

            return $usuario;
        }

        return Usuario::registrar($perfil + [
            'nombre' => $nombre,
            'password' => 'madu-local-2026',
            'activo' => true,
            'rol_id' => $role->id,
        ]);
    }
}
