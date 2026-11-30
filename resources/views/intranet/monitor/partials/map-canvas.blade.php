{{-- Dessin d'une carte : fond, lignes de dépendance, repères des équipements. --}}
@php
    $editing ??= false;
    $positions = $map->items->keyBy('device_id');
    $grid = $editing || ! $map->background_path;
@endphp
<div class="relative w-full select-none rounded-xl border {{ ($dark ?? false) ? 'border-graphite-700 bg-graphite-800' : 'border-graphite-200 bg-white' }}"
     style="aspect-ratio: 16 / 9; {{ $grid ? 'background-image: radial-gradient(circle, '.(($dark ?? false) ? '#475569' : '#cbd5e1').' 1px, transparent 1px); background-size: 24px 24px;' : '' }}"
     data-map-canvas>
    @if($map->background_path)
        <img src="{{ route('intranet.monitor.maps.background', $map) }}" alt="Plan de fond de la carte {{ $map->name }}" class="absolute inset-0 h-full w-full rounded-xl object-contain {{ $editing ? 'opacity-70' : '' }}" draggable="false">
    @endif

    {{-- Lignes entre un équipement et celui dont il dépend : rouge si le parent est en panne. --}}
    <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
        @foreach($map->items as $item)
            @php $parent = $item->device->parent_device_id ? $positions->get($item->device->parent_device_id) : null; @endphp
            @if($parent)
                @php $parentDown = in_array($parent->device->status(), [\App\Enums\MonitorStatus::Down, \App\Enums\MonitorStatus::DownAcknowledged], true); @endphp
                <line x1="{{ $parent->x }}" y1="{{ $parent->y }}" x2="{{ $item->x }}" y2="{{ $item->y }}"
                      data-line-from="{{ $parent->device_id }}" data-line-to="{{ $item->device_id }}"
                      stroke="{{ $parentDown ? '#dc2626' : (($dark ?? false) ? '#64748b' : '#94a3b8') }}" stroke-width="2" vector-effect="non-scaling-stroke"
                      @if($parentDown) stroke-dasharray="6 4" @endif />
            @endif
        @endforeach
    </svg>

    @foreach($map->items as $item)
        @php
            $device = $item->device;
            $status = $device->status();
            $problems = $device->sensors->filter(fn ($s) => $s->displayStatus()->isAlarm());
        @endphp
        <div class="group absolute z-10 -translate-x-1/2 -translate-y-1/2 hover:z-40 focus-within:z-40 {{ $editing ? 'cursor-move' : '' }}" style="left: {{ $item->x }}%; top: {{ $item->y }}%"
             data-map-item data-device="{{ $device->id }}">
            @if($editing)
                <input type="hidden" name="items[{{ $device->id }}][x]" value="{{ $item->x }}" data-x>
                <input type="hidden" name="items[{{ $device->id }}][y]" value="{{ $item->y }}" data-y>
            @endif
            <a @unless($editing) href="{{ route('intranet.monitor.devices.show', $device) }}" @endunless
               class="flex flex-col items-center gap-1 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-nere-500" aria-label="{{ $device->name }} : {{ $status->label() }}">
                {{-- Icône 3D du type sur un disque clair ; la pastille donne l'état. --}}
                <span class="relative flex h-10 w-10 items-center justify-center rounded-full shadow-lg ring-2 sm:h-14 sm:w-14 {{ ($dark ?? false) ? 'bg-graphite-800 ring-graphite-900/60' : 'bg-white ring-white/80' }}">
                    <img src="{{ asset('images/devices/'.$device->type->value.'.png') }}" alt="" aria-hidden="true" class="h-7 w-7 select-none sm:h-10 sm:w-10" draggable="false">
                    <span class="absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 rounded-full ring-2 sm:h-4 sm:w-4 {{ $status->color() }} {{ ($dark ?? false) ? 'ring-graphite-900' : 'ring-white' }}" aria-hidden="true">
                        @if($status === \App\Enums\MonitorStatus::Down)
                            <span class="absolute inset-0 animate-ping rounded-full bg-red-500 opacity-60"></span>
                        @endif
                    </span>
                </span>
                <span class="max-w-24 truncate rounded px-1 py-0.5 text-[10px] font-semibold leading-tight shadow-sm sm:max-w-48 sm:px-1.5 sm:text-xs {{ ($dark ?? false) ? 'bg-graphite-900/80 text-white' : 'bg-white/90 text-graphite-900' }}"
                      title="{{ $device->name }}">{{ $device->name }}</span>
            </a>
            @if($editing)
                <button type="submit" form="retirer-{{ $device->id }}" title="Retirer {{ $device->name }} de la carte"
                        class="absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full bg-white text-xs font-bold text-graphite-600 shadow ring-1 ring-graphite-300 hover:bg-red-600 hover:text-white"
                        onpointerdown="event.stopPropagation()">×</button>
            @endif
            @unless($editing)
                {{-- Détail au survol ou au focus : chaque capteur avec son état. --}}
                <div class="pointer-events-none invisible absolute {{ $item->y < 40 ? 'top-full mt-2' : 'bottom-full mb-2' }} left-1/2 z-30 w-64 -translate-x-1/2 rounded-xl border border-graphite-200 bg-white p-3 text-left text-xs text-graphite-800 opacity-0 shadow-xl transition group-hover:visible group-hover:opacity-100 group-focus-within:visible group-focus-within:opacity-100">
                    <p class="font-semibold text-graphite-900">{{ $device->name }}</p>
                    <p class="mb-2 text-graphite-500">{{ $device->type->label() }} · {{ $device->host }}</p>
                    <ul class="space-y-1">
                        @foreach($device->sensors as $sensor)
                            <li class="flex items-center justify-between gap-2">
                                <span class="flex min-w-0 items-center gap-1.5"><span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $sensor->displayStatus()->color() }}"></span><span class="truncate">{{ $sensor->name }}</span></span>
                                <span class="shrink-0 font-medium">{{ $sensor->formatValue() }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if($problems->isNotEmpty())
                        <p class="mt-2 border-t border-graphite-100 pt-2 text-red-700">{{ $problems->first()->last_message }}</p>
                    @endif
                </div>
            @endunless
        </div>
    @endforeach
</div>
