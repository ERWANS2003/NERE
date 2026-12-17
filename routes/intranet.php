<?php

use App\Http\Controllers\Intranet\AnalyticsController;
use App\Http\Controllers\Intranet\AnnouncementController;
use App\Http\Controllers\Intranet\BackupRestoreController;
use App\Http\Controllers\Intranet\CalendarController;
use App\Http\Controllers\Intranet\ChatController;
use App\Http\Controllers\Intranet\ChatRoomController;
use App\Http\Controllers\Intranet\DashboardController;
use App\Http\Controllers\Intranet\DepartmentCalendarEventController;
use App\Http\Controllers\Intranet\DepartmentController as IntranetDepartmentController;
use App\Http\Controllers\Intranet\DepartmentServiceController;
use App\Http\Controllers\Intranet\DepartmentShowController;
use App\Http\Controllers\Intranet\DirectoryController;
use App\Http\Controllers\Intranet\FeedbackController;
use App\Http\Controllers\Intranet\FormController;
use App\Http\Controllers\Intranet\KnowledgeBaseController;
use App\Http\Controllers\Intranet\MonitorController;
use App\Http\Controllers\Intranet\MonitorBackupController;
use App\Http\Controllers\Intranet\MonitorExtrasController;
use App\Http\Controllers\Intranet\NotificationController;
use App\Http\Controllers\Intranet\PushSubscriptionController;
use App\Http\Controllers\Intranet\ResourceController;
use App\Http\Controllers\Intranet\SubmissionController;
use App\Http\Controllers\Intranet\TicketController;
use App\Http\Controllers\Intranet\TimeOffApprovalController;
use App\Http\Controllers\Intranet\TimeOffController;
use App\Http\Controllers\Intranet\TutorialController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Intranet Routes
|--------------------------------------------------------------------------
|
| Routes pour l'intranet NÉRÉ Mining.
| Toutes les routes sont protégées par auth et active.
|
*/

Route::middleware(['auth', 'active'])->prefix('intranet')->name('intranet.')->group(function () {

    // Dashboard (Accueil) — vue unique rendue par le contrôleur
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/tutoriel/terminer', [TutorialController::class, 'complete'])->name('tutorial.complete');
    Route::get('/aide', [TutorialController::class, 'help'])->name('help');
    Route::get('/aide/guides/{guide}', [TutorialController::class, 'guide'])->name('help.guide');

    // Départements — vitrine (vues maquette, basées sur le code du département)
    Route::prefix('departments')->name('departments.')->group(function () {

        Route::get('/', function () {
            return view('intranet.departments.index');
        })->name('index');

        // Gestion des départements : les chefs peuvent consulter l'ensemble et
        // modifier le leur; les actions globales sont réservées aux admins.
        Route::prefix('manage')->name('manage.')->group(function () {
            Route::get('/', [IntranetDepartmentController::class, 'index'])->name('index');
            Route::get('/create', [IntranetDepartmentController::class, 'create'])->name('create');
            Route::post('/', [IntranetDepartmentController::class, 'store'])->name('store');
            Route::middleware('module:forms')->group(function () {
                Route::get('/{department}/services', [DepartmentServiceController::class, 'index'])->name('services.index');
                Route::post('/{department}/services', [DepartmentServiceController::class, 'store'])->name('services.store');
                Route::put('/{department}/services/{service}', [DepartmentServiceController::class, 'update'])->name('services.update');
                Route::delete('/{department}/services/{service}', [DepartmentServiceController::class, 'destroy'])->name('services.destroy');
            });
            Route::get('/{department}', [IntranetDepartmentController::class, 'show'])->name('show');
            Route::get('/{department}/edit', [IntranetDepartmentController::class, 'edit'])->name('edit');
            Route::put('/{department}', [IntranetDepartmentController::class, 'update'])->name('update');
            Route::delete('/{department}', [IntranetDepartmentController::class, 'destroy'])->name('destroy');
        });

        // Vitrine détail par code (ex: /intranet/departments/it)
        Route::get('/{code}', DepartmentShowController::class)->name('show');
    });

    // Gestion des formulaires
    Route::prefix('forms')->name('forms.')->middleware('module:forms')->group(function () {
        Route::get('/', [FormController::class, 'index'])->name('index');
        Route::get('/create', [FormController::class, 'create'])->name('create');
        Route::post('/', [FormController::class, 'store'])->name('store');
        Route::get('/{form}', [FormController::class, 'show'])->name('show');
        Route::get('/{form}/edit', [FormController::class, 'edit'])->name('edit');
        Route::put('/{form}', [FormController::class, 'update'])->name('update');
        Route::delete('/{form}', [FormController::class, 'destroy'])->name('destroy');
    });

    // Gestion des soumissions de formulaires (= "Mes demandes")
    Route::prefix('submissions')->name('submissions.')->group(function () {
        Route::get('/traitement', [SubmissionController::class, 'queue'])->middleware('module:forms')->name('queue');
        Route::get('/', [SubmissionController::class, 'index'])->name('index');
        Route::post('/forms/{form}', [SubmissionController::class, 'store'])->middleware('module:forms')->name('store');
        Route::get('/{submission}', [SubmissionController::class, 'show'])->name('show');
        Route::post('/{submission}/take', [SubmissionController::class, 'take'])->middleware('module:forms')->name('take');
        Route::put('/{submission}', [SubmissionController::class, 'update'])->middleware('module:forms')->name('update');
        Route::delete('/{submission}', [SubmissionController::class, 'destroy'])->name('destroy');
    });

    // Support informatique
    Route::prefix('base-de-connaissances')->name('knowledge-base.')->middleware('module:knowledge_base')->group(function () {
        Route::get('/', [KnowledgeBaseController::class, 'index'])->name('index');
        Route::get('/create', [KnowledgeBaseController::class, 'create'])->name('create');
        Route::post('/', [KnowledgeBaseController::class, 'store'])->name('store');
        Route::get('/{article:slug}/edit', [KnowledgeBaseController::class, 'edit'])->name('edit');
        Route::put('/{article:slug}', [KnowledgeBaseController::class, 'update'])->name('update');
        Route::delete('/{article:slug}', [KnowledgeBaseController::class, 'destroy'])->name('destroy');
        Route::post('/{article:slug}/feedback', [KnowledgeBaseController::class, 'feedback'])->name('feedback');
        Route::get('/{article:slug}', [KnowledgeBaseController::class, 'show'])->name('show');
    });

    Route::prefix('tickets')->name('tickets.')->middleware('module:tickets')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/create', [TicketController::class, 'create'])->name('create');
        Route::post('/', [TicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
        Route::put('/{ticket}', [TicketController::class, 'update'])->name('update');
        Route::delete('/{ticket}', [TicketController::class, 'destroy'])->name('destroy');
        Route::post('/{ticket}/take', [TicketController::class, 'take'])->name('take');
        Route::post('/{ticket}/comments', [TicketController::class, 'comment'])->name('comments.store');
        Route::get('/attachments/{attachment}', [TicketController::class, 'download'])->name('attachments.download');
    });

    Route::prefix('supervision')->name('monitor.')->middleware('can:monitor')->group(function () {
        Route::get('/', [MonitorController::class, 'index'])->name('index');
        Route::get('/journal', [MonitorController::class, 'logs'])->name('logs');
        Route::delete('/journal', [MonitorController::class, 'destroyLogs'])->name('logs.destroy')->middleware('can:monitor.manage');
        Route::get('/etat.json', [MonitorController::class, 'statusJson'])->name('status');
        Route::get('/groupes/nouveau', [MonitorController::class, 'createGroup'])->name('groups.create')->middleware('can:monitor.manage');
        Route::post('/groupes', [MonitorController::class, 'storeGroup'])->name('groups.store')->middleware('can:monitor.manage');
        Route::get('/groupes/{group}', [MonitorController::class, 'editGroup'])->name('groups.edit')->middleware('can:monitor.manage');
        Route::put('/groupes/{group}', [MonitorController::class, 'updateGroup'])->name('groups.update')->middleware('can:monitor.manage');
        Route::delete('/groupes/{group}', [MonitorController::class, 'destroyGroup'])->name('groups.destroy')->middleware('can:monitor.manage');
        Route::get('/equipements/nouveau', [MonitorController::class, 'createDevice'])->name('devices.create')->middleware('can:monitor.manage');
        Route::post('/equipements', [MonitorController::class, 'storeDevice'])->name('devices.store')->middleware('can:monitor.manage');
        Route::get('/equipements/{device}', [MonitorController::class, 'showDevice'])->name('devices.show');
        Route::get('/equipements/{device}/fiche', [MonitorController::class, 'deviceSheet'])->name('devices.sheet');
        Route::get('/equipements/{device}/modifier', [MonitorController::class, 'editDevice'])->name('devices.edit')->middleware('can:monitor.manage');
        Route::put('/equipements/{device}', [MonitorController::class, 'updateDevice'])->name('devices.update')->middleware('can:monitor.manage');
        Route::delete('/equipements/{device}', [MonitorController::class, 'destroyDevice'])->name('devices.destroy')->middleware('can:monitor.manage');
        Route::post('/equipements/{device}/pause', [MonitorController::class, 'pauseDevice'])->name('devices.pause')->middleware('can:monitor.manage');
        Route::post('/equipements/{device}/capteurs', [MonitorController::class, 'storeSensor'])->name('sensors.store')->middleware('can:monitor.manage');
        Route::get('/capteurs/{sensor}', [MonitorController::class, 'showSensor'])->name('sensors.show');
        Route::put('/capteurs/{sensor}', [MonitorController::class, 'updateSensor'])->name('sensors.update')->middleware('can:monitor.manage');
        Route::delete('/capteurs/{sensor}', [MonitorController::class, 'destroySensor'])->name('sensors.destroy')->middleware('can:monitor.manage');
        Route::post('/capteurs/{sensor}/pause', [MonitorController::class, 'pauseSensor'])->name('sensors.pause')->middleware('can:monitor.manage');
        Route::post('/capteurs/{sensor}/verifier', [MonitorController::class, 'checkSensor'])->name('sensors.check')->middleware('can:monitor.manage');
        Route::post('/capteurs/{sensor}/prise-en-compte', [MonitorController::class, 'acknowledge'])->name('sensors.acknowledge')->middleware('can:monitor.manage');
        Route::post('/capteurs/{sensor}/ticket', [MonitorController::class, 'createTicket'])->name('sensors.ticket')->middleware('can:monitor.manage');
        Route::get('/cartes', [MonitorExtrasController::class, 'maps'])->name('maps');
        Route::post('/cartes', [MonitorExtrasController::class, 'storeMap'])->name('maps.store')->middleware('can:monitor.manage');
        Route::get('/cartes/{map}', [MonitorExtrasController::class, 'showMap'])->name('maps.show');
        Route::put('/cartes/{map}', [MonitorExtrasController::class, 'updateMap'])->name('maps.update')->middleware('can:monitor.manage');
        Route::delete('/cartes/{map}', [MonitorExtrasController::class, 'destroyMap'])->name('maps.destroy')->middleware('can:monitor.manage');
        Route::patch('/cartes/{map}/equipements/{device}', [MonitorExtrasController::class, 'moveMapItem'])->name('maps.items.move')->middleware('can:monitor.manage');
        Route::delete('/cartes/{map}/equipements/{device}', [MonitorExtrasController::class, 'removeMapItem'])->name('maps.items.destroy')->middleware('can:monitor.manage');
        Route::get('/cartes/{map}/ecran', [MonitorExtrasController::class, 'mapScreen'])->name('maps.screen');
        Route::get('/cartes/{map}/fond', [MonitorExtrasController::class, 'mapBackground'])->name('maps.background');
        Route::get('/rapports', [MonitorExtrasController::class, 'report'])->name('reports');
        Route::get('/sauvegardes', MonitorBackupController::class)->name('backups');
        Route::middleware(['can:backups.restore', 'password.confirm'])->where(['cible' => 'intranet|site'])->group(function () {
            Route::get('/sauvegardes/{cible}/restaurer', [BackupRestoreController::class, 'show'])->name('restore');
            Route::post('/sauvegardes/{cible}/restaurer', [BackupRestoreController::class, 'store'])->name('restore.store')->middleware('throttle:5,10');
            Route::delete('/sauvegardes/{cible}/restaurer', [BackupRestoreController::class, 'cancel'])->name('restore.cancel');
        });
        Route::get('/decouverte', [MonitorExtrasController::class, 'discovery'])->name('discovery');
        Route::post('/decouverte', [MonitorExtrasController::class, 'startDiscovery'])->name('discovery.store')->middleware('can:monitor.manage');
        Route::get('/decouverte/{discovery}', [MonitorExtrasController::class, 'showDiscovery'])->name('discovery.show');
        Route::post('/decouverte/{discovery}/import', [MonitorExtrasController::class, 'importDiscovery'])->name('discovery.import')->middleware('can:monitor.manage');
    });

    // Annuaire
    Route::get('/directory', [DirectoryController::class, 'index'])->name('directory');

    // Analytics
    Route::get('/analytics/export/pdf', [AnalyticsController::class, 'exportPdf'])->name('analytics.export.pdf');
    Route::get('/analytics/export/csv', [AnalyticsController::class, 'exportCsv'])->name('analytics.export.csv');
    Route::get('/analytics/export/json', [AnalyticsController::class, 'exportJson'])->name('analytics.export.json');
    Route::get('/analytics/export/xlsx', [AnalyticsController::class, 'exportXlsx'])->name('analytics.export.xlsx');
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');

    // Calendrier
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
    Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');
    Route::prefix('calendar/department-events')->name('calendar.department-events.')->group(function () {
        Route::get('/', [DepartmentCalendarEventController::class, 'index'])->name('index');
        Route::get('/create', [DepartmentCalendarEventController::class, 'create'])->name('create');
        Route::post('/', [DepartmentCalendarEventController::class, 'store'])->name('store');
        Route::get('/{event}/edit', [DepartmentCalendarEventController::class, 'edit'])->name('edit');
        Route::put('/{event}', [DepartmentCalendarEventController::class, 'update'])->name('update');
        Route::delete('/{event}', [DepartmentCalendarEventController::class, 'destroy'])->name('destroy');
    });

    // Annonces
    Route::prefix('announcements')->name('announcements.')->group(function () {
        Route::get('/', [AnnouncementController::class, 'index'])->name('index');
        Route::get('/create', [AnnouncementController::class, 'create'])->name('create');
        Route::post('/', [AnnouncementController::class, 'store'])->name('store');
        Route::get('/{announcement}', [AnnouncementController::class, 'show'])->name('show');
        Route::get('/{announcement}/piece-jointe', [AnnouncementController::class, 'attachment'])->name('attachment');
        Route::get('/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('edit');
        Route::put('/{announcement}', [AnnouncementController::class, 'update'])->name('update');
        Route::delete('/{announcement}', [AnnouncementController::class, 'destroy'])->name('destroy');
        Route::post('/{announcement}/marquer-lu', [AnnouncementController::class, 'markRead'])->name('mark-read');
    });

    // Ressources
    Route::middleware('module:resources')->group(function () {
        Route::get('/resources', [ResourceController::class, 'index'])->name('resources');
        Route::get('/resources/ajouter', [ResourceController::class, 'create'])->name('resources.create');
        Route::post('/resources', [ResourceController::class, 'store'])->name('resources.store');
        Route::get('/resources/{resource}', [ResourceController::class, 'show'])->name('resources.show');
        Route::get('/resources/{resource}/download', [ResourceController::class, 'download'])->name('resources.download');
        Route::post('/resources/{resource}/favori', [ResourceController::class, 'toggleFavorite'])->name('resources.favorite');
        Route::delete('/resources/{resource}', [ResourceController::class, 'destroy'])->name('resources.destroy');
    });

    Route::prefix('chat')->name('chat.')->middleware('module:chat')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('/salons/nouveau', [ChatRoomController::class, 'create'])->name('rooms.create');
        Route::post('/salons', [ChatRoomController::class, 'store'])->name('rooms.store');
        Route::get('/salons/{room}/modifier', [ChatRoomController::class, 'edit'])->name('rooms.edit');
        Route::put('/salons/{room}', [ChatRoomController::class, 'update'])->name('rooms.update');
        Route::delete('/salons/{room}', [ChatRoomController::class, 'destroy'])->name('rooms.destroy');
        Route::put('/messages/{message}', [ChatController::class, 'update'])->name('messages.update');
        Route::delete('/messages/{message}', [ChatController::class, 'destroy'])->name('messages.destroy');
        Route::get('/{room}', [ChatController::class, 'show'])->name('show');
        Route::get('/{room}/nouveaux', [ChatController::class, 'poll'])->name('poll');
        Route::post('/{room}/messages', [ChatController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
    });

    // Notifications (centre + marquage)
    Route::get('/avis', [FeedbackController::class, 'create'])->name('feedback.create');
    Route::post('/avis', [FeedbackController::class, 'store'])->middleware('throttle:10,60')->name('feedback.store');

    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/tout-lu', [NotificationController::class, 'markAllRead'])->name('mark-all-read');
        Route::post('/{notification}/lu', [NotificationController::class, 'markRead'])->name('mark-read');
        Route::delete('/', [NotificationController::class, 'destroyAll'])->name('destroy-all');
        Route::delete('/{notification}', [NotificationController::class, 'destroy'])->name('destroy');
        Route::get('/push/vapid-public-key', [PushSubscriptionController::class, 'publicKey'])->name('push.public-key');
        Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
        Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');
    });

    // Congés (Time Off)
    Route::prefix('time-off')->name('time-off.')->middleware('module:time_off')->group(function () {
        Route::get('/', [TimeOffController::class, 'index'])->name('index');
        Route::get('/demande', [TimeOffController::class, 'create'])->name('create');
        Route::post('/', [TimeOffController::class, 'store'])->name('store');
        Route::post('/{timeOffRequest}/annuler', [TimeOffController::class, 'cancel'])->name('cancel');

        // Approbation (manager / super-admin)
        Route::get('/approbations', [TimeOffApprovalController::class, 'index'])->name('approvals');
        Route::put('/approbations/{timeOffRequest}', [TimeOffApprovalController::class, 'update'])->name('approvals.update');
    });

});
