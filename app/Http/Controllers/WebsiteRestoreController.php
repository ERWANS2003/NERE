<?php

namespace App\Http\Controllers;

use App\Services\BackupRestore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Appelé toutes les 2 minutes par OUA-NM-WEBSITE (scripts/sauvegarde/site/Traiter-Restauration-Site.ps1) :
 * reçoit la liste des archives du site et l'état d'une restauration, et renvoie la demande en attente.
 */
class WebsiteRestoreController extends Controller
{
    public function __invoke(Request $request, BackupRestore $restore): JsonResponse
    {
        $jeton = (string) config('services.sauvegarde_site.jeton');
        abort_if($jeton === '' || ! hash_equals($jeton, (string) $request->bearerToken()), 403);

        $data = $request->validate([
            'archives' => ['present', 'array'],
            'archives.*.nom' => ['required', 'string', 'max:64'],
            'archives.*.taille_mo' => ['nullable', 'numeric', 'min:0'],
            'etat' => ['nullable', 'array'],
            'etat.id' => ['required_with:etat', 'string', 'max:64'],
            'etat.statut' => ['required_with:etat', Rule::in(['en_cours', 'ok', 'erreur', 'expiree'])],
            'etat.debut' => ['nullable', 'date'],
            'etat.fin' => ['nullable', 'date'],
            'etat.journal' => ['nullable', 'array', 'max:60'],
            'etat.journal.*' => ['nullable', 'string', 'max:500'],
        ]);

        $restore->storeInventory('site', array_map(
            fn (array $a) => ['nom' => $a['nom'], 'taille_mo' => $a['taille_mo'] ?? null],
            $data['archives']
        ));

        if (! empty($data['etat'])) {
            $restore->storeRun('site', array_intersect_key($data['etat'], array_flip(['id', 'statut', 'debut', 'fin', 'journal'])));
        }

        $demande = $restore->pendingRequest('site');

        return response()->json(['demande' => $demande === null ? null : array_intersect_key(
            $demande, array_flip(['id', 'archive', 'elements', 'sauvegarde_avant', 'demande_le'])
        )]);
    }
}
