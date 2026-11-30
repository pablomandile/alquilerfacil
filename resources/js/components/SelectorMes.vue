<script setup lang="ts">
import { computed } from 'vue';

/* Elige mes y año por separado (el mes en letras), pero el valor viaja como
   fecha con día 1 (AAAA-MM-01), que es como lo guarda el backend. */
const modelo = defineModel<string>({ required: true });

defineProps<{
    id?: string;
    etiquetaAnio: string;
}>();

const meses = Array.from({ length: 12 }, (_, i) => {
    const nombre = new Date(2020, i, 1).toLocaleDateString('es-AR', {
        month: 'long',
    });
    return {
        value: i + 1,
        label: nombre.charAt(0).toUpperCase() + nombre.slice(1),
    };
});

const hoy = new Date();
const anioActual = hoy.getFullYear();

const mes = computed({
    get: () => Number(modelo.value.slice(5, 7)) || hoy.getMonth() + 1,
    set: (m: number) => (modelo.value = armar(anio.value, m)),
});

const anio = computed({
    get: () => Number(modelo.value.slice(0, 4)) || anioActual,
    set: (a: number) => (modelo.value = armar(a, mes.value)),
});

function armar(a: number, m: number): string {
    return `${a}-${String(m).padStart(2, '0')}-01`;
}

const anios = computed(() => {
    const lista: number[] = [];
    for (let a = anioActual + 1; a >= anioActual - 5; a--) lista.push(a);

    // Si se está editando un gasto de un año fuera del rango, se incluye igual.
    if (!lista.includes(anio.value)) {
        lista.push(anio.value);
        lista.sort((x, y) => y - x);
    }
    return lista;
});
</script>

<template>
    <div class="grid grid-cols-2 gap-2">
        <select
            :id="id"
            v-model.number="mes"
            class="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
        >
            <option v-for="m in meses" :key="m.value" :value="m.value">
                {{ m.label }}
            </option>
        </select>
        <select
            v-model.number="anio"
            :aria-label="etiquetaAnio"
            class="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
        >
            <option v-for="a in anios" :key="a" :value="a">
                {{ a }}
            </option>
        </select>
    </div>
</template>
