@php
    $breadcrumbs = [
        ['label' => 'Notifications'],
    ];
    // Icônes Lucide autorisées (clé « icon » du format normalisé des notifications).
    $icones = ['megaphone', 'check', 'x', 'calendar', 'bell'];
    $iconeDe = fn (array $d): string => in_array($d['icon'] ?? null, $icones, true) ? $d['icon'] : 'bell';
@endphp

<x-intranet-layout title="Notifications" :breadcrumbs="$breadcrumbs">
    @php
        $notificationsConfig = [
            'total' => $notifications->total(),
            'csrf' => csrf_token(),
            'destroyUrl' => route('intranet.notifications.destroy', '__ID__'),
            'destroyAllUrl' => route('intranet.notifications.destroy-all'),
            'indexUrl' => route('intranet.notifications.index'),
        ];
    @endphp
<div x-data="notificationsList(@js($notificationsConfig))">

    <div class="flex items-center justify-between mb-8">
        <div class="flex items-center gap-6">
            <x-illustration nom="scenes/courriels" class="hidden h-32 w-auto shrink-0 lg:block order-last" />
            <div>
                <h1 class="text-3xl font-bold text-graphite-900 mb-2">Notifications</h1>
                <p class="text-graphite-600">Toutes vos notifications, lues et non lues</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->unreadNotifications()->exists())
                <form method="POST" action="{{ route('intranet.notifications.mark-all-read') }}" x-show="!vide">
                    @csrf
                    <button type="submit" class="bouton-secondaire">Tout marquer comme lu</button>
                </form>
            @endif
            <form method="POST" action="{{ route('intranet.notifications.destroy-all') }}" x-show="!vide && !confirmation" @submit.prevent="confirmation = true" @if($notifications->total() === 0) style="display: none;" @endif>
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 transition hover:border-red-300 hover:bg-red-50">
                    <x-icone nom="trash-2" class="h-4 w-4" />
                    Tout supprimer
                </button>
            </form>
        </div>
    </div>

    {{-- Confirmation avant de tout supprimer. --}}
    <div x-show="confirmation" x-cloak x-transition.opacity.duration.200ms
         class="mb-6 flex flex-col gap-3 rounded-xl border border-red-200 bg-red-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" role="alertdialog" aria-labelledby="confirmation-suppression">
        <p id="confirmation-suppression" class="text-sm text-red-900">
            Supprimer définitivement <strong x-text="total + ' notification' + (total > 1 ? 's' : '')"></strong>, lues et non lues ? Cette action est irréversible.
        </p>
        <div class="flex shrink-0 gap-2">
            <button type="button" @click="confirmation = false" class="rounded-lg border border-graphite-300 bg-white px-4 py-2 text-sm font-semibold text-graphite-700 hover:bg-graphite-50">Annuler</button>
            <button type="button" @click="toutSupprimer()" :disabled="enCours" class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 disabled:opacity-60" x-text="enCours ? 'Suppression…' : 'Oui, tout supprimer'"></button>
        </div>
    </div>

    <p x-show="erreur" x-cloak x-text="erreur" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"></p>

    @if(session('success'))
        <div class="mb-6 rounded-lg bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if(config('webpush.enabled'))
        <section
            class="mb-6 rounded-lg border border-graphite-200 bg-white p-5"
            aria-labelledby="push-notifications-heading"
            data-tour="notifications-push"
            data-web-push
            data-public-key-url="{{ route('intranet.notifications.push.public-key') }}"
            data-subscribe-url="{{ route('intranet.notifications.push.subscriptions.store') }}"
            data-unsubscribe-url="{{ route('intranet.notifications.push.subscriptions.destroy') }}"
        >
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="push-notifications-heading" class="font-semibold text-graphite-900">Notifications navigateur</h2>
                    <p class="mt-1 text-sm text-graphite-600">Recevez les alertes de l’intranet en notification Windows sur cet appareil, même lorsque l’onglet est fermé. Les alertes urgentes restent affichées jusqu’à ce que vous cliquiez dessus.</p>
                </div>
                <button type="button" class="bouton-secondaire" data-web-push-toggle disabled aria-pressed="false">
                    Activer les notifications push
                </button>
            </div>
            <p class="mt-3 text-sm text-graphite-500" role="status" aria-live="polite" data-web-push-status>
                Préparation des notifications push…
            </p>
        </section>
    @else
        <p class="mb-6 rounded-lg border border-graphite-200 bg-graphite-50 px-4 py-3 text-sm text-graphite-600">
            Les notifications navigateur ne sont pas encore configurées par l’administrateur.
        </p>
    @endif

    <div class="bg-white rounded-lg border border-graphite-200 overflow-hidden" data-tour="notifications-liste" x-ref="liste" x-show="!vide">
        @forelse($notifications as $notification)
            @php $d = $notification->data; $nonLue = is_null($notification->read_at); @endphp
            <div class="group relative border-b border-graphite-100 last:border-0" data-notification="{{ $notification->id }}">
            <form method="POST" action="{{ route('intranet.notifications.mark-read', $notification->id) }}">
                @csrf
                <button type="submit" class="w-full text-left py-4 pl-6 pr-16 hover:bg-graphite-50 transition flex items-start gap-4 {{ $nonLue ? 'bg-nere-50/40' : '' }}">
                    <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-nere-50 text-nere-600">
                        <x-icone :nom="$iconeDe($d)" class="w-5 h-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-2">
                            <span class="text-sm font-medium text-graphite-900">{{ $d['title'] ?? 'Notification' }}</span>
                            @if($nonLue)
                                <span class="inline-block h-2 w-2 rounded-full bg-nere-600" title="Non lue"></span>
                            @endif
                        </span>
                        @if(!empty($d['message']))
                            <span class="block text-sm text-graphite-500 mt-0.5">{{ $d['message'] }}</span>
                        @endif
                        <span class="block text-xs text-graphite-400 mt-1">{{ $notification->created_at->diffForHumans() }}</span>
                    </span>
                </button>
            </form>
            <form method="POST" action="{{ route('intranet.notifications.destroy', $notification->id) }}" class="absolute right-3 top-1/2 -translate-y-1/2" @submit.prevent="supprimer(@js($notification->id))">
                @csrf
                @method('DELETE')
                <button type="submit" class="flex h-9 w-9 items-center justify-center rounded-full text-graphite-400 transition hover:bg-red-50 hover:text-red-700 focus-visible:opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:focus-visible:opacity-100"
                        aria-label="Supprimer la notification « {{ $d['title'] ?? 'Notification' }} »" title="Supprimer">
                    <x-icone nom="trash-2" class="h-5 w-5" />
                </button>
            </form>
            </div>
        @empty
        @endforelse
    </div>

    <div x-show="vide" x-cloak class="rounded-lg border border-graphite-200 bg-white p-12 text-center" @if($notifications->total() === 0) style="display: block;" @endif>
        <span x-ref="cloche" class="mx-auto mb-4 block w-fit">
            <x-illustration nom="no-messages" class="h-40 w-auto" />
        </span>
        <p class="font-semibold text-graphite-900">Tout est propre</p>
        <p class="mt-1 text-sm text-graphite-600">Aucune notification. Les nouvelles apparaîtront ici et dans la cloche.</p>
    </div>

    @if($notifications->hasPages())
        <div class="mt-6">
            {{ $notifications->links() }}
        </div>
    @endif

</div>
</x-intranet-layout>
