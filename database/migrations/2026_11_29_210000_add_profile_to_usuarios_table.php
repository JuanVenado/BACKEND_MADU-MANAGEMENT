<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('correo_institucional', 254)->nullable()->unique();
            $table->string('cargo')->nullable();
            $table->string('telefono', 32)->nullable();
            $table->string('id_colaborador', 32)->nullable()->unique();
        });

        DB::table('usuarios')->select('id', 'created_at')->chunkById(500, function ($usuarios): void {
            foreach ($usuarios as $usuario) {
                $anio = $usuario->created_at ? substr((string) $usuario->created_at, 0, 4) : now()->format('Y');
                DB::table('usuarios')->where('id', $usuario->id)->update([
                    'id_colaborador' => sprintf('USR-%s-%03d', $anio, $usuario->id),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropUnique(['correo_institucional']);
            $table->dropUnique(['id_colaborador']);
            $table->dropColumn(['correo_institucional', 'cargo', 'telefono', 'id_colaborador']);
        });
    }
};
