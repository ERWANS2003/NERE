<x-intranet-layout title="Annonces">

    <x-intranet.page-header
        title="Annonces"
        description="Toutes les annonces et communications de l'entreprise"
        illustration="annonces"
    >
        <x-slot:actions>
            @can('create', \App\Models\Announcement::class)
                <x-button :href="route('intranet.announcements.create')">
                <x-icone nom="plus" class="w-5 h-5" />
                Nouvelle annonce
                </x-button>
            @endcan
        </x-slot:actions>
    </x-intranet.page-header>

    @if(session('success'))
        <div class="mb-6 rounded-lg bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">
            {{ session('success') }}
        </div>
    @endif

    <!-- Recherche + Filtres -->
    <div class="flex flex-col gap-4 mb-8">
        <x-intranet.filters as-form label="Rechercher et filtrer les annonces" data-live-search class="flex gap-2">
            @if(request('priority'))
                <input type="hidden" name="priority" value="{{ request('priority') }}">
            @endif
            <input
                type="text"
                name="search"
                value="{{ request('search') }}"
                placeholder="Rechercher une annonce..."
                class="champ max-w-sm"
            >
            <x-button type="submit" variant="secondary" class="shrink-0">Rechercher</x-button>
            @if(request('search'))
                <x-button :href="route('intranet.announcements.index', ['priority' => request('priority')])" variant="secondary" class="shrink-0">
                    Réinitialiser
                </x-button>
            @endif
        </x-intranet.filters>

        <x-intranet.filters label="Filtrer les annonces par priorité" class="flex flex-wrap items-center gap-2">
            <x-intranet.filter-link
                :href="route('intranet.announcements.index', ['search' => request('search')])"
                :active="!request('priority')"
            >
                Toutes
            </x-intranet.filter-link>
            <x-intranet.filter-link
                :href="route('intranet.announcements.index', ['priority' => 'urgent', 'search' => request('search')])"
                :active="request('priority') === 'urgent'"
            >
                Urgentes
            </x-intranet.filter-link>
            <x-intranet.filter-link
                :href="route('intranet.announcements.index', ['priority' => 'important', 'search' => request('search')])"
                :active="request('priority') === 'important'"
            >
                Importantes
            </x-intranet.filter-link>
            <x-intranet.filter-link
                :href="route('intranet.announcements.index', ['priority' => 'info', 'search' => request('search')])"
                :active="request('priority') === 'info'"
            >
                Info
            </x-intranet.filter-link>
        </x-intranet.filters>
    </div>

    <!-- Announcements List -->
    <div class="space-y-6">
        @forelse($announcements as $announcement)
            <x-card as="article" flat class="overflow-hidden transition hover:shadow-md">

                <!-- Header -->
                <div class="p-6 border-b border-graphite-100">
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex-1">
                            <div class="flex items-center gap-3 mb-3">
                                <!-- Priority Badge -->
                                <x-badge :type="$announcement->priority === 'urgent' ? 'danger' : ($announcement->priority === 'important' ? 'warning' : 'info')">
                                    {{ ucfirst($announcement->priority) }}
                                </x-badge>

                                <span class="text-xs text-graphite-500">{{ $announcement->department?->name ?? "Toute l'entreprise" }}</span>

                                <!-- Date -->
                                <span class="text-xs text-graphite-500">
                                    {{ $announcement->published_at?->diffForHumans() }}
                                </span>
                            </div>

                            <h2 class="text-xl font-bold text-graphite-900 mb-2">
                                {{ $announcement->title }}
                            </h2>
                        </div>

                        <!-- Creator Avatar -->
                        <x-avatar :user="$announcement->creator" size="md" />
                    </div>
                </div>

                <!-- Content Preview -->
                <div class="p-6">
                    {{-- Texte brut échappé par Blade : une annonce n'est jamais interprétée comme HTML. --}}
                    <p class="text-graphite-700 whitespace-pre-line line-clamp-3">{{ $announcement->body }}</p>

                    <div class="flex items-center justify-between mt-4">
                        <a
                            href="{{ route('intranet.announcements.show', $announcement) }}"
                            class="inline-flex items-center gap-2 text-nere-600 hover:text-nere-700 font-medium text-sm transition"
                        >
                            <span>Lire la suite</span>
                            <x-icone nom="chevron-right" class="w-4 h-4" />
                        </a>

                        @can('update', $announcement)
                            <a href="{{ route('intranet.announcements.edit', $announcement) }}" class="text-sm text-graphite-500 hover:text-graphite-700 font-medium">
                                Modifier
                            </a>
                        @endcan
                    </div>
                </div>

                <!-- Footer -->
                <div class="px-6 py-3 bg-graphite-50 flex items-center justify-between text-xs text-graphite-600">
                    <div class="flex items-center gap-2">
                        <x-icone nom="user" class="w-4 h-4" />
                        <span>{{ $announcement->creator->name }}</span>
                    </div>
                    <div>
                        Publié le {{ $announcement->published_at?->format('d/m/Y à H:i') }}
                    </div>
                </div>

            </x-card>
        @empty
            <x-card class="p-12 text-center">
                <x-illustration :nom="request('search') || request('priority') ? 'searching-data' : 'announcement'" class="mx-auto mb-4 h-40 w-auto" />
                <p class="text-graphite-600 mb-2">Aucune annonce</p>
                <p class="text-sm text-graphite-500">
                    @if(request('search') || request('priority'))
                        Aucun résultat pour ces critères.
                    @else
                        Il n'y a pas d'annonces pour le moment.
                    @endif
                </p>
            </x-card>
        @endforelse
    </div>

    <!-- Pagination -->
    @if($announcements->hasPages())
        <div class="mt-8">
            {{ $announcements->links() }}
        </div>
    @endif

</x-intranet-layout>
