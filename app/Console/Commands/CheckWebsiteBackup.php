<?php

namespace App\Console\Commands;

use App\Services\SystemHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Relève la dernière sauvegarde du site web reçue par copie croisée
 * (dossier des copies sur ce serveur, lisible par le planificateur sous SYSTEM)
 * et l'écrit dans storage/app pour la page Sauvegardes et la santé du serveur.
 */
class CheckWebsiteBackup extends Command
{
    protected $signature = 'intranet:etat-sauvegarde-site';

    protected $description = 'Relève la dernière sauvegarde du site web reçue sur ce serveur';

    public function handle(): int
    {
        $dossier = (string) config('services.sauvegarde_site.copies');
        $fichiers = is_dir($dossier) ? (glob($dossier.DIRECTORY_SEPARATOR.config('services.sauvegarde_site.prefixe').'_*.zip') ?: []) : [];
        usort($fichiers, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));
        $dernier = $fichiers[0] ?? null;

        $etat = [
            'verifie_le' => now()->toIso8601String(),
            'dossier' => $dossier,
            'dossier_lisible' => is_dir($dossier),
            'date' => $dernier ? Carbon::createFromTimestamp(filemtime($dernier))->toIso8601String() : null,
            'fichier' => $dernier ? basename($dernier) : null,
            'taille_mo' => $dernier ? round(filesize($dernier) / 1048576, 1) : null,
            'nombre' => count($fichiers),
        ];
        file_put_contents(storage_path('app/'.SystemHealth::WEBSITE_BACKUP_STATUS_FILE), json_encode($etat, JSON_UNESCAPED_SLASHES));

        $this->info($dernier ? "Dernière sauvegarde du site : {$etat['fichier']} ({$etat['date']})." : "Aucune sauvegarde du site dans $dossier.");

        return self::SUCCESS;
    }
}
