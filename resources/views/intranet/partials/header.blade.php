<!-- Header -->
<header class="intranet-header shrink-0 border-b border-graphite-200 bg-white">
    
    <!-- Navigation, search, notifications and user profile -->
    <div class="flex min-h-16 min-w-0 items-center justify-between gap-2 px-3 sm:gap-5 sm:px-6">
        
        <div class="flex min-w-0 flex-1 items-center gap-1.5 sm:gap-4">
            <button
                @click="sidebarOpen = !sidebarOpen"
                :aria-expanded="sidebarOpen.toString()"
                aria-controls="intranet-sidebar"
                class="rounded-lg p-2 text-graphite-600 transition hover:bg-graphite-100 lg:hidden"
                aria-label="Ouvrir le menu"
            >
                <x-icone nom="menu" class="h-6 w-6" />
            </button>

            <button
                @click="$dispatch('open-search')"
                id="intranet-search-trigger"
                class="flex w-full max-w-xl min-w-0 items-center gap-3 rounded-xl border border-graphite-200 bg-graphite-50 px-3 py-2.5 transition hover:border-nere-200 hover:bg-white sm:px-4"
                aria-label="Ouvrir la recherche"
                aria-keyshortcuts="Control+K Meta+K"
            >
                <x-icone nom="search" class="h-5 w-5 shrink-0 text-nere-600" />
                <span class="hidden flex-1 truncate text-left text-sm text-graphite-500 min-[380px]:block">Rechercher dans l’intranet...</span>
            </button>
        </div>

        <div class="flex min-w-0 shrink-0 items-center gap-1 sm:gap-3 lg:gap-5">

        <button
            type="button"
            data-pwa-install
            hidden
            class="inline-flex items-center gap-2 rounded-lg bg-nere-700 px-3 py-2 text-sm font-semibold text-white transition hover:bg-nere-800 focus:outline-none focus:ring-2 focus:ring-nere-500 focus:ring-offset-2"
        >
            <x-icone nom="download" class="h-4 w-4" />
            <span class="hidden sm:inline">Installer l’application</span>
            <span class="sm:hidden">Installer</span>
        </button>

        <x-theme-toggle />

        <!-- Notifications -->
        <x-notification-dropdown />

        <!-- Current Date -->
        <div class="hidden md:flex items-center gap-2 text-sm text-graphite-600">
            <x-icone nom="calendar" class="w-5 h-5" />
            <span class="font-medium">
                {{ \Carbon\Carbon::now()->locale('fr')->isoFormat('dddd D MMMM YYYY') }}
            </span>
        </div>

        <!-- User Profile Dropdown -->
        <div class="relative" x-data="{ open: false }" @open-intranet-profile.window="open = true" @close-intranet-profile.window="open = false">
            
            <!-- Trigger -->
            <button 
                @click="open = !open"
                @click.away="open = false"
                id="intranet-profile-trigger"
                :aria-expanded="open.toString()"
                aria-controls="intranet-profile-menu"
                class="flex items-center gap-3 hover:bg-graphite-50 rounded-lg px-3 py-2 transition"
            >
                <!-- Avatar -->
                <x-avatar 
                    :user="auth()->user()" 
                    size="md" 
                />
                
                <!-- User Info -->
                <div class="hidden lg:block text-left">
                    <div class="text-sm font-semibold text-graphite-900">
                        {{ auth()->user()->name }}
                    </div>
                    <div class="text-xs text-graphite-500">
                        {{ auth()->user()->job_title ?: (auth()->user()->is_super_admin ? 'Administrateur' : 'Employé') }}
                    </div>
                </div>

                <!-- Chevron -->
                <x-icone nom="chevron-down" class="w-4 h-4 text-graphite-400 transition-transform" ::class="{ 'rotate-180': open }" />
            </button>

            <!-- Dropdown Menu -->
            <div 
                id="intranet-profile-menu"
                x-show="open"
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="absolute right-0 mt-2 w-56 bg-white border border-graphite-200 rounded-lg shadow-lg py-1 z-50"
                style="display: none;"
            >
                
                <!-- User Info (Mobile) -->
                <div class="lg:hidden px-4 py-3 border-b border-graphite-200">
                    <div class="text-sm font-semibold text-graphite-900">
                        {{ auth()->user()->name }}
                    </div>
                    <div class="text-xs text-graphite-500">
                        {{ auth()->user()->email }}
                    </div>
                </div>

                <!-- Profile Link -->
                <a 
                    href="{{ route('profile.edit') }}" 
                    class="flex items-center gap-3 px-4 py-2 text-sm text-graphite-700 hover:bg-graphite-50 transition"
                >
                    <x-icone nom="user" class="w-5 h-5 text-graphite-400" />
                    Mon profil
                </a>

                <button
                    type="button"
                    @click="$dispatch('open-intranet-tutorial'); open = false"
                    class="flex w-full items-center gap-3 px-4 py-2 text-left text-sm text-graphite-700 transition hover:bg-graphite-50"
                >
                    <x-icone nom="circle-help" class="h-5 w-5 text-graphite-400" />
                    Revoir le tutoriel
                </button>

                <a href="{{ route('intranet.help') }}" class="flex w-full items-center gap-3 px-4 py-2 text-left text-sm text-graphite-700 transition hover:bg-graphite-50">
                    <x-icone nom="book-open" class="h-5 w-5 text-graphite-400" />
                    Centre d’aide et guides
                </a>

                <!-- Mes Demandes -->
                <a 
                    href="{{ route('intranet.submissions.index') }}" 
                    class="flex items-center gap-3 px-4 py-2 text-sm text-graphite-700 hover:bg-graphite-50 transition"
                >
                    <x-icone nom="file-text" class="w-5 h-5 text-graphite-400" />
                    Mes demandes
                </a>

                @if(auth()->user()->hasDepartmentProcessingAccess())
                    <a href="{{ route('intranet.submissions.queue') }}"
                       class="flex items-center gap-3 px-4 py-2 text-sm text-graphite-700 hover:bg-graphite-50 transition">
                        <x-icone nom="list-checks" class="h-5 w-5 text-graphite-400" />
                        Demandes à traiter
                    </a>
                @endif

                <div class="border-t border-graphite-200 my-1"></div>

                <!-- Logout -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button 
                        type="submit"
                        class="w-full flex items-center gap-3 px-4 py-2 text-sm text-nere-700 hover:bg-nere-50 transition"
                    >
                        <x-icone nom="log-out" class="w-5 h-5" />
                        Se déconnecter
                    </button>
                </form>

            </div>

        </div>

        </div>
    </div>

</header>
