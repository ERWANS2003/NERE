@props([
    'nom',
    'class' => 'mx-auto h-40 w-auto',
])

{{--
    Illustration servie localement (public/images/illustrations, pack
    « Empty States » d'IconScout). Décorative : le texte voisin porte le sens.
--}}
<img src="{{ asset('images/illustrations/'.$nom.'.svg') }}" alt="" aria-hidden="true" loading="lazy"
     {{ $attributes->merge(['class' => 'illustration '.$class]) }}>
