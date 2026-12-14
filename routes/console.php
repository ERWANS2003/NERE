<?php

use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Services\Monitor\MonitorHistory;
use App\Services\Monitor\MonitorPoller;
use App\Services\SystemHealth;
use App\Models\AppSetting;
use App\Services\TicketSlaService;
use App\Services\TimeOffReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Minishlink\WebPush\VAPID;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('intranet:check-ticket-slas', function (TicketSlaService $ticketSlaService) {
    $alertes = $ticketSlaService->checkDueAlerts();
    $this->info("{$alertes} alerte(s) SLA générée(s).");
})->purpose('Vérifier les délais SLA des tickets et notifier les équipes IT');

Artisan::command('intranet:remind-pending-time-off', function (TimeOffReminderService $reminderService) {
    $result = $reminderService->sendDueReminders();
    $this->info("{$result['sent']} rappel(s) de congé envoyé(s).");
    if ($result['unroutable'] > 0) {
        $this->warn("{$result['unroutable']} demande(s) n'ont aucun manager ou administrateur actif à notifier; voir les logs.");
    }
})->purpose('Rappeler les demandes de congé en attente depuis 48 heures');

Artisan::command('intranet:monitor-poll', function (MonitorPoller $poller) {
    $this->info($poller->poll().' capteur(s) vérifié(s).');
})->purpose('Vérifier les équipements supervisés (ping, ports, pages web)');

Artisan::command('intranet:monitor-rollup', function (MonitorHistory $history) {
    $this->info($history->rollup().' heure(s) consolidée(s).');
})->purpose('Consolider les mesures de supervision par heure et purger les anciennes');

Artisan::command('webpush:generate-vapid-keys', function () {
    $keys = VAPID::createVapidKeys();
    $this->line('WEB_PUSH_VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('WEB_PUSH_VAPID_PRIVATE_KEY='.$keys['privateKey']);
    $this->warn('Conservez la clé privée dans un gestionnaire de secrets; ne la versionnez jamais.');
})->purpose('Générer une paire de clés VAPID pour les notifications push navigateur');

Artisan::command('intranet:purge-chat', function () {
    $supprimes = ChatMessage::withTrashed()
        ->where('created_at', '<', now()->subMonths(ChatRoom::RETENTION_MONTHS))
        ->forceDelete();
    $this->info("{$supprimes} message(s) de chat supprimé(s).");
})->purpose('Supprimer les messages de chat de plus de 6 mois');

// Témoin affiché sur la page Santé du serveur de l'admin.
Schedule::call(fn () => Cache::forever(SystemHealth::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('sante-scheduler');
Schedule::command('intranet:alerte-sante')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('intranet:etat-sauvegarde-site')->hourlyAt(10)->withoutOverlapping();
Schedule::command('intranet:etat-veeam')->hourlyAt(15)->withoutOverlapping();
Schedule::command('intranet:monitor-poll')->everyMinute()->withoutOverlapping(5);
Schedule::command('intranet:monitor-rollup')->hourlyAt(2)->withoutOverlapping();

// Rappels des événements du calendrier prévus le lendemain, chaque jour à 7h.
Schedule::command('intranet:rappels-evenements')->dailyAt('07:00');
Schedule::command('intranet:check-ticket-slas')->everyMinute()->withoutOverlapping();
Schedule::command('intranet:purge-chat')->dailyAt('03:30');
Schedule::command('intranet:rappels-menus')->hourly()->withoutOverlapping();
Schedule::command('intranet:remind-pending-time-off')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('ldap:sync')
    ->everyMinute()
    ->when(static function (): bool {
        if (! config('ldap_integration.enabled') || ! Schema::hasTable('app_settings')) {
            return false;
        }

        $frequency = AppSetting::value('ldap_sync_frequency', 'manual');
        if ($frequency === 'hourly') {
            return now()->minute === 0;
        }

        $time = AppSetting::value('ldap_sync_time', '02:00') ?? '02:00';
        if (now()->format('H:i') !== $time) {
            return false;
        }

        if ($frequency === 'daily') {
            return true;
        }

        return $frequency === 'weekly'
            && now()->dayOfWeekIso === (int) AppSetting::value('ldap_sync_day', '1');
    })
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/ldap-sync.log'));
