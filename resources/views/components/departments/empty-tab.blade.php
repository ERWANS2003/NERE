@props(['message' => 'Rien à afficher pour le moment.'])

<div class="bg-white rounded-lg border border-graphite-200 p-12 text-center">
    <x-illustration nom="empty-box" class="mx-auto mb-4 h-36 w-auto" />
    <p class="text-graphite-600">{{ $message }}</p>
</div>
