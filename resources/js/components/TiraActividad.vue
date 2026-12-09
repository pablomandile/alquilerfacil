<script setup lang="ts">
import { computed } from 'vue';
import {
    ESCALONES_ACTIVIDAD as ESCALONES,
    tonoActividad,
} from '@/lib/actividad';

const props = defineProps<{
    /** Cuánto hizo (páginas + cambios) cada día del período, en orden. */
    valores: number[];
    /** La fecha del primer día, 'Y-m-d'. */
    desde: string;
    nombre: string;
    /** El techo de la escala. Se pasa el mismo a todas las tiras de la
     *  pantalla, para que un tono quiera decir lo mismo en cada persona. */
    maximo?: number;
}>();

/* Secuencial de un solo tono, el de la vista: más oscuro es más uso. Cuatro
   escalones contra el máximo que se pase (o el propio). Un día sin uso queda en el gris de fondo, no en el tono claro: «no
   entró» tiene que distinguirse de «entró poco». */

const maximo = computed(() => Math.max(1, props.maximo ?? 0, ...props.valores));

const diaFmt = new Intl.DateTimeFormat('es-AR', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});

const celdas = computed(() => {
    const [anio, mes, dia] = props.desde.split('-').map(Number);

    return props.valores.map((valor, n) => {
        const fecha = new Date(anio, mes - 1, dia + n);
        const escalon =
            valor === 0
                ? null
                : ESCALONES[
                      Math.min(
                          ESCALONES.length - 1,
                          Math.ceil((valor / maximo.value) * ESCALONES.length) -
                              1,
                      )
                  ];

        return {
            n,
            titulo: `${diaFmt.format(fecha)}: ${valor === 0 ? 'no la usó' : `${valor} ${valor === 1 ? 'movimiento' : 'movimientos'}`}`,
            fondo: escalon === null ? undefined : tonoActividad(escalon),
        };
    });
});

const diasConUso = computed(() => props.valores.filter((v) => v > 0).length);
</script>

<template>
    <div
        class="flex h-5 gap-px"
        role="img"
        :aria-label="`${nombre} usó la app ${diasConUso} de los últimos ${valores.length} días.`"
    >
        <span
            v-for="c in celdas"
            :key="c.n"
            :title="c.titulo"
            class="bg-muted min-w-0 flex-1 rounded-[2px]"
            :style="c.fondo ? { background: c.fondo } : undefined"
        />
    </div>
</template>
