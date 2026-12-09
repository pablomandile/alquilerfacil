<?php

use App\Http\Controllers\AdminThreadAttachmentController;
use App\Http\Controllers\AdminThreadController;
use App\Http\Controllers\AdminThreadEntryController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractDocumentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseDocumentController;
use App\Http\Controllers\IndiceController;
use App\Http\Controllers\LiquidacionController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyDocumentController;
use App\Http\Controllers\RentAdjustmentController;
use App\Http\Controllers\RentChargeController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TenantMessageController;
use App\Http\Controllers\UsoController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Es una app de gestión interna: no hay nada que mostrarle a un visitante. La
 * landing de ejemplo de Laravel se reemplaza por una redirección al panel (o al
 * login, si no hay sesión).
 */
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))
    ->name('home');

/*
 * Login con Google (OAuth2). Fuera del grupo 'auth' porque son justamente las
 * rutas para entrar. El usuario se busca o se crea en el callback.
 */
Route::controller(GoogleController::class)->group(function () {
    Route::get('auth/google/redirect', 'redirect')->name('google.redirect');
    Route::get('auth/google/callback', 'callback')->name('google.callback');
});

/*
 * Facturas y comprobantes que se le pasan al inquilino por WhatsApp. Sin login:
 * los protege la firma del enlace, que además vence.
 */
Route::get('compartido/gastos/{document}', [ExpenseDocumentController::class, 'compartido'])
    ->whereNumber('document')->middleware(['signed', 'throttle:60,1'])->name('gastos.documentos.compartido');

/*
 * Pantalla de espera de una cuenta recién registrada, hasta que el admin la
 * aprueba (middleware `aprobado`). Si ya está aprobada, al panel.
 */
Route::get('pendiente', fn () => request()->user()?->estaAprobado()
    ? redirect()->route('dashboard')
    : Inertia::render('auth/Pendiente'))
    ->middleware('auth')->name('pendiente');

Route::middleware(['auth', 'verified', 'aprobado'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    /*
    |----------------------------------------------------------------------
    | Escritura de estructura: sólo el administrador
    |----------------------------------------------------------------------
    |
    | Va primero para que /propiedades/create no lo capture el {property}
    | de la ruta de detalle. El alta/baja de propiedades, quién es dueño y
    | con qué %, los índices y el recálculo global de ajustes son del admin.
    */
    Route::middleware('admin')->group(function () {
        Route::resource('propiedades', PropertyController::class)
            ->parameters(['propiedades' => 'property'])
            ->except(['index', 'show']);

        Route::resource('propietarios', OwnerController::class)
            ->parameters(['propietarios' => 'owner'])
            ->except(['index', 'show']);

        Route::post('ajustes/recalcular', [RentAdjustmentController::class, 'recalcular'])
            ->name('ajustes.recalcular');

        Route::post('indices/sincronizar', [IndiceController::class, 'sincronizar'])
            ->name('indices.sincronizar');

        // Estadísticas de uso por usuario: quién entra, cuánto y a qué.
        Route::get('uso', UsoController::class)->name('uso.index');

        // Cuentas: aprobar a quien se registra, quitarle el acceso o rechazarlo.
        Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::post('usuarios/{user}/aprobar', [UsuarioController::class, 'aprobar'])
            ->whereNumber('user')->name('usuarios.aprobar');
        Route::post('usuarios/{user}/revocar', [UsuarioController::class, 'revocar'])
            ->whereNumber('user')->name('usuarios.revocar');
        Route::delete('usuarios/{user}', [UsuarioController::class, 'destroy'])
            ->whereNumber('user')->name('usuarios.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Gestión: el admin y los copropietarios de la propiedad
    |----------------------------------------------------------------------
    |
    | La autorización fina la hacen las policies en cada controlador
    | (ExpensePolicy, ContractPolicy, ...): un propietario sólo puede sobre
    | las propiedades donde figura como dueño.
    */
    Route::resource('contratos', ContractController::class)
        ->parameters(['contratos' => 'contract'])
        ->except(['index', 'show']);

    // Documentos del contrato: el contrato firmado, la garantía, el pagaré, etc.
    Route::post('contratos/{contract}/documentos', [ContractDocumentController::class, 'store'])
        ->name('documentos.store');
    Route::get('documentos/{document}', [ContractDocumentController::class, 'show'])
        ->name('documentos.show');
    Route::delete('documentos/{document}', [ContractDocumentController::class, 'destroy'])
        ->name('documentos.destroy');

    // Aviso mensual al inquilino (alquiler + gastos): marcarlo enviado o
    // volverlo a pendiente.
    Route::patch('propiedades/{property}/mensaje-inquilino', [TenantMessageController::class, 'update'])
        ->whereNumber('property')->name('mensaje-inquilino.actualizar');

    // Documentos de la propiedad: la escritura, el reglamento de copropiedad,
    // planos, impuestos, etc. Mismo criterio de permisos que el contrato.
    Route::post('propiedades/{property}/documentos', [PropertyDocumentController::class, 'store'])
        ->whereNumber('property')->name('propiedades.documentos.store');
    Route::get('propiedades/documentos/{document}', [PropertyDocumentController::class, 'show'])
        ->whereNumber('document')->name('propiedades.documentos.show');
    Route::delete('propiedades/documentos/{document}', [PropertyDocumentController::class, 'destroy'])
        ->whereNumber('document')->name('propiedades.documentos.destroy');

    // Seguimiento con la administración del inmueble: temas (reclamos, problemas,
    // consultas) con entradas fechadas y adjuntos.
    Route::post('propiedades/{property}/administracion', [AdminThreadController::class, 'store'])
        ->whereNumber('property')->name('administracion.temas.store');
    Route::patch('propiedades/administracion/{thread}', [AdminThreadController::class, 'update'])
        ->whereNumber('thread')->name('administracion.temas.update');
    Route::delete('propiedades/administracion/{thread}', [AdminThreadController::class, 'destroy'])
        ->whereNumber('thread')->name('administracion.temas.destroy');
    Route::post('propiedades/administracion/{thread}/entradas', [AdminThreadEntryController::class, 'store'])
        ->whereNumber('thread')->name('administracion.entradas.store');
    // Va con archivos: el form lo manda como POST con `_method=PATCH`.
    Route::patch('propiedades/administracion/entradas/{entry}', [AdminThreadEntryController::class, 'update'])
        ->whereNumber('entry')->name('administracion.entradas.update');
    Route::delete('propiedades/administracion/entradas/{entry}', [AdminThreadEntryController::class, 'destroy'])
        ->whereNumber('entry')->name('administracion.entradas.destroy');
    Route::get('propiedades/administracion/adjuntos/{attachment}', [AdminThreadAttachmentController::class, 'show'])
        ->whereNumber('attachment')->name('administracion.adjuntos.show');
    Route::delete('propiedades/administracion/adjuntos/{attachment}', [AdminThreadAttachmentController::class, 'destroy'])
        ->whereNumber('attachment')->name('administracion.adjuntos.destroy');

    Route::resource('gastos', ExpenseController::class)
        ->parameters(['gastos' => 'expense'])
        ->except(['index', 'show']);

    // Documentos del gasto: la factura / expensa del período y el comprobante de
    // pago. Se suben junto con el gasto; acá sólo se ven y se borran.
    Route::get('gastos/documentos/{document}', [ExpenseDocumentController::class, 'show'])
        ->whereNumber('document')->name('gastos.documentos.show');
    Route::delete('gastos/documentos/{document}', [ExpenseDocumentController::class, 'destroy'])
        ->whereNumber('document')->name('gastos.documentos.destroy');

    Route::resource('inquilinos', TenantController::class)
        ->parameters(['inquilinos' => 'tenant'])
        ->except(['index', 'show']);

    // Ajustes: la app propone, el dueño decide.
    Route::post('ajustes/{adjustment}/aplicar', [RentAdjustmentController::class, 'aplicar'])
        ->name('ajustes.aplicar');
    Route::post('ajustes/{adjustment}/rechazar', [RentAdjustmentController::class, 'rechazar'])
        ->name('ajustes.rechazar');
    // Corregir el importe de un ajuste ya aplicado (típico: se olvidó de
    // redondear). Sólo el último de cada contrato: es el que fija el alquiler.
    Route::patch('ajustes/{adjustment}', [RentAdjustmentController::class, 'actualizar'])
        ->whereNumber('adjustment')->name('ajustes.actualizar');

    // Cobranzas
    Route::post('cobranzas/generar', [RentChargeController::class, 'generar'])
        ->name('cobranzas.generar');
    Route::delete('cobranzas/{charge}', [RentChargeController::class, 'destroy'])
        ->name('cobranzas.destroy');
    Route::post('cobranzas/{charge}/pagos', [PaymentController::class, 'store'])
        ->name('pagos.store');
    Route::delete('pagos/{payment}', [PaymentController::class, 'destroy'])
        ->name('pagos.destroy');
    Route::get('pagos/{payment}/comprobante', [PaymentController::class, 'comprobante'])
        ->whereNumber('payment')->name('pagos.comprobante');

    /*
    |----------------------------------------------------------------------
    | Lectura: el administrador ve todo, cada propietario sólo lo suyo
    |----------------------------------------------------------------------
    */
    Route::get('propiedades', [PropertyController::class, 'index'])->name('propiedades.index');
    Route::get('propiedades/{property}', [PropertyController::class, 'show'])
        ->whereNumber('property')->name('propiedades.show');

    Route::get('propietarios', [OwnerController::class, 'index'])->name('propietarios.index');
    Route::get('inquilinos', [TenantController::class, 'index'])->name('inquilinos.index');

    Route::get('contratos', [ContractController::class, 'index'])->name('contratos.index');
    Route::get('contratos/{contract}', [ContractController::class, 'show'])
        ->whereNumber('contract')->name('contratos.show');

    Route::get('gastos', [ExpenseController::class, 'index'])->name('gastos.index');
    Route::get('ajustes', [RentAdjustmentController::class, 'index'])->name('ajustes.index');
    Route::get('cobranzas', [RentChargeController::class, 'index'])->name('cobranzas.index');
    Route::get('liquidaciones', [LiquidacionController::class, 'index'])->name('liquidaciones.index');
    Route::get('indices', [IndiceController::class, 'index'])->name('indices.index');
});

require __DIR__.'/settings.php';
