<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TamanioTextoUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;

class TamanioTextoController extends Controller
{
    /**
     * Guarda el tamaño de letra elegido.
     *
     * Se guarda en **los dos lados**: la cookie evita el salto de tamaño en la
     * próxima carga —el servidor la lee antes de renderizar— y la columna del
     * usuario hace que la preferencia lo siga a otro dispositivo.
     *
     * **No pide sesión**: sin cuenta queda solo la cookie.
     *
     * En la demo la cuenta es compartida, así que ahí va solo a la cookie: si no,
     * un visitante le cambiaría la letra a todos los demás.
     */
    public function update(TamanioTextoUpdateRequest $request): RedirectResponse
    {
        $tamanio = $request->tamanio();

        if (! config('demo.enabled')) {
            $request->user()?->forceFill(['tamanio_texto' => $tamanio])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Listo, cambiamos el tamaño de la letra.']);

        return back()->withCookie(Cookie::forever('tamanio_texto', $tamanio->value));
    }
}
