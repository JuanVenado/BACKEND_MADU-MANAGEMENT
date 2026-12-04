<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminLocalSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')) {
            throw new RuntimeException('El administrador de prueba requiere una base SQLite local.');
        }

        DB::transaction(function (): void {
            $rol = Rol::firstOrCreate(['nombre' => 'administrador']);
            $datos = [
                'nombre' => 'admin-prueba',
                'correo_institucional' => 'admin-prueba@madu.example',
                'cargo' => 'Administración de prueba',
                'activo' => true,
                'rol_id' => $rol->id,
            ];

            $candidatos = Usuario::query()
                ->where('nombre', $datos['nombre'])
                ->orWhere('correo_institucional', $datos['correo_institucional'])
                ->lockForUpdate()->get();
            $admin = $candidatos->first();

            if ($candidatos->count() > 1 || ($admin && $admin->correo_institucional !== null
                && $admin->correo_institucional !== $datos['correo_institucional'])) {
                throw new RuntimeException('Los identificadores del administrador de prueba ya están ocupados.');
            }

            if (! $admin) {
                Usuario::registrar($datos + ['password' => 'madu-local-2026']);

                return;
            }

            $admin->fill($datos);
            if (! Hash::check('madu-local-2026', $admin->password)) {
                $admin->password = 'madu-local-2026';
            }

            $admin->forceFill([
                'password_temporal_expira_en' => null,
                'mfa_secret' => null,
                'mfa_confirmed_at' => null,
                'mfa_enrollment_expires_at' => null,
                'mfa_last_step' => null,
                'mfa_challenge_hash' => null,
                'mfa_challenge_expires_at' => null,
                'mfa_failures' => 0,
                'mfa_retry_until' => null,
                'recuperacion' => null,
            ]);

            if ($admin->isDirty()) {
                $admin->save();
                $admin->tokens()->delete();
            }
        }, 3);
    }
}
