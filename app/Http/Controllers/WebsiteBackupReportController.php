<?php

namespace App\Http\Controllers;

use App\Services\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reçoit l'état de la sauvegarde du site web, envoyé par OUA-NM-WEBSITE
 * (scripts/sauvegarde/site/Envoyer-Etat-Site.ps1), protégé par un jeton partagé.
 */
class WebsiteBackupReportController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $jeton = (string) config('services.sauvegarde_site.jeton');
        abort_if($jeton === '' || ! hash_equals($jeton, (string) $request->bearerToken()), 403);

        $etat = $request->validate([
            'date' => ['nullable', 'date'],
            'fichier' => ['nullable', 'string', 'max:255'],
            'taille_mo' => ['nullable', 'numeric', 'min:0'],
            'nombre' => ['required', 'integer', 'min:0'],
            'dossier' => ['nullable', 'string', 'max:255'],
            'tache_resultat' => ['nullable', 'integer'],
            'tache_derniere_execution' => ['nullable', 'date'],
            'espace_libre_go' => ['nullable', 'numeric', 'min:0'],
        ]);

        file_put_contents(
            storage_path('app/'.SystemHealth::WEBSITE_BACKUP_STATUS_FILE),
            json_encode($etat + ['source' => 'site', 'verifie_le' => now()->toIso8601String()], JSON_UNESCAPED_SLASHES)
        );

        return response()->json(['ok' => true]);
    }
}
