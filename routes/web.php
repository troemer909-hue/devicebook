<?php

use Illuminate\Support\Facades\Route;

// Single-Page-App: alle Nicht-API-Pfade liefern die Vue-Anwendung aus.
Route::view('/{any?}', 'app')->where('any', '^(?!api/|sanctum/|up$).*$');
