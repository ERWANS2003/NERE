@props(['message' => 'Rien à afficher pour le moment.'])

<div class="bg-white rounded-lg border border-graphite-200 p-12 text-center">
    <x-icone nom="inbox" class="w-14 h-14 text-graphite-300 mx-auto mb-4" />
    <p class="text-graphite-600">{{ $message }}</p>
</div>
