<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminCloudSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $nombre = 'admin-nube';
            $correo = config('bootstrap_admin.email');

            if (! is_string($correo) || ! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Configura MADU_ADMIN_EMAIL con un correo válido.');
            }

            $rol = Rol::firstOrCreate(['nombre' => 'administrador']);
            Rol::firstOrCreate(['nombre' => 'inventario']);

            $candidatos = Usuario::query()
                ->where('nombre', $nombre)
                ->orWhere('correo_institucional', $correo)
                ->lockForUpdate()->get();

            if ($candidatos->isNotEmpty()) {
                $admin = $candidatos->first();
                if ($candidatos->count() !== 1 || $admin->nombre !== $nombre
                    || $admin->correo_institucional !== $correo
                    || ! $admin->activo || $admin->rol_id != $rol->id) {
                    throw new RuntimeException('La cuenta de administración existente requiere revisión manual.');
                }

                return;
            }

            $password = config('bootstrap_admin.password');
            if (! is_string($password) || strlen($password) < 16) {
                throw new RuntimeException('Configura MADU_ADMIN_PASSWORD con una contraseña segura de al menos 16 caracteres.');
            }

            Usuario::registrar([
                'nombre' => $nombre,
                'correo_institucional' => $correo,
                'cargo' => 'Administrador de pruebas',
                'password' => $password,
                'activo' => true,
                'rol_id' => $rol->id,
            ]);
        }, 3);
    }
}
