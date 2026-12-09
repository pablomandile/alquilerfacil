<?php

namespace App\Http\Middleware;

use App\Enums\SeccionApp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Cuenta, por usuario, día y sección, las páginas que se ven y los cambios que
 * se guardan: de acá salen las estadísticas de uso que ve el admin.
 *
 * Se escribe en `terminate`, con la respuesta ya mandada, así no demora la
 * página. Y si la escritura falla se reporta y nada más: contar el uso nunca
 * puede romper la app.
 *
 * Qué cuenta:
 * - **Visita**: un GET que salió bien (200). No los prefetch de Inertia (el
 *   usuario todavía no hizo clic) ni las recargas parciales (es la misma
 *   página que ya estaba viendo).
 * - **Acción**: un POST/PUT/PATCH/DELETE que no terminó en error ni en un
 *   rebote de validación.
 */
class RegistrarActividad
{
    private const ATRIBUTO = 'registrar_actividad';

    /**
     * Qué cuenta se decide acá y no en `terminate`: para entonces la sesión ya
     * se guardó, y al guardarse pasa los flash de este request a «viejos», con
     * lo que no se distingue un rebote de validación de uno anterior.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET')) {
            $request->attributes->set(self::ATRIBUTO, $this->esVisita($request, $response) ? 'visita' : null);
        } elseif (! $request->isMethod('HEAD')) {
            $request->attributes->set(self::ATRIBUTO, $this->esAccion($request, $response) ? 'accion' : null);
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $tipo = $request->attributes->get(self::ATRIBUTO);
        $user = $request->user();
        $seccion = SeccionApp::deRuta($request->route()?->getName());

        if ($tipo === null || $user === null || $seccion === null) {
            return;
        }

        $visitas = (int) ($tipo === 'visita');
        $acciones = (int) ($tipo === 'accion');

        try {
            DB::table('actividad_diaria')->upsert(
                [[
                    'user_id' => $user->getAuthIdentifier(),
                    'fecha' => today()->toDateString(),
                    'seccion' => $seccion->value,
                    'visitas' => $visitas,
                    'acciones' => $acciones,
                    'ultima_at' => now(),
                ]],
                ['user_id', 'fecha', 'seccion'],
                [
                    'visitas' => DB::raw("visitas + {$visitas}"),
                    'acciones' => DB::raw("acciones + {$acciones}"),
                    'ultima_at',
                ],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function esVisita(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() !== 200) {
            return false;
        }

        $prefetch = $request->header('Purpose') === 'prefetch'
            || $request->header('Sec-Purpose') === 'prefetch';

        return ! $prefetch && ! $request->hasHeader(Header::PARTIAL_COMPONENT);
    }

    private function esAccion(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return false;
        }

        // Un error de validación vuelve con un redirect como cualquier guardado
        // exitoso; lo que lo delata son los errores que dejó en la sesión en
        // este mismo request (todavía «nuevos»: la sesión no se guardó).
        if ($request->hasSession()) {
            /** @var array<int, string> $nuevos */
            $nuevos = $request->session()->get('_flash.new', []);

            if (in_array('errors', $nuevos, true)) {
                return false;
            }
        }

        return true;
    }
}
