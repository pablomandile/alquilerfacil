<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las cuentas nuevas quedan pendientes hasta que el admin las aprueba (ver
 * `User::estaAprobado`). Las que ya existen entran aprobadas: venían usando la
 * app y no se les puede cortar el acceso de un deploy al otro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('aprobado_at')->nullable()->after('rol');
        });

        DB::table('users')->update(['aprobado_at' => DB::raw('created_at')]);
        DB::table('users')->whereNull('aprobado_at')->update(['aprobado_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('aprobado_at');
        });
    }
};
