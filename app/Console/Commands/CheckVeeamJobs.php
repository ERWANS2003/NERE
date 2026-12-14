<?php

namespace App\Console\Commands;

use App\Services\SystemHealth;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Relève l'état des jobs de Veeam Backup & Replication (API REST, compte en lecture seule)
 * et l'écrit dans storage/app pour la page Sauvegardes et la santé du serveur.
 */
class CheckVeeamJobs extends Command
{
    protected $signature = 'intranet:etat-veeam';

    protected $description = 'Relève l\'état des jobs Veeam Backup & Replication';

    public function handle(): int
    {
        $config = config('services.veeam');
        if (blank($config['url']) || blank($config['utilisateur'])) {
            $this->info('Veeam non configuré : rien à relever.');

            return self::SUCCESS;
        }

        $fichier = storage_path('app/'.SystemHealth::VEEAM_STATUS_FILE);
        $precedent = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;

        try {
            $jeton = $this->client()->asForm()->post('/api/oauth2/token', [
                'grant_type' => 'password',
                'username' => $config['utilisateur'],
                'password' => $config['mot_de_passe'],
            ])->throw()->json('access_token');

            $etats = $this->client()->withToken($jeton)->get('/api/v1/jobs/states', ['limit' => 500])->throw()->json('data', []);
            rescue(fn () => $this->client()->withToken($jeton)->post('/api/oauth2/logout'), report: false);

            $jobs = collect($etats)->map(fn (array $j) => [
                'nom' => $j['name'] ?? '?',
                'type' => $j['type'] ?? null,
                'statut' => $j['status'] ?? null,
                'resultat' => $j['lastResult'] ?? null,
                'dernier' => $j['lastRun'] ?? null,
                'prochain' => $j['nextRun'] ?? null,
                'cible' => $j['repositoryName'] ?? ($j['targetName'] ?? null),
                'objets' => $j['objectsCount'] ?? null,
            ])->sortBy('nom', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

            $etat = ['verifie_le' => now()->toIso8601String(), 'erreur' => null, 'jobs' => $jobs];
            $this->info(count($jobs).' job(s) Veeam relevé(s).');
        } catch (Throwable $e) {
            // On garde les derniers jobs connus pour l'affichage, avec l'erreur de relevé.
            $etat = [
                'verifie_le' => now()->toIso8601String(),
                'erreur' => mb_substr($e->getMessage(), 0, 300),
                'jobs' => $precedent['jobs'] ?? [],
                'jobs_releves_le' => $precedent['jobs_releves_le'] ?? (empty($precedent['erreur']) ? ($precedent['verifie_le'] ?? null) : null),
            ];
            $this->error('Relevé Veeam impossible : '.$etat['erreur']);
        }

        file_put_contents($fichier, json_encode($etat, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }

    private function client(): PendingRequest
    {
        $config = config('services.veeam');
        $client = Http::baseUrl(rtrim($config['url'], '/'))
            ->acceptJson()
            ->timeout(60)
            ->withHeaders(['x-api-version' => $config['version_api']]);

        // Certificat auto-signé de Veeam : seul ce certificat est reconnu, pas les autorités de Windows.
        return filled($config['certificat']) ? $client->withOptions(['verify' => $config['certificat']]) : $client;
    }
}
