@php
    $breadcrumbs = [['label' => 'Supervision réseau']];
@endphp

<x-intranet-layout title="Supervision réseau" :breadcrumbs="$breadcrumbs">
    @php
        $total = $counts->sum();
        $alarmCount = $alarms->count();
        $downCount = $counts['down'] + $counts['down_ack'];
    @endphp

    <x-intranet.page-header
        title="Supervision réseau"
        description="Caméras, imprimantes, serveurs, antennes et équipements réseau, contrôlés en continu par le serveur de l'intranet.">
        <x-slot:actions>
            <div class="flex flex-wrap items-center gap-2" data-auto-refresh data-interval="60000">
                <button type="button" class="bouton-secondaire" data-auto-refresh-toggle aria-pressed="false">Suspendre l’actualisation</button>
                <span class="sr-only" role="status" aria-live="polite" data-auto-refresh-status></span>
                @can('monitor.manage')
                    <a href="{{ route('intranet.monitor.groups.create') }}" class="bouton-secondaire">Nouveau groupe</a>
                    @if($groups->isNotEmpty())
                        <a href="{{ route('intranet.monitor.devices.create') }}" class="bouton-primaire">
                            <x-icone nom="plus" class="h-4 w-4" />
                            Ajouter un équipement
                        </a>
                    @endif
                @endcan
            </div>
        </x-slot:actions>
    </x-intranet.page-header>

    @include('intranet.monitor.partials.nav')

    @if($lastCheck && $lastCheck->lt(now()->subMinutes(5)))
        <div class="mb-4 flex items-start gap-3 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800" role="alert">
            <x-icone nom="triangle-alert" class="mt-0.5 h-5 w-5 shrink-0" />
            <div>
                <p class="font-semibold">Les contrôles ne tournent plus depuis {{ $lastCheck->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}.</p>
                <p class="mt-1">Les états affichés ne sont plus à jour. Vérifiez la tâche planifiée « NERE - Laravel scheduler » sur le serveur.</p>
            </div>
        </div>
    @endif

    @error('group')<div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $message }}</div>@enderror

    {{-- Chiffres clés --}}
    @php
        $stale = $lastCheck && $lastCheck->lt(now()->subMinutes(5));
        $kpis = [
            ['label' => 'Équipements surveillés', 'value' => $deviceCount, 'hint' => $total.' capteurs, '.$groups->count().' groupe(s)', 'icon' => 'network', 'tone' => 'bg-nere-50 text-nere-700', 'valueClass' => 'text-graphite-900', 'href' => null],
            ['label' => 'Disponibilité sur 24 h', 'value' => $availability === null ? '-' : number_format($availability, 2, ',', ' ').' %', 'hint' => 'moyenne des pings de tous les équipements', 'icon' => 'activity', 'tone' => 'bg-green-50 text-green-700', 'valueClass' => $availability !== null && $availability < 99 ? 'text-red-700' : 'text-graphite-900', 'href' => null],
            ['label' => 'Alarmes en cours', 'value' => $alarmCount, 'hint' => $downCount.' en panne · '.($alarmCount - $downCount).' à surveiller', 'icon' => 'triangle-alert', 'tone' => $downCount ? 'bg-red-50 text-red-700' : ($alarmCount ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700'), 'valueClass' => $downCount ? 'text-red-700' : ($alarmCount ? 'text-amber-700' : 'text-green-700'), 'href' => '#alarmes'],
            ['label' => 'Dernier contrôle', 'value' => $lastCheck ? $lastCheck->format('H:i') : '-', 'hint' => $lastCheck ? $lastCheck->diffForHumans() : 'aucun contrôle pour l’instant', 'icon' => 'clock', 'tone' => $stale ? 'bg-red-50 text-red-700' : 'bg-graphite-100 text-graphite-600', 'valueClass' => 'text-graphite-900', 'href' => null],
        ];
    @endphp
    <section class="mb-6 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Chiffres clés">
        @foreach($kpis as $kpi)
            @php $tag = $kpi['href'] ? 'a' : 'div'; @endphp
            <{{ $tag }} @if($kpi['href']) href="{{ $kpi['href'] }}" @endif class="carte flex items-start gap-3 p-3 sm:p-4 {{ $kpi['href'] && $downCount ? 'ring-2 ring-red-200' : '' }}">
                <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex {{ $kpi['tone'] }}"><x-icone :nom="$kpi['icon']" class="h-5 w-5" /></span>
                <span class="min-w-0">
                    <span class="block text-[11px] font-semibold uppercase tracking-wide text-graphite-500 sm:text-xs">{{ $kpi['label'] }}</span>
                    <span class="mt-0.5 block text-2xl font-bold tabular-nums sm:text-3xl {{ $kpi['valueClass'] }}">{{ $kpi['value'] }}</span>
                    <span class="mt-0.5 block text-xs {{ $kpi['icon'] === 'clock' && $stale ? 'font-semibold text-red-700' : 'text-graphite-500' }}">{{ $kpi['hint'] }}</span>
                </span>
            </{{ $tag }}>
        @endforeach
    </section>

    {{-- Écran large : les équipements à gauche, les alarmes à droite et toujours visibles. --}}
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">

        <aside class="space-y-4 xl:sticky xl:top-20 xl:order-last" aria-label="Alarmes">
            <section class="carte overflow-hidden" x-data="{ all: false }">
                <div class="flex items-center justify-between border-b border-graphite-100 px-4 py-3">
                    <h2 id="alarmes" class="flex items-center gap-2 font-semibold text-graphite-900">
                        <x-icone nom="bell" class="h-4 w-4 text-graphite-500" />
                        Alarmes en cours
                    </h2>
                    @if($alarmCount)<span class="rounded-full {{ $downCount ? 'bg-red-600 text-white' : 'bg-amber-400 text-graphite-950' }} px-2.5 py-0.5 text-xs font-bold">{{ $alarmCount }}</span>@endif
                </div>
                <div class="xl:max-h-[calc(100vh-14rem)] xl:overflow-y-auto">
                    @forelse($alarms as $index => $sensor)
                        @php $state = $sensor->displayStatus(); @endphp
                        <div class="flex items-start gap-3 border-b border-l-4 border-b-graphite-100 {{ $state->accent() }} px-3 py-3 text-sm last:border-b-0 sm:px-4"
                             @if($index >= 8) x-show="all" x-cloak @endif>
                            @include('intranet.monitor.partials.device-icon', ['type' => $sensor->device->type, 'status' => $state, 'size' => 'sm'])
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('intranet.monitor.sensors.show', $sensor) }}" class="min-w-0 truncate font-semibold text-graphite-900 hover:text-nere-700">{{ $sensor->device->name }}</a>
                                    <span class="shrink-0 rounded px-1.5 py-0.5 text-[11px] font-semibold {{ $state->soft() }}">{{ $state->label() }}</span>
                                </div>
                                <p class="text-graphite-700">{{ $sensor->name }} <span class="text-graphite-500">· {{ $sensor->last_message }}</span></p>
                                @if($state === \App\Enums\MonitorStatus::DownAcknowledged)
                                    <p class="text-xs text-graphite-500">Pris en compte par {{ $sensor->acknowledger?->name }}@if($sensor->acknowledged_until) jusqu’à {{ $sensor->acknowledged_until->format('H:i') }}@endif @if($sensor->acknowledgement) : « {{ $sensor->acknowledgement }} »@endif</p>
                                @endif
                                <div class="mt-1.5 flex items-center justify-between gap-2">
                                    <span class="text-xs text-graphite-500" title="{{ $sensor->status_changed_at?->format('d/m/Y H:i') }}">depuis {{ $sensor->status_changed_at?->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</span>
                                    @if($state === \App\Enums\MonitorStatus::Down && auth()->user()->can('monitor.manage'))
                                        @include('intranet.monitor.partials.acknowledge', ['sensor' => $sensor])
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="flex items-center gap-3 px-4 py-6 text-sm text-green-800">
                            <x-icone nom="circle-check" class="h-6 w-6 shrink-0" />
                            Aucune alarme : tous les capteurs actifs répondent normalement.
                        </div>
                    @endforelse
                    @if($alarmCount > 8)
                        <button type="button" @click="all = ! all" class="w-full border-t border-graphite-100 px-4 py-2.5 text-sm font-medium text-nere-700 hover:bg-graphite-50"
                                x-text="all ? 'Réduire la liste' : 'Voir les {{ $alarmCount - 8 }} autres alarmes'"></button>
                    @endif
                </div>
            </section>

            <details class="carte text-sm text-graphite-700">
                <summary class="cursor-pointer px-4 py-3 font-medium text-nere-700">Que signifient les couleurs ?</summary>
                <dl class="space-y-2.5 border-t border-graphite-100 p-4">
                    @foreach([
                        ['down', 'Le capteur a échoué 2 fois de suite, ou une valeur a franchi un seuil de panne. L’équipe IT est prévenue.'],
                        ['down_ack', 'En panne, mais un technicien a cliqué « Je m’en occupe » : plus de rappel ni d’escalade.'],
                        ['warning', 'Premier échec (nouvel essai en cours) ou valeur au-delà d’un seuil d’avertissement.'],
                        ['unusual', 'Répond, mais bien plus lentement que d’habitude à ce jour et cette heure.'],
                        ['up', 'Tout répond normalement.'],
                        ['paused', 'Contrôles suspendus : pause manuelle, maintenance, ou équipement dont il dépend injoignable.'],
                        ['unknown', 'Pas encore contrôlé.'],
                    ] as [$value, $text])
                        <div>
                            <dt>@include('intranet.monitor.partials.badge', ['status' => \App\Enums\MonitorStatus::from($value)])</dt>
                            <dd class="mt-1 text-xs text-graphite-600">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        </aside>

        <div class="min-w-0">
            @if($groups->isNotEmpty())
                <div x-data="{ q: '', norm(s) { return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim() }, matches(el) { return ! this.q || [...el.querySelectorAll('[data-search]')].some(li => li.dataset.search.includes(this.norm(this.q))) } }">
                    <section class="carte mb-4 space-y-3 p-4" aria-label="Rechercher et filtrer les équipements">
                        <div class="flex flex-wrap items-center gap-3">
                            <label class="relative block min-w-0 flex-1 basis-64">
                                <span class="sr-only">Rechercher un équipement</span>
                                <x-icone nom="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-graphite-400" />
                                <input type="search" x-model="q" placeholder="Rechercher un équipement (nom, adresse IP, type)…" class="champ pl-9">
                            </label>
                            <span class="text-sm text-graphite-500" x-show="q" x-cloak>Les groupes sont dépliés pendant la recherche.</span>
                        </div>
                        @if($total > 0)
                            <div class="flex h-2 overflow-hidden rounded-full bg-graphite-100" aria-hidden="true">
                                @foreach(\App\Enums\MonitorStatus::cases() as $status)
                                    @if($counts[$status->value] > 0)
                                        <div class="{{ $status->dot() }}" style="width: {{ 100 * $counts[$status->value] / $total }}%"></div>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                        <nav class="flex flex-wrap gap-1.5" aria-label="Filtrer par état">
                            @foreach(\App\Enums\MonitorStatus::cases() as $status)
                                @continue($counts[$status->value] === 0 && $filter !== $status)
                                <a href="{{ route('intranet.monitor.index', $filter === $status ? [] : ['etat' => $status->value]) }}"
                                   @if($filter === $status) aria-current="true" @endif
                                   title="Cliquez pour n’afficher que les équipements « {{ $status->label() }} »"
                                   class="flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium {{ $filter === $status ? $status->color() : $status->soft() }} {{ $filter && $filter !== $status ? 'opacity-50' : '' }}">
                                    <span class="h-2.5 w-2.5 rounded-full {{ $filter === $status ? 'bg-white/80' : $status->dot() }}"></span>
                                    {{ $status->label() }}
                                    <span class="font-bold tabular-nums">{{ $counts[$status->value] }}</span>
                                </a>
                            @endforeach
                            @if($filter)
                                <a href="{{ route('intranet.monitor.index') }}" class="rounded-full px-3 py-1.5 text-sm font-medium text-nere-700 hover:underline">Tout afficher</a>
                            @endif
                        </nav>
                    </section>
                    @foreach($groups->whereNull('parent_id') as $group)
                        @include('intranet.monitor.partials.group-tree', ['group' => $group, 'depth' => 0])
                    @endforeach
                    <p class="carte p-5 text-sm text-graphite-600" x-show="q && ! matches($root)" x-cloak>Aucun équipement ne correspond à « <span x-text="q"></span> ».</p>
                </div>
            @endif

            @if($groups->isEmpty())
                <div class="carte p-6 text-sm text-graphite-700">
                    <x-illustration nom="disconnected" class="mb-4 h-36 w-auto" />
                    <p class="font-semibold text-graphite-900">Commencez par créer un groupe</p>
                    <p class="mt-1">Un groupe correspond à un site ou une zone (ex. « Siège Ouagadougou », « Mine »). Vous y ajoutez ensuite les équipements, à la main ou avec la découverte automatique.</p>
                    @can('monitor.manage')
                        <a href="{{ route('intranet.monitor.groups.create') }}" class="bouton-primaire mt-4 inline-flex">Créer le premier groupe</a>
                    @endcan
                </div>
            @endif
        </div>
    </div>
</x-intranet-layout>
