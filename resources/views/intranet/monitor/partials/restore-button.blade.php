@can('backups.restore')
    @php
        $restauration = app(\App\Services\BackupRestore::class);
        $derniere = $restauration->lastRun($cible);
    @endphp
    <span class="flex flex-wrap items-center gap-2">
        @if($restauration->pendingRequest($cible))
            <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-800">Restauration demandée</span>
        @elseif(($derniere['statut'] ?? null) === 'en_cours')
            <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-800">Restauration en cours</span>
        @elseif(($derniere['statut'] ?? null) === 'erreur')
            <span class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-800">Dernière restauration en échec</span>
        @endif
        <a href="{{ route('intranet.monitor.restore', $cible) }}" class="bouton-secondaire">
            <x-icone nom="refresh-cw" class="h-4 w-4" />
            Restaurer
        </a>
    </span>
@endcan
