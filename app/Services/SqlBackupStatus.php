<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use PDO;
use Throwable;

/**
 * Lecture seule de la base de l'application « Sauvegardes SQL Server »
 * (sauvegardes-sql/), pour l'afficher dans l'intranet. Mêmes règles d'état
 * que son tableau de bord : en cours, échec, jamais, en retard, OK.
 */
class SqlBackupStatus
{
    /**
     * @return array{installed: bool, error: string|null, plans: list<array<string, mixed>>, executions: list<array<string, mixed>>, disk: array{free: float|null, total: float|null}}
     */
    public function report(): array
    {
        $path = (string) config('services.sauvegardes_sql.base');
        $empty = ['installed' => false, 'error' => null, 'plans' => [], 'executions' => [], 'disk' => $this->disk()];

        if ($path === '' || ! is_file($path)) {
            return $empty;
        }

        try {
            $pdo = new PDO('sqlite:'.$path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 5000');

            $plans = $pdo->query('SELECT p.*, s.nom AS serveur, s.hote FROM plans p JOIN serveurs s ON s.id = p.serveur_id ORDER BY s.nom, p.base')->fetchAll();
            $plans = array_map(fn (array $plan) => $plan + $this->planState($pdo, $plan), $plans);

            $executions = $pdo->query('SELECT serveur_nom, base, statut, debut, fin, taille, message, declenchee_par FROM executions ORDER BY id DESC LIMIT 30')->fetchAll();
        } catch (Throwable $e) {
            return ['error' => $e->getMessage(), 'installed' => true] + $empty;
        }

        return ['installed' => true, 'error' => null, 'plans' => $plans, 'executions' => $executions, 'disk' => $this->disk()];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{etat: string, dernier_ok: Carbon|null, derniere_taille: int|null, dernier_message: string|null}
     */
    private function planState(PDO $pdo, array $plan): array
    {
        $ok = $pdo->prepare("SELECT fin, taille FROM executions WHERE plan_id = ? AND statut = 'ok' ORDER BY id DESC LIMIT 1");
        $ok->execute([$plan['id']]);
        $lastOk = $ok->fetch() ?: null;

        $statuts = [];
        $message = null;
        if ($plan['dernier_lancement']) {
            $runs = $pdo->prepare('SELECT statut, message FROM executions WHERE plan_id = ? AND debut >= ? ORDER BY id');
            $runs->execute([$plan['id'], $plan['dernier_lancement']]);
            foreach ($runs->fetchAll() as $run) {
                $statuts[] = $run['statut'];
                if ($run['statut'] === 'erreur') {
                    $message = $run['message'];
                }
            }
        }

        $lastOkAt = $lastOk ? Carbon::parse($lastOk['fin']) : null;
        $etat = match (true) {
            in_array('en_cours', $statuts, true) => 'en_cours',
            in_array('erreur', $statuts, true) => 'erreur',
            $lastOkAt === null => 'jamais',
            $plan['actif'] && $lastOkAt->lt(now()->subHours((int) config('services.sauvegardes_sql.alerte_heures'))) => 'retard',
            default => 'ok',
        };

        return [
            'etat' => $etat,
            'dernier_ok' => $lastOkAt,
            'derniere_taille' => $lastOk['taille'] ?? null,
            'dernier_message' => $message,
        ];
    }

    /** @return array{free: float|null, total: float|null} */
    private function disk(): array
    {
        $dir = (string) config('services.sauvegardes_sql.dossier');

        return [
            'free' => $dir !== '' && is_dir($dir) ? (@disk_free_space($dir) ?: null) : null,
            'total' => $dir !== '' && is_dir($dir) ? (@disk_total_space($dir) ?: null) : null,
        ];
    }
}
