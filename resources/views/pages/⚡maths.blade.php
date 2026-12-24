<?php

use App\Jobs\GenerateVideosJob;
use App\Models\Video;
use App\Services\Shorts\PuzzleTopics;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Maths')] class extends Component {
    /** @var list<string> */
    public array $topics = [];

    public int $generateCount = 10;

    #[Computed]
    public function recent()
    {
        return Video::query()->whereIn('topic', PuzzleTopics::keys())->latest('id')->limit(8)->get();
    }

    public function generate(): void
    {
        $this->validate(
            [
                'topics' => 'required|array|min:1',
                'topics.*' => Rule::in(PuzzleTopics::keys()),
                'generateCount' => 'required|integer|min:1|max:5000',
            ],
            ['topics.required' => __('Tick at least one topic first.')],
        );

        // Shuffled so that a small batch does not always favour the topics listed first.
        GenerateVideosJob::dispatch($this->generateCount, Auth::id(), Arr::shuffle($this->topics));

        Flux::toast(variant: 'success', text: __(':count videos queued for generation.', ['count' => $this->generateCount]));
    }
}; ?>

<section class="w-full space-y-6" wire:poll.10s>
    <div>
        <flux:heading size="xl">{{ __('Maths') }}</flux:heading>
        <flux:subheading>{{ __('Generate number and maths puzzles and publish them automatically.') }}</flux:subheading>
    </div>

    @include('partials.generate-panel')

    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <flux:heading size="lg">{{ __('Recent maths videos') }}</flux:heading>
            <flux:button size="sm" variant="ghost" :href="route('videos.index')" wire:navigate>{{ __('All videos') }}</flux:button>
        </div>

        @forelse ($this->recent as $video)
            <div class="flex items-center gap-3" wire:key="maths-{{ $video->id }}">
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-medium">{{ $video->title }}</div>
                    <div class="text-xs text-zinc-500">{{ $video->created_at->diffForHumans() }} · {{ __('Answer') }} {{ $video->answerText() }}</div>
                </div>
                <flux:badge size="sm" :color="match ($video->render_status) { 'ready' => 'green', 'failed' => 'red', default => 'amber' }">{{ $video->render_status }}</flux:badge>
            </div>
        @empty
            <flux:text>{{ __('No maths videos yet. Generate your first batch above.') }}</flux:text>
        @endforelse
    </div>
</section>
