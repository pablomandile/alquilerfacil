<?php

namespace App\Services\Uso;

use App\Enums\SeccionApp;
use App\Enums\TipoDispositivo;
use App\Models\ActividadDiaria;
use App\Models\Ingreso;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Las estadísticas de uso de la app por usuario, para el admin: quién entra,
 * cuánto, desde dónde y a qué partes.
 *
 * Son pocos usuarios y una fila por usuario, día y sección, así que se trae el
 * período entero y se agrupa en PHP: así tampoco depende de las funciones de
 * fecha de un motor (los tests corren en SQLite y producción en MySQL).
 *
 * @phpstan-type Seccion array{clave: string, etiqueta: string, visitas: int, acciones: int}
 * @phpstan-type FilaUsuario array{
 *     id: int,
 *     nombre: string,
 *     email: string,
 *     avatar: string|null,
 *     rol: string,
 *     es_admin: bool,
 *     ultima_vez: string|null,
 *     ultima_vez_texto: string|null,
 *     ultimo_ingreso: array{fecha: string, metodo: string, dispositivo: string, navegador: string|null}|null,
 *     dispositivo: string|null,
 *     dias_activos: int,
 *     sesiones: int,
 *     visitas: int,
 *     acciones: int,
 *     por_dia: list<int>,
 *     secciones: list<Seccion>,
 * }
 */
class EstadisticasDeUso
{
    /** Los períodos que se pueden elegir, en días. */
    public const PERIODOS = [7, 30, 90];

    public const PERIODO_POR_DEFECTO = 30;

    public static function periodoValido(mixed $dias): int
    {
        $dias = (int) $dias;

        return in_array($dias, self::PERIODOS, true) ? $dias : self::PERIODO_POR_DEFECTO;
    }

    /**
     * @return array{
     *     dias: int,
     *     desde: string|null,
     *     resumen: array{usuarios: int, activos: int, sesiones: int, visitas: int, acciones: int, celular: int|null},
     *     por_dia: list<array{fecha: string, usuarios: int, visitas: int, acciones: int}>,
     *     secciones: list<Seccion>,
     *     usuarios: list<FilaUsuario>,
     * }
     */
    public function calcular(int $dias): array
    {
        $hasta = CarbonImmutable::today();
        $desde = $hasta->subDays($dias - 1);

        /** @var list<string> $fechas */
        $fechas = [];
        for ($d = $desde; $d->lte($hasta); $d = $d->addDay()) {
            $fechas[] = $d->toDateString();
        }

        // Sólo cota inferior: en SQLite una fecha guardada por Eloquent lleva
        // hora ('2026-12-09 00:00:00') y quedaría fuera de un `<= '2026-12-09'`.
        $actividad = ActividadDiaria::query()
            ->where('fecha', '>=', $desde->toDateString())
            ->get();

        $ingresos = Ingreso::query()
            ->where('created_at', '>=', $desde)
            ->get();

        $ultimoIngreso = Ingreso::query()
            ->whereIn('id', Ingreso::query()->selectRaw('max(id)')->groupBy('user_id'))
            ->get()
            ->keyBy('user_id');

        /** @var Collection<int, string> $ultimaActividad */
        $ultimaActividad = ActividadDiaria::query()
            ->selectRaw('user_id, max(ultima_at) as ultima')
            ->groupBy('user_id')
            ->pluck('ultima', 'user_id');

        $usuarios = User::query()
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => $this->deUsuario(
                $u,
                $fechas,
                $actividad->where('user_id', $u->id),
                $ingresos->where('user_id', $u->id),
                $ultimoIngreso->get($u->id),
                $ultimaActividad->get($u->id),
            ))
            // Primero quien anduvo por la app más recién; al final, quien nunca entró.
            ->sortByDesc(fn (array $u) => $u['ultima_vez'] ?? '')
            ->values();

        $sesionesDesdeCelular = $ingresos
            ->filter(fn (Ingreso $i) => $i->dispositivo === TipoDispositivo::Celular)
            ->count();

        $primera = ActividadDiaria::query()->min('fecha');

        return [
            'dias' => $dias,
            'desde' => $primera !== null ? CarbonImmutable::parse($primera)->format('d/m/Y') : null,
            'resumen' => [
                'usuarios' => $usuarios->count(),
                'activos' => $usuarios->filter(fn (array $u) => $u['dias_activos'] > 0)->count(),
                'sesiones' => $ingresos->count(),
                'visitas' => (int) $actividad->sum('visitas'),
                'acciones' => (int) $actividad->sum('acciones'),
                // Qué parte de las sesiones fue desde el celular, en %.
                'celular' => $ingresos->isEmpty()
                    ? null
                    : (int) round($sesionesDesdeCelular / $ingresos->count() * 100),
            ],
            'por_dia' => array_map(function (string $fecha) use ($actividad) {
                $delDia = $actividad->filter(fn (ActividadDiaria $a) => $a->fecha->toDateString() === $fecha);

                return [
                    'fecha' => $fecha,
                    'usuarios' => $delDia->pluck('user_id')->unique()->count(),
                    'visitas' => (int) $delDia->sum('visitas'),
                    'acciones' => (int) $delDia->sum('acciones'),
                ];
            }, $fechas),
            'secciones' => $this->secciones($actividad),
            'usuarios' => array_values($usuarios->all()),
        ];
    }

    /**
     * @param  list<string>  $fechas
     * @param  Collection<int, ActividadDiaria>  $actividad
     * @param  Collection<int, Ingreso>  $ingresos
     * @return FilaUsuario
     */
    private function deUsuario(
        User $usuario,
        array $fechas,
        Collection $actividad,
        Collection $ingresos,
        ?Ingreso $ultimoIngreso,
        ?string $ultimaActividad,
    ): array {
        // La última vez que anduvo por la app: lo último que hizo o, si sólo
        // entró y no llegó a ver nada (pasa en los tests y poco más), el ingreso.
        $ultimaVez = collect([
            $ultimaActividad !== null ? CarbonImmutable::parse($ultimaActividad) : null,
            $ultimoIngreso?->created_at,
        ])->filter()->sortDesc()->first();

        $porFecha = $actividad
            ->groupBy(fn (ActividadDiaria $a) => $a->fecha->toDateString())
            ->map(fn (Collection $delDia) => (int) $delDia->sum('visitas') + (int) $delDia->sum('acciones'));

        // El dispositivo desde el que más entró en el período; si no entró, el
        // de la última vez.
        $dispositivo = $ingresos
            ->countBy(fn (Ingreso $i) => $i->dispositivo->value)
            ->sortDesc()
            ->keys()
            ->first();

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'avatar' => $usuario->avatar,
            'rol' => $usuario->rol->label(),
            'es_admin' => $usuario->esAdmin(),
            'ultima_vez' => $ultimaVez?->toIso8601String(),
            // «hace 0 segundos» no lo dice nadie.
            'ultima_vez_texto' => match (true) {
                $ultimaVez === null => null,
                $ultimaVez->gt(now()->subMinute()) => 'recién',
                default => $ultimaVez->diffForHumans(),
            },
            'ultimo_ingreso' => $ultimoIngreso ? [
                'fecha' => $ultimoIngreso->created_at->format('d/m/Y H:i'),
                'metodo' => $ultimoIngreso->metodo->label(),
                'dispositivo' => $ultimoIngreso->dispositivo->label(),
                'navegador' => $ultimoIngreso->navegador,
            ] : null,
            'dispositivo' => $dispositivo !== null
                ? TipoDispositivo::from((string) $dispositivo)->label()
                : $ultimoIngreso?->dispositivo->label(),
            'dias_activos' => $porFecha->count(),
            'sesiones' => $ingresos->count(),
            'visitas' => (int) $actividad->sum('visitas'),
            'acciones' => (int) $actividad->sum('acciones'),
            'por_dia' => array_map(fn (string $f) => (int) ($porFecha[$f] ?? 0), $fechas),
            'secciones' => array_slice($this->secciones($actividad), 0, 5),
        ];
    }

    /**
     * Las secciones con algo de uso, de la más usada a la menos. Una acción
     * pesa lo mismo que una visita: no hay forma honesta de compararlas.
     *
     * @param  Collection<int, ActividadDiaria>  $actividad
     * @return list<Seccion>
     */
    private function secciones(Collection $actividad): array
    {
        return $actividad
            ->groupBy(fn (ActividadDiaria $a) => $a->seccion->value)
            ->map(fn (Collection $grupo, string $clave) => [
                'clave' => $clave,
                'etiqueta' => SeccionApp::from($clave)->label(),
                'visitas' => (int) $grupo->sum('visitas'),
                'acciones' => (int) $grupo->sum('acciones'),
            ])
            ->sortByDesc(fn (array $s) => $s['visitas'] + $s['acciones'])
            ->pipe(fn (Collection $c) => array_values($c->all()));
    }

    /**
     * Lo que va en el Panel del admin: cuántos anduvieron por la app en la
     * última semana y quiénes fueron los últimos.
     *
     * @return array{activos: int, usuarios: int, sesiones: int, recientes: list<array{id: int, nombre: string, ultima_vez_texto: string|null, dispositivo: string|null}>}
     */
    public function resumenSemanal(): array
    {
        $datos = $this->calcular(7);

        return [
            'activos' => $datos['resumen']['activos'],
            'usuarios' => $datos['resumen']['usuarios'],
            'sesiones' => $datos['resumen']['sesiones'],
            'recientes' => array_values(collect($datos['usuarios'])
                ->filter(fn (array $u) => $u['ultima_vez'] !== null)
                ->take(4)
                ->map(fn (array $u) => [
                    'id' => $u['id'],
                    'nombre' => $u['nombre'],
                    'ultima_vez_texto' => $u['ultima_vez_texto'],
                    'dispositivo' => $u['dispositivo'],
                ])
                ->all()),
        ];
    }
}
