<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import SelectorTamanioTexto from '@/components/SelectorTamanioTexto.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Apariencia',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Apariencia" />

    <h1 class="sr-only">Apariencia</h1>

    <div class="space-y-10">
        <!-- Primero el tamaño de letra: es a lo que viene la mayoría de quien abre esta pantalla. -->
        <section class="space-y-6">
            <Heading
                variant="small"
                title="Tamaño de la letra"
                description="Se guarda en tu cuenta, así que se mantiene en cualquier dispositivo"
            />
            <SelectorTamanioTexto />
        </section>

        <section class="space-y-6">
            <Heading
                variant="small"
                title="Tema"
                description="Claro, oscuro o el que use tu dispositivo"
            />
            <AppearanceTabs />
        </section>
    </div>
</template>
