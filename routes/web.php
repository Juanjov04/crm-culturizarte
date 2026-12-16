<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DocenteController;
use App\Http\Controllers\Web\IndicadoresController;
use App\Http\Controllers\Web\InstitucionController;
use App\Http\Controllers\Web\InventarioController;
use App\Http\Controllers\Web\ProductoController;
use App\Http\Controllers\Web\UsuarioController;
use App\Http\Controllers\Web\VisitaController;
use Illuminate\Support\Facades\Route;

// Portada de un libro: pública para que la app móvil la muestre (solo la imagen).
Route::get('portadas/{producto}', [ProductoController::class, 'portada'])->name('productos.portada');

// La raíz lleva al acceso del portal CRM; si ya hay sesión, el middleware "guest" envía al dashboard.
Route::redirect('/', '/login');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

// Sprint 3: gestión del directorio B2B (solo gerente).
Route::middleware(['auth', 'verified', 'role:Gerente'])->group(function () {
    Route::resource('instituciones', InstitucionController::class)
        ->parameters(['instituciones' => 'institucion']);
    Route::resource('docentes', DocenteController::class);

    // Sprint 5: catálogo de textos y asignación de muestras a asesores.
    Route::resource('productos', ProductoController::class)->except(['show', 'destroy']);
    Route::post('inventario/asignaciones', [InventarioController::class, 'store'])->name('inventario.store');

    // Cuentas del CRM: el gerente las crea con correo, contraseña y rol.
    Route::resource('usuarios', UsuarioController::class)->except(['show']);
});

// Sprint 7 (RF-04): indicadores, solo Administrador y Gerente.
Route::middleware(['auth', 'verified', 'role:Gerente|Administrador'])->prefix('indicadores')->name('indicadores.')->group(function () {
    Route::get('/', [IndicadoresController::class, 'index'])->name('index');
    Route::get('imprimir', [IndicadoresController::class, 'imprimir'])->name('imprimir');
    Route::get('exportar/{tipo}', [IndicadoresController::class, 'exportar'])
        ->whereIn('tipo', ['visitas', 'colegios', 'muestras'])
        ->name('exportar');
});

Route::middleware(['auth', 'verified', 'role:Gerente|Asesor'])->group(function () {
    Route::resource('visitas', VisitaController::class)->only(['create', 'store']);
    // Observación del jurado (TITA2): agendar citas y cancelarlas.
    Route::get('visitas/agendar', [VisitaController::class, 'agendar'])->name('visitas.agendar');
    Route::post('visitas/{visita}/cancelar', [VisitaController::class, 'cancelar'])->name('visitas.cancelar');

    // Sprint 5: inventario de muestras (el asesor ve el suyo; el gerente, el de todos).
    Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
});

// Va después del registro de visitas para que "visitas/create" no se tome como {visita}.
// Sprint 4: visitas comerciales (gerente y administrador auditan todas, asesor ve las suyas).
Route::middleware(['auth', 'verified', 'role:Gerente|Asesor|Administrador'])->group(function () {
    Route::resource('visitas', VisitaController::class)->only(['index', 'show']);
});

require __DIR__.'/auth.php';
