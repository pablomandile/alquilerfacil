<?php

use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tareas programadas
|--------------------------------------------------------------------------
|
| Con `Schedule::call` y no `Schedule::command`: `command` lanza otro PHP con
| `proc_open`, y en el hosting compartido el límite de procesos a veces lo
| rechaza (`posix_spawn() failed: Operation not permitted`). La tarea no llega
| a arrancar y se pierde ese turno: pasó con `cargos:generar` el 01/12/2026,
| que corre una vez por mes. Así corre dentro del mismo `schedule:run`.
|
| Si el comando no termina bien, se lanza una excepción con su nombre y lo que
| dijo: sin eso el log sólo diría «Scheduled command [] failed».
*/

$enEsteProceso = fn (string $comando): Closure => function () use ($comando): void {
    $codigo = Artisan::call($comando);

    if ($codigo !== Command::SUCCESS) {
        throw new RuntimeException(
            "La tarea programada {$comando} terminó con código {$codigo}: ".Str::limit(trim(Artisan::output()), 1000)
        );
    }
};

// Diario porque el ICL es diario. El IPC simplemente no va a traer nada nuevo la
// mayoría de los días, y el día que el INDEC publica, entra solo.
Schedule::call($enEsteProceso('indices:sincronizar'))
    ->name('indices:sincronizar')
    ->dailyAt('09:00')
    ->withoutOverlapping();

// Después de sincronizar, para que un contrato que estaba esperando el índice
// tenga su propuesta el mismo día en que sale.
Schedule::call($enEsteProceso('ajustes:proponer'))
    ->name('ajustes:proponer')
    ->dailyAt('09:15')
    ->withoutOverlapping();

// Los cargos del mes, el día 1.
Schedule::call($enEsteProceso('cargos:generar'))
    ->name('cargos:generar')
    ->monthlyOn(1, '06:00')
    ->withoutOverlapping();

// Borra la actividad y los ingresos de más de un año (los modelos `Prunable`).
Schedule::call($enEsteProceso('model:prune'))
    ->name('model:prune')
    ->dailyAt('03:30')
    ->withoutOverlapping();

// Solo en la demo (APP_DEMO=true): la deja como nueva todas las noches. La app
// corre en hora de Buenos Aires.
Schedule::call($enEsteProceso('demo:reset'))
    ->name('demo:reset')
    ->dailyAt('04:00')
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('demo.enabled'));
