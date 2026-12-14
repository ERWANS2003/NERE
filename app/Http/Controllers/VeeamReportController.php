<?php

namespace App\Http\Controllers;

use App\Services\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reçoit l'état des jobs Veeam, envoyé par OUA-NM-SQL (scripts/sauvegarde/veeam/Envoyer-Etat-Veeam.ps1)
 * avec le module PowerShell de Veeam : l'édition Community n'ouvre pas son API REST.
 */
class VeeamReportController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $jeton = (string) config('services.veeam.jeton');
        abort_if($jeton === '' || ! hash_equals($jeton, (string) $request->bearerToken()), 403);

        $donnees = $request->validate([
            'jobs' => ['present', 'array', 'max:500'],
            'jobs.*.nom' => ['required', 'string', 'max:255'],
            'jobs.*.type' => ['nullable', 'string', 'max:100'],
            'jobs.*.statut' => ['nullable', 'string', 'max:50'],
            'jobs.*.resultat' => ['nullable', 'string', 'max:50'],
            'jobs.*.dernier' => ['nullable', 'date'],
            'jobs.*.prochain' => ['nullable', 'date'],
            'jobs.*.planifie' => ['nullable', 'boolean'],
            'jobs.*.cible' => ['nullable', 'string', 'max:255'],
        ]);

        $jobs = collect($donnees['jobs'])->sortBy('nom', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        file_put_contents(
            storage_path('app/'.SystemHealth::VEEAM_STATUS_FILE),
            json_encode(['source' => 'serveur', 'verifie_le' => now()->toIso8601String(), 'erreur' => null, 'jobs' => $jobs], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        return response()->json(['ok' => true, 'jobs' => count($jobs)]);
    }
}
