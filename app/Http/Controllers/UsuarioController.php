<?php

namespace App\Http\Controllers;

use App\Models\Owner;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Las cuentas de la app: el admin aprueba a quien se registra, le quita el
 * acceso o rechaza (borra) una cuenta que no conoce. Sólo admin.
 *
 * A los administradores no se los toca desde acá: siempre pueden entrar.
 */
class UsuarioController extends Controller
{
    public function index(): Response
    {
        $fichas = Owner::query()
            ->whereNotNull('email')
            ->get(['id', 'nombre', 'email', 'user_id']);

        $usuarios = User::query()
            ->with('owner:id,user_id,nombre')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (User $u) use ($fichas) {
                // La ficha que ya tiene o, si todavía no, la que lleva su email:
                // es lo que va a ver al entrar.
                $ficha = $u->owner
                    ?? $fichas->first(fn (Owner $o) => $o->user_id === null
                        && mb_strtolower((string) $o->email) === mb_strtolower($u->email));

                return [
                    'id' => $u->id,
                    'nombre' => $u->name,
                    'email' => $u->email,
                    'avatar' => $u->avatar,
                    'es_admin' => $u->esAdmin(),
                    'aprobado' => $u->estaAprobado(),
                    'aprobado_el' => $u->aprobado_at?->format('d/m/Y'),
                    'registrado_el' => $u->created_at?->format('d/m/Y H:i'),
                    'registrado_hace' => $u->created_at?->diffForHumans(),
                    'con_google' => $u->google_id !== null,
                    'email_verificado' => $u->email_verified_at !== null,
                    'ficha' => $ficha?->nombre,
                ];
            });

        return Inertia::render('usuarios/Index', [
            'pendientes' => $usuarios->where('aprobado', false)->values(),
            'aprobados' => $usuarios->where('aprobado', true)
                ->sortBy([['es_admin', 'desc'], ['nombre', 'asc']])
                ->values(),
        ]);
    }

    public function aprobar(User $user): RedirectResponse
    {
        $this->asegurarQueNoEsAdmin($user);

        $user->forceFill(['aprobado_at' => now()])->save();

        return back()->with('success', "Listo, {$user->name} ya puede usar la app.");
    }

    /** Le quita el acceso: vuelve a la pantalla de espera hasta que se lo devuelvan. */
    public function revocar(User $user): RedirectResponse
    {
        $this->asegurarQueNoEsAdmin($user);

        $user->forceFill(['aprobado_at' => null])->save();

        return back()->with('success', "{$user->name} ya no puede entrar a la app.");
    }

    /**
     * Rechaza una cuenta pendiente: se borra. Una ya aprobada no se borra desde
     * acá (tiene su historia en la app): se le quita el acceso.
     */
    public function destroy(User $user): RedirectResponse
    {
        $this->asegurarQueNoEsAdmin($user);
        abort_if($user->estaAprobado(), 422, 'A una cuenta aprobada se le quita el acceso, no se la borra.');

        $user->delete();

        return back()->with('success', "Se rechazó y se borró la cuenta de {$user->email}.");
    }

    private function asegurarQueNoEsAdmin(User $user): void
    {
        abort_if($user->esAdmin(), 422, 'A un administrador no se lo aprueba ni se le quita el acceso.');
    }
}
