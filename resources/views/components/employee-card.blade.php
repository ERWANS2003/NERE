@props(['employee'])

<div class="bg-white rounded-lg border border-graphite-200 p-6 hover:shadow-md hover:border-nere-300 transition text-center">

    {{-- Avatar --}}
    <x-avatar :user="$employee" size="xl" class="mx-auto mb-4" />

    {{-- Nom --}}
    <h3 class="font-bold text-graphite-900 mb-1 truncate">
        {{ $employee->name }}
    </h3>

    {{-- Poste --}}
    @if($employee->job_title)
        <p class="text-sm text-graphite-600 mb-3 truncate">
            {{ $employee->job_title }}
        </p>
    @else
        <p class="text-sm text-graphite-400 mb-3 italic">Poste non renseigné</p>
    @endif

    {{-- Contact --}}
    <div class="space-y-2 mb-4">
        <a href="mailto:{{ $employee->email }}"
           class="flex items-center justify-center gap-2 text-sm text-graphite-600 hover:text-nere-600 transition">
            <x-icone nom="mail" class="w-4 h-4 flex-shrink-0" />
            <span class="truncate">{{ $employee->email }}</span>
        </a>

        @if($employee->telephone)
            <a href="tel:{{ $employee->telephone }}"
               class="flex items-center justify-center gap-2 text-sm text-graphite-600 hover:text-nere-600 transition">
                <x-icone nom="phone" class="w-4 h-4 flex-shrink-0" />
                <span>{{ $employee->telephone }}</span>
            </a>
        @endif
    </div>

    {{-- Badges départements --}}
    @if($employee->departments->count() > 0)
        <div class="flex flex-wrap gap-1 justify-center">
            @foreach($employee->departments as $dept)
                <span class="px-2 py-1 bg-graphite-100 text-graphite-600 rounded text-xs font-medium">
                    {{ $dept->code }}
                </span>
            @endforeach
        </div>
    @endif

</div>
