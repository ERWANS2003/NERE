<button type="button" onclick="nereToggleTheme(event)" data-theme-toggle
        {{ $attributes->merge(['class' => 'relative p-2 rounded-lg hover:bg-graphite-100 text-graphite-600 transition']) }}
        title="Mode clair ou sombre" aria-label="Basculer entre le mode clair et le mode sombre">
    <x-icone nom="moon" class="h-5 w-5 dark:hidden" />
    <x-icone nom="sun" class="hidden h-5 w-5 dark:block" />
</button>
