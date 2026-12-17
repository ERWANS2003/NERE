@php
    $title = 'Restaurer : '.$nom;
    $breadcrumbs = [
        ['label' => 'Supervision réseau', 'url' => route('intranet.monitor.index')],
        ['label' => 'Sauvegardes', 'url' => route('intranet.monitor.backups')],
        ['label' => 'Restaurer'],
    ];
    $date = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d/m/Y H:i') : '-';
    $libelles = ['base' => 'base de données', 'fichiers' => 'fichiers déposés', 'env' => 'configuration (.env)'];
    $statuts = [
        'en_cours' => ['En cours', 'bg-blue-50 text-blue-800'],
        'ok' => ['Terminée', 'bg-green-50 text-green-800'],
        'erreur' => ['Échec', 'bg-red-50 text-red-800'],
        'expiree' => ['Expirée', 'bg-amber-50 text-amber-800'],
    ];
    $tache = $cible === 'intranet' ? '« NERE - Restauration intranet » sur OUA-NM-INTRANET' : '« NERE - Restauration site » sur OUA-NM-WEBSITE';
    $archives = $inventaire['archives'];
    $choisie = old('archive', $archives[0]['nom'] ?? null);
@endphp

<x-intranet-layout :title="$title" :breadcrumbs="$breadcrumbs">
    <x-intranet.page-header :title="$title"
        description="Remet {{ $cible === 'intranet' ? 'l’intranet' : 'le site web' }} dans l’état d’une sauvegarde de nuit. Les données enregistrées depuis cette sauvegarde sont perdues." />

    {{-- Demande en attente --}}
    @if($demande)
        <section class="carte mb-6 border-l-4 border-l-blue-500 p-5">
            <h2 class="font-semibold text-graphite-900">Restauration demandée, en attente de démarrage</h2>
            <p class="mt-1 text-sm text-graphite-700">
                Archive <span class="font-mono">{{ $demande['archive'] }}</span> ({{ collect($demande['elements'])->map(fn ($e) => $libelles[$e] ?? $e)->join(', ', ' et ') }}),
                demandée par {{ $demande['demande_par'] }} le {{ $date($demande['demande_le']) }}.
                La tâche {{ $tache }} la prend en charge dans les {{ $cible === 'intranet' ? '2' : '3' }} minutes.
                @if($cible === 'intranet') L’intranet sera indisponible pendant l’opération. @endif
            </p>
            <form method="POST" action="{{ route('intranet.monitor.restore.cancel', $cible) }}" class="mt-3">
                @csrf
                @method('DELETE')
                <button class="bouton-secondaire">Annuler la demande</button>
            </form>
        </section>
    @endif

    @if($expiree)
        <p class="mb-6 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
            La demande du {{ $date($expiree['demande_le']) }} n’a pas été prise en charge en {{ \App\Services\BackupRestore::EXPIRY_MINUTES }} minutes : elle ne sera pas exécutée.
            Vérifiez que la tâche {{ $tache }} est installée et active.
        </p>
    @endif

    {{-- Dernière restauration --}}
    @if($execution)
        @php [$label, $classe] = $statuts[$execution['statut']] ?? [$execution['statut'], 'bg-graphite-100 text-graphite-700']; @endphp
        <section class="carte mb-6 p-5">
            <h2 class="flex flex-wrap items-center gap-2 font-semibold text-graphite-900">
                Dernière restauration
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $classe }}">{{ $label }}</span>
            </h2>
            <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div><dt class="inline text-graphite-500">Archive :</dt> <dd class="inline font-mono">{{ $execution['archive'] ?? '-' }}</dd></div>
                <div><dt class="inline text-graphite-500">Éléments :</dt> <dd class="inline font-medium">{{ collect($execution['elements'] ?? [])->map(fn ($e) => $libelles[$e] ?? $e)->join(', ') ?: '-' }}</dd></div>
                <div><dt class="inline text-graphite-500">Demandée par :</dt> <dd class="inline font-medium">{{ $execution['demande_par'] ?? '-' }}, le {{ $date($execution['demande_le'] ?? null) }}</dd></div>
                <div><dt class="inline text-graphite-500">Début / fin :</dt> <dd class="inline font-medium">{{ $date($execution['debut'] ?? null) }} / {{ $date($execution['fin'] ?? null) }}</dd></div>
            </dl>
            @if(! empty($execution['journal']))
                <details class="mt-3" @if(($execution['statut'] ?? null) === 'erreur') open @endif>
                    <summary class="cursor-pointer text-sm font-medium text-nere-700">Journal de l’opération</summary>
                    <pre class="mt-2 max-h-80 overflow-auto rounded-md bg-graphite-900 p-3 text-xs text-graphite-100">{{ implode("\n", $execution['journal']) }}</pre>
                </details>
            @endif
        </section>
    @endif

    @if(! $occupe)
        @if($archives === [])
            <section class="carte p-5 text-sm text-graphite-700">
                <p class="font-semibold text-graphite-900">Aucune archive disponible</p>
                <p class="mt-1">La liste des archives est envoyée par la tâche {{ $tache }}. Tant qu’elle n’est pas installée, la restauration depuis l’intranet n’est pas possible : suivez la procédure manuelle de la documentation des sauvegardes.</p>
            </section>
        @else
            <form method="POST" action="{{ route('intranet.monitor.restore.store', $cible) }}" class="carte max-w-4xl space-y-6 p-6"
                onsubmit="return confirm('Restaurer {{ $nom }} ? Les données actuelles seront remplacées.')">
                @csrf

                <fieldset>
                    <legend class="etiquette">Sauvegarde à restaurer</legend>
                    <p class="mb-2 text-xs text-graphite-500">Archives conservées 14 jours. Liste mise à jour le {{ $date($inventaire['verifie_le']) }}.</p>
                    <div class="max-h-72 divide-y divide-graphite-100 overflow-y-auto rounded-md border border-graphite-200">
                        @foreach($archives as $archive)
                            <label class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-graphite-50">
                                <input type="radio" name="archive" value="{{ $archive['nom'] }}" @checked($choisie === $archive['nom']) required>
                                <span class="w-36 font-medium tabular-nums">{{ $date($archive['date']) }}</span>
                                <span class="text-graphite-500">{{ $archive['date'] ? \Illuminate\Support\Carbon::parse($archive['date'])->diffForHumans() : '' }}</span>
                                <span class="ml-auto tabular-nums text-graphite-500">{{ $archive['taille_mo'] !== null ? number_format($archive['taille_mo'], 1, ',', ' ').' Mo' : '' }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('archive')<span class="mt-1 block text-sm text-red-700">{{ $message }}</span>@enderror
                </fieldset>

                <fieldset>
                    <legend class="etiquette">Éléments à restaurer</legend>
                    @php $elements = old('elements', ['base', 'fichiers']); @endphp
                    <div class="space-y-2 text-sm">
                        <label class="flex items-start gap-2">
                            <input type="checkbox" name="elements[]" value="base" class="mt-1" @checked(in_array('base', $elements))>
                            <span><span class="font-medium">Base de données</span> : {{ $cible === 'intranet' ? 'tickets, utilisateurs, annonces, demandes, paie' : 'pages, actualités et contenus du site' }}. Tout ce qui a été saisi après la sauvegarde est perdu.</span>
                        </label>
                        <label class="flex items-start gap-2">
                            <input type="checkbox" name="elements[]" value="fichiers" class="mt-1" @checked(in_array('fichiers', $elements))>
                            <span><span class="font-medium">Fichiers déposés</span> : {{ $cible === 'intranet' ? 'pièces jointes des tickets et des annonces' : 'images et documents du site' }}. Les fichiers de la sauvegarde sont remis ; les fichiers ajoutés depuis restent en place.</span>
                        </label>
                        <label class="flex items-start gap-2">
                            <input type="checkbox" name="elements[]" value="env" class="mt-1" @checked(in_array('env', $elements))>
                            <span><span class="font-medium">Configuration (.env)</span> : à cocher seulement si le fichier .env a été perdu ou abîmé. L’actuel est gardé à côté sous le nom .env.avant-restauration-&lt;date&gt;.</span>
                        </label>
                    </div>
                    @error('elements')<span class="mt-1 block text-sm text-red-700">{{ $message }}</span>@enderror
                </fieldset>

                <fieldset>
                    <legend class="etiquette">Sécurité</legend>
                    <input type="hidden" name="sauvegarde_avant" value="0">
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="sauvegarde_avant" value="1" class="mt-1" @checked(old('sauvegarde_avant', '1') === '1')>
                        <span><span class="font-medium">Sauvegarder l’état actuel avant de restaurer</span> (recommandé) : permet de revenir en arrière. Si cette sauvegarde échoue, rien n’est modifié.</span>
                    </label>
                </fieldset>

                <div class="rounded-md bg-red-50 p-4 text-sm text-red-900">
                    <p class="font-semibold">Opération irréversible sans la sauvegarde de sécurité.</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-5">
                        @if($cible === 'intranet')
                            <li>L’intranet passe en maintenance pendant l’opération (quelques minutes), pour tout le monde.</li>
                            <li>Les sessions peuvent être perdues : il faudra peut-être se reconnecter.</li>
                            <li>Le journal d’audit revient lui aussi à la date de la sauvegarde ; la demande reste tracée dans le journal du serveur.</li>
                        @else
                            <li>Le site web passe en maintenance pendant l’opération (quelques minutes).</li>
                        @endif
                        <li>Démarrage dans les {{ $cible === 'intranet' ? '2' : '3' }} minutes, par la tâche {{ $tache }}.</li>
                    </ul>
                </div>

                <label class="block max-w-sm">
                    <span class="etiquette">Pour confirmer, tapez RESTAURER</span>
                    <input name="confirmation" required autocomplete="off" class="champ font-mono" value="">
                    @error('confirmation')<span class="mt-1 block text-sm text-red-700">{{ $message }}</span>@enderror
                </label>

                <div class="flex flex-wrap gap-3">
                    <button class="bouton-danger">Restaurer {{ $cible === 'intranet' ? 'l’intranet' : 'le site web' }}</button>
                    <a href="{{ route('intranet.monitor.backups') }}" class="bouton-secondaire">Annuler</a>
                </div>
            </form>
        @endif
    @endif
</x-intranet-layout>
