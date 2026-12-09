<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';

const props = defineProps<{
    /** Un día por elemento, en orden, de 'Y-m-d'. */
    dias: Array<{
        fecha: string;
        usuarios: number;
        visitas: number;
        acciones: number;
    }>;
}>();

// Como GraficoLineas: se dibuja en píxeles reales midiendo el contenedor, para
// que los rótulos se lean igual en el celular que en el monitor.
const ALTO = 220;
const MARGEN = { arriba: 10, derecha: 4, abajo: 22, izquierda: 28 };

const contenedor = useTemplateRef<HTMLElement>('contenedor');
const { width } = useElementSize(contenedor);

const ancho = computed(() => Math.max(260, Math.round(width.value)));
const areaAncho = computed(
    () => ancho.value - MARGEN.izquierda - MARGEN.derecha,
);
const areaAlto = ALTO - MARGEN.arriba - MARGEN.abajo;

const diaCorto = new Intl.DateTimeFormat('es-AR', {
    day: 'numeric',
    month: 'short',
});
const diaLargo = new Intl.DateTimeFormat('es-AR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});

/** 'Y-m-d' a fecha local, sin que el huso corra el día. */
function aFecha(fecha: string): Date {
    const [anio, mes, dia] = fecha.split('-').map(Number);

    return new Date(anio, mes - 1, dia);
}

/** Son pocas personas: el eje va en enteros y el techo es el máximo real. */
const tope = computed(() => Math.max(1, ...props.dias.map((d) => d.usuarios)));

const marcas = computed(() => {
    const t = tope.value;
    const valores =
        t <= 4 ? [...Array(t + 1).keys()] : [0, Math.round(t / 2), t];

    return valores.map((valor) => ({ valor, y: y(valor) }));
});

const paso = computed(() => areaAncho.value / Math.max(1, props.dias.length));

/** Un respiro de al menos 2px entre columnas; nunca más anchas que 28px. */
const anchoColumna = computed(() =>
    Math.max(1, Math.min(28, paso.value * 0.72, paso.value - 2)),
);

const y = (valor: number) =>
    MARGEN.arriba + areaAlto - (valor / tope.value) * areaAlto;

const base = MARGEN.arriba + areaAlto;

/** Rectángulo con las esquinas de arriba redondeadas y la base recta. */
function columna(x: number, alto: number, ancho: number): string {
    const r = Math.min(4, ancho / 2, alto);
    const arriba = base - alto;

    return [
        `M ${x} ${base}`,
        `V ${arriba + r}`,
        `Q ${x} ${arriba} ${x + r} ${arriba}`,
        `H ${x + ancho - r}`,
        `Q ${x + ancho} ${arriba} ${x + ancho} ${arriba + r}`,
        `V ${base}`,
        'Z',
    ].join(' ');
}

const columnas = computed(() =>
    props.dias.map((d, n) => {
        const centro = MARGEN.izquierda + paso.value * (n + 0.5);
        const alto = base - y(d.usuarios);

        return {
            ...d,
            n,
            centro,
            d:
                d.usuarios > 0
                    ? columna(
                          centro - anchoColumna.value / 2,
                          alto,
                          anchoColumna.value,
                      )
                    : null,
        };
    }),
);

/** Los días que se rotulan: los que entren sin pisarse. */
const etiquetas = computed(() => {
    const cuantas = Math.max(2, Math.floor(areaAncho.value / 56));
    const salto = Math.ceil(props.dias.length / cuantas);
    const ultimo = props.dias.length - 1;

    return columnas.value
        .filter(
            ({ n }) =>
                (n % salto === 0 && ultimo - n >= salto / 2) || n === ultimo,
        )
        .map((c) => ({
            clave: c.fecha,
            x: c.centro,
            texto: diaCorto.format(aFecha(c.fecha)),
            anclaje: c.n === 0 ? 'start' : c.n === ultimo ? 'end' : 'middle',
        }));
});

const activo = ref<number | null>(null);

const detalle = computed(() => {
    if (activo.value === null) return null;
    const dia = props.dias[activo.value];

    return dia ? { ...dia, texto: diaLargo.format(aFecha(dia.fecha)) } : null;
});

/** El puntero apunta a un día, no a un píxel. */
function seguir(evento: PointerEvent) {
    if (props.dias.length === 0) return;
    const caja = (
        evento.currentTarget as SVGSVGElement
    ).getBoundingClientRect();
    const enLienzo = evento.clientX - caja.left - MARGEN.izquierda;

    activo.value = Math.max(
        0,
        Math.min(props.dias.length - 1, Math.floor(enLienzo / paso.value)),
    );
}

const plural = (n: number, uno: string, varios: string) =>
    `${n} ${n === 1 ? uno : varios}`;
</script>

<template>
    <figure ref="contenedor" class="flex flex-col gap-3">
        <svg
            :width="ancho"
            :height="ALTO"
            class="touch-pan-y"
            role="img"
            :aria-label="`Usuarios que usaron la app cada día, de los últimos ${dias.length} días.`"
            @pointermove="seguir"
            @pointerleave="activo = null"
        >
            <g class="text-muted-foreground">
                <line
                    v-for="m in marcas"
                    :key="m.valor"
                    :x1="MARGEN.izquierda"
                    :x2="ancho - MARGEN.derecha"
                    :y1="m.y"
                    :y2="m.y"
                    stroke="currentColor"
                    stroke-width="1"
                    :opacity="m.valor === 0 ? 0.35 : 0.18"
                />
                <text
                    v-for="m in marcas"
                    :key="`t-${m.valor}`"
                    :x="MARGEN.izquierda - 8"
                    :y="m.y + 3.5"
                    text-anchor="end"
                    fill="currentColor"
                    class="text-[10px] tabular-nums"
                >
                    {{ m.valor }}
                </text>
                <text
                    v-for="e in etiquetas"
                    :key="e.clave"
                    :x="e.x"
                    :y="ALTO - 6"
                    :text-anchor="e.anclaje"
                    fill="currentColor"
                    class="text-[10px]"
                >
                    {{ e.texto }}
                </text>
            </g>

            <!-- El día señalado: una franja detrás de la columna. -->
            <rect
                v-if="activo !== null && columnas[activo]"
                :x="columnas[activo].centro - paso / 2"
                :y="MARGEN.arriba"
                :width="paso"
                :height="areaAlto"
                class="text-muted-foreground"
                fill="currentColor"
                opacity="0.1"
            />

            <template v-for="c in columnas" :key="c.fecha">
                <path
                    v-if="c.d"
                    :d="c.d"
                    fill="var(--tinte)"
                    :opacity="activo === null || activo === c.n ? 1 : 0.55"
                />
            </template>
        </svg>

        <!-- El detalle en texto abajo: en el celular un globo encima del dedo
             tapa justo lo que se quiere leer. -->
        <figcaption class="min-h-10 text-xs">
            <template v-if="detalle">
                <p class="font-medium first-letter:uppercase">
                    {{ detalle.texto }}
                </p>
                <p class="text-muted-foreground mt-0.5">
                    <span class="text-foreground font-semibold tabular-nums">
                        {{ plural(detalle.usuarios, 'usuario', 'usuarios') }}
                    </span>
                    ·
                    {{
                        plural(
                            detalle.visitas,
                            'página vista',
                            'páginas vistas',
                        )
                    }}
                    ·
                    {{
                        plural(
                            detalle.acciones,
                            'cambio guardado',
                            'cambios guardados',
                        )
                    }}
                </p>
            </template>
            <p v-else class="text-muted-foreground">
                Pasá el mouse o tocá el gráfico para ver cada día.
            </p>
        </figcaption>
    </figure>
</template>
