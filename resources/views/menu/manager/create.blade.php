@extends('menu.layout')

@section('title', $campaign ? 'Modifier une semaine de menus' : 'Créer une semaine de menus')

@section('content')
    <div class="mb-6">
        <a href="{{ route('menu.manager.campaigns') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-graphite-600 transition hover:text-nere-700">
            <x-icone nom="arrow-left" class="h-4 w-4" />
            Retour aux semaines
        </a>
        <div class="mt-5 max-w-2xl">
            <span class="tag-service">{{ $campaign ? 'Modification' : 'Nouvelle campagne' }}</span>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight text-graphite-950 sm:text-4xl">{{ $campaign ? $campaign->title : 'Préparer les menus' }}</h1>
            <p class="mt-3 text-sm leading-6 text-graphite-600 sm:text-base">{{ $campaign ? 'Corrigez les plats, le dessert ou la date de clôture.' : 'Sélectionnez la semaine de travail, puis renseignez les deux plats proposés pour chaque journée.' }}</p>
        </div>
    </div>

    @if($campaign?->status === 'open' && $campaign->registrations()->exists())
        <div role="status" class="mb-6 flex items-start gap-3 rounded-md border border-or-200 bg-or-50 px-4 py-4 text-sm text-graphite-800">
            <x-icone nom="triangle-alert" class="mt-0.5 h-5 w-5 shrink-0 text-or-700" />
            <span>Des employés ont déjà choisi. Leurs choix restent attachés au « Menu 1 » ou au « Menu 2 » du jour : si vous changez un plat, prévenez-les.</span>
        </div>
    @endif

    <form method="POST" action="{{ $campaign ? route('menu.manager.update', $campaign) : route('menu.manager.store') }}" class="space-y-6"
          x-data="{ status: '{{ old('status', 'open') }}', envoi: false }" @submit="envoi = true">
        @csrf
        @if($campaign)
            @method('PUT')
        @endif
        <section class="overflow-hidden rounded-lg border border-graphite-200 bg-white" data-tour="menu-creation-semaine">
            <div class="border-b border-graphite-100 px-5 py-4 sm:px-6">
                <h2 class="font-bold text-graphite-900">Période et publication</h2>
                <p class="mt-1 text-sm text-graphite-600">Une campagne correspond toujours à une semaine complète, du lundi au vendredi.</p>
            </div>
            <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6 lg:grid-cols-3">
                @if($campaign)
                    <div class="sm:col-span-2 lg:col-span-1">
                        <span class="etiquette">Semaine concernée</span>
                        <p class="champ bg-graphite-50 text-graphite-700">{{ $campaign->starts_on->translatedFormat('j F') }} au {{ $campaign->ends_on->translatedFormat('j F Y') }}</p>
                        <span class="mt-1.5 block text-xs leading-5 text-graphite-500">La semaine ne se change pas : supprimez le brouillon et recréez-le si besoin.</span>
                    </div>
                @else
                    <label class="sm:col-span-2 lg:col-span-1">
                        <span class="etiquette">Semaine concernée <span class="text-nere-600">*</span></span>
                        {{-- Liste plutôt qu'un champ « week », que Firefox n'affiche pas. --}}
                        <select name="week" required class="champ">
                            @unless(array_key_exists($week, $weeks))
                                <option value="{{ $week }}" selected>{{ $week }}</option>
                            @endunless
                            @foreach($weeks as $value => $label)
                                <option value="{{ $value }}" @selected($week === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="mt-1.5 block text-xs leading-5 text-graphite-500">Les dates du lundi au vendredi seront créées automatiquement.</span>
                    </label>
                @endif
                <label>
                    <span class="etiquette">Clôture des inscriptions <span class="font-normal text-graphite-500">(facultatif)</span></span>
                    <input name="registration_closes_at" type="datetime-local" value="{{ old('registration_closes_at', $campaign?->registration_closes_at?->format('Y-m-d\TH:i')) }}" class="champ">
                    <span class="mt-1.5 block text-xs leading-5 text-graphite-500">Sans date, les inscriptions restent ouvertes jusqu'à clôture manuelle.</span>
                </label>
                @unless($campaign)
                <label>
                    <span class="etiquette">Publication</span>
                    <select name="status" required class="champ" @change="status = $event.target.value">
                        <option value="draft" @selected(old('status', 'open') === 'draft')>Enregistrer en brouillon</option>
                        <option value="open" @selected(old('status', 'open') === 'open')>Ouvrir les inscriptions</option>
                    </select>
                    <span class="mt-1.5 block text-xs leading-5 text-graphite-500">Un brouillon n'apparaît pas dans le portail des employés.</span>
                </label>
                @endunless
            </div>

            {{-- Case : e-mail de notification à la publication --}}
            @unless($campaign)
            <div class="border-t border-graphite-100 px-5 py-4 sm:px-6">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-graphite-200 bg-white/55 px-4 py-3 transition-colors hover:bg-white/80 has-[:checked]:border-nere-300 has-[:checked]:bg-nere-50/50"
                       :class="status === 'draft' ? 'opacity-50 pointer-events-none' : ''">
                    <input
                        type="checkbox"
                        name="send_mail"
                        id="send_mail"
                        value="1"
                        @checked(old('send_mail'))
                        :disabled="status === 'draft'"
                        class="mt-0.5 h-4 w-4 shrink-0 rounded border-graphite-300 accent-nere-600"
                    >
                    <span>
                        <span class="block text-sm font-semibold text-graphite-900">Notifier les employés par e-mail dès la publication</span>
                        <span class="mt-0.5 block text-xs leading-5 text-graphite-500">
                            Un e-mail contenant le détail complet des menus de la semaine et un lien vers le portail de choix sera envoyé à tous les employés éligibles au menu.
                            Disponible uniquement si la semaine est publiée directement (pas pour les brouillons).
                        </span>
                    </span>
                </label>
            </div>
            @endunless
        </section>

        @foreach(['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi'] as $index => $weekday)
            @php($existing = $campaign?->days->values()->get($index))
            <section class="overflow-hidden rounded-lg border border-graphite-200 bg-white" data-tour="menu-creation-plats">
                <div class="flex items-center gap-3 border-b border-graphite-100 px-5 py-4 sm:px-6">
                    <span class="flex h-9 w-9 items-center justify-center rounded-md bg-graphite-50 text-sm font-semibold text-graphite-600">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                    <div>
                        <h2 class="font-bold text-graphite-900">{{ $weekday }}</h2>
                        <p class="text-xs text-graphite-500">Plats du jour</p>
                    </div>
                    <span class="ml-auto text-xs font-medium text-graphite-500">Jour ouvré</span>
                </div>
                <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <label>
                        <span class="mb-1.5 flex items-center gap-2 text-sm font-semibold text-graphite-800">
                            <span class="h-2.5 w-2.5 rounded-full bg-yellow-400 ring-2 ring-yellow-100"></span>
                            Menu 1
                        </span>
                        <textarea name="days[{{ $index }}][menu_one]" required maxlength="1000" rows="3" placeholder="Décrivez le premier plat..." class="champ resize-y">{{ old("days.$index.menu_one", $existing?->menu_one) }}</textarea>
                    </label>
                    <label>
                        <span class="mb-1.5 flex items-center gap-2 text-sm font-semibold text-graphite-800">
                            <span class="h-2.5 w-2.5 rounded-full bg-green-500 ring-2 ring-green-100"></span>
                            Menu 2
                        </span>
                        <textarea name="days[{{ $index }}][menu_two]" required maxlength="1000" rows="3" placeholder="Décrivez le second plat..." class="champ resize-y">{{ old("days.$index.menu_two", $existing?->menu_two) }}</textarea>
                    </label>
                    <label class="sm:col-span-2">
                        <span class="mb-1.5 block text-sm font-semibold text-graphite-800">Dessert fixe <span class="font-normal text-graphite-500">(inclus dans les choix employés)</span></span>
                        <input name="days[{{ $index }}][dessert]" required maxlength="255" value="{{ old("days.$index.dessert", $existing?->dessert) }}" placeholder="Ex. Fruit de saison" class="champ">
                    </label>
                </div>
            </section>
        @endforeach

        <div class="sticky bottom-0 z-20 -mx-4 border-t border-graphite-200 bg-white px-4 py-4 sm:static sm:mx-0 sm:flex sm:items-center sm:justify-between sm:gap-3 sm:rounded-lg sm:border sm:px-5">
            <p class="hidden text-sm text-graphite-500 sm:block">Vérifiez les menus avant de publier la semaine.</p>
            <div class="flex w-full gap-3 sm:w-auto">
                <a href="{{ route('menu.manager.campaigns') }}" class="bouton-secondaire flex-1 sm:flex-none">Annuler</a>
                <button class="bouton-primaire flex-1 disabled:opacity-60 sm:flex-none" :disabled="envoi">
                    <x-icone nom="check" class="h-4 w-4" />
                    {{ $campaign ? 'Enregistrer les modifications' : 'Enregistrer la semaine' }}
                </button>
            </div>
        </div>
    </form>
@endsection
