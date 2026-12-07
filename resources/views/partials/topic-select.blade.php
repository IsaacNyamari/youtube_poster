<flux:field class="w-full sm:w-64">
    <flux:label>{{ __('Topic') }}</flux:label>
    <flux:select wire:model="topic">
        <flux:select.option value="">{{ __('Choose a topic') }}</flux:select.option>
        @foreach (\App\Services\Shorts\PuzzleTopics::all() as $key => $label)
            <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:error name="topic" />
</flux:field>
