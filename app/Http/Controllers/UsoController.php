<?php

namespace App\Http\Controllers;

use App\Services\Uso\EstadisticasDeUso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Estadísticas de uso de la app por usuario. Sólo el admin (middleware `admin`).
 */
class UsoController extends Controller
{
    public function __invoke(Request $request, EstadisticasDeUso $estadisticas): Response
    {
        $dias = EstadisticasDeUso::periodoValido($request->query('dias'));

        return Inertia::render('uso/Index', [
            ...$estadisticas->calcular($dias),
            'periodos' => EstadisticasDeUso::PERIODOS,
        ]);
    }
}
