<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Activity, Eye, LogIn, MousePointerClick, Users } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import GraficoActividadDiaria from '@/components/GraficoActividadDiaria.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import TiraActividad from '@/components/TiraActividad.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { useInitials } from '@/composables/useInitials';
import { ESCALONES_ACTIVIDAD, tonoActividad } from '@/lib/actividad';
import rutasUso from '@/routes/uso';

type Seccion = {
    clave: string;
    etiqueta: string;
    visitas: number;
    acciones: number;
};

const props = defineProps<{
    dias: number;
    periodos: number[];
    /** Desde cuándo se registra el uso ('d/m/Y'), o null si todavía nada. */
    desde: string | null;
    resumen: {
        usuarios: number;
        activos: number;
        sesiones: number;
        visitas: number;
        acciones: number;
        celular: number | null;
    };
    por_dia: Array<{
        fecha: string;
        usuarios: number;
        visitas: number;
        acciones: number;
    }>;
    secciones: Seccion[];
    usuarios: Array<{
        id: number;
        nombre: string;
        email: string;
        avatar: string | null;
        rol: string;
        es_admin: boolean;
        ultima_vez: string | null;
        ultima_vez_texto: string | null;
        ultimo_ingreso: {
            fecha: string;
            metodo: string;
            dispositivo: string;
            navegador: string | null;
        } | null;
        dispositivo: string | null;
        dias_activos: number;
        sesiones: number;
        visitas: number;
        acciones: number;
        por_dia: number[];
        secciones: Seccion[];
    }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Uso de la app', href: rutasUso.index() }],
    },
});

const { getInitials } = useInitials();

const entero = new Intl.NumberFormat('es-AR');

const primerDia = computed(() => props.por_dia[0]?.fecha ?? '');

/** El mismo techo para todas las tiras: un tono dice lo mismo en cada uno. */
const maximoDiario = computed(() =>
    Math.max(1, ...props.usuarios.flatMap((u) => u.por_dia)),
);

const maximoSeccion = computed(() =>
    Math.max(1, ...props.secciones.map((s) => s.visitas + s.acciones)),
);

const plural = (n: number, uno: string, varios: string) =>
    `${entero.format(n)} ${n === 1 ? uno : varios}`;

/** El ancho de cada barra, contra la sección más usada (de todos o de uno). */
function anchoBarra(s: Seccion, maximo: number): string {
    return `${Math.max(2, ((s.visitas + s.acciones) / maximo) * 100)}%`;
}

const detalleSeccion = (s: Seccion) =>
    `${plural(s.visitas, 'vista', 'vistas')} · ${plural(s.acciones, 'cambio', 'cambios')}`;

const articulos: Record<string, string> = {
    Celular: 'el celular',
    Tablet: 'la tablet',
    Computadora: 'la computadora',
};

function conArticulo(dispositivo: string): string {
    return articulos[dispositivo] ?? dispositivo;
}

function maximoDe(secciones: Seccion[]): number {
    return Math.max(1, ...secciones.map((s) => s.visitas + s.acciones));
}
</script>

<template>
    <Head title="Uso de la app" />

    <div class="tinte-turquesa flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            titulo="Uso de la app"
            :descripcion="
                desde
                    ? `Quién entra, cuánto y a qué. Se registra desde el ${desde}.`
                    : 'Quién entra, cuánto y a qué.'
            "
        >
            <template #acciones>
                <!-- El período: un grupo de botones, no un select, porque son
                     tres y se ven todos de una. -->
                <nav
                    class="bg-muted inline-flex rounded-lg p-1"
                    aria-label="Período"
                >
                    <Link
                        v-for="p in periodos"
                        :key="p"
                        :href="rutasUso.index({ query: { dias: p } })"
                        preserve-scroll
                        :class="[
                            'rounded-md px-3 py-1 text-sm transition-colors',
                            p === dias
                                ? 'bg-background text-foreground font-medium shadow-sm'
                                : 'text-muted-foreground hover:text-foreground',
                        ]"
                        :aria-current="p === dias ? 'page' : undefined"
                    >
                        {{ p }} días
                    </Link>
                </nav>
            </template>
        </PageHeader>

        <EmptyState
            v-if="!desde"
            titulo="Todavía no hay uso registrado"
            descripcion="La app empieza a anotar quién entra y qué usa a partir de ahora. Volvé en unos días para ver las primeras estadísticas."
            :icono="Activity"
        />

        <template v-else>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    etiqueta="Usuarios activos"
                    :valor="`${resumen.activos} de ${resumen.usuarios}`"
                    :detalle="`Usaron la app en los últimos ${dias} días`"
                    :icono="Users"
                />
                <StatCard
                    etiqueta="Sesiones"
                    :valor="entero.format(resumen.sesiones)"
                    :detalle="
                        resumen.celular !== null
                            ? `${resumen.celular} % desde el celular`
                            : undefined
                    "
                    :icono="LogIn"
                />
                <StatCard
                    etiqueta="Páginas vistas"
                    :valor="entero.format(resumen.visitas)"
                    :icono="Eye"
                />
                <StatCard
                    etiqueta="Cambios guardados"
                    :valor="entero.format(resumen.acciones)"
                    detalle="Altas, ediciones y bajas"
                    :icono="MousePointerClick"
                />
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <section class="tarjeta rounded-xl border lg:col-span-2">
                    <header class="border-b px-4 py-3">
                        <h2 class="text-sm font-medium">
                            Usuarios activos por día
                        </h2>
                    </header>
                    <div class="px-4 py-4">
                        <GraficoActividadDiaria :dias="por_dia" />
                    </div>
                </section>

                <section class="tarjeta rounded-xl border">
                    <header class="border-b px-4 py-3">
                        <h2 class="text-sm font-medium">Lo más usado</h2>
                    </header>
                    <ul v-if="secciones.length" class="space-y-3 px-4 py-4">
                        <li v-for="s in secciones" :key="s.clave">
                            <div
                                class="flex items-baseline justify-between gap-2 text-sm"
                            >
                                <span class="truncate">{{ s.etiqueta }}</span>
                                <span
                                    class="text-muted-foreground shrink-0 text-xs tabular-nums"
                                >
                                    {{ detalleSeccion(s) }}
                                </span>
                            </div>
                            <div class="bg-muted mt-1 h-1.5 rounded-full">
                                <div
                                    class="h-full rounded-full"
                                    :style="{
                                        width: anchoBarra(s, maximoSeccion),
                                        background: 'var(--tinte)',
                                    }"
                                />
                            </div>
                        </li>
                    </ul>
                    <p v-else class="text-muted-foreground px-4 py-6 text-sm">
                        Nadie usó la app en este período.
                    </p>
                </section>
            </div>

            <section class="flex flex-col gap-3">
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <h2 class="text-base font-semibold tracking-tight">
                        Por usuario
                    </h2>
                    <!-- La escala de las tiras, una sola vez para todas. -->
                    <div
                        class="text-muted-foreground flex items-center gap-1 text-xs"
                        aria-hidden="true"
                    >
                        Actividad diaria: menos
                        <span class="bg-muted size-3 rounded-[2px]" />
                        <span
                            v-for="e in ESCALONES_ACTIVIDAD"
                            :key="e"
                            class="size-3 rounded-[2px]"
                            :style="{ background: tonoActividad(e) }"
                        />
                        más
                    </div>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <article
                        v-for="u in usuarios"
                        :key="u.id"
                        class="tarjeta flex min-w-0 flex-col gap-4 rounded-xl border p-4"
                    >
                        <header class="flex items-start gap-3">
                            <Avatar class="size-9 shrink-0 rounded-full">
                                <AvatarImage
                                    v-if="u.avatar"
                                    :src="u.avatar"
                                    :alt="u.nombre"
                                />
                                <AvatarFallback class="rounded-full text-xs">
                                    {{ getInitials(u.nombre) }}
                                </AvatarFallback>
                            </Avatar>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <p class="truncate font-medium">
                                        {{ u.nombre }}
                                    </p>
                                    <Badge
                                        :variant="
                                            u.es_admin ? 'default' : 'secondary'
                                        "
                                        class="shrink-0"
                                    >
                                        {{ u.rol }}
                                    </Badge>
                                </div>
                                <p
                                    class="text-muted-foreground truncate text-xs"
                                >
                                    {{ u.email }}
                                </p>
                            </div>
                        </header>

                        <p
                            v-if="!u.ultima_vez"
                            class="text-muted-foreground text-sm"
                        >
                            Todavía no usó la app desde que se registra el uso.
                        </p>

                        <template v-else>
                            <!-- Texto corrido y no spans sueltos: entre dos
                                 elementos Vue descarta el salto de línea y las
                                 palabras quedan pegadas. -->
                            <p class="text-muted-foreground text-sm">
                                Última vez:
                                <span class="text-foreground font-medium">{{
                                    u.ultima_vez_texto
                                }}</span>
                                {{
                                    u.dispositivo
                                        ? `· entra más desde ${conArticulo(u.dispositivo)}`
                                        : ''
                                }}
                            </p>

                            <dl class="grid grid-cols-4 gap-2 text-center">
                                <div>
                                    <dt class="text-muted-foreground text-xs">
                                        Días
                                    </dt>
                                    <dd class="font-semibold tabular-nums">
                                        {{ u.dias_activos }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground text-xs">
                                        Sesiones
                                    </dt>
                                    <dd class="font-semibold tabular-nums">
                                        {{ entero.format(u.sesiones) }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground text-xs">
                                        Páginas
                                    </dt>
                                    <dd class="font-semibold tabular-nums">
                                        {{ entero.format(u.visitas) }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground text-xs">
                                        Cambios
                                    </dt>
                                    <dd class="font-semibold tabular-nums">
                                        {{ entero.format(u.acciones) }}
                                    </dd>
                                </div>
                            </dl>

                            <TiraActividad
                                :valores="u.por_dia"
                                :desde="primerDia"
                                :nombre="u.nombre"
                                :maximo="maximoDiario"
                            />

                            <ul v-if="u.secciones.length" class="space-y-2">
                                <li v-for="s in u.secciones" :key="s.clave">
                                    <div
                                        class="flex items-baseline justify-between gap-2 text-xs"
                                    >
                                        <span class="truncate">{{
                                            s.etiqueta
                                        }}</span>
                                        <span
                                            class="text-muted-foreground shrink-0 tabular-nums"
                                        >
                                            {{ detalleSeccion(s) }}
                                        </span>
                                    </div>
                                    <div class="bg-muted mt-1 h-1 rounded-full">
                                        <div
                                            class="h-full rounded-full"
                                            :style="{
                                                width: anchoBarra(
                                                    s,
                                                    maximoDe(u.secciones),
                                                ),
                                                background: 'var(--tinte)',
                                            }"
                                        />
                                    </div>
                                </li>
                            </ul>
                            <p v-else class="text-muted-foreground text-xs">
                                No usó la app en este período.
                            </p>

                            <p
                                v-if="u.ultimo_ingreso"
                                class="text-muted-foreground border-t pt-3 text-xs"
                            >
                                Último ingreso: {{ u.ultimo_ingreso.fecha }} ·
                                {{ u.ultimo_ingreso.metodo }} ·
                                {{ u.ultimo_ingreso.dispositivo
                                }}<template v-if="u.ultimo_ingreso.navegador"
                                    >,
                                    {{ u.ultimo_ingreso.navegador }}</template
                                >
                            </p>
                        </template>
                    </article>
                </div>
            </section>
        </template>
    </div>
</template>
