<?php

namespace App\Listeners;

use App\Enums\MetodoIngreso;
use App\Enums\TipoDispositivo;
use App\Models\Ingreso;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Throwable;

/**
 * Anota cada sesión que empieza, para las estadísticas de uso. El método sale
 * de la ruta donde se entró; si no es ninguna de las de entrar, es que la
 * cookie de «recordarme» abrió la sesión sola al volver a la app.
 */
class RegistrarIngreso
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $agente = $this->request->userAgent();

        try {
            Ingreso::query()->create([
                'user_id' => $event->user->id,
                'metodo' => MetodoIngreso::deRuta($this->request->route()?->getName()),
                'dispositivo' => TipoDispositivo::deAgente($agente),
                'navegador' => TipoDispositivo::navegadorDe($agente),
            ]);
        } catch (Throwable $e) {
            // Igual que con la actividad: anotarlo nunca puede impedir entrar.
            report($e);
        }
    }
}
