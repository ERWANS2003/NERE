@php
    $breadcrumbs = [
        ['label' => 'Annuaire'],
    ];
@endphp

<x-intranet-layout title="Annuaire" :breadcrumbs="$breadcrumbs">

    {{-- En-tête --}}
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-graphite-900 mb-2">
                Annuaire des employés
            </h1>
            <p class="text-graphite-600">
                Trouvez rapidement les coordonnées de vos collègues
            </p>
        </div>
        <x-illustration nom="scenes/discussion" class="hidden h-32 w-auto shrink-0 lg:block" />
    </div>

    {{-- Barre de recherche --}}
    <form method="GET" data-live-search data-tour="annuaire-recherche" class="bg-white rounded-lg border border-graphite-200 p-4 mb-4">
        <div class="flex flex-col sm:flex-row gap-3">
            <div class="relative flex-1">
                <x-icone nom="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-graphite-400" />
                <input
                    type="text"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Rechercher par nom, email ou poste..."
                    class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-graphite-300 text-sm text-graphite-900 placeholder:text-graphite-400 focus:border-nere-600 focus:ring-2 focus:ring-nere-600/20"
                >
            </div>
            {{-- Conserver le filtre département actif lors d'une recherche --}}
            @if(request('department'))
                <input type="hidden" name="department" value="{{ request('department') }}">
            @endif
            <button type="submit" class="bouton-primaire">
                Rechercher
            </button>
            @if(request('search') || request('department'))
                <a href="{{ route('intranet.directory') }}" class="bouton-secondaire">
                    Réinitialiser
                </a>
            @endif
        </div>
    </form>

    {{-- Filtres département (pills) --}}
    <div class="flex flex-wrap gap-2 mb-6">
        <a href="{{ route('intranet.directory', array_filter(['search' => request('search')])) }}"
           class="px-3 py-1.5 rounded-full text-sm font-medium transition
           {{ !request('department') ? 'bg-nere-600 text-white' : 'bg-white text-graphite-700 border border-graphite-200 hover:bg-graphite-50' }}">
            Tous
        </a>
        @foreach($departments as $dept)
            <a href="{{ route('intranet.directory', array_filter(['search' => request('search'), 'department' => $dept->id])) }}"
               class="px-3 py-1.5 rounded-full text-sm font-medium transition
               {{ request('department') == $dept->id ? 'bg-nere-600 text-white' : 'bg-white text-graphite-700 border border-graphite-200 hover:bg-graphite-50' }}">
                {{ $dept->name }}
            </a>
        @endforeach
    </div>

    {{-- Résultats --}}
    <div class="flex items-center justify-between mb-4">
        <p class="text-sm text-graphite-500">
            {{ $employees->total() }} employé(s) trouvé(s)
        </p>
    </div>

    @if($employees->count() > 0)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" data-tour="annuaire-liste">
            @foreach($employees as $employee)
                <x-employee-card :employee="$employee" />
            @endforeach
        </div>

        <div class="mt-8">
            {{ $employees->links() }}
        </div>
    @else
        <div class="bg-white rounded-lg border border-graphite-200 p-12 text-center">
            <x-illustration nom="location" class="mx-auto mb-4 h-36 w-auto" />
            <p class="text-graphite-600 mb-2">Aucun employé trouvé</p>
            <p class="text-sm text-graphite-500">Essayez de modifier vos critères de recherche</p>
        </div>
    @endif

</x-intranet-layout>
