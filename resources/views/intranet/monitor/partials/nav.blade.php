<nav class="-mx-4 mb-6 flex gap-1 overflow-x-auto overflow-y-hidden border-b [scrollbar-width:none] border-graphite-200 px-4 sm:mx-0 sm:px-0" aria-label="Supervision réseau">
    @foreach([
        ['intranet.monitor.index', 'Vue d’ensemble', 'layout-dashboard', ['intranet.monitor.index', 'intranet.monitor.devices.*', 'intranet.monitor.sensors.*', 'intranet.monitor.groups.*']],
        ['intranet.monitor.maps', 'Cartes', 'map', ['intranet.monitor.maps*']],
        ['intranet.monitor.reports', 'Rapports', 'chart-column', ['intranet.monitor.reports']],
        ['intranet.monitor.backups', 'Sauvegardes', 'database', ['intranet.monitor.backups']],
        ['intranet.monitor.logs', 'Journal', 'scroll-text', ['intranet.monitor.logs']],
        ['intranet.monitor.discovery', 'Découverte automatique', 'radar', ['intranet.monitor.discovery*']],
    ] as [$route, $label, $icon, $patterns])
        @php $active = request()->routeIs(...$patterns); @endphp
        <a href="{{ route($route) }}" @if($active) aria-current="page" @endif
           class="-mb-px inline-flex shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium sm:px-4 {{ $active ? 'border-nere-700 text-nere-700' : 'border-transparent text-graphite-600 hover:border-graphite-300 hover:text-graphite-900' }}">
            <x-icone :nom="$icon" class="h-4 w-4" />
            {{ $label }}
        </a>
    @endforeach
</nav>
