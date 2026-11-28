<?php

use Illuminate\Support\Facades\Route;

// SPA: Vue Router maneja todas las rutas que no son /api
// Los archivos de /build que no existen dan 404 real (no la SPA), para detectar versiones viejas en caché.
Route::view('/{any?}', 'app')->where('any', '^(?!api|build/|storage/).*$');
