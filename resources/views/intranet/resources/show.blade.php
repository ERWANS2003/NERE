@php
    $breadcrumbs = [
        ['label' => 'Ressources', 'url' => route('intranet.resources')],
        ['label' => $resource->title],
    ];
@endphp

<x-intranet-layout :title="$resource->title" :breadcrumbs="$breadcrumbs">

    <div class="max-w-3xl mx-auto">
        <article class="bg-white rounded-xl border border-graphite-200 overflow-hidden">

            <div class="p-6 border-b border-graphite-100">
                <div class="flex items-center gap-3 mb-3 text-sm">
                    <span class="px-2 py-0.5 rounded bg-graphite-100 text-graphite-700 font-semibold uppercase text-xs">
                        {{ $resource->file_type === 'link' ? 'Lien interne' : $resource->file_type }}
                    </span>
                    @if($resource->category)
                        <span class="text-graphite-500">{{ $resource->category->name }}</span>
                    @endif
                </div>
                <div class="flex items-start justify-between gap-3">
                    <h1 class="text-2xl font-bold text-graphite-900">{{ $resource->title }}</h1>

                    {{-- Favori (étoile) --}}
                    <form method="POST" action="{{ route('intranet.resources.favorite', $resource) }}" class="flex-shrink-0">
                        @csrf
                        @php $estFavori = $resource->favoritedBy()->whereKey(auth()->id())->exists(); @endphp
                        <button type="submit" class="transition {{ $estFavori ? 'text-or-500' : 'text-graphite-300 hover:text-or-500' }}"
                                title="{{ $estFavori ? 'Retirer des favoris' : 'Ajouter aux favoris' }}"
                                aria-label="{{ $estFavori ? 'Retirer des favoris' : 'Ajouter aux favoris' }}">
                            <x-icone nom="star" class="w-6 h-6" />
                        </button>
                    </form>
                </div>
                @if($resource->description)
                    <p class="mt-2 text-graphite-600">{{ $resource->description }}</p>
                @endif
            </div>

            <div class="p-6 space-y-6">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    @if($resource->department)
                        <div>
                            <dt class="text-graphite-500">Département</dt>
                            <dd class="text-graphite-900 font-medium">{{ $resource->department->name }}</dd>
                        </div>
                    @endif
                    @if($resource->file_size)
                        <div>
                            <dt class="text-graphite-500">Taille</dt>
                            <dd class="text-graphite-900 font-medium">{{ $resource->file_size }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-graphite-500">Téléchargements</dt>
                        <dd class="text-graphite-900 font-medium">{{ $resource->download_count }}</dd>
                    </div>
                    <div>
                        <dt class="text-graphite-500">Ajouté par</dt>
                        <dd class="text-graphite-900 font-medium">{{ $resource->uploader?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-graphite-500">Date d'ajout</dt>
                        <dd class="text-graphite-900 font-medium">{{ $resource->created_at?->format('d/m/Y') }}</dd>
                    </div>
                </dl>

                @if(is_array($resource->tags) && count($resource->tags) > 0)
                    <div class="flex flex-wrap gap-2">
                        @foreach($resource->tags as $tag)
                            <span class="px-2 py-1 rounded bg-graphite-100 text-graphite-600 text-xs">{{ $tag }}</span>
                        @endforeach
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    @if($available)
                        <a href="{{ route('intranet.resources.download', $resource) }}" class="bouton-primaire">
                            <x-icone nom="download" class="w-5 h-5" />
                            {{ $resource->file_type === 'link' ? 'Ouvrir' : 'Télécharger' }}
                        </a>
                    @else
                        <p class="rounded-lg bg-or-50 border border-or-200 px-4 py-3 text-sm text-or-800" role="status">
                            Le fichier n'est pas encore disponible en téléchargement.
                        </p>
                    @endif

                    @can('delete', $resource)
                        <form
                            method="POST"
                            action="{{ route('intranet.resources.destroy', $resource) }}"
                            onsubmit="return confirm('Supprimer définitivement cette ressource ?');"
                        >
                            @csrf
                            @method('DELETE')
                            <x-bouton-danger>Supprimer</x-bouton-danger>
                        </form>
                    @endcan
                </div>
            </div>
        </article>

        <div class="mt-6">
            <a href="{{ route('intranet.resources') }}"
               class="inline-flex items-center gap-2 text-graphite-600 hover:text-graphite-900 font-medium transition">
                <x-icone nom="chevron-left" class="w-5 h-5" />
                Retour aux ressources
            </a>
        </div>
    </div>

</x-intranet-layout>
