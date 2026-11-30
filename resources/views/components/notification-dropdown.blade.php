@php
    // Lecture unique : le compteur et la liste partagent la même requête.
    $utilisateur = auth()->user();
    $nonLues = $utilisateur->unreadNotifications()->latest()->take(8)->get();
    $nbNonLues = $utilisateur->unreadNotifications()->count();

    // Icônes Lucide autorisées (clé « icon » du format normalisé des notifications).
    $icones = ['megaphone', 'check', 'x', 'calendar', 'bell'];
    $iconeDe = fn (array $d): string => in_array($d['icon'] ?? null, $icones, true) ? $d['icon'] : 'bell';
@endphp

<div class="relative" x-data="{ open: false, nonLues: {{ $nbNonLues }} }" @intranet-notifications-count.window="nonLues = $event.detail.unread">
    <button
        @click="open = !open"
        @click.away="open = false"
        id="intranet-notifications-trigger"
        :aria-expanded="open.toString()"
        class="relative p-2 rounded-lg hover:bg-graphite-100 text-graphite-600 transition"
        aria-label="Notifications"
    >
        <x-icone nom="bell" class="w-5 h-5" />
        <span x-show="nonLues > 0" @if($nbNonLues === 0) style="display: none;" @endif
              class="absolute top-1 right-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-nere-600 px-1 text-[10px] font-bold text-white"
              x-text="nonLues > 9 ? '9+' : nonLues">{{ $nbNonLues > 9 ? '9+' : $nbNonLues }}</span>
    </button>

    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        class="absolute right-0 mt-2 w-80 bg-white border border-graphite-200 rounded-lg shadow-lg z-50"
        style="display: none;"
    >
        <div class="flex items-center justify-between px-4 py-2 border-b border-graphite-200">
            <span class="text-sm font-semibold text-graphite-900">Notifications</span>
            @if($nbNonLues > 0)
                <form method="POST" action="{{ route('intranet.notifications.mark-all-read') }}">
                    @csrf
                    <button type="submit" class="text-xs text-nere-600 hover:text-nere-700 font-medium">
                        Tout marquer lu
                    </button>
                </form>
            @endif
        </div>

        <div class="max-h-80 overflow-y-auto">
            @forelse($nonLues as $notification)
                @php $d = $notification->data; @endphp
                <form method="POST" action="{{ route('intranet.notifications.mark-read', $notification->id) }}">
                    @csrf
                    <button type="submit" class="w-full text-left px-4 py-3 hover:bg-graphite-50 transition border-b border-graphite-100 last:border-0 flex items-start gap-3">
                        <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-nere-50 text-nere-600">
                            <x-icone :nom="$iconeDe($d)" class="w-4 h-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-graphite-900 truncate">{{ $d['title'] ?? 'Notification' }}</span>
                            @if(!empty($d['message']))
                                <span class="block text-xs text-graphite-500 truncate">{{ $d['message'] }}</span>
                            @endif
                            <span class="block text-[11px] text-graphite-400 mt-0.5">{{ $notification->created_at->diffForHumans() }}</span>
                        </span>
                    </button>
                </form>
            @empty
                <p class="px-4 py-6 text-sm text-graphite-500 text-center">Aucune nouvelle notification</p>
            @endforelse
        </div>

        <a href="{{ route('intranet.notifications.index') }}" class="block px-4 py-2.5 text-center text-sm font-medium text-nere-600 hover:bg-graphite-50 border-t border-graphite-200">
            Voir toutes les notifications
        </a>
    </div>
</div>
