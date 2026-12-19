<!-- Search Modal (Cmd+K) -->
<div 
    x-data="window.IntranetModules.initGlobalSearch()"
    @open-search.window="open()"
>
    <!-- Modal Overlay -->
    <div 
        x-show="isOpen"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-graphite-900/50 backdrop-blur-sm z-50"
        style="display: none;"
    >
        <!-- Modal Content -->
        <div class="flex items-start justify-center min-h-screen pt-20 px-4">
            <div 
                @click.away="close()"
                @keydown.escape="close()"
                @keydown.down.prevent="selectNext()"
                @keydown.up.prevent="selectPrevious()"
                @keydown.enter.prevent="selectResult()"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 scale-95"
                x-trap="isOpen"
                role="dialog"
                aria-modal="true"
                aria-label="Recherche globale"
                class="w-full max-w-2xl bg-white rounded-xl shadow-2xl overflow-hidden"
            >
                
                <!-- Search Input -->
                <div class="relative border-b border-graphite-200">
                    <x-icone nom="search" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-graphite-400" />
                    <input 
                        x-model="query"
                        @input.debounce.300ms="search()"
                        type="text"
                        role="combobox"
                        aria-label="Rechercher dans l'intranet"
                        aria-controls="search-results"
                        aria-autocomplete="list"
                        :aria-expanded="(results.length > 0).toString()"
                        :aria-activedescendant="results.length > 0 ? `search-result-${selectedIndex}` : null"
                        autocomplete="off"
                        placeholder="Rechercher des employés, départements, documents..."
                        class="w-full pl-12 pr-4 py-4 text-lg bg-transparent border-0 focus:ring-0 focus:outline-none text-graphite-900 placeholder-graphite-400"
                    />
                </div>

                <!-- Search Results -->
                <div class="max-h-96 overflow-y-auto">
                    
                    <!-- Empty State -->
                    <div 
                        x-show="query.length < 2 && !loadError"
                        class="p-8 text-center"
                    >
                        <x-icone nom="search" class="w-16 h-16 mx-auto text-graphite-300 mb-4" />
                        <p class="text-graphite-600 mb-2">Rechercher dans l'intranet</p>
                        <p class="text-sm text-graphite-500">
                            Employés · Départements · Annonces · Documents · Événements
                        </p>
                        <p x-show="query.length === 1" class="mt-2 text-sm font-medium text-graphite-700">
                            Tapez au moins 2 caractères
                        </p>
                    </div>

                    <!-- Loading -->
                    <p x-show="loading && query.length >= 2" role="status" class="p-8 text-center text-graphite-600">
                        Chargement de la recherche...
                    </p>

                    <!-- Load Error -->
                    <div x-show="loadError" role="alert" class="p-8 text-center">
                        <p class="text-graphite-900 font-medium mb-1">La recherche est momentanément indisponible</p>
                        <p class="text-sm text-graphite-600 mb-4">Vérifiez votre connexion au réseau, puis réessayez.</p>
                        <button type="button" @click="loadSearchData()" @keydown.enter.stop class="bouton-secondaire">Réessayer</button>
                    </div>

                    <!-- No Results -->
                    <div 
                        x-show="fuse && query.length >= 2 && results.length === 0"
                        class="p-8 text-center"
                    >
                        <x-illustration nom="searching-data" class="mx-auto mb-4 h-32 w-auto" />
                        <p class="text-graphite-600 mb-1">Aucun résultat trouvé</p>
                        <p class="text-sm text-graphite-500">
                            Essayez avec d'autres mots-clés
                        </p>
                    </div>

                    <!-- Results List -->
                    <ul x-show="results.length > 0" id="search-results" role="listbox" aria-label="Résultats" class="py-2">
                        <template x-for="(result, index) in results" :key="result.id">
                            <li role="presentation">
                                <button
                                    type="button"
                                    role="option"
                                    tabindex="-1"
                                    :id="`search-result-${index}`"
                                    :aria-selected="(index === selectedIndex).toString()"
                                    @click="navigateTo(result)"
                                    :class="{ 'bg-graphite-50': index === selectedIndex }"
                                    class="w-full flex items-center gap-4 px-4 py-3 hover:bg-graphite-50 transition text-left"
                                >
                                    <!-- Icon/Avatar -->
                                    <div class="flex-shrink-0">
                                        <span 
                                            x-text="getResultIcon(result.type)"
                                            class="text-2xl"
                                        ></span>
                                    </div>

                                    <!-- Content -->
                                    <div class="flex-1 min-w-0">
                                        <div class="font-medium text-graphite-900" x-html="highlight(result, 'title')"></div>
                                        <div 
                                            x-show="result.description"
                                            class="text-sm text-graphite-500 truncate" 
                                            x-html="highlight(result, 'description')"
                                        ></div>
                                    </div>

                                    <!-- Type Badge -->
                                    <div class="flex-shrink-0">
                                        <span 
                                            class="px-2 py-1 text-xs font-medium rounded bg-graphite-100 text-graphite-600"
                                            x-text="getTypeLabel(result.type)"
                                        ></span>
                                    </div>
                                </button>
                            </li>
                        </template>
                    </ul>

                </div>

                <!-- Footer -->
                <div class="border-t border-graphite-200 px-4 py-3 bg-graphite-50 flex items-center justify-between text-xs text-graphite-500">
                    <div class="flex items-center gap-4">
                        <span class="flex items-center gap-1">
                            <kbd class="px-2 py-1 bg-white border border-graphite-200 rounded">↑</kbd>
                            <kbd class="px-2 py-1 bg-white border border-graphite-200 rounded">↓</kbd>
                            <span class="ml-1">Naviguer</span>
                        </span>
                        <span class="flex items-center gap-1">
                            <kbd class="px-2 py-1 bg-white border border-graphite-200 rounded">↵</kbd>
                            <span class="ml-1">Ouvrir</span>
                        </span>
                        <span class="flex items-center gap-1">
                            <kbd class="px-2 py-1 bg-white border border-graphite-200 rounded">Esc</kbd>
                            <span class="ml-1">Fermer</span>
                        </span>
                    </div>
                    <span class="hidden sm:inline">Recherche globale</span>
                </div>

            </div>
        </div>
    </div>
</div>
