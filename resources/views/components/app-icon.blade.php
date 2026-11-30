@props([
    'nom',
    'class' => 'size-5',
])

{{--
    Icône d'un département ou d'une page publique, tirée du jeu Lucide de
    l'intranet (voir App\Support\Icons).

    Le nom vient de la base (colonne `departments.icon`, modifiable par un
    administrateur). Il sert uniquement de clé à un `match` : toute valeur
    inconnue retombe sur l'icône neutre.
--}}

@php
    $lucide = match ($nom) {
        'informatique' => 'monitor',
        'personnes' => 'users',
        'securite' => 'shield-check',
        'maintenance' => 'wrench',
        'finance' => 'banknote',
        'logistique' => 'truck',
        'batiment' => 'building-2',
        'chevron-droite' => 'chevron-right',
        'fleche-gauche' => 'arrow-left',
        'utilisateur' => 'user',
        'cle' => 'key-round',
        'info' => 'info',
        default => 'circle-alert',
    };
@endphp

<x-icone :nom="$lucide" {{ $attributes->merge(['class' => $class]) }} />
