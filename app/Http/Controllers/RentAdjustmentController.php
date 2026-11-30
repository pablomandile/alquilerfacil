<?php

namespace App\Http\Controllers;

use App\Enums\EstadoAjuste;
use App\Models\RentAdjustment;
use App\Services\Ajustes\AplicadorDeAjuste;
use App\Services\Ajustes\GeneradorDePropuestas;
use App\Services\Ajustes\PropuestaDeAjuste;
use App\Services\Indices\SincronizadorDeIndices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La pantalla donde la app ofrece los aumentos y el usuario decide.
 *
 * Nada de acá cambia un alquiler por su cuenta: aplicar es siempre un clic
 * explícito, y el monto se puede editar antes de confirmar.
 */
class RentAdjustmentController extends Controller
{
    public function index(Request $request, GeneradorDePropuestas $generador): Response
    {
        // Al entrar se recalcula: si el INDEC publicó un índice desde la última
        // visita, la propuesta que estaba en espera aparece sin hacer nada.
        $enEspera = $request->user()->esAdmin()
            ? $generador->generar()
                ->reject(fn ($r) => $r instanceof PropuestaDeAjuste)
                ->map(fn ($r) => $r->motivo())
                ->values()
            : collect();

        $registros = RentAdjustment::query()
            ->visiblePara($request->user())
            ->with(['contract.property:id,alias', 'contract.tenant:id,nombre'])
            ->orderByDesc('vigencia_desde')
            ->get();

        // El último ajuste aplicado de cada contrato admite corregir el importe
        // (típicamente, para dejarlo en un número más redondo que el que dio la cuenta).
        $corregibles = $registros
            ->where('estado', EstadoAjuste::Aplicado)
            ->sortBy([['vigencia_desde', 'desc'], ['id', 'desc']])
            ->unique('contract_id')
            ->pluck('id')
            ->flip();

        $ajustes = $registros->map(fn (RentAdjustment $a) => [
            'id' => $a->id,
            'contrato_id' => $a->contract_id,
            'propiedad' => $a->contract->property->alias,
            'inquilino' => $a->contract->tenant->nombre,
            'vigencia' => $a->vigencia_desde->format('d/m/Y'),
            'monto_anterior' => $a->monto_anterior,
            'monto_nuevo' => $a->monto_nuevo,
            'diferencia' => $a->diferencia(),
            'variacion' => (float) $a->variacion_porcentual,
            'indice' => $a->indice->labelCorto(),
            'ventana' => $a->periodo_indice_desde->format('m/Y').' a '.$a->periodo_indice_hasta->format('m/Y'),
            'estado' => $a->estado->value,
            'estado_label' => $a->estado->label(),
            'notas' => $a->notas,
            'editable' => $corregibles->has($a->id),
        ]);

        return Inertia::render('ajustes/Index', [
            'propuestos' => $ajustes->where('estado', EstadoAjuste::Propuesto->value)->values(),
            'historial' => $ajustes->where('estado', '!=', EstadoAjuste::Propuesto->value)->values(),
            'enEspera' => $enEspera,
        ]);
    }

    /**
     * Baja los índices y después recalcula.
     *
     * Sin la sincronización, el botón sólo volvía a mirar lo que ya estaba en la
     * base: si la tarea programada no había traído el IPC del mes, el cartel de
     * «esperando que se publique» seguía aunque el INDEC ya lo hubiera publicado.
     */
    public function recalcular(GeneradorDePropuestas $generador, SincronizadorDeIndices $sincronizador): RedirectResponse
    {
        // Si una fuente falla se recalcula igual con lo que haya: el otro índice
        // pudo haber entrado, y lo que ya estaba guardado sigue sirviendo.
        $fallidos = $sincronizador->sincronizar()->reject(fn ($r) => $r->exitoso());

        $resultados = $generador->generar();
        $nuevas = $resultados->filter(fn ($r) => $r instanceof PropuestaDeAjuste)->count();

        $mensaje = match ($nuevas) {
            0 => 'No hay ajustes nuevos para proponer.',
            1 => 'Se calculó 1 ajuste.',
            default => "Se calcularon {$nuevas} ajustes.",
        };

        if ($fallidos->isNotEmpty()) {
            return back()->with('error', 'No se pudieron actualizar los índices ('.
                $fallidos->map(fn ($r) => $r->resumen())->implode(' ').'). '.$mensaje);
        }

        return back()->with('success', $mensaje);
    }

    public function aplicar(Request $request, RentAdjustment $adjustment, AplicadorDeAjuste $aplicador): RedirectResponse
    {
        $this->authorize('resolver', $adjustment);

        if (! $adjustment->estaPropuesto()) {
            return back()->with('error', 'Ese ajuste ya fue resuelto.');
        }

        $datos = $request->validate([
            'monto' => ['nullable', 'numeric', 'min:0'],
        ]);

        $aplicado = $aplicador->aplicar($adjustment, $datos['monto'] ?? null);

        return back()->with('success', sprintf(
            'Alquiler actualizado a $%s desde el %s.',
            number_format((float) $aplicado->monto_nuevo, 2, ',', '.'),
            $aplicado->vigencia_desde->format('d/m/Y'),
        ));
    }

    /**
     * Corrige el importe de un ajuste ya aplicado. Pensado para dejarlo en un
     * número más redondo; sólo el último ajuste aplicado del contrato.
     */
    public function actualizar(Request $request, RentAdjustment $adjustment, AplicadorDeAjuste $aplicador): RedirectResponse
    {
        $this->authorize('resolver', $adjustment);

        if (! $adjustment->esElUltimoAplicado()) {
            return back()->with('error', 'Sólo se puede corregir el importe del último ajuste aplicado del contrato.');
        }

        $datos = $request->validate([
            'monto' => ['required', 'numeric', 'min:0'],
        ]);

        $aplicado = $aplicador->corregirImporte($adjustment, $datos['monto']);

        return back()->with('success', sprintf(
            'Importe corregido: el alquiler queda en $%s.',
            number_format((float) $aplicado->monto_nuevo, 2, ',', '.'),
        ));
    }

    public function rechazar(Request $request, RentAdjustment $adjustment, AplicadorDeAjuste $aplicador): RedirectResponse
    {
        $this->authorize('resolver', $adjustment);

        if (! $adjustment->estaPropuesto()) {
            return back()->with('error', 'Ese ajuste ya fue resuelto.');
        }

        $datos = $request->validate([
            'motivo' => ['nullable', 'string', 'max:500'],
        ]);

        $aplicador->rechazar($adjustment, $datos['motivo'] ?? null);

        return back()->with('success', 'Ajuste rechazado. El alquiler queda como estaba.');
    }
}
