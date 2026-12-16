<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EfficiencyCalculationController;
use App\Http\Controllers\Api\EfficiencyHistoryController;
use App\Http\Controllers\Api\ProductReferenceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\StatisticsController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Routes publiques (tentatives limitées : voir le limiteur "login" dans AppServiceProvider)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Routes protégées
Route::middleware(['auth:sanctum', 'active', 'password.current'])->group(function () {

    // Auth
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Profil : tout utilisateur actif gère son propre compte
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword']);

    // Calcul d'efficience
    Route::post('/efficiency-calculations', [EfficiencyCalculationController::class, 'store'])
        ->middleware('role_or_permission:admin|calculate own efficiency|calculate efficiency');

    // Historique des calculs
    Route::get('/efficiency-histories', [EfficiencyHistoryController::class, 'index'])
        ->middleware('role_or_permission:admin|view own histories|view all histories');

    Route::get('/exports/efficiency.pdf', [\App\Http\Controllers\Api\EfficiencyExportController::class, 'pdf'])
        ->middleware('role_or_permission:admin|view all histories|view own histories');

    Route::get('/exports/efficiency.xlsx', [\App\Http\Controllers\Api\EfficiencyExportController::class, 'xlsx'])
        ->middleware('role_or_permission:admin|view all histories|view own histories');

    Route::get('/efficiency-histories/{efficiency_history}', [EfficiencyHistoryController::class, 'show'])
        ->middleware('role_or_permission:admin|view own histories|view all histories');

    // Statistiques
    Route::get('/statistics/global', [StatisticsController::class, 'globalStats'])
        ->middleware('role_or_permission:admin|view own statistics|view global statistics');

    Route::get('/statistics/teams-comparison', [StatisticsController::class, 'teamsComparison'])
        ->middleware('role_or_permission:admin|view own statistics|view global statistics');

    Route::get('/statistics/alerts', [StatisticsController::class, 'alerts'])
        ->middleware('role_or_permission:admin|view global statistics');

    Route::get('/statistics/teams/{team}', [StatisticsController::class, 'teamStats'])
        ->middleware('role_or_permission:admin|view own statistics|view global statistics');

    // Options de références (sélection) pour admin et shift leader
    Route::get('/reference-options', [ProductReferenceController::class, 'searchOptions'])
        ->middleware('role_or_permission:admin|calculate own efficiency|calculate efficiency');

    // Administration uniquement
    Route::middleware('role:admin')->group(function () {

        // Utilisateurs
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
        Route::patch('/users/{user}/password', [UserController::class, 'updatePassword']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        // Journal des actions sensibles
        Route::get('/audit-logs', [\App\Http\Controllers\Api\AuditLogController::class, 'index']);

        // Équipes
        Route::apiResource('teams', TeamController::class);

        // Références produit
        Route::apiResource('product-references', ProductReferenceController::class);

        // Import Excel / CSV des références (aperçu puis enregistrement)
        Route::post('/product-references/import/preview', [\App\Http\Controllers\Api\ProductReferenceImportController::class, 'preview']);
        Route::post('/product-references/import', [\App\Http\Controllers\Api\ProductReferenceImportController::class, 'store']);

        // Suppression de l'historique par équipe et période
        Route::delete('/efficiency-histories', [EfficiencyHistoryController::class, 'destroyByTeams']);
    });
});
