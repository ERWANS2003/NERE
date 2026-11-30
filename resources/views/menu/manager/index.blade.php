@extends('menu.layout')

@section('title', 'Gestion des semaines de menus')

@section('content')
    <section class="mb-8 flex flex-col gap-5 border-b border-graphite-200 pb-6 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <span class="inline-flex items-center gap-2 tag-service">
                    <x-icone nom="calendar" class="h-4 w-4" />
                    Espace gestionnaire
            </span>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-graphite-950 sm:text-4xl">Gestion des menus</h1>
            <p class="mt-3 max-w-xl text-sm leading-6 text-graphite-600 sm:text-base">Préparez les menus de la semaine, partagez le lien aux équipes et exportez les commandes pour la restauration.</p>
        </div>
        <div class="flex shrink-0 flex-wrap gap-2">
        <a href="{{ route('menu.manager.guests') }}" data-tour="menu-gestion-personnes" class="inline-flex min-h-11 items-center justify-center rounded-md border border-graphite-300 bg-white px-4 py-2 text-sm font-semibold text-graphite-700 transition hover:bg-graphite-50 hover:text-nere-700">Personnes sans compte</a>
        <a href="{{ route('menu.manager.create') }}" data-tour="menu-gestion-preparer" class="bouton-primaire min-h-11 shrink-0 rounded-md">
            <x-icone nom="plus" class="h-5 w-5" />
            Préparer une semaine
        </a>
        </div>
    </section>

    <div class="mb-4 flex items-end justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold tracking-tight text-graphite-900">Semaines de menus</h2>
            <p class="mt-1 text-sm text-graphite-600">Suivez les inscriptions et les périodes publiées.</p>
        </div>
        <span class="inline-flex shrink-0 items-center gap-2 rounded-md bg-graphite-50 px-3 py-1.5 text-xs font-semibold text-graphite-600">{{ $campaigns->total() }} semaine(s)</span>
    </div>

    <div class="space-y-4">
        @forelse($campaigns as $campaign)
            <section class="overflow-hidden rounded-lg border border-graphite-200 bg-white">
                <div class="flex flex-col gap-5 p-5 sm:p-6 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex min-w-0 items-start gap-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md @if($campaign->status === 'open') bg-green-50 text-green-700 @elseif($campaign->status === 'draft') bg-or-50 text-graphite-700 @else bg-graphite-100 text-graphite-500 @endif">
                            <x-icone nom="calendar" class="h-6 w-6" />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base font-bold text-graphite-900 sm:text-lg">{{ $campaign->title }}</h3>
                                <span class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold @if($campaign->status === 'open') bg-green-50 text-green-800 @elseif($campaign->status === 'draft') bg-or-50 text-graphite-800 @else bg-graphite-100 text-graphite-600 @endif">
                                    <span class="h-1.5 w-1.5 rounded-full @if($campaign->status === 'open') bg-green-500 @elseif($campaign->status === 'draft') bg-or-600 @else bg-graphite-400 @endif"></span>
                                    {{ ['draft' => 'Brouillon', 'open' => 'Inscriptions ouvertes', 'closed' => 'Clôturée'][$campaign->status] ?? $campaign->status }}
                                </span>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-graphite-600">
                                <span class="inline-flex items-center gap-1.5"><x-icone nom="calendar" class="h-4 w-4 text-graphite-400" />{{ $campaign->starts_on->format('d/m/Y') }} – {{ $campaign->ends_on->format('d/m/Y') }}</span>
                                <span class="inline-flex items-center gap-1.5"><x-icone nom="users" class="h-4 w-4 text-graphite-400" />{{ $campaign->registrations_count }} inscription(s)</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-2 lg:justify-end" data-tour="menu-gestion-actions">
                        @if($campaign->status !== 'draft')
                            <a href="{{ route('menu.registration.show', $campaign->link_token) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-md border border-graphite-300 bg-white px-3.5 py-2 text-sm font-semibold text-graphite-700 transition hover:bg-graphite-50 hover:text-nere-700" target="_blank" rel="noopener">
                                <x-icone nom="external-link" class="h-4 w-4" />
                                Ouvrir le lien
                            </a>
                            <a href="{{ route('menu.manager.export', $campaign) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-md bg-graphite-800 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-graphite-900">
                                <x-icone nom="download" class="h-4 w-4" />
                                Export Excel
                            </a>
                        @endif
                        @if($campaign->status === 'draft')
                            <form method="POST" action="{{ route('menu.manager.publish', $campaign) }}" onsubmit="return confirm('Publier cette semaine ? Les employés désignés seront notifiés.')">
                                @csrf
                                <button class="inline-flex min-h-10 items-center justify-center rounded-md bg-nere-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-nere-700">Publier</button>
                            </form>
                        @else
                            <a href="{{ route('menu.manager.tracking', $campaign) }}" class="inline-flex min-h-10 items-center justify-center rounded-md border border-graphite-300 bg-white px-3.5 py-2 text-sm font-semibold text-graphite-700 transition hover:bg-graphite-50 hover:text-nere-700">Suivi des choix</a>
                        @endif
                        @if(in_array($campaign->status, ['draft', 'open'], true))
                            <a href="{{ route('menu.manager.edit', $campaign) }}" class="inline-flex min-h-10 items-center justify-center rounded-md border border-graphite-300 bg-white px-3.5 py-2 text-sm font-semibold text-graphite-700 transition hover:bg-graphite-50 hover:text-nere-700">Modifier</a>
                        @endif
                        @if($campaign->status === 'draft')
                            <form method="POST" action="{{ route('menu.manager.destroy', $campaign) }}" onsubmit="return confirm('Supprimer ce brouillon ?')">
                                @csrf
                                @method('DELETE')
                                <button class="inline-flex min-h-10 items-center justify-center rounded-md px-3 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50">Supprimer</button>
                            </form>
                        @endif
                        @if($campaign->status === 'open')
                            <form method="POST" action="{{ route('menu.manager.reminder', $campaign) }}"
                                  onsubmit="return confirm('Envoyer un rappel par e-mail aux employés qui n\'ont pas encore choisi ?')">
                                @csrf
                                <button type="submit"
                                    class="inline-flex min-h-10 items-center justify-center gap-2 rounded-md border border-or-400 bg-or-50 px-3.5 py-2 text-sm font-semibold text-graphite-800 transition hover:bg-or-100">
                                    <x-icone nom="bell" class="h-4 w-4" />
                                    Rappel e-mail
                                    @if($campaign->reminder_sent_at)
                                        <span class="text-xs font-normal text-graphite-500">(dernier : {{ $campaign->reminder_sent_at->locale('fr')->diffForHumans() }})</span>
                                    @endif
                                </button>
                            </form>
                            <form method="POST" action="{{ route('menu.manager.close', $campaign) }}" onsubmit="return confirm('Clôturer les inscriptions ?')">
                                @csrf
                                <button class="inline-flex min-h-10 items-center justify-center rounded-md px-3 py-2 text-sm font-semibold text-graphite-600 transition hover:bg-red-50 hover:text-red-700">Clôturer</button>
                            </form>
                        @endif
                        @if($campaign->status === 'closed')
                            <form method="POST" action="{{ route('menu.manager.reopen', $campaign) }}" onsubmit="return confirm('Rouvrir les inscriptions de cette semaine ?')">
                                @csrf
                                <button class="inline-flex min-h-10 items-center justify-center rounded-md border border-graphite-300 bg-white px-3.5 py-2 text-sm font-semibold text-graphite-700 transition hover:bg-graphite-50 hover:text-nere-700">Rouvrir</button>
                            </form>
                            <form method="POST" action="{{ route('menu.manager.destroy', $campaign) }}" onsubmit="return confirm('Supprimer définitivement cette semaine et tous les choix enregistrés ? Pensez à faire l’export Excel avant.')">
                                @csrf
                                @method('DELETE')
                                <button class="inline-flex min-h-10 items-center justify-center rounded-md px-3 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50">Supprimer</button>
                            </form>
                        @endif
                    </div>
                </div>
                @if($campaign->status !== 'draft')
                    <div class="border-t border-graphite-100 px-5 py-3 sm:px-6" data-tour="menu-gestion-lien">
                        <p class="text-xs font-semibold uppercase tracking-wider text-graphite-500">Lien à transmettre</p>
                        <a class="mt-1 block truncate text-sm font-medium text-nere-700 hover:text-nere-800 hover:underline" href="{{ route('menu.registration.show', $campaign->link_token) }}">{{ route('menu.registration.show', $campaign->link_token) }}</a>
                    </div>
                @endif
            </section>
        @empty
            <div class="rounded-lg border border-graphite-200 bg-white px-6 py-10 text-center">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-md bg-graphite-50 text-graphite-500"><x-icone nom="calendar" class="h-7 w-7" /></span>
                <h3 class="mt-4 font-bold text-graphite-900">Aucune semaine préparée</h3>
                <p class="mt-1 text-sm text-graphite-600">Créez une semaine pour publier les choix de menus aux employés.</p>
                <a href="{{ route('menu.manager.create') }}" class="bouton-primaire mt-5 min-h-11 rounded-md">
                    <x-icone nom="plus" class="h-4 w-4" />
                    Créer la première semaine
                </a>
            </div>
        @endforelse
    </div>
    <div class="mt-6">{{ $campaigns->links() }}</div>
@endsection
