<?php

namespace App\Http\Controllers\Intranet;

use App\Http\Controllers\Controller;
use App\Services\AdminAudit;
use App\Services\BackupRestore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Restauration d'une sauvegarde de l'intranet ou du site web (super administrateurs). */
class BackupRestoreController extends Controller
{
    public function show(string $cible, BackupRestore $restore): View
    {
        abort_unless(array_key_exists($cible, BackupRestore::TARGETS), 404);

        return view('intranet.monitor.restore', [
            'cible' => $cible,
            'nom' => BackupRestore::TARGETS[$cible],
            'inventaire' => $restore->inventory($cible),
            'demande' => $restore->pendingRequest($cible),
            'expiree' => $restore->expiredRequest($cible),
            'execution' => $restore->lastRun($cible),
            'occupe' => $restore->isBusy($cible),
        ]);
    }

    public function store(Request $request, string $cible, BackupRestore $restore): RedirectResponse
    {
        abort_unless(array_key_exists($cible, BackupRestore::TARGETS), 404);

        $archives = array_column($restore->inventory($cible)['archives'], 'nom');
        $data = $request->validate([
            'archive' => ['required', 'string', Rule::in($archives)],
            'elements' => ['required', 'array', 'min:1'],
            'elements.*' => ['string', Rule::in(BackupRestore::ELEMENTS)],
            'sauvegarde_avant' => ['boolean'],
            'confirmation' => ['required', 'string', Rule::in(['RESTAURER'])],
        ], [
            'archive.in' => 'Cette archive n’est plus disponible.',
            'elements.required' => 'Choisissez au moins un élément à restaurer.',
            'confirmation.in' => 'Tapez RESTAURER en majuscules pour confirmer.',
        ]);

        if ($restore->isBusy($cible)) {
            return back()->with('error', 'Une restauration est déjà demandée ou en cours.');
        }

        $demande = $restore->submit($cible, $data['archive'], $data['elements'], $request->boolean('sauvegarde_avant'), $request->user());

        AdminAudit::record('demande de restauration', 'sauvegardes', after: [
            'archive' => $demande['archive'],
            'elements' => $demande['elements'],
            'sauvegarde_avant' => $demande['sauvegarde_avant'],
        ], targetLabel: BackupRestore::TARGETS[$cible]);
        // Le journal Laravel survit à la restauration de la base, contrairement au journal d'audit.
        Log::warning('Restauration demandee', ['cible' => $cible, 'archive' => $demande['archive'], 'elements' => $demande['elements'], 'par' => $request->user()->name]);

        return redirect()->route('intranet.monitor.restore', $cible)
            ->with('success', 'Restauration demandée. Elle démarre dans les prochaines minutes.');
    }

    public function cancel(Request $request, string $cible, BackupRestore $restore): RedirectResponse
    {
        abort_unless(array_key_exists($cible, BackupRestore::TARGETS), 404);

        if (! $restore->cancel($cible)) {
            return back()->with('error', 'La demande a déjà été prise en charge : elle ne peut plus être annulée.');
        }

        AdminAudit::record('annulation de restauration', 'sauvegardes', targetLabel: BackupRestore::TARGETS[$cible]);

        return redirect()->route('intranet.monitor.restore', $cible)->with('success', 'Demande de restauration annulée.');
    }
}
