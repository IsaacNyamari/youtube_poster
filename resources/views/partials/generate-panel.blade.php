<form wire:submit="generate" class="overflow-hidden rounded-2xl border border-zinc-200 dark:border-zinc-700">
    <div class="bg-sky-50 p-4 dark:bg-sky-950/40 sm:p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <flux:heading size="lg">{{ __('Topics') }}</flux:heading>
            <div class="flex gap-1">
                <flux:button size="xs" variant="ghost" wire:click="$set('topics', {{ \Illuminate\Support\Js::from(\App\Services\Shorts\PuzzleTopics::keys()) }})">{{ __('Select all') }}</flux:button>
                <flux:button size="xs" variant="ghost" wire:click="$set('topics', [])">{{ __('Clear') }}</flux:button>
            </div>
        </div>

        <div role="group" aria-label="{{ __('Topics') }}" class="grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @foreach (\App\Services\Shorts\PuzzleTopics::all() as $key => $label)
                <flux:checkbox wire:model="topics" :value="$key" :label="__($label)" />
            @endforeach
        </div>
    </div>

    <div class="border-t border-zinc-200 bg-red-50 p-4 dark:border-zinc-700 dark:bg-red-950/30 sm:p-5">
        <flux:heading size="lg" class="mb-3">{{ __('Actions') }}</flux:heading>

        <div class="flex flex-wrap items-end gap-2">
            <flux:input type="number" wire:model="generateCount" min="1" max="5000" class="w-32" :label="__('Number of videos')" />
            <flux:button type="submit" variant="primary" icon="sparkles">{{ __('Generate') }}</flux:button>
        </div>

        <flux:error name="topics" />
        <flux:error name="generateCount" />
        <flux:text class="mt-2 text-xs">{{ __('The videos are shared evenly between the ticked topics.') }}</flux:text>
    </div>
</form>
