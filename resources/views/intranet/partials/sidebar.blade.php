@php($currentUser = auth()->user())
@php($enabledModules = app(\App\Support\IntranetModuleRegistry::class)->all())

<aside
    id="intranet-sidebar"
    :class="sidebarOpen && 'translate-x-0!'"
    class="intranet-sidebar fixed inset-y-0 left-0 z-40 flex w-72 shrink-0 -translate-x-full flex-col border-r border-graphite-200 bg-white transition-transform duration-200 lg:static lg:z-0 lg:translate-x-0"
    aria-label="Navigation principale"
>
    <div class="flex h-16 items-center justify-between gap-3 border-b border-graphite-200 px-4">
        <a href="{{ route('intranet.dashboard') }}" class="sidebar-logo flex min-w-0 flex-1 items-center justify-center rounded-lg bg-graphite-900 px-3 py-2" aria-label="NÉRÉ Mining, accueil">
            <img src="{{ asset('images/logo-nere-mining.png') }}" alt="NÉRÉ Mining" class="h-10 w-auto">
        </a>
        <button
            type="button"
            onclick="nereToggleSidebar()"
            data-sidebar-collapse
            class="sidebar-collapse hidden shrink-0 rounded-lg p-2 text-graphite-600 hover:bg-graphite-100 lg:inline-flex"
            aria-controls="intranet-sidebar"
            aria-label="Rabattre ou déployer le menu"
            title="Rabattre ou déployer le menu"
        >
            <x-icone nom="chevrons-left" class="h-5 w-5" />
        </button>
        <button
            type="button"
            @click="sidebarOpen = false"
            class="rounded-lg p-2 text-graphite-600 hover:bg-graphite-100 lg:hidden"
            aria-label="Fermer le menu"
        >
            <x-icone nom="x" class="h-5 w-5" />
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-5" aria-label="Sections de l’intranet">
        <section id="intranet-personal-section" aria-labelledby="nav-personal-heading">
            <h2 id="nav-personal-heading" class="mb-2 px-3 text-[11px] font-bold uppercase tracking-wider text-graphite-500">Mon espace</h2>
            <ul class="space-y-1">
                <li>
                    <a id="intranet-home-link" href="{{ route('intranet.dashboard') }}"
                       @if(request()->routeIs('intranet.dashboard')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.dashboard') ? 'active' : '' }}">
                        <x-icone nom="house" class="h-5 w-5" />
                        <span>Accueil</span>
                    </a>
                </li>
                <li>
                    <a id="intranet-requests-link" href="{{ route('intranet.submissions.index') }}"
                       @if(request()->routeIs('intranet.submissions.index', 'intranet.submissions.show', 'intranet.submissions.store', 'intranet.submissions.update', 'intranet.submissions.destroy')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.submissions.index', 'intranet.submissions.show', 'intranet.submissions.store', 'intranet.submissions.update', 'intranet.submissions.destroy') ? 'active' : '' }}">
                        <x-icone nom="file-text" class="h-5 w-5" />
                        <span>Mes demandes</span>
                    </a>
                </li>
                @if($enabledModules['time_off']['enabled'])
                <li>
                    <a id="intranet-time-off-link" href="{{ route('intranet.time-off.index') }}"
                       @if(request()->routeIs('intranet.time-off.index', 'intranet.time-off.create')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.time-off.index', 'intranet.time-off.create') ? 'active' : '' }}">
                        <x-icone nom="calendar" class="h-5 w-5" />
                        <span>Mes congés</span>
                    </a>
                </li>
                @endif
                @if($enabledModules['chat']['enabled'])
                @php($chatUnread = array_sum(\App\Models\ChatRoom::unreadCountsFor($currentUser)))
                <li>
                    <a id="intranet-chat-link" href="{{ route('intranet.chat.index') }}"
                       @if(request()->routeIs('intranet.chat.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.chat.*') ? 'active' : '' }}">
                        <x-icone nom="messages-square" class="h-5 w-5" />
                        <span>Chat</span>
                        @if($chatUnread > 0)
                            <span class="ml-auto rounded-full bg-nere-600 px-2 py-0.5 text-xs font-semibold text-white">{{ $chatUnread > 99 ? '99+' : $chatUnread }}<span class="sr-only"> message(s) non lu(s)</span></span>
                        @endif
                    </a>
                </li>
                @endif
                @if(isset($enabledModules['payroll']) && ($enabledModules['payroll']['enabled'] || $currentUser->is_super_admin) && $currentUser->payslips()->whereHas('period', fn ($q) => $q->where('status', 'closed'))->exists())
                <li>
                    <a id="intranet-payslips-link" href="{{ route('intranet.payslips.index') }}"
                       @if(request()->routeIs('intranet.payslips.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.payslips.*') ? 'active' : '' }}">
                        <x-icone nom="file-text" class="h-5 w-5" />
                        <span>Mes bulletins</span>
                    </a>
                </li>
                @endif
                @if(isset($enabledModules['payroll']) && ($enabledModules['payroll']['enabled'] || $currentUser->is_super_admin) && $currentUser->hasPermission('payroll.manage'))
                <li>
                    <a id="intranet-payroll-link" href="{{ route('payroll.index') }}"
                       @if(request()->routeIs('payroll.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('payroll.*') ? 'active' : '' }}">
                        <x-icone nom="banknote" class="h-5 w-5" />
                        <span>Paie</span>
                        @unless($enabledModules['payroll']['enabled'])
                            <span class="ml-auto rounded bg-graphite-200 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-graphite-700">Masqué</span>
                        @endunless
                    </a>
                </li>
                @endif
                <li>
                    <a id="intranet-feedback-link" href="{{ route('intranet.feedback.create') }}"
                       @if(request()->routeIs('intranet.feedback.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.feedback.*') ? 'active' : '' }}">
                        <x-icone nom="message-square-text" class="h-5 w-5" />
                        <span>Donner mon avis</span>
                    </a>
                </li>
            </ul>
        </section>

        <section id="intranet-services-section" class="mt-6" aria-labelledby="nav-services-heading">
            <h2 id="nav-services-heading" class="mb-2 px-3 text-[11px] font-bold uppercase tracking-wider text-graphite-500">Services</h2>
            <ul class="space-y-1">
                @if($enabledModules['forms']['enabled'])
                <li>
                    <a href="{{ route('intranet.forms.index') }}"
                       @if(request()->routeIs('intranet.forms.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.forms.*') ? 'active' : '' }}">
                        <x-icone nom="plus" class="h-5 w-5" />
                        <span>Faire une demande</span>
                    </a>
                </li>
                @endif
                @if($enabledModules['knowledge_base']['enabled'])
                <li>
                    <a href="{{ route('intranet.knowledge-base.index') }}"
                       @if(request()->routeIs('intranet.knowledge-base.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.knowledge-base.*') ? 'active' : '' }}">
                        <x-icone nom="book-open" class="h-5 w-5" />
                        <span>Base de connaissances</span>
                    </a>
                </li>
                @endif
                @if($enabledModules['tickets']['enabled'])
                <li>
                    <a href="{{ route('intranet.tickets.index') }}"
                       @if(request()->routeIs('intranet.tickets.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.tickets.*') ? 'active' : '' }}">
                        <x-icone nom="life-buoy" class="h-5 w-5" />
                        <span>Support informatique</span>
                    </a>
                </li>
                @endif
                @if($enabledModules['forms']['enabled'] && $currentUser->hasDepartmentProcessingAccess())
                    <li>
                        <a id="intranet-queue-link" href="{{ route('intranet.submissions.queue') }}"
                           @if(request()->routeIs('intranet.submissions.queue')) aria-current="page" @endif
                           class="sidebar-link {{ request()->routeIs('intranet.submissions.queue') ? 'active' : '' }}">
                            <x-icone nom="list-checks" class="h-5 w-5" />
                            <span>Demandes à traiter</span>
                        </a>
                    </li>
                @endif
            </ul>
        </section>

        <section id="intranet-company-section" class="mt-6" aria-labelledby="nav-company-heading">
            <h2 id="nav-company-heading" class="mb-2 px-3 text-[11px] font-bold uppercase tracking-wider text-graphite-500">Vie de l’entreprise</h2>
            <ul class="space-y-1">
                <li>
                    <a href="{{ route('intranet.announcements.index') }}"
                       @if(request()->routeIs('intranet.announcements.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.announcements.*') ? 'active' : '' }}">
                        <x-icone nom="megaphone" class="h-5 w-5" />
                        <span>Annonces</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('intranet.calendar') }}"
                       @if(request()->routeIs('intranet.calendar', 'intranet.calendar.events', 'intranet.calendar.department-events.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.calendar', 'intranet.calendar.events', 'intranet.calendar.department-events.*') ? 'active' : '' }}">
                        <x-icone nom="calendar" class="h-5 w-5" />
                        <span>Agenda</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('intranet.departments.index') }}"
                       @if(request()->routeIs('intranet.departments.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.departments.*') ? 'active' : '' }}">
                        <x-icone nom="building-2" class="h-5 w-5" />
                        <span>Départements</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('intranet.directory') }}"
                       @if(request()->routeIs('intranet.directory')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.directory') ? 'active' : '' }}">
                        <x-icone nom="users" class="h-5 w-5" />
                        <span>Annuaire</span>
                    </a>
                </li>
                @if($enabledModules['resources']['enabled'])
                <li>
                    <a href="{{ route('intranet.resources') }}"
                       @if(request()->routeIs('intranet.resources*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.resources*') ? 'active' : '' }}">
                        <x-icone nom="file-text" class="h-5 w-5" />
                        <span>Ressources</span>
                    </a>
                </li>
                @endif
                @if(config('monitor.show_in_menu'))
                @can('monitor')
                <li>
                    <a href="{{ route('intranet.monitor.index') }}"
                       @if(request()->routeIs('intranet.monitor.*')) aria-current="page" @endif
                       class="sidebar-link {{ request()->routeIs('intranet.monitor.*') ? 'active' : '' }}">
                        <x-icone nom="activity" class="h-5 w-5" />
                        <span>Supervision réseau</span>
                    </a>
                </li>
                @endcan
                @endif
            </ul>
        </section>

        @if($currentUser->is_super_admin || $currentUser->isDepartmentHead())
            <section id="intranet-management-section" class="mt-6" aria-labelledby="nav-management-heading">
                <h2 id="nav-management-heading" class="mb-2 px-3 text-[11px] font-bold uppercase tracking-wider text-graphite-500">Pilotage</h2>
                <ul class="space-y-1">
                    <li>
                        <a href="{{ route('intranet.analytics') }}"
                           @if(request()->routeIs('intranet.analytics')) aria-current="page" @endif
                           class="sidebar-link {{ request()->routeIs('intranet.analytics') ? 'active' : '' }}">
                            <x-icone nom="chart-column" class="h-5 w-5" />
                            <span>Analytics</span>
                        </a>
                    </li>
                    <li>
                        <a id="intranet-department-management-link" href="{{ route('intranet.departments.manage.index') }}"
                           @if(request()->routeIs('intranet.departments.manage.*')) aria-current="page" @endif
                           class="sidebar-link {{ request()->routeIs('intranet.departments.manage.*') ? 'active' : '' }}">
                            <x-icone nom="users" class="h-5 w-5" />
                            <span>{{ $currentUser->is_super_admin ? 'Gestion des départements' : 'Mon département' }}</span>
                        </a>
                    </li>
                    @if($enabledModules['time_off']['enabled'])
                    <li>
                        <a id="intranet-time-off-approvals-link" href="{{ route('intranet.time-off.approvals') }}"
                           @if(request()->routeIs('intranet.time-off.approvals')) aria-current="page" @endif
                           class="sidebar-link {{ request()->routeIs('intranet.time-off.approvals') ? 'active' : '' }}">
                            <x-icone nom="shield-check" class="h-5 w-5" />
                            <span>Approbation des congés</span>
                        </a>
                    </li>
                    @endif
                    @if($currentUser->is_super_admin)
                        <li>
                            <a href="{{ route('admin.settings') }}"
                               @if(request()->routeIs('admin.*')) aria-current="page" @endif
                               class="sidebar-link {{ request()->routeIs('admin.*') ? 'active' : '' }}">
                                <x-icone nom="settings" class="h-5 w-5" />
                                <span>Administration</span>
                            </a>
                        </li>
                    @endif
                </ul>
            </section>
        @endif
    </nav>
</aside>

<div
    x-show="sidebarOpen"
    @click="sidebarOpen = false"
    x-transition:enter="transition-opacity ease-linear duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition-opacity ease-linear duration-200"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="fixed inset-0 z-30 bg-graphite-900/50 lg:hidden"
    style="display: none;"
></div>
