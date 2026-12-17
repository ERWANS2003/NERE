<?php

use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Intranet\MyPayslipController;
use App\Http\Controllers\Menu\CampaignController;
use App\Http\Controllers\Menu\GuestController;
use App\Http\Controllers\Menu\MenuExportController;
use App\Http\Controllers\Menu\RegistrationController;
use App\Http\Controllers\Payroll\PeriodController as PayrollPeriodController;
use App\Http\Controllers\Payroll\ProfileController as PayrollProfileController;
use App\Http\Controllers\Payroll\RubricController as PayrollRubricController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\VeeamReportController;
use App\Http\Controllers\WebsiteBackupReportController;
use App\Http\Controllers\WebsiteRestoreController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Route d'accueil - redirige vers le tableau de bord
Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('intranet.dashboard')
        : redirect()->route('login');
})->name('racine');

// État de la sauvegarde du site web, envoyé par OUA-NM-WEBSITE (jeton partagé, sans session).
Route::post('/api/sauvegarde-site/etat', WebsiteBackupReportController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:30,1')
    ->name('api.website-backup');

// Restauration du site web : OUA-NM-WEBSITE envoie ses archives et vient chercher la demande (jeton partagé).
Route::post('/api/sauvegarde-site/restauration', WebsiteRestoreController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:30,1')
    ->name('api.website-restore');

// État des jobs Veeam, envoyé par OUA-NM-SQL (jeton partagé, sans session).
Route::post('/api/veeam/etat', VeeamReportController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:30,1')
    ->name('api.veeam');

// Routes d'authentification avec Breeze
// Les routes canoniques sont definies dans routes/auth.php pour eviter les collisions
// de noms de route avec /connexion et /deconnexion.
Route::middleware('guest')->group(function () {
    // Compatibilite historique: ancien chemin /login redirige vers la page de connexion
    Route::get('/login', [AuthenticatedSessionController::class, 'create']);
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);

    // Redirection de l'ancienne URL
    Route::get('/connexion', function () {
        return redirect()->route('login');
    });
});

// Routes protegees du portail, du profil et de la recherche
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/accueil', HomeController::class)->name('accueil');

    Route::get('/departements/{code}', [DepartmentController::class, 'show'])
        ->where('code', '[A-Z0-9]{2,16}')
        ->name('departement.show');

    // Compatibilite historique: alias /logout sans redeclarer le nom de route global
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy']);

    // Profil utilisateur (alias profile.edit pour les vues intranet, profil.* pour les vues profil)
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profil.edit');
    Route::get('/profil/apercu', [ProfileController::class, 'show'])->name('profil.show');
    Route::patch('/profil', [ProfileController::class, 'update'])->name('profil.update');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    // Anciennes URL conservees pour les liens historiques et les collaborateurs.
    Route::get('/mon-compte', [ProfileController::class, 'edit']);
    Route::patch('/mon-compte', [ProfileController::class, 'update']);

    // API de recherche globale (consommée par le modal Cmd+K, session web)
    Route::get('/api/search/data', [SearchController::class, 'data'])->name('api.search.data');
});

// Import intranet routes
require __DIR__.'/intranet.php';

// Import auth routes
require __DIR__.'/auth.php';

// Import admin routes
require __DIR__.'/admin.php';

Route::middleware(['auth', 'active'])
    ->prefix('menu')
    ->name('menu.')
    ->group(function (): void {
        Route::get('/', [RegistrationController::class, 'index'])->name('portal');

        Route::middleware('menu.manager')->prefix('gestion')->name('manager.')->group(function (): void {
            Route::get('/', [CampaignController::class, 'index'])->name('campaigns');
            Route::get('/creer', [CampaignController::class, 'create'])->name('create');
            Route::post('/', [CampaignController::class, 'store'])->name('store');
            Route::get('/campagnes/{campaign}/modifier', [CampaignController::class, 'edit'])->name('edit');
            Route::put('/campagnes/{campaign}', [CampaignController::class, 'update'])->name('update');
            Route::post('/campagnes/{campaign}/publier', [CampaignController::class, 'publish'])->name('publish');
            Route::post('/campagnes/{campaign}/cloturer', [CampaignController::class, 'close'])->name('close');
            Route::post('/campagnes/{campaign}/rouvrir', [CampaignController::class, 'reopen'])->name('reopen');
            Route::post('/campagnes/{campaign}/rappel', [CampaignController::class, 'sendReminder'])->name('reminder');
            Route::post('/campagnes/{campaign}/rappel/{user}', [CampaignController::class, 'remindOne'])->name('reminder.one');
            Route::post('/campagnes/{campaign}/avertir-incomplets', [CampaignController::class, 'warnIncomplete'])->name('warn-incomplete');
            Route::delete('/campagnes/{campaign}', [CampaignController::class, 'destroy'])->name('destroy');
            Route::get('/campagnes/{campaign}/suivi', [CampaignController::class, 'tracking'])->name('tracking');
            Route::get('/campagnes/{campaign}/exporter', MenuExportController::class)->name('export');
            Route::get('/personnes', [GuestController::class, 'index'])->name('guests');
            Route::post('/personnes', [GuestController::class, 'store'])->name('guests.store');
            Route::put('/personnes/{guest}', [GuestController::class, 'update'])->name('guests.update');
            Route::delete('/personnes/{guest}', [GuestController::class, 'destroy'])->name('guests.destroy');
            Route::get('/campagnes/{campaign}/personnes/{guest}', [GuestController::class, 'editChoices'])->name('guests.choices');
            Route::post('/campagnes/{campaign}/personnes/{guest}', [GuestController::class, 'storeChoices'])->name('guests.choices.store');
        });

        Route::get('/{campaign:link_token}', [RegistrationController::class, 'show'])->name('registration.show');
        Route::post('/{campaign:link_token}', [RegistrationController::class, 'store'])->name('registration.store');
        Route::get('/{campaign:link_token}/telecharger', [RegistrationController::class, 'download'])->name('registration.download');
    });

Route::middleware(['auth', 'active'])->prefix('intranet')->group(function (): void {
    Route::middleware('module:payroll,admins')->group(function (): void {
        Route::get('/mes-bulletins', [MyPayslipController::class, 'index'])->name('intranet.payslips.index');
        Route::get('/mes-bulletins/{payslip}', [MyPayslipController::class, 'download'])->name('intranet.payslips.download');
    });

    Route::middleware(['module:payroll,admins', 'payroll.manager'])->prefix('paie')->name('payroll.')->group(function (): void {
        Route::get('/', [PayrollPeriodController::class, 'index'])->name('index');
        Route::post('/periodes', [PayrollPeriodController::class, 'store'])->name('periods.store');
        Route::get('/periodes/{period}', [PayrollPeriodController::class, 'show'])->name('periods.show');
        Route::post('/periodes/{period}/calculer', [PayrollPeriodController::class, 'calculate'])->name('periods.calculate');
        Route::post('/periodes/{period}/cloturer', [PayrollPeriodController::class, 'close'])->name('periods.close');
        Route::delete('/periodes/{period}', [PayrollPeriodController::class, 'destroy'])->name('periods.destroy');
        Route::get('/periodes/{period}/bulletins', [PayrollPeriodController::class, 'batch'])->name('periods.batch');
        Route::get('/periodes/{period}/livre', [PayrollPeriodController::class, 'ledger'])->name('periods.ledger');
        Route::get('/periodes/{period}/salaries/{user}', [PayrollPeriodController::class, 'employee'])->name('periods.employee');
        Route::put('/periodes/{period}/salaries/{user}', [PayrollPeriodController::class, 'updateEntry'])->name('periods.entry');
        Route::post('/periodes/{period}/salaries/{user}/variables', [PayrollPeriodController::class, 'storeVariable'])->name('periods.variables.store');
        Route::delete('/periodes/{period}/variables/{variable}', [PayrollPeriodController::class, 'destroyVariable'])->name('periods.variables.destroy');
        Route::get('/bulletins/{payslip}', [PayrollPeriodController::class, 'payslip'])->name('payslips.show');

        Route::get('/rubriques', [PayrollRubricController::class, 'index'])->name('rubrics.index');
        Route::get('/rubriques/nouvelle', [PayrollRubricController::class, 'create'])->name('rubrics.create');
        Route::post('/rubriques', [PayrollRubricController::class, 'store'])->name('rubrics.store');
        Route::get('/rubriques/{rubric}', [PayrollRubricController::class, 'edit'])->name('rubrics.edit');
        Route::put('/rubriques/{rubric}', [PayrollRubricController::class, 'update'])->name('rubrics.update');
        Route::delete('/rubriques/{rubric}', [PayrollRubricController::class, 'destroy'])->name('rubrics.destroy');
        Route::put('/parametres', [PayrollRubricController::class, 'settings'])->name('settings');

        Route::get('/salaries', [PayrollProfileController::class, 'index'])->name('profiles.index');
        Route::get('/salaries/{user}', [PayrollProfileController::class, 'edit'])->name('profiles.edit');
        Route::put('/salaries/{user}', [PayrollProfileController::class, 'update'])->name('profiles.update');
    });
});
