<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Building2,
    FileText,
    LayoutGrid,
    Receipt,
    TrendingUp,
    Users,
    UserCheck,
    UserSquare,
    Wallet,
    PieChart,
} from '@lucide/vue';
import { computed, onUnmounted } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import InstallAppButton from '@/components/InstallAppButton.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import rutasAjustes from '@/routes/ajustes';
import rutasCobranzas from '@/routes/cobranzas';
import rutasContratos from '@/routes/contratos';
import rutasGastos from '@/routes/gastos';
import rutasIndices from '@/routes/indices';
import rutasInquilinos from '@/routes/inquilinos';
import rutasLiquidaciones from '@/routes/liquidaciones';
import rutasPropiedades from '@/routes/propiedades';
import rutasPropietarios from '@/routes/propietarios';
import rutasUso from '@/routes/uso';
import rutasUsuarios from '@/routes/usuarios';
import type { NavItem } from '@/types';

const page = usePage();
const esAdmin = computed(() => page.props.auth?.esAdmin ?? false);
const puedeGestionar = computed(() => page.props.auth?.puedeGestionar ?? false);
const usuariosPendientes = computed(
    () => page.props.auth?.usuariosPendientes ?? 0,
);

/* En mobile el menú es un Sheet que se abre por encima de la página. Inertia
   navega sin recargar el documento, así que nada lo cierra solo: sin esto,
   elegir un ítem deja el menú tapando la pantalla nueva. Sólo en mobile: en
   escritorio la sidebar es fija y cerrarla sería quedarse sin menú. `navigate`
   y no `start`, para no cerrarlo antes de que la navegación haya llegado. */
const { isMobile, setOpenMobile } = useSidebar();

onUnmounted(
    router.on('navigate', () => {
        if (isMobile.value) {
            setOpenMobile(false);
        }
    }),
);

const gestion: NavItem[] = [
    { title: 'Panel', href: dashboard(), icon: LayoutGrid },
    { title: 'Propiedades', href: rutasPropiedades.index(), icon: Building2 },
    { title: 'Contratos', href: rutasContratos.index(), icon: FileText },
    { title: 'Ajustes', href: rutasAjustes.index(), icon: TrendingUp },
];

const dinero: NavItem[] = [
    { title: 'Cobranzas', href: rutasCobranzas.index(), icon: Wallet },
    { title: 'Gastos', href: rutasGastos.index(), icon: Receipt },
    {
        title: 'Liquidaciones',
        href: rutasLiquidaciones.index(),
        icon: PieChart,
    },
];

// Propietarios lo ve cualquiera (se ve a sí mismo). Inquilinos, quien gestiona
// alguna propiedad (los necesita para armar un contrato). Índices, las cuentas
// (con el número de las que esperan aprobación) y el uso de la app, sólo el admin.
const referencia = computed<NavItem[]>(() => [
    { title: 'Propietarios', href: rutasPropietarios.index(), icon: Users },
    ...(puedeGestionar.value
        ? [
              {
                  title: 'Inquilinos',
                  href: rutasInquilinos.index(),
                  icon: UserSquare,
              },
          ]
        : []),
    ...(esAdmin.value
        ? [
              {
                  title: 'Índices',
                  href: rutasIndices.index(),
                  icon: TrendingUp,
              },
              {
                  title: 'Usuarios',
                  href: rutasUsuarios.index(),
                  icon: UserCheck,
                  badge: usuariosPendientes.value,
              },
              {
                  title: 'Uso de la app',
                  href: rutasUso.index(),
                  icon: Activity,
              },
          ]
        : []),
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="gestion" titulo="Gestión" />
            <NavMain :items="dinero" titulo="Dinero" />
            <NavMain :items="referencia" titulo="Datos" />
        </SidebarContent>

        <SidebarFooter>
            <InstallAppButton />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
