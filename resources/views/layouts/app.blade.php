<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        {{ $slot }}

        <x-confirm-modal />
    </flux:main>
</x-layouts::app.sidebar>
