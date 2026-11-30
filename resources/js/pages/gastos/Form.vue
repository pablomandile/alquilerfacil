<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Download, Eye, FileText, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import SelectorMes from '@/components/SelectorMes.vue';
import VisorArchivo, {
    type ArchivoVisible,
} from '@/components/VisorArchivo.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { tamano } from '@/lib/formato';
import rutasGastos from '@/routes/gastos';
import rutasGastosDocumentos from '@/routes/gastos/documentos';

type Opcion = { value: string; label: string };

type GastoDelContrato = {
    categoria: string;
    descripcion: string | null;
    a_cargo_de: string;
    tipo: string;
    concepto: string;
    a_cargo_de_label: string;
};

type Documento = {
    id: number;
    tipo: string;
    tipo_label: string;
    nombre: string;
    tamano: number;
    mime: string;
    fecha: string | null;
};

const props = defineProps<{
    propiedades: Array<{ id: number; alias: string }>;
    contratos: Array<{
        id: number;
        property_id: number;
        label: string;
        gastos: GastoDelContrato[];
    }>;
    tipos: Opcion[];
    categorias: Opcion[];
    aCargoDe: Opcion[];
    gasto?: {
        id: number;
        property_id: number;
        contract_id: number | null;
        tipo: string;
        categoria: string;
        descripcion: string | null;
        periodo: string;
        mes_pago: string;
        monto: string;
        vencimiento: string | null;
        a_cargo_de: string;
        pagado: boolean;
        fecha_pago: string | null;
        notas: string | null;
        documentos: Documento[];
    };
}>();

const editando = computed(() => props.gasto !== undefined);

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Gastos', href: rutasGastos.index() }],
    },
});

/* Primer día de un mes, contado desde el actual (0 = este, -1 = el anterior),
   en hora local: con toISOString la última noche del mes ya sería el próximo. */
function primeroDelMes(desplazamiento: number): string {
    const d = new Date();
    d.setDate(1);
    d.setMonth(d.getMonth() + desplazamiento);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
}

const form = useForm<{
    property_id: number | null;
    contract_id: number | null;
    tipo: string;
    categoria: string;
    descripcion: string;
    periodo: string;
    mes_pago: string;
    monto: string;
    vencimiento: string;
    a_cargo_de: string;
    pagado: boolean;
    fecha_pago: string;
    notas: string;
    factura: File | null;
    comprobante: File | null;
}>({
    property_id: props.gasto?.property_id ?? null,
    contract_id: props.gasto?.contract_id ?? null,
    tipo: props.gasto?.tipo ?? 'servicio',
    categoria: props.gasto?.categoria ?? 'luz',
    descripcion: props.gasto?.descripcion ?? '',
    // Lo habitual: la factura del mes pasado se le cobra al inquilino en este.
    periodo: props.gasto?.periodo ?? primeroDelMes(-1),
    mes_pago: props.gasto?.mes_pago ?? primeroDelMes(0),
    monto: props.gasto?.monto ?? '',
    vencimiento: props.gasto?.vencimiento ?? '',
    a_cargo_de: props.gasto?.a_cargo_de ?? 'inquilino',
    pagado: props.gasto?.pagado ?? false,
    fecha_pago: props.gasto?.fecha_pago ?? '',
    notas: props.gasto?.notas ?? '',
    factura: null,
    comprobante: null,
});

function elegirArchivo(campo: 'factura' | 'comprobante', evento: Event) {
    form[campo] = (evento.target as HTMLInputElement).files?.[0] ?? null;
}

const visor = ref<ArchivoVisible | null>(null);

function verDocumento(d: Documento) {
    visor.value = {
        nombre: d.nombre,
        mime: d.mime,
        verUrl: rutasGastosDocumentos.show(d.id).url,
        descargarUrl: rutasGastosDocumentos.show(d.id, {
            query: { descarga: 1 },
        }).url,
    };
}

function borrarGasto() {
    if (!props.gasto) return;
    if (!window.confirm('Se borra el gasto con sus comprobantes. ¿Seguro?')) {
        return;
    }
    router.delete(rutasGastos.destroy(props.gasto.id).url);
}

function borrarDocumento(id: number) {
    router.delete(rutasGastosDocumentos.destroy(id).url, {
        preserveScroll: true,
    });
}

const contratosDeLaPropiedad = computed(() =>
    props.contratos.filter((c) => c.property_id === form.property_id),
);

/* Gastos que el contrato dice que incluye: se ofrecen como atajo y deciden
   quién paga cuando se elige su categoría. */
const gastosDelContrato = computed<GastoDelContrato[]>(
    () => props.contratos.find((c) => c.id === form.contract_id)?.gastos ?? [],
);

// Sólo si la categoría identifica un único gasto del contrato: con dos de la
// misma categoría no hay forma de saber cuál es.
function gastoDelContratoPara(categoria: string): GastoDelContrato | null {
    const coinciden = gastosDelContrato.value.filter(
        (g) => g.categoria === categoria,
    );
    return coinciden.length === 1 ? coinciden[0] : null;
}

function usarGastoDelContrato(g: GastoDelContrato) {
    form.categoria = g.categoria;
    form.tipo = g.tipo;
    form.descripcion = g.descripcion ?? '';
    form.a_cargo_de = g.a_cargo_de;
}

function esGastoElegido(g: GastoDelContrato): boolean {
    return (
        form.categoria === g.categoria &&
        form.descripcion === (g.descripcion ?? '') &&
        form.a_cargo_de === g.a_cargo_de
    );
}

function aplicarContratoALaCategoria() {
    const g = gastoDelContratoPara(form.categoria);
    if (!g) return;
    form.a_cargo_de = g.a_cargo_de;
    if (!form.descripcion) form.descripcion = g.descripcion ?? '';
}

/* Al elegir la propiedad de un gasto nuevo, se asocia sola a su contrato
   activo si hay uno solo. */
watch(
    () => form.property_id,
    () => {
        if (editando.value) return;
        const contratos = contratosDeLaPropiedad.value;
        if (contratos.length === 1) form.contract_id = contratos[0].id;
        else if (!contratos.some((c) => c.id === form.contract_id))
            form.contract_id = null;
    },
);

watch(
    () => form.contract_id,
    () => {
        if (!editando.value) aplicarContratoALaCategoria();
    },
);

watch(
    () => form.categoria,
    () => {
        if (!editando.value) aplicarContratoALaCategoria();
    },
);

/* Sin regla del contrato, los gastos extraordinarios e impuestos normalmente
   los soportan los dueños; los servicios, el inquilino. Se sugiere al cambiar
   el tipo, sin imponerlo. */
watch(
    () => form.tipo,
    (tipo) => {
        if (editando.value) return;
        if (gastosDelContrato.value.some((g) => g.categoria === form.categoria))
            return;
        form.a_cargo_de = ['extraordinario', 'impuesto'].includes(tipo)
            ? 'propietarios'
            : 'inquilino';
    },
);

function enviar() {
    if (editando.value && props.gasto) {
        // PUT con multipart no funciona (PHP no llena $_FILES): se manda POST
        // con _method spoofeado, que Inertia no hace solo.
        form.transform((datos) => ({ ...datos, _method: 'put' })).post(
            rutasGastos.update(props.gasto.id).url,
        );
        return;
    }

    form.post(rutasGastos.store().url);
}
</script>

<template>
    <Head :title="editando ? 'Editar gasto' : 'Nuevo gasto'" />

    <div class="tinte-rosa flex flex-1 flex-col gap-6 p-4">
        <PageHeader :titulo="editando ? 'Editar gasto' : 'Nuevo gasto'" />

        <form
            class="grid w-full max-w-2xl grid-cols-1 gap-6"
            @submit.prevent="enviar"
        >
            <section
                class="tarjeta grid grid-cols-1 gap-4 rounded-xl border p-4 sm:grid-cols-2"
            >
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="property_id">Propiedad</Label>
                    <select
                        id="property_id"
                        v-model="form.property_id"
                        class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                        required
                    >
                        <option :value="null" disabled>Elegí una</option>
                        <option
                            v-for="p in propiedades"
                            :key="p.id"
                            :value="p.id"
                        >
                            {{ p.alias }}
                        </option>
                    </select>
                    <InputError :message="form.errors.property_id" />
                </div>

                <div
                    v-if="gastosDelContrato.length"
                    class="grid gap-2 sm:col-span-2"
                >
                    <p class="text-muted-foreground text-xs">
                        Gastos del contrato
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="(g, i) in gastosDelContrato"
                            :key="i"
                            type="button"
                            class="cursor-pointer rounded-full border px-3 py-1 text-xs transition-colors"
                            :class="
                                esGastoElegido(g)
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'hover:bg-muted'
                            "
                            @click="usarGastoDelContrato(g)"
                        >
                            {{ g.concepto }}
                            <span class="opacity-70">
                                · {{ g.a_cargo_de_label }}
                            </span>
                        </button>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="tipo">Tipo</Label>
                    <select
                        id="tipo"
                        v-model="form.tipo"
                        class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option
                            v-for="t in tipos"
                            :key="t.value"
                            :value="t.value"
                        >
                            {{ t.label }}
                        </option>
                    </select>
                </div>

                <div class="grid gap-2">
                    <Label for="categoria">Categoría</Label>
                    <select
                        id="categoria"
                        v-model="form.categoria"
                        class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option
                            v-for="c in categorias"
                            :key="c.value"
                            :value="c.value"
                        >
                            {{ c.label }}
                        </option>
                    </select>
                </div>

                <div class="grid gap-2 sm:col-span-2">
                    <Label for="descripcion">Descripción</Label>
                    <Input
                        id="descripcion"
                        v-model="form.descripcion"
                        placeholder="Edesur, cambio del termotanque…"
                    />
                </div>
            </section>

            <section
                class="tarjeta grid grid-cols-1 gap-4 rounded-xl border p-4 sm:grid-cols-2"
            >
                <div class="grid gap-2">
                    <Label for="monto">Monto</Label>
                    <Input
                        id="monto"
                        v-model="form.monto"
                        type="number"
                        step="0.01"
                        min="0"
                        class="tabular-nums"
                        required
                    />
                    <InputError :message="form.errors.monto" />
                </div>

                <div class="grid gap-2">
                    <Label for="periodo-mes">Período</Label>
                    <SelectorMes
                        id="periodo-mes"
                        v-model="form.periodo"
                        etiqueta-anio="Año del período"
                    />
                    <p class="text-muted-foreground text-xs">
                        El mes al que corresponde el gasto.
                    </p>
                    <InputError :message="form.errors.periodo" />
                </div>

                <div class="grid gap-2">
                    <Label for="mes-pago-mes">Mes de pago</Label>
                    <SelectorMes
                        id="mes-pago-mes"
                        v-model="form.mes_pago"
                        etiqueta-anio="Año del mes de pago"
                    />
                    <p class="text-muted-foreground text-xs">
                        El mes en que va en el aviso al inquilino.
                    </p>
                    <InputError :message="form.errors.mes_pago" />
                </div>

                <div class="grid gap-2">
                    <Label for="vencimiento">Vencimiento</Label>
                    <Input
                        id="vencimiento"
                        v-model="form.vencimiento"
                        type="date"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="a_cargo_de">A cargo de</Label>
                    <select
                        id="a_cargo_de"
                        v-model="form.a_cargo_de"
                        class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option
                            v-for="a in aCargoDe"
                            :key="a.value"
                            :value="a.value"
                        >
                            {{ a.label }}
                        </option>
                    </select>
                    <p
                        v-if="form.a_cargo_de === 'propietarios'"
                        class="text-xs text-emerald-600 dark:text-emerald-400"
                    >
                        Se va a repartir entre los dueños según su porcentaje.
                    </p>
                    <p
                        v-else-if="form.a_cargo_de === 'mitades'"
                        class="text-xs text-emerald-600 dark:text-emerald-400"
                    >
                        La mitad la paga el inquilino; la otra mitad se reparte
                        entre los dueños según su porcentaje.
                    </p>
                </div>

                <div
                    v-if="contratosDeLaPropiedad.length"
                    class="grid gap-2 sm:col-span-2"
                >
                    <Label for="contract_id">Contrato (opcional)</Label>
                    <select
                        id="contract_id"
                        v-model="form.contract_id"
                        class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                    >
                        <option :value="null">Sin asociar</option>
                        <option
                            v-for="c in contratosDeLaPropiedad"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.label }}
                        </option>
                    </select>
                </div>
            </section>

            <section class="tarjeta grid gap-4 rounded-xl border p-4">
                <div class="flex items-center gap-2">
                    <Checkbox id="pagado" v-model="form.pagado" />
                    <Label for="pagado" class="cursor-pointer">
                        Ya está pagado
                    </Label>
                </div>

                <div v-if="form.pagado" class="grid max-w-xs gap-2">
                    <Label for="fecha_pago">Fecha de pago</Label>
                    <Input
                        id="fecha_pago"
                        v-model="form.fecha_pago"
                        type="date"
                    />
                </div>
            </section>

            <!-- Comprobantes: la factura / expensa del período y el pago -->
            <section class="tarjeta grid gap-4 rounded-xl border p-4">
                <h2 class="text-sm font-medium">Comprobantes</h2>

                <!-- Adjuntos ya cargados (sólo al editar) -->
                <ul
                    v-if="gasto?.documentos.length"
                    class="min-w-0 divide-y rounded-lg border"
                >
                    <li
                        v-for="d in gasto.documentos"
                        :key="d.id"
                        class="flex items-center gap-3 px-3 py-2"
                    >
                        <FileText
                            class="text-muted-foreground size-4 shrink-0"
                        />
                        <button
                            type="button"
                            class="min-w-0 flex-1 cursor-pointer text-left"
                            @click="verDocumento(d)"
                        >
                            <p class="text-sm font-medium">
                                {{ d.tipo_label }}
                            </p>
                            <p class="text-muted-foreground text-xs break-all">
                                {{ d.nombre }}
                            </p>
                            <p class="text-muted-foreground text-xs">
                                {{ tamano(d.tamano) }}
                                <span v-if="d.fecha"> · {{ d.fecha }}</span>
                            </p>
                        </button>
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground shrink-0 cursor-pointer"
                            @click="verDocumento(d)"
                        >
                            <Eye class="size-4" />
                            <span class="sr-only">Ver</span>
                        </button>
                        <a
                            :href="
                                rutasGastosDocumentos.show(d.id, {
                                    query: { descarga: 1 },
                                }).url
                            "
                            class="text-muted-foreground hover:text-foreground shrink-0"
                        >
                            <Download class="size-4" />
                            <span class="sr-only">Descargar</span>
                        </a>
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground shrink-0 cursor-pointer"
                            @click="borrarDocumento(d.id)"
                        >
                            <Trash2 class="size-4" />
                            <span class="sr-only">Eliminar</span>
                        </button>
                    </li>
                </ul>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid min-w-0 gap-2">
                        <Label for="factura">Factura / expensa</Label>
                        <input
                            id="factura"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                            class="file:bg-secondary w-full text-sm file:mr-3 file:rounded-md file:border-0 file:px-3 file:py-1.5 file:text-sm file:font-medium"
                            @change="elegirArchivo('factura', $event)"
                        />
                        <InputError :message="form.errors.factura" />
                    </div>
                    <div class="grid min-w-0 gap-2">
                        <Label for="comprobante">Comprobante de pago</Label>
                        <input
                            id="comprobante"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"
                            class="file:bg-secondary w-full text-sm file:mr-3 file:rounded-md file:border-0 file:px-3 file:py-1.5 file:text-sm file:font-medium"
                            @change="elegirArchivo('comprobante', $event)"
                        />
                        <InputError :message="form.errors.comprobante" />
                    </div>
                </div>
                <p class="text-muted-foreground text-xs">
                    PDF, imágenes o Word. Hasta 10 MB cada uno.
                </p>
            </section>

            <div class="grid gap-2">
                <Label for="notas">Notas</Label>
                <textarea
                    id="notas"
                    v-model="form.notas"
                    rows="3"
                    class="border-input bg-background rounded-md border px-3 py-2 text-sm"
                />
            </div>

            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">
                    {{ editando ? 'Guardar cambios' : 'Cargar gasto' }}
                </Button>
                <Button as-child variant="outline" type="button">
                    <Link :href="rutasGastos.index()">Cancelar</Link>
                </Button>
                <!-- Sólo si está impago (el original, no lo que se esté
                     tildando ahora): uno pagado hay que desmarcarlo antes. -->
                <Button
                    v-if="gasto && !gasto.pagado"
                    type="button"
                    variant="ghost"
                    class="text-muted-foreground ml-auto"
                    @click="borrarGasto"
                >
                    <Trash2 class="size-4" />
                    Eliminar
                </Button>
            </div>
        </form>
    </div>

    <VisorArchivo v-model:archivo="visor" />
</template>
