<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Clock } from '@lucide/vue';
import { computed } from 'vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { logout, pendiente } from '@/routes';

defineOptions({
    layout: {
        title: 'Tu cuenta está esperando aprobación',
        description:
            'Ya quedó creada. Para poder usar la app, el administrador tiene que habilitarla.',
    },
});

const page = usePage();
const email = computed(() => page.props.auth?.user?.email ?? '');
</script>

<template>
    <Head title="Cuenta pendiente de aprobación" />

    <div class="flex flex-col items-center gap-6 text-center">
        <Clock class="text-muted-foreground size-10" aria-hidden="true" />

        <p class="text-muted-foreground text-sm">
            Entraste como
            <span class="text-foreground font-medium">{{ email }}</span
            >. Cuando el administrador apruebe tu cuenta, vas a poder entrar con
            este mismo usuario. Si ya te avisaron que está aprobada, probá de
            nuevo.
        </p>

        <Button as-child variant="secondary">
            <Link :href="pendiente()">Ya me aprobaron, entrar</Link>
        </Button>

        <TextLink :href="logout()" as="button" class="text-sm">
            Cerrar sesión
        </TextLink>
    </div>
</template>
