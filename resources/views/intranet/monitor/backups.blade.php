@php
    $breadcrumbs = [
        ['label' => 'Supervision réseau', 'url' => route('intranet.monitor.index')],
        ['label' => 'Sauvegardes'],
    ];
    $etats = [
        'ok' => ['OK', 'bg-green-50 text-green-800', 'border-l-green-500'],
        'en_cours' => ['En cours', 'bg-blue-50 text-blue-800', 'border-l-blue-500'],
        'erreur' => ['Échec', 'bg-red-50 text-red-800', 'border-l-red-500'],
        'retard' => ['En retard', 'bg-amber-50 text-amber-800', 'border-l-amber-500'],
        'jamais' => ['Jamais exécutée', 'bg-graphite-100 text-graphite-700', 'border-l-graphite-300'],
    ];
    $taille = function (?int $octets): string {
        if ($octets === null) {
            return '-';
        }
        foreach (['o', 'Ko', 'Mo', 'Go'] as $unite) {
            if ($octets < 1024 || $unite === 'Go') {
                return number_format($octets, $unite === 'o' ? 0 : 1, ',', ' ').' '.$unite;
            }
            $octets /= 1024;
        }
    };
    $actifs = collect($sql['plans'])->where('actif', 1);
    $alertes = $actifs->whereIn('etat', ['erreur', 'retard'])->count();
    $intranetStatus = $intranet['status'];
@endphp

<x-intranet-layout title="Sauvegardes" :breadcrumbs="$breadcrumbs">
    <x-intranet.page-header
        title="Supervision réseau"
        description="Sauvegardes de l'intranet, du site web, des jobs Veeam et des bases SQL Server du réseau : dernières réussites, échecs et retards.">
        @if($sql['installed'])
            <x-slot:actions>
                <a href="{{ config('services.sauvegardes_sql.url') }}" target="_blank" rel="noopener" class="bouton-secondaire">
                    <x-icone nom="external-link" class="h-4 w-4" />
                    Gérer les sauvegardes SQL
                </a>
            </x-slot:actions>
        @endif
    </x-intranet.page-header>

    @include('intranet.monitor.partials.nav')

    {{-- Chiffres clés --}}
    <section class="mb-6 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Chiffres clés">
        <div class="carte flex items-start gap-3 p-4">
            <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex {{ $intranet['ok'] ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' }}"><x-icone nom="server" class="h-5 w-5" /></span>
            <span class="min-w-0">
                <span class="block text-xs font-semibold uppercase tracking-wide text-graphite-500">Intranet</span>
                <span class="mt-0.5 block text-2xl font-bold {{ $intranet['ok'] ? 'text-green-700' : 'text-red-700' }}">{{ $intranet['ok'] ? 'À jour' : ($intranetStatus ? 'En échec' : 'Aucune') }}</span>
                <span class="mt-0.5 block text-xs text-graphite-500">{{ isset($intranetStatus['date']) ? 'le '.\Illuminate\Support\Carbon::parse($intranetStatus['date'])->format('d/m à H:i') : 'aucune sauvegarde enregistrée' }}</span>
            </span>
        </div>
        <div class="carte flex items-start gap-3 p-4">
            <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-nere-50 text-nere-700 sm:flex"><x-icone nom="database" class="h-5 w-5" /></span>
            <span class="min-w-0">
                <span class="block text-xs font-semibold uppercase tracking-wide text-graphite-500">Plans SQL actifs</span>
                <span class="mt-0.5 block text-2xl font-bold tabular-nums text-graphite-900">{{ $actifs->count() }}</span>
                <span class="mt-0.5 block text-xs text-graphite-500">{{ collect($sql['plans'])->pluck('serveur')->unique()->count() }} serveur(s) SQL</span>
            </span>
        </div>
        <div class="carte flex items-start gap-3 p-4 {{ $alertes ? 'ring-2 ring-red-200' : '' }}">
            <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex {{ $alertes ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-700' }}"><x-icone nom="triangle-alert" class="h-5 w-5" /></span>
            <span class="min-w-0">
                <span class="block text-xs font-semibold uppercase tracking-wide text-graphite-500">Plans en alerte</span>
                <span class="mt-0.5 block text-2xl font-bold tabular-nums {{ $alertes ? 'text-red-700' : 'text-green-700' }}">{{ $alertes }}</span>
                <span class="mt-0.5 block text-xs text-graphite-500">échec, ou rien depuis {{ config('services.sauvegardes_sql.alerte_heures') }} h</span>
            </span>
        </div>
        @php
            $serveurs = collect($sql['plans'])->unique('serveur');
            $sansCopie = $serveurs->whereNull('copie_sur')->count();
        @endphp
        <div class="carte flex items-start gap-3 p-4">
            <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex {{ $sansCopie ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}"><x-icone nom="hard-drive" class="h-5 w-5" /></span>
            <span class="min-w-0">
                <span class="block text-xs font-semibold uppercase tracking-wide text-graphite-500">Copies croisées</span>
                <span class="mt-0.5 block text-2xl font-bold tabular-nums {{ $sansCopie ? 'text-amber-700' : 'text-graphite-900' }}">{{ $serveurs->count() - $sansCopie }} / {{ $serveurs->count() }}</span>
                <span class="mt-0.5 block text-xs text-graphite-500">{{ $sansCopie ? $sansCopie.' serveur(s) sans copie ailleurs' : 'serveurs copiés sur un autre' }}</span>
            </span>
        </div>
    </section>

    {{-- Intranet --}}
    <section class="carte mb-6 border-l-4 {{ $intranet['ok'] ? 'border-l-green-500' : 'border-l-red-500' }} p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 font-semibold text-graphite-900"><x-icone nom="server" class="h-4 w-4 text-graphite-500" /> Sauvegarde de l’intranet</h2>
            @include('intranet.monitor.partials.restore-button', ['cible' => 'intranet'])
        </div>
        <p class="mt-1 text-sm text-graphite-600">Chaque nuit à 2 h : base PostgreSQL, fichiers déposés et configuration, gardés 14 jours.</p>
        @if($intranetStatus)
            <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                @isset($intranetStatus['date'])<div><dt class="inline text-graphite-500">Dernière :</dt> <dd class="inline font-medium">{{ \Illuminate\Support\Carbon::parse($intranetStatus['date'])->format('d/m/Y H:i') }}</dd></div>@endisset
                @isset($intranetStatus['taille_mo'])<div><dt class="inline text-graphite-500">Taille :</dt> <dd class="inline font-medium">{{ $intranetStatus['taille_mo'] }} Mo</dd></div>@endisset
                @isset($intranetStatus['nombre'])<div><dt class="inline text-graphite-500">Archives conservées :</dt> <dd class="inline font-medium">{{ $intranetStatus['nombre'] }}</dd></div>@endisset
                <div><dt class="inline text-graphite-500">Copie hors du serveur :</dt> <dd class="inline font-medium {{ empty($intranetStatus['copie']) ? 'text-amber-700' : '' }}">{{ empty($intranetStatus['copie']) ? 'aucune' : $intranetStatus['copie'] }}</dd></div>
            </dl>
            @if(! empty($intranetStatus['erreur']))
                <p class="mt-2 rounded-md bg-red-50 p-2 text-sm text-red-800">{{ $intranetStatus['erreur'] }}</p>
            @endif
        @else
            <p class="mt-3 text-sm text-red-700">Aucune sauvegarde enregistrée : vérifiez la tâche planifiée « Backup ITSM Néré Mining ».</p>
        @endif
    </section>

    {{-- Site web : état envoyé par OUA-NM-WEBSITE, ou copies reçues ici par copie croisée --}}
    @php
        $siteStatus = $site['status'];
        $siteEnvoi = ($siteStatus['source'] ?? null) === 'site';
        $siteRecu = ! empty($siteStatus['date']);
        $siteMuet = $siteEnvoi && \Illuminate\Support\Carbon::parse($siteStatus['verifie_le'])->lt(now()->subHours(3));
    @endphp
    <section id="site" class="carte mb-6 border-l-4 {{ ! $siteRecu && ! $siteEnvoi ? 'border-l-amber-500' : ($site['ok'] && ! $siteMuet ? 'border-l-green-500' : 'border-l-red-500') }} p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 font-semibold text-graphite-900"><x-icone nom="building-2" class="h-4 w-4 text-graphite-500" /> Sauvegarde du site web</h2>
            @include('intranet.monitor.partials.restore-button', ['cible' => 'site'])
        </div>
        @if($siteEnvoi)
            <p class="mt-1 text-sm text-graphite-600">Chaque nuit à 2 h 30 sur OUA-NM-WEBSITE. Le serveur du site envoie son état toutes les heures.</p>
            <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div><dt class="inline text-graphite-500">Dernière sauvegarde :</dt>
                    <dd class="inline font-medium {{ $site['ok'] ? '' : 'text-red-700' }}">
                        @if($siteRecu){{ \Illuminate\Support\Carbon::parse($siteStatus['date'])->format('d/m/Y H:i') }} ({{ \Illuminate\Support\Carbon::parse($siteStatus['date'])->diffForHumans() }})@else aucune @endif
                    </dd></div>
                <div><dt class="inline text-graphite-500">Taille :</dt> <dd class="inline font-medium">{{ $siteStatus['taille_mo'] ?? '-' }} Mo</dd></div>
                <div><dt class="inline text-graphite-500">Archives conservées sur le site :</dt> <dd class="inline font-medium">{{ $siteStatus['nombre'] }}</dd></div>
                <div><dt class="inline text-graphite-500">Tâche planifiée :</dt>
                    <dd class="inline font-medium {{ (int) ($siteStatus['tache_resultat'] ?? 0) === 0 ? '' : 'text-red-700' }}">
                        {{ (int) ($siteStatus['tache_resultat'] ?? 0) === 0 ? 'réussie' : 'échec (code '.$siteStatus['tache_resultat'].')' }}@if(! empty($siteStatus['tache_derniere_execution'])), le {{ \Illuminate\Support\Carbon::parse($siteStatus['tache_derniere_execution'])->format('d/m H:i') }}@endif
                    </dd></div>
                @isset($siteStatus['espace_libre_go'])
                    <div><dt class="inline text-graphite-500">Espace libre sur le site :</dt> <dd class="inline font-medium">{{ $siteStatus['espace_libre_go'] }} Go</dd></div>
                @endisset
                <div><dt class="inline text-graphite-500">État reçu le :</dt> <dd class="inline font-medium {{ $siteMuet ? 'text-red-700' : '' }}">{{ \Illuminate\Support\Carbon::parse($siteStatus['verifie_le'])->format('d/m H:i') }}</dd></div>
            </dl>
            @if($siteMuet)
                <p class="mt-2 rounded-md bg-red-50 p-2 text-sm text-red-800">Le serveur du site n’a plus envoyé son état depuis plus de 3 h : vérifiez la tâche « NERE - Etat sauvegarde site » sur OUA-NM-WEBSITE.</p>
            @elseif(! $site['ok'])
                <p class="mt-2 rounded-md bg-red-50 p-2 text-sm text-red-800">Pas de sauvegarde réussie depuis plus de 36 h : vérifiez la tâche « Backup Site Nere Mining » sur OUA-NM-WEBSITE.</p>
            @endif
        @elseif($siteRecu)
        <p class="mt-1 text-sm text-graphite-600">Chaque nuit à 2 h 30 sur OUA-NM-WEBSITE, puis copiée sur ce serveur. L’état est relevé toutes les heures.</p>
            <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div><dt class="inline text-graphite-500">Dernière reçue :</dt> <dd class="inline font-medium {{ $site['ok'] ? '' : 'text-red-700' }}">{{ \Illuminate\Support\Carbon::parse($siteStatus['date'])->format('d/m/Y H:i') }} ({{ \Illuminate\Support\Carbon::parse($siteStatus['date'])->diffForHumans() }})</dd></div>
                <div><dt class="inline text-graphite-500">Taille :</dt> <dd class="inline font-medium">{{ $siteStatus['taille_mo'] }} Mo</dd></div>
                <div><dt class="inline text-graphite-500">Archives conservées ici :</dt> <dd class="inline font-medium">{{ $siteStatus['nombre'] }}</dd></div>
                <div><dt class="inline text-graphite-500">Relevé le :</dt> <dd class="inline font-medium">{{ \Illuminate\Support\Carbon::parse($siteStatus['verifie_le'])->format('d/m H:i') }}</dd></div>
            </dl>
            @unless($site['ok'])
                <p class="mt-2 rounded-md bg-red-50 p-2 text-sm text-red-800">Aucune copie reçue depuis plus de 36 h : vérifiez la tâche « Backup Site Nere Mining » sur OUA-NM-WEBSITE et la copie croisée.</p>
            @endunless
        @else
            <p class="mt-1 text-sm text-graphite-600">Chaque nuit à 2 h 30 sur OUA-NM-WEBSITE.</p>
            <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
                En attente du premier état envoyé par OUA-NM-WEBSITE : le script « Envoyer-Etat-Site » doit être installé sur ce serveur (voir la documentation des sauvegardes).
            </p>
        @endif
    </section>

    {{-- Veeam Backup & Replication (OUA-NM-SQL) --}}
    @php
        $veeamStatus = $veeam['status'];
        $veeamJobs = collect($veeamStatus['jobs'] ?? []);
        $veeamTypes = ['Backup' => 'Machine virtuelle', 'NasBackup' => 'Fichiers', 'VSphereBackup' => 'VMware', 'HyperVBackup' => 'Hyper-V', 'FileBackup' => 'Fichiers', 'BackupCopy' => 'Copie', 'FileBackupCopy' => 'Copie de fichiers', 'WindowsAgentBackup' => 'Agent Windows', 'LinuxAgentBackup' => 'Agent Linux', 'VSphereReplica' => 'Réplica VMware'];
        $veeamResultats = [
            'Success' => ['Réussi', 'bg-green-50 text-green-800', 'border-l-green-500'],
            'Warning' => ['Avertissement', 'bg-amber-50 text-amber-800', 'border-l-amber-500'],
            'Failed' => ['Échec', 'bg-red-50 text-red-800', 'border-l-red-500'],
            'None' => ['Jamais exécuté', 'bg-graphite-100 text-graphite-700', 'border-l-graphite-300'],
        ];
    @endphp
    <section id="veeam" class="carte mb-6 overflow-hidden border-l-4 {{ ! $veeam['configured'] ? 'border-l-amber-500' : ($veeam['ok'] ? 'border-l-green-500' : 'border-l-red-500') }}">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-graphite-100 px-5 py-3">
            <h2 class="flex items-center gap-2 font-semibold text-graphite-900"><x-icone nom="hard-drive" class="h-4 w-4 text-graphite-500" /> Veeam Backup &amp; Replication</h2>
            @if($veeamStatus)
                <span class="text-xs text-graphite-500">Relevé le {{ \Illuminate\Support\Carbon::parse($veeamStatus['verifie_le'])->format('d/m H:i') }}, toutes les heures</span>
            @endif
        </div>
        @if(! $veeam['configured'])
            <p class="m-5 rounded-md bg-amber-50 p-3 text-sm text-amber-900">Veeam pas encore relié : l’état des jobs de OUA-NM-SQL s’affichera ici une fois le script « Envoyer-Etat-Veeam » installé sur ce serveur (voir la documentation des sauvegardes).</p>
        @else
            @if(! empty($veeamStatus['erreur']))
                <p class="mx-5 mt-4 rounded-md bg-red-50 p-2 text-sm text-red-800">Veeam n’a pas pu être interrogé : {{ $veeamStatus['erreur'] }}@if($veeamJobs->isNotEmpty()) Les jobs ci-dessous datent du dernier relevé réussi.@endif</p>
            @elseif($veeamStatus && \Illuminate\Support\Carbon::parse($veeamStatus['verifie_le'])->lt(now()->subHours(3)))
                <p class="mx-5 mt-4 rounded-md bg-red-50 p-2 text-sm text-red-800">Plus d’état reçu depuis plus de 3 h : vérifiez la tâche « NERE - Etat Veeam » sur OUA-NM-SQL.</p>
            @elseif(! $veeamStatus)
                <p class="px-5 py-6 text-sm text-graphite-600">En attente du premier état envoyé par OUA-NM-SQL (toutes les heures).</p>
            @endif
            @if($veeamJobs->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-graphite-50 text-left text-xs uppercase tracking-wide text-graphite-500">
                            <tr>
                                <th class="px-4 py-2">Résultat</th>
                                <th class="px-4 py-2">Job</th>
                                <th class="px-4 py-2">Type</th>
                                <th class="px-4 py-2">Dernier passage</th>
                                <th class="px-4 py-2">Prochain</th>
                                <th class="px-4 py-2">Cible</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-graphite-100">
                            @foreach($veeamJobs as $job)
                                @php
                                    [$label, $classe, $bord] = $veeamResultats[$job['resultat']] ?? [$job['resultat'] ?? '-', 'bg-graphite-100 text-graphite-700', 'border-l-graphite-300'];
                                    $alerteJob = $veeam['alerts'][$job['nom']] ?? null;
                                @endphp
                                <tr class="border-l-4 {{ $alerteJob === 'en retard' ? 'border-l-amber-500' : $bord }} {{ $job['statut'] === 'Disabled' ? 'opacity-60' : '' }}">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $classe }}">{{ $job['statut'] === 'Disabled' ? 'Désactivé' : $label }}</span>
                                        @if($job['statut'] === 'Running')<span class="ml-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-800">En cours</span>@endif
                                        @if($alerteJob === 'en retard')<span class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800">En retard</span>@endif
                                    </td>
                                    <td class="px-4 py-3 font-medium text-graphite-900">{{ $job['nom'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $veeamTypes[$job['type']] ?? $job['type'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $job['dernier'] ? \Illuminate\Support\Carbon::parse($job['dernier'])->timezone(config('app.timezone'))->format('d/m H:i').' ('.\Illuminate\Support\Carbon::parse($job['dernier'])->diffForHumans().')' : '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $job['prochain'] ? \Illuminate\Support\Carbon::parse($job['prochain'])->timezone(config('app.timezone'))->format('d/m H:i') : '-' }}</td>
                                    <td class="px-4 py-3 text-graphite-600">{{ $job['cible'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </section>

    {{-- SQL Server --}}
    @if(! $sql['installed'])
        <section class="carte p-6 text-sm text-graphite-700">
            <x-illustration nom="disconnected" class="mb-4 h-32 w-auto" />
            <p class="font-semibold text-graphite-900">Sauvegardes SQL Server pas encore installées</p>
            <p class="mt-1">L’application qui sauvegarde les bases SQL Server du réseau n’est pas encore en place sur ce serveur. Une fois installée, ses plans et leur état s’affichent ici.</p>
        </section>
    @elseif($sql['error'])
        <section class="carte border-l-4 border-l-red-500 p-5 text-sm text-red-800">
            <p class="font-semibold">Base des sauvegardes SQL illisible</p>
            <p class="mt-1">{{ $sql['error'] }}</p>
        </section>
    @else
        <section class="carte mb-6 overflow-hidden">
            <h2 class="flex items-center gap-2 border-b border-graphite-100 px-5 py-3 font-semibold text-graphite-900"><x-icone nom="database" class="h-4 w-4 text-graphite-500" /> Bases SQL Server</h2>
            @if($sql['plans'] === [])
                <p class="px-5 py-6 text-sm text-graphite-600">Aucun plan de sauvegarde : ajoutez les serveurs SQL et leurs plans dans l’application de gestion.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-graphite-50 text-left text-xs uppercase tracking-wide text-graphite-500">
                            <tr>
                                <th class="px-4 py-2">État</th>
                                <th class="px-4 py-2">Serveur et base</th>
                                <th class="px-4 py-2">Copie sur</th>
                                <th class="px-4 py-2">Chaque jour</th>
                                <th class="px-4 py-2">Dernière réussite</th>
                                <th class="px-4 py-2">Taille</th>
                                <th class="px-4 py-2">Conservation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-graphite-100">
                            @foreach($sql['plans'] as $plan)
                                @php [$label, $classe, $bord] = $etats[$plan['etat']] ?? [$plan['etat'], 'bg-graphite-100 text-graphite-700', 'border-l-graphite-300']; @endphp
                                <tr class="border-l-4 {{ $bord }} {{ $plan['actif'] ? '' : 'opacity-60' }}">
                                    <td class="whitespace-nowrap px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $classe }}">{{ $plan['actif'] ? $label : 'Désactivé' }}</span></td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-graphite-900">{{ $plan['serveur'] }} <span class="text-graphite-400">/</span> {{ $plan['base'] === '*' ? 'toutes les bases' : $plan['base'] }}</p>
                                        <p class="font-mono text-xs text-graphite-500">{{ $plan['hote'] }}</p>
                                        @if($plan['dernier_message'])
                                            <p class="mt-1 text-xs text-red-700">{{ \Illuminate\Support\Str::limit($plan['dernier_message'], 200) }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if($plan['copie_sur'])
                                            {{ $plan['copie_sur'] }}
                                        @else
                                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800">Aucune</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $plan['heure'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $plan['dernier_ok'] ? $plan['dernier_ok']->format('d/m H:i').' ('.$plan['dernier_ok']->diffForHumans().')' : '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $taille($plan['derniere_taille'] === null ? null : (int) $plan['derniere_taille']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $plan['retention_jours'] }} j</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="carte overflow-hidden">
            <h2 class="border-b border-graphite-100 px-5 py-3 font-semibold text-graphite-900">Dernières exécutions</h2>
            @forelse($sql['executions'] as $execution)
                @php [$label, $classe] = $etats[$execution['statut']] ?? [$execution['statut'], 'bg-graphite-100 text-graphite-700']; @endphp
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-graphite-100 px-5 py-2.5 text-sm last:border-b-0">
                    <span class="w-28 shrink-0 tabular-nums text-graphite-500">{{ \Illuminate\Support\Carbon::parse($execution['debut'])->format('d/m H:i') }}</span>
                    <span class="w-24 shrink-0"><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $classe }}">{{ $label }}</span></span>
                    <span class="min-w-0 flex-1 font-medium text-graphite-900">{{ $execution['serveur_nom'] }} / {{ $execution['base'] }}@if($execution['copie'])<span class="ml-2 text-xs font-normal text-graphite-500">+ copie</span>@endif</span>
                    <span class="tabular-nums text-graphite-600">{{ $taille($execution['taille'] === null ? null : (int) $execution['taille']) }}</span>
                    @if($execution['statut'] === 'erreur' && $execution['message'])
                        <p class="w-full whitespace-pre-line text-xs text-red-700">{{ \Illuminate\Support\Str::limit($execution['message'], 240) }}</p>
                    @endif
                </div>
            @empty
                <p class="px-5 py-6 text-sm text-graphite-600">Aucune sauvegarde lancée pour l’instant.</p>
            @endforelse
        </section>
    @endif
</x-intranet-layout>
