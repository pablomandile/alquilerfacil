<?php

namespace Tests\Feature;

use App\Enums\SeccionApp;
use App\Models\ActividadDiaria;
use App\Models\User;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Las tareas programadas corren dentro del mismo `schedule:run`, sin lanzar otro
 * PHP: en el hosting compartido ese lanzamiento a veces se rechaza y la tarea se
 * saltea (ver routes/console.php).
 */
class TareasProgramadasTest extends TestCase
{
    use RefreshDatabase;

    public function test_ninguna_tarea_lanza_otro_proceso(): void
    {
        $eventos = collect(app(Schedule::class)->events());

        $this->assertNotEmpty($eventos);
        $eventos->each(fn (Event $e) => $this->assertInstanceOf(CallbackEvent::class, $e, (string) $e->command));

        $this->assertEqualsCanonicalizing(
            ['indices:sincronizar', 'ajustes:proponer', 'cargos:generar', 'model:prune', 'demo:reset'],
            $eventos->map(fn (Event $e) => $e->description)->all(),
        );
    }

    public function test_la_tarea_corre_el_comando(): void
    {
        $usuario = User::factory()->create();
        ActividadDiaria::query()->create([
            'user_id' => $usuario->id, 'fecha' => today()->subYears(2),
            'seccion' => SeccionApp::Gastos, 'visitas' => 1, 'acciones' => 0,
        ]);

        $this->tarea('model:prune')->run(app());

        $this->assertDatabaseCount('actividad_diaria', 0);
    }

    public function test_si_el_comando_falla_el_error_dice_cual_fue(): void
    {
        Http::fake(fn () => Http::response('caído', 500));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La tarea programada indices:sincronizar terminó con código 1');

        $this->tarea('indices:sincronizar')->run(app());
    }

    private function tarea(string $nombre): Event
    {
        return collect(app(Schedule::class)->events())
            ->sole(fn (Event $e) => $e->description === $nombre);
    }
}
