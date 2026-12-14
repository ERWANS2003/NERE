<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Vérifications techniques affichées sur la page « Santé du serveur » et
 * utilisées par l'alerte envoyée aux administrateurs (intranet:alerte-sante).
 */
class SystemHealth
{
    public const SCHEDULER_HEARTBEAT_KEY = 'sante:scheduler-last-run';

    public const BACKUP_STATUS_FILE = 'sauvegarde-statut.json';

    /** Écrit par intranet:etat-sauvegarde-site. */
    public const WEBSITE_BACKUP_STATUS_FILE = 'sauvegarde-site-statut.json';

    /** Envoyé par OUA-NM-SQL (VeeamReportController) ou relevé par intranet:etat-veeam. */
    public const VEEAM_STATUS_FILE = 'veeam-statut.json';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function report(): array
    {
        $schedulerLastRun = Cache::get(self::SCHEDULER_HEARTBEAT_KEY);
        $schedulerLastRun = $schedulerLastRun ? Carbon::parse($schedulerLastRun) : null;

        $oldestJob = DB::table('jobs')->min('created_at');
        $oldestJob = $oldestJob ? Carbon::createFromTimestamp($oldestJob) : null;
        $failedTotal = DB::table('failed_jobs')->count();

        $backupFile = storage_path('app/'.self::BACKUP_STATUS_FILE);
        $backup = is_file($backupFile) ? json_decode((string) file_get_contents($backupFile), true) : null;

        $siteFile = storage_path('app/'.self::WEBSITE_BACKUP_STATUS_FILE);
        $site = is_file($siteFile) ? json_decode((string) file_get_contents($siteFile), true) : null;

        $veeamFile = storage_path('app/'.self::VEEAM_STATUS_FILE);
        $veeam = is_file($veeamFile) ? json_decode((string) file_get_contents($veeamFile), true) : null;
        $veeamConfigured = filled(config('services.veeam.jeton'))
            || (filled(config('services.veeam.url')) && filled(config('services.veeam.utilisateur')));

        $diskFree = @disk_free_space(base_path());
        $diskTotal = @disk_total_space(base_path());

        $ldapError = AppSetting::value('ldap_last_sync_error');

        $sql = app(SqlBackupStatus::class)->report();
        $sqlFailing = collect($sql['plans'])->where('actif', 1)->whereIn('etat', ['erreur', 'retard'])->count();

        return [
            'scheduler' => [
                'last_run' => $schedulerLastRun,
                'ok' => $schedulerLastRun !== null && $schedulerLastRun->gt(now()->subMinutes(5)),
            ],
            'queue' => [
                'pending' => DB::table('jobs')->count(),
                'oldest' => $oldestJob,
                'failed_total' => $failedTotal,
                'ok' => $failedTotal === 0 && ($oldestJob === null || $oldestJob->gt(now()->subMinutes(10))),
            ],
            'ldap' => [
                'enabled' => (bool) config('ldap_integration.enabled'),
                'frequency' => AppSetting::value('ldap_sync_frequency', 'manual'),
                'last_sync' => AppSetting::value('ldap_last_sync_at'),
                'last_error' => $ldapError,
                'ok' => ! config('ldap_integration.enabled') || blank($ldapError),
            ],
            'backup' => [
                'status' => $backup,
                'ok' => isset($backup['ok'], $backup['date'])
                    && $backup['ok'] === true
                    && Carbon::parse($backup['date'])->gt(now()->subHours(36)),
            ],
            // Pas d'alerte tant qu'aucune copie du site n'est jamais arrivée (copie croisée pas encore active).
            'website_backup' => [
                'status' => $site,
                'ok' => ($site['source'] ?? null) === 'site'
                    // État envoyé par le site : sauvegarde de moins de 36 h et tâche sans erreur.
                    ? ! empty($site['date']) && Carbon::parse($site['date'])->gt(now()->subHours(36)) && (int) ($site['tache_resultat'] ?? 0) === 0
                    : empty($site['date']) || Carbon::parse($site['date'])->gt(now()->subHours(36)),
            ],
            // Pas d'alerte tant que le compte Veeam n'est pas configuré.
            'veeam' => [
                'configured' => $veeamConfigured,
                'status' => $veeam,
                'alerts' => $veeam ? self::veeamAlerts($veeam['jobs'] ?? []) : [],
                // En attente du premier envoi : pas d'alerte ; ensuite, un état de plus de 3 h en déclenche une.
                'ok' => ! $veeamConfigured || $veeam === null || (empty($veeam['erreur'])
                    && Carbon::parse($veeam['verifie_le'])->gt(now()->subHours(3))
                    && self::veeamAlerts($veeam['jobs'] ?? []) === []),
            ],
            'sql_backups' => [
                'installed' => $sql['installed'],
                'failing' => $sqlFailing,
                'ok' => $sql['error'] === null && $sqlFailing === 0,
            ],
            'disk' => [
                'free' => $diskFree ?: null,
                'total' => $diskTotal ?: null,
                'ok' => $diskFree && $diskTotal ? $diskFree / $diskTotal > 0.10 : true,
            ],
        ];
    }

    /**
     * Problèmes en cours, par clé de vérification.
     *
     * @param  array<string, array<string, mixed>>|null  $report
     * @return array<string, string>
     */
    public function problems(?array $report = null): array
    {
        $report ??= $this->report();
        $labels = [
            'scheduler' => 'Les tâches planifiées ne tournent plus.',
            'queue' => 'Des envois sont en échec ou bloqués dans la file d’attente.',
            'ldap' => 'La dernière synchronisation Active Directory a échoué.',
            'backup' => 'Aucune sauvegarde réussie depuis plus de 36 h.',
            'website_backup' => 'Aucune sauvegarde du site web reçue depuis plus de 36 h.',
            'veeam' => 'Des jobs Veeam sont en échec ou en retard, ou Veeam ne répond plus.',
            'sql_backups' => 'Des sauvegardes SQL Server sont en échec ou en retard.',
            'disk' => 'Moins de 10 % d’espace disque libre.',
        ];

        return collect($labels)
            ->filter(fn (string $label, string $key) => ! $report[$key]['ok'])
            ->all();
    }

    /**
     * Jobs Veeam actifs en échec, ou planifiés sans passage depuis le délai d'alerte.
     *
     * @param  array<int, array<string, mixed>>  $jobs
     * @return array<string, string> nom du job => raison
     */
    public static function veeamAlerts(array $jobs): array
    {
        $limite = now()->subHours((int) config('services.veeam.alerte_heures', 36));

        return collect($jobs)
            ->reject(fn (array $job) => $job['statut'] === 'Disabled')
            ->mapWithKeys(fn (array $job) => [$job['nom'] => match (true) {
                $job['resultat'] === 'Failed' => 'échec',
                (! empty($job['prochain']) || ! empty($job['planifie'])) && (empty($job['dernier']) || Carbon::parse($job['dernier'])->lt($limite)) => 'en retard',
                default => null,
            }])
            ->filter()
            ->all();
    }
}
