<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, UserCheck, UserX } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useInitials } from '@/composables/useInitials';
import rutasUsuarios from '@/routes/usuarios';

type Usuario = {
    id: number;
    nombre: string;
    email: string;
    avatar: string | null;
    es_admin: boolean;
    aprobado: boolean;
    aprobado_el: string | null;
    registrado_el: string | null;
    registrado_hace: string | null;
    con_google: boolean;
    email_verificado: boolean;
    /** La ficha de propietario que tiene o que lleva su email. */
    ficha: string | null;
};

defineProps<{
    pendientes: Usuario[];
    aprobados: Usuario[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Usuarios', href: rutasUsuarios.index() }],
    },
});

const { getInitials } = useInitials();

const procesando = ref<number | null>(null);

/** Lo que se está por confirmar: quitar el acceso o rechazar la cuenta. */
const confirmando = ref<{
    usuario: Usuario;
    accion: 'revocar' | 'rechazar';
} | null>(null);

function aprobar(u: Usuario) {
    router.post(
        rutasUsuarios.aprobar(u.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (procesando.value = u.id),
            onFinish: () => (procesando.value = null),
        },
    );
}

function confirmar() {
    if (!confirmando.value) return;
    const { usuario, accion } = confirmando.value;
    const opciones = {
        preserveScroll: true,
        onStart: () => (procesando.value = usuario.id),
        onFinish: () => {
            procesando.value = null;
            confirmando.value = null;
        },
    };

    if (accion === 'revocar') {
        router.post(rutasUsuarios.revocar(usuario.id).url, {}, opciones);
    } else {
        router.delete(rutasUsuarios.destroy(usuario.id).url, opciones);
    }
}

function comoEntra(u: Usuario): string {
    if (u.con_google) return 'Con Google';

    return u.email_verificado
        ? 'Con contraseña'
        : 'Con contraseña · email sin verificar';
}
</script>

<template>
    <Head title="Usuarios" />

    <div class="tinte-turquesa flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            titulo="Usuarios"
            descripcion="Quien se registra no puede usar la app hasta que lo apruebes. Una vez adentro, ve sólo las propiedades de su ficha de propietario."
        />

        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold tracking-tight">
                Esperando aprobación
                <span
                    v-if="pendientes.length"
                    class="text-muted-foreground font-normal"
                    >({{ pendientes.length }})</span
                >
            </h2>

            <EmptyState
                v-if="!pendientes.length"
                titulo="No hay cuentas esperando"
                descripcion="Cuando alguien se registre, va a aparecer acá y en el menú con un número."
                :icono="UserCheck"
            />

            <div v-else class="grid gap-3 lg:grid-cols-2">
                <article
                    v-for="u in pendientes"
                    :key="u.id"
                    class="tarjeta flex min-w-0 flex-col gap-3 rounded-xl border p-4"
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
                            <p class="truncate font-medium">{{ u.nombre }}</p>
                            <p class="text-muted-foreground truncate text-xs">
                                {{ u.email }}
                            </p>
                        </div>
                    </header>

                    <dl class="space-y-1 text-sm">
                        <div class="flex flex-wrap gap-x-2">
                            <dt class="text-muted-foreground">Se registró:</dt>
                            <dd>
                                {{ u.registrado_hace }}
                                <span class="text-muted-foreground"
                                    >({{ u.registrado_el }})</span
                                >
                            </dd>
                        </div>
                        <div class="flex flex-wrap gap-x-2">
                            <dt class="text-muted-foreground">Entra:</dt>
                            <dd>{{ comoEntra(u) }}</dd>
                        </div>
                        <div class="flex flex-wrap gap-x-2">
                            <dt class="text-muted-foreground">Ficha:</dt>
                            <dd v-if="u.ficha">
                                coincide con la de
                                <span class="font-medium">{{ u.ficha }}</span
                                >: al aprobarlo va a ver sus propiedades.
                            </dd>
                            <dd v-else class="text-muted-foreground">
                                ninguna con este email: aprobado, no va a ver
                                nada hasta que lo cargues como propietario.
                            </dd>
                        </div>
                    </dl>

                    <!-- Sin verificar, el email no prueba que la cuenta sea de esa
                         persona: si coincide con una ficha, vale avisarlo. -->
                    <p
                        v-if="u.ficha && !u.con_google && !u.email_verificado"
                        class="rounded-md bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300"
                    >
                        Ojo: se registró con contraseña y el email no está
                        verificado. Antes de aprobarlo, confirmá con
                        {{ u.ficha }} que la cuenta es suya.
                    </p>

                    <div class="mt-auto flex flex-wrap justify-end gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="procesando === u.id"
                            @click="
                                confirmando = { usuario: u, accion: 'rechazar' }
                            "
                        >
                            <UserX class="size-4" />
                            Rechazar
                        </Button>
                        <Button
                            size="sm"
                            :disabled="procesando === u.id"
                            @click="aprobar(u)"
                        >
                            <Check class="size-4" />
                            Aprobar
                        </Button>
                    </div>
                </article>
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold tracking-tight">Con acceso</h2>

            <ul class="tarjeta divide-y rounded-xl border">
                <li
                    v-for="u in aprobados"
                    :key="u.id"
                    class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <Avatar class="size-8 shrink-0 rounded-full">
                            <AvatarImage
                                v-if="u.avatar"
                                :src="u.avatar"
                                :alt="u.nombre"
                            />
                            <AvatarFallback class="rounded-full text-xs">
                                {{ getInitials(u.nombre) }}
                            </AvatarFallback>
                        </Avatar>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate text-sm font-medium">
                                    {{ u.nombre }}
                                </p>
                                <Badge v-if="u.es_admin" class="shrink-0"
                                    >Administrador</Badge
                                >
                            </div>
                            <p class="text-muted-foreground truncate text-xs">
                                {{ u.email }}
                                <template v-if="!u.es_admin">
                                    ·
                                    {{
                                        u.ficha
                                            ? `ficha de ${u.ficha}`
                                            : 'sin ficha de propietario'
                                    }}
                                </template>
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="!u.es_admin"
                        class="flex shrink-0 items-center justify-end gap-3"
                    >
                        <span
                            v-if="u.aprobado_el"
                            class="text-muted-foreground text-xs"
                        >
                            Aprobado el {{ u.aprobado_el }}
                        </span>
                        <Button
                            size="sm"
                            variant="ghost"
                            :disabled="procesando === u.id"
                            @click="
                                confirmando = { usuario: u, accion: 'revocar' }
                            "
                        >
                            Quitar acceso
                        </Button>
                    </div>
                </li>
            </ul>
        </section>
    </div>

    <Dialog
        :open="confirmando !== null"
        @update:open="(v) => !v && (confirmando = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {{
                        confirmando?.accion === 'revocar'
                            ? 'Quitar el acceso'
                            : 'Rechazar la cuenta'
                    }}
                </DialogTitle>
                <DialogDescription v-if="confirmando">
                    <template v-if="confirmando.accion === 'revocar'">
                        {{ confirmando.usuario.nombre }} no va a poder usar la
                        app: al entrar va a ver la pantalla de espera. No se
                        borra nada y le podés devolver el acceso cuando quieras.
                    </template>
                    <template v-else>
                        Se borra la cuenta de {{ confirmando.usuario.email }}.
                        Si vuelve a registrarse, aparece otra vez acá.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <DialogFooter>
                <Button variant="outline" @click="confirmando = null">
                    Cancelar
                </Button>
                <Button
                    variant="destructive"
                    :disabled="procesando !== null"
                    @click="confirmar"
                >
                    {{
                        confirmando?.accion === 'revocar'
                            ? 'Quitar acceso'
                            : 'Rechazar'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
