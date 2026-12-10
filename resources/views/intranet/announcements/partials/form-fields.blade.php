{{-- Champs communs à create.blade.php et edit.blade.php. --}}

<div>
    <x-etiquette for="title">Titre</x-etiquette>
    <x-champ id="title" name="title" :value="old('title', $announcement->title ?? '')" required maxlength="255" autofocus />
    <x-erreur :messages="$errors->get('title')" />
</div>

<div>
    <x-etiquette for="body">Contenu</x-etiquette>
    <textarea
        id="body"
        name="body"
        rows="8"
        required
        maxlength="10000"
        class="champ"
    >{{ old('body', $announcement->body ?? '') }}</textarea>
    <p class="mt-1.5 text-xs text-graphite-500">Texte brut. Les retours à la ligne sont conservés à l'affichage.</p>
    <x-erreur :messages="$errors->get('body')" />
</div>

<div>
    <x-etiquette for="priority">Priorité</x-etiquette>
    @php $priorite = old('priority', $announcement->priority ?? 'info'); @endphp
    <select id="priority" name="priority" required class="champ">
        <option value="info" @selected($priorite === 'info')>Info</option>
        <option value="important" @selected($priorite === 'important')>Important</option>
        <option value="urgent" @selected($priorite === 'urgent')>Urgent</option>
    </select>
    <x-erreur :messages="$errors->get('priority')" />
</div>

<div>
    <x-etiquette for="department_id">Public</x-etiquette>
    @php
        // Une nouvelle annonce de chef vise son département : toute l'entreprise est un choix explicite.
        $public = old('department_id', isset($announcement)
            ? $announcement->department_id
            : (auth()->user()->is_super_admin ? null : $audienceDepartments->first()?->id));
    @endphp
    <select id="department_id" name="department_id" class="champ">
        <option value="">Toute l'entreprise</option>
        @foreach($audienceDepartments as $audienceDepartment)
            <option value="{{ $audienceDepartment->id }}" @selected((string) $public === (string) $audienceDepartment->id)>{{ $audienceDepartment->name }}</option>
        @endforeach
    </select>
    <p class="mt-1.5 text-xs text-graphite-500">Seul ce public voit l'annonce et reçoit la notification.</p>
    <x-erreur :messages="$errors->get('department_id')" />
</div>


<div>
    <x-etiquette for="attachment">Pièce jointe (facultatif)</x-etiquette>
    @if(! empty($announcement?->attachment_path))
        <div class="mb-2 flex items-center gap-4 text-sm">
            <a href="{{ route('intranet.announcements.attachment', $announcement) }}" class="font-medium text-nere-700 hover:underline">{{ $announcement->attachment_name }}</a>
            <label class="flex items-center gap-2 text-graphite-700">
                <input type="checkbox" name="remove_attachment" value="1">
                Retirer
            </label>
        </div>
    @endif
    <div x-data="{ nom: '', taille: '', survol: false }" class="relative">
        <input id="attachment" name="attachment" type="file" x-ref="fichier" accept=".pdf,.png,.jpg,.jpeg,.txt,.doc,.docx,.xls,.xlsx,.ppt,.pptx" class="peer sr-only"
               @change="const f = $event.target.files[0]; nom = f ? f.name : ''; taille = f ? (f.size / 1048576).toFixed(1).replace('.', ',') + ' Mo' : ''">
        <label for="attachment" x-show="!nom"
               @dragover.prevent="survol = true" @dragleave.prevent="survol = false"
               @drop.prevent="survol = false; if ($event.dataTransfer.files.length) { $refs.fichier.files = $event.dataTransfer.files; $refs.fichier.dispatchEvent(new Event('change')); }"
               :class="survol && 'border-nere-500 bg-nere-50/60'"
               class="flex cursor-pointer items-center gap-4 rounded-xl border-2 border-dashed border-graphite-300 bg-white/55 px-4 py-4 transition-colors hover:border-nere-400 hover:bg-white/80 peer-focus-visible:border-nere-500 peer-focus-visible:ring-2 peer-focus-visible:ring-nere-200">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-nere-50 text-nere-700">
                <x-icone nom="paperclip" class="h-5 w-5" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-graphite-900">Choisir un fichier</span>
                <span class="block text-xs text-graphite-500">ou le glisser ici</span>
            </span>
            <span class="bouton-secondaire shrink-0">Parcourir</span>
        </label>
        <div x-show="nom" x-cloak class="flex items-center gap-4 rounded-xl border border-nere-200 bg-nere-50/50 px-4 py-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white text-nere-700">
                <x-icone nom="file" class="h-5 w-5" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold text-graphite-900" x-text="nom"></span>
                <span class="block text-xs text-graphite-500" x-text="taille"></span>
            </span>
            <label for="attachment" class="cursor-pointer text-sm font-semibold text-nere-700 hover:underline">Changer</label>
            <button type="button" @click="$refs.fichier.value = ''; nom = ''; taille = ''"
                    class="flex h-8 w-8 items-center justify-center rounded-full text-graphite-500 hover:bg-white hover:text-red-700" aria-label="Retirer le fichier choisi">
                <x-icone nom="x" class="h-4 w-4" />
            </button>
        </div>
    </div>
    <p class="mt-1.5 text-xs text-graphite-500">PDF, image, Word, Excel, PowerPoint ou texte, 20 Mo maximum.</p>
    <x-erreur :messages="$errors->get('attachment')" />
</div>

<label class="flex cursor-pointer items-start gap-3 rounded-xl border border-graphite-200 bg-white/55 px-4 py-3 transition-colors hover:bg-white/80 has-[:checked]:border-nere-300 has-[:checked]:bg-nere-50/50">
    <input
        type="checkbox"
        name="send_mail"
        id="send_mail"
        value="1"
        @checked(old('send_mail'))
        class="mt-0.5 h-4 w-4 shrink-0 rounded border-graphite-300 accent-nere-600"
    >
    <span>
        <span class="block text-sm font-semibold text-graphite-900">Envoyer un e-mail aux destinataires</span>
        <span class="mt-0.5 block text-xs leading-5 text-graphite-500">
            Un e-mail riche contenant le titre, le contenu complet et un lien vers l'annonce sera envoyé à tous les destinataires ciblés. Sans cette option, seule la notification dans la cloche est envoyée.
        </span>
    </span>
</label>
