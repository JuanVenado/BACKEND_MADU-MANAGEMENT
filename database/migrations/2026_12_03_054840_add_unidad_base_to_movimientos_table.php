<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->foreignId('unidad_base')->nullable()->constrained('unidades')->restrictOnDelete();
        });

        DB::table('movimientos')->update([
            'unidad_base' => DB::table('productos')->select('unidad')->whereColumn('productos.id', 'movimientos.producto'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unidad_base');
        });
    }
};
