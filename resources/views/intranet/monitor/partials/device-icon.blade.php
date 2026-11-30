{{-- Icône du type d'équipement dans un rond de la couleur de son état. --}}
@php $size = $size ?? 'md'; @endphp
<span class="relative inline-flex shrink-0 items-center justify-center rounded-full {{ $status->color() }} {{ $size === 'lg' ? 'h-14 w-14' : ($size === 'sm' ? 'h-7 w-7' : 'h-9 w-9') }}"
      title="{{ $type->label() }} : {{ $status->label() }}">
    <x-icone :nom="$type->iconName()" class="{{ $size === 'lg' ? 'h-7 w-7' : ($size === 'sm' ? 'h-3.5 w-3.5' : 'h-4.5 w-4.5') }}" />
</span>
