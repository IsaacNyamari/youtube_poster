<?php

use App\Models\BibleDailyVerse;
use App\Models\BibleLog;
use App\Models\BibleTranslation;
use App\Services\Bible\BibleAutomation;
use App\Services\Bible\DailyVerseSelector;
use App\Services\Bible\Scripture;
use App\Services\Shorts\ShortsSettings;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Daily verse')] class extends Component {
    public int $quizzesPerDay = 0;

    public bool $verseVideos = false;

    public string $verseTime = '07:00';

    /** @var list<string> */
    public array $categories = [];

    public int $generateCount = 3;

    public function mount(): void
    {
        $this->quizzesPerDay = (int) ShortsSettings::get('bible_quizzes_per_day');
        $this->verseVideos = (bool) ShortsSettings::get('bible_verse_videos');
        $this->verseTime = (string) ShortsSettings::get('bible_verse_time');
        $this->categories = (array) ShortsSettings::get('bible_categories') ?: array_keys(config('bible.categories'));
    }

    #[Computed]
    public function translation(): ?BibleTranslation
    {
        return BibleTranslation::active();
    }

    #[Computed]
    public function daily(): ?BibleDailyVerse
    {
        $today = CarbonImmutable::now((string) ShortsSettings::get('timezone'));

        return $this->translation ? app(DailyVerseSelector::class)->forDate($today) : null;
    }

    #[Computed]
    public function verseText(): ?string
    {
        return $this->daily ? app(Scripture::class)->find($this->daily->reference)?->text : null;
    }

    #[Computed]
    public function logs()
    {
        return BibleLog::query()->where('user_id', auth()->id())->latest('id')->limit(15)->get();
    }

    public function save(): void
    {
        $this->validate([
            'quizzesPerDay' => 'required|integer|min:0|max:24',
            'verseTime' => 'required|date_format:H:i',
            'categories' => 'required|array|min:1',
            'categories.*' => Rule::in(array_keys(config('bible.categories'))),
        ]);

        ShortsSettings::set('bible_quizzes_per_day', $this->quizzesPerDay);
        ShortsSettings::set('bible_verse_videos', $this->verseVideos);
        ShortsSettings::set('bible_verse_time', $this->verseTime);
        ShortsSettings::set('bible_categories', array_values($this->categories));

        Flux::toast(variant: 'success', text: __('Bible automation saved.'));
    }

    public function generate(BibleAutomation $automation): void
    {
        $this->validate(['generateCount' => 'required|integer|min:1|max:50']);

        $queued = $automation->queueQuizVideos($this->generateCount);
        unset($this->logs);

        Flux::toast(variant: $queued ? 'success' : 'warning', text: __(':count Bible quiz videos queued.', ['count' => $queued]));
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl">{{ __('Daily verse') }}</flux:heading>
        <flux:subheading>{{ __('Built from the stored Bible text. No AI is used.') }}</flux:subheading>
    </div>

    @if (! $this->translation)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.heading>{{ __('No Bible translation imported yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Run: php artisan bible:import path/to/bible.json --code=KJV') }}</flux:callout.text>
        </flux:callout>
    @else
        <div class="rounded-2xl border border-zinc-200 p-4 dark:border-zinc-700 sm:p-6">
            @if ($this->verseText)
                <flux:text class="text-lg leading-relaxed">{{ $this->verseText }}</flux:text>
                <flux:heading class="mt-3">{{ $this->daily->reference }} ({{ $this->translation->code }})</flux:heading>

                @if ($this->daily->reflection)
                    <flux:separator class="my-4" />
                    <flux:text class="whitespace-pre-line">{{ $this->daily->reflection }}</flux:text>
                @endif
            @else
                <flux:text>{{ __('No verse could be chosen for today. An administrator should check the verse rules and collections.') }}</flux:text>
            @endif
        </div>

        <form wire:submit="save" class="space-y-4 rounded-2xl border border-zinc-200 p-4 dark:border-zinc-700 sm:p-6">
            <flux:heading size="lg">{{ __('Automatic publishing to your channel') }}</flux:heading>

            <flux:checkbox wire:model="verseVideos" :label="__('Publish a verse of the day video')" />

            <div class="flex flex-wrap gap-4">
                <flux:input type="time" wire:model="verseTime" :label="__('Verse time')" class="w-40" />
                <flux:input type="number" min="0" max="24" wire:model="quizzesPerDay" :label="__('Quiz videos per day')" class="w-40" />
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (config('bible.categories') as $key => $label)
                    <flux:checkbox wire:model="categories" :value="$key" :label="__($label)" />
                @endforeach
            </div>
            <flux:error name="categories" />

            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </form>

        <form wire:submit="generate" class="flex flex-wrap items-end gap-2">
            <flux:input type="number" min="1" max="50" wire:model="generateCount" :label="__('Make quiz videos now')" class="w-40" />
            <flux:button type="submit">{{ __('Generate') }}</flux:button>
        </form>

        <div class="space-y-2">
            <flux:heading size="lg">{{ __('History') }}</flux:heading>

            @forelse ($this->logs as $log)
                <div class="flex flex-wrap items-baseline gap-2 text-sm [overflow-wrap:anywhere]" wire:key="log-{{ $log->id }}">
                    <flux:badge size="sm" :color="match ($log->event) { 'published' => 'green', 'queued' => 'blue', default => 'red' }">{{ $log->event }}</flux:badge>
                    <span>{{ $log->message }}</span>
                    <span class="text-zinc-500">{{ $log->created_at->diffForHumans() }}</span>
                </div>
            @empty
                <flux:text>{{ __('Nothing yet.') }}</flux:text>
            @endforelse
        </div>
    @endif
</section>
