@php
    $breadcrumbs = [['label' => 'Supervision réseau', 'url' => route('intranet.monitor.index')], ['label' => 'Journal']];
    $gerer = auth()->user()->can('monitor.manage');
@endphp

<x-intranet-layout title="Journal de la supervision" :breadcrumbs="$breadcrumbs">
    <x-intranet.page-header title="Supervision réseau" description="Les 100 derniers changements d'état, pauses et prises en compte. Les entrées archivées sont conservées dans un fichier sur le serveur." />
    @include('intranet.monitor.partials.nav')

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Filtrer par état">
        <a href="{{ route('intranet.monitor.logs') }}" class="rounded-md px-3 py-1.5 text-sm font-medium {{ $filter ? 'text-graphite-700 hover:bg-graphite-100' : 'bg-nere-700 text-white' }}">Tout</a>
        @foreach(\App\Enums\MonitorStatus::cases() as $status)
            <a href="{{ route('intranet.monitor.logs', ['etat' => $status->value]) }}" class="rounded-md px-3 py-1.5 text-sm font-medium {{ $filter === $status ? 'bg-nere-700 text-white' : 'text-graphite-700 hover:bg-graphite-100' }}">{{ $status->label() }}</a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('intranet.monitor.logs.destroy') }}" id="journal-selection"
          x-data="{ choix: [], tous: @js($events->pluck('id')->map(fn ($id) => (string) $id)) }"
          @submit="if (!confirm('Archiver ' + choix.length + ' entrée' + (choix.length > 1 ? 's' : '') + ' ? Elles seront retirées du journal et conservées dans un fichier sur le serveur. Les rapports de disponibilité ne les compteront plus.')) $event.preventDefault()">
        @csrf
        @method('DELETE')

        @if($gerer && $events->isNotEmpty())
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-graphite-600" x-text="choix.length ? choix.length + ' sélectionnée' + (choix.length > 1 ? 's' : '') : 'Aucune entrée sélectionnée'">Aucune entrée sélectionnée</p>
                <button type="submit" :disabled="!choix.length" disabled
                        class="inline-flex items-center gap-2 rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 transition hover:border-red-300 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50">
                    <x-icone nom="archive" class="h-4 w-4" />
                    Archiver la sélection
                </button>
            </div>
        @endif

        <section class="carte overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-graphite-50 text-left text-xs uppercase tracking-wide text-graphite-500">
                    <tr>
                        @if($gerer)
                            <th class="w-10 py-2 pl-5">
                                <input type="checkbox" class="rounded border-graphite-300 text-nere-700 focus:ring-nere-600" aria-label="Tout sélectionner"
                                       :checked="tous.length && choix.length === tous.length" @change="choix = $event.target.checked ? [...tous] : []">
                            </th>
                        @endif
                        <th class="px-5 py-2">Date</th>
                        <th class="px-5 py-2">État</th>
                        <th class="px-5 py-2">Équipement · capteur</th>
                        <th class="px-5 py-2">Message</th>
                        @if($gerer)<th class="w-12 px-3 py-2"><span class="sr-only">Actions</span></th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-graphite-100">
                    @forelse($events as $event)
                        <tr :class="choix.includes('{{ $event->id }}') && 'bg-nere-50/50'">
                            @if($gerer)
                                <td class="py-2.5 pl-5">
                                    <input type="checkbox" name="ids[]" value="{{ $event->id }}" x-model="choix" class="rounded border-graphite-300 text-nere-700 focus:ring-nere-600"
                                           aria-label="Sélectionner l'entrée du {{ $event->created_at->format('d/m/Y H:i:s') }}">
                                </td>
                            @endif
                            <td class="whitespace-nowrap px-5 py-2.5 text-graphite-500">{{ $event->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="px-5 py-2.5">@if($event->to_status) @include('intranet.monitor.partials.badge', ['status' => $event->to_status]) @endif</td>
                            <td class="px-5 py-2.5">
                                <a href="{{ route('intranet.monitor.sensors.show', $event->sensor) }}" class="font-medium text-graphite-900 hover:text-nere-700">{{ $event->sensor->device->name }} · {{ $event->sensor->name }}</a>
                            </td>
                            <td class="px-5 py-2.5 text-graphite-700">{{ $event->message }}@if($event->user) · {{ $event->user->name }}@endif</td>
                            @if($gerer)
                                <td class="px-3 py-2.5 text-right">
                                    <button type="submit" form="journal-suppr-{{ $event->id }}" title="Archiver"
                                            aria-label="Archiver l'entrée du {{ $event->created_at->format('d/m/Y H:i:s') }}"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-full text-graphite-400 transition hover:bg-red-50 hover:text-red-700">
                                        <x-icone nom="archive" class="h-4 w-4" />
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $gerer ? 6 : 4 }}" class="px-5 py-4 text-graphite-600">Aucun événement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </form>

    @if($gerer)
        @foreach($events as $event)
            <form method="POST" action="{{ route('intranet.monitor.logs.destroy') }}" id="journal-suppr-{{ $event->id }}" class="hidden"
                  onsubmit="return confirm('Archiver cette entrée ? Elle sera retirée du journal et conservée dans un fichier sur le serveur.')">
                @csrf
                @method('DELETE')
                <input type="hidden" name="ids[]" value="{{ $event->id }}">
            </form>
        @endforeach
    @endif
</x-intranet-layout>
