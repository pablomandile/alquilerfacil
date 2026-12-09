<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estadísticas de uso por usuario, para el admin.
 *
 * `actividad_diaria` es un contador por usuario, día y sección: cuántas páginas
 * vio y cuántos cambios guardó. Una fila por combinación, que se va sumando, así
 * la tabla crece con los días de uso y no con cada clic.
 *
 * `ingresos`, una fila por sesión que empieza. Sin IP ni user agent entero: el
 * tipo de dispositivo y el navegador alcanzan para lo que se muestra.
 *
 * Las dos se podan solas pasado un año (ver los modelos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actividad_diaria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('fecha');
            $table->string('seccion', 30);
            $table->unsignedInteger('visitas')->default(0);
            $table->unsignedInteger('acciones')->default(0);
            $table->timestamp('ultima_at')->nullable();

            $table->unique(['user_id', 'fecha', 'seccion']);
            $table->index('fecha');
        });

        Schema::create('ingresos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('metodo', 20);
            $table->string('dispositivo', 20);
            $table->string('navegador', 30)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingresos');
        Schema::dropIfExists('actividad_diaria');
    }
};
