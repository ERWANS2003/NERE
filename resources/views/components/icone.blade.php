@props([
    'nom',
])

{{--
    Icône Lucide servie localement (voir App\Support\Icons). Sans classe de
    taille, elle suit la taille du texte (1em), comme l'ancienne police
    Font Awesome qu'elle remplace.

    La taille (1em) et l'affichage (inline-block) par défaut ne s'appliquent
    que si la vue n'en donne pas : sinon ils l'emporteraient sur « size-6 »,
    « hidden » ou « block » dans l'ordre des utilitaires Tailwind.
--}}
@php
    $classes = preg_split('/\s+/', (string) $attributes->get('class'), -1, PREG_SPLIT_NO_EMPTY);
    $sized = collect($classes)->contains(fn ($c) => preg_match('/^(size|h|w)-/', $c));
    $shown = collect($classes)->contains(fn ($c) => in_array($c, ['hidden', 'block', 'inline', 'flex', 'inline-flex', 'grid', 'contents'], true));
    $defaults = trim(($shown ? '' : 'inline-block ').($sized ? '' : 'size-[1em] ').'shrink-0 align-[-0.125em]');
@endphp
<svg {{ $attributes->merge(['class' => $defaults]) }}
     viewBox="0 0 24 24"
     fill="none"
     stroke="currentColor"
     stroke-width="2"
     stroke-linecap="round"
     stroke-linejoin="round"
     aria-hidden="true"
     focusable="false">{!! \App\Support\Icons::inner($nom) !!}</svg>
