<?php

namespace App\Http\Middleware;

use App\Enums\RolUsuario;
use App\Enums\TamanioTexto;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Middleware;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Una URL de Inertia devuelve el HTML de arranque a una navegación y el JSON
     * de la página a un XHR; lo único que las distingue para una caché es
     * `Vary: X-Inertia`. El CDN de Hostinger reescribe ese Vary (y lo borra al
     * comprimir con brotli), así que el navegador guarda el JSON bajo la URL
     * pelada y, al restaurar una pestaña descartada, lo muestra crudo en vez de
     * la página.
     *
     * `no-store` (no `no-cache`, que permite guardar y solo obliga a revalidar)
     * y **solo sobre la respuesta XHR**: `no-store` en el documento HTML mata el
     * back/forward cache de Chrome.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->avisoDeLaSesionComoToast($request);

        $response = parent::handle($request, $next);

        $response->headers->set('Vary', Header::INERTIA.', Accept-Encoding');

        if ($request->header(Header::INERTIA)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * Los controladores avisan con `back()->with('success'|'error', …)`, pero el
     * front solo muestra el toast que llega por `Inertia::flash('toast', …)`:
     * esos mensajes no los veía nadie. Acá, en la carga que sigue al redirect,
     * se pasan al toast. Inertia lee su flash recién al armar la página, así que
     * alcanza con hacerlo antes de `parent::handle`.
     *
     * Si un controlador ya mandó un toast propio, gana ese.
     */
    private function avisoDeLaSesionComoToast(Request $request): void
    {
        if (! $request->hasSession() || isset(Inertia::getFlashed($request)['toast'])) {
            return;
        }

        foreach (['error', 'success'] as $tipo) {
            $mensaje = $request->session()->get($tipo);

            if (is_string($mensaje) && $mensaje !== '') {
                Inertia::flash('toast', ['type' => $tipo, 'message' => $mensaje]);

                return;
            }
        }
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                // Para esconder botones que igual darían 403. La restricción de
                // verdad la hacen el middleware `admin` y las policies.
                'esAdmin' => (bool) $user?->esAdmin(),
                'esPropietario' => (bool) $user?->esPropietario(),
                // ¿Gestiona al menos una propiedad? (gatea los botones "Nuevo…").
                'puedeGestionar' => (bool) $user?->gestionaAlgunaPropiedad(),
                // Sólo para el admin: cuentas que esperan su aprobación (el
                // número del menú). Diferido: no se consulta para nadie más.
                'usuariosPendientes' => fn () => $user?->esAdmin()
                    ? User::query()->whereNull('aprobado_at')->where('rol', '!=', RolUsuario::Admin)->count()
                    : 0,
            ],
            // Datos de acceso de la demo (solo con APP_DEMO=true), para el login y la franja.
            'demo' => config('demo.enabled')
                ? ['email' => config('demo.email'), 'password' => config('demo.password')]
                : null,
            // Tamaño de letra: lo resuelve HandleTamanioTexto (cuenta → cookie → default).
            'tamanioTexto' => fn () => View::shared('tamanioTexto', TamanioTexto::porDefecto())->value,
            'tamaniosTexto' => fn () => TamanioTexto::opciones(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
