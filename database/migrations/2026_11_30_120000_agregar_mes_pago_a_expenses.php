<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El mes en que se le cobra el gasto al inquilino, aparte del período al que
 * corresponde: la luz de octubre llega y se paga en noviembre. El aviso al
 * inquilino va por este mes, no por el período.
 *
 * Los gastos que ya existen toman su período, así el aviso de cada mes sigue
 * mostrando lo mismo que antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $tabla): void {
            $tabla->date('mes_pago')->nullable()->after('periodo');
        });

        DB::table('expenses')->update(['mes_pago' => DB::raw('periodo')]);

        Schema::table('expenses', function (Blueprint $tabla): void {
            $tabla->date('mes_pago')->nullable(false)->change();
            $tabla->index(['property_id', 'mes_pago']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $tabla): void {
            $tabla->dropIndex(['property_id', 'mes_pago']);
            $tabla->dropColumn('mes_pago');
        });
    }
};
