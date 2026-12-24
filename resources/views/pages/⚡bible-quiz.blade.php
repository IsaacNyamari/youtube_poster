<?php

use App\Models\BibleQuizAttempt;
use App\Services\Bible\MemberQuiz;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Bible quiz')] class extends Component {
    public string $category = '';

    public string $difficulty = '';

    public int $count = 5;

    #[Locked]
    public ?int $attemptId = null;

    /** @var array<int, string> */
    public array $answers = [];

    #[Computed]
    public function attempt(): ?BibleQuizAttempt
    {
        return $this->attemptId ? BibleQuizAttempt::query()->find($this->attemptId) : null;
    }

    #[Computed]
    public function history()
    {
        return BibleQuizAttempt::query()->whereNotNull('completed_at')->latest('completed_at')->limit(10)->get();
    }

    public function start(MemberQuiz $quiz): void
    {
        $this->validate([
            'category' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(config('bible.categories')))],
            'difficulty' => ['nullable', \Illuminate\Validation\Rule::in(config('bible.difficulties'))],
            'count' => 'required|integer|min:1|max:20',
        ]);

        try {
            $this->attemptId = $quiz->start(auth()->id(), $this->category ?: null, $this->difficulty ?: null, $this->count)->id;
        } catch (\RuntimeException $e) {
            $this->addError('category', $e->getMessage());

            return;
        }

        $this->answers = [];
        unset($this->attempt);
    }

    public function submit(MemberQuiz $quiz): void
    {
        $attempt = BibleQuizAttempt::query()->findOrFail($this->attemptId);

        if (count(array_filter($this->answers, fn ($answer): bool => $answer !== '' && $answer !== null)) < $attempt->total) {
            $this->addError('answers', __('Answer every question first.'));

            return;
        }

        $quiz->submit($attempt, $this->answers);
        unset($this->attempt, $this->history);
    }

    public function close(): void
    {
        $this->reset('attemptId', 'answers');
        unset($this->attempt);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl">{{ __('Bible quiz') }}</flux:heading>
        <flux:subheading>{{ __('Every question is taken from the stored Bible text or a checked record.') }}</flux:subheading>
    </div>

    @if (! $this->attempt)
        <form wire:submit="start" class="flex flex-wrap items-end gap-3">
            <flux:select wire:model="category" :label="__('Category')" class="max-w-56">
                <flux:select.option value="">{{ __('Any') }}</flux:select.option>
                @foreach (config('bible.categories') as $key => $label)
                    <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="difficulty" :label="__('Difficulty')" class="max-w-40">
                <flux:select.option value="">{{ __('Any') }}</flux:select.option>
                @foreach (config('bible.difficulties') as $level)
                    <flux:select.option :value="$level">{{ ucfirst($level) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input type="number" min="1" max="20" wire:model="count" :label="__('Questions')" class="w-28" />
            <flux:button type="submit" variant="primary">{{ __('Start quiz') }}</flux:button>
        </form>
        <flux:error name="category" />

        @if ($this->history->isNotEmpty())
            <div class="space-y-1">
                <flux:heading size="lg">{{ __('Your scores') }}</flux:heading>
                @foreach ($this->history as $past)
                    <flux:text wire:key="past-{{ $past->id }}">{{ $past->completed_at->format('M j, H:i') }}: {{ $past->score }} / {{ $past->total }}</flux:text>
                @endforeach
            </div>
        @endif
    @else
        @php($done = $this->attempt->completed_at !== null)

        @if ($done)
            <flux:callout icon="check-circle" color="green">
                <flux:callout.heading>{{ __('You scored :score out of :total', ['score' => $this->attempt->score, 'total' => $this->attempt->total]) }}</flux:callout.heading>
            </flux:callout>
        @endif

        <form wire:submit="submit" class="space-y-5">
            @foreach ($this->attempt->questions as $position => $question)
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="q-{{ $this->attempt->id }}-{{ $position }}">
                    <flux:heading>{{ $position + 1 }}. {{ $question['prompt'] }}</flux:heading>

                    @if ($question['passage'])
                        <flux:text class="mt-2 italic">{{ $question['passage'] }}</flux:text>
                    @endif

                    <div class="mt-3 space-y-2">
                        @foreach ($question['options'] as $option)
                            <label class="flex cursor-pointer items-center gap-2 text-sm">
                                <input type="radio" wire:model="answers.{{ $position }}" name="q{{ $position }}" value="{{ $option }}" @disabled($done)
                                    @if ($done) @checked($this->attempt->answers[$position] === $option) @endif>
                                <span @class([
                                    'font-semibold text-green-600 dark:text-green-400' => $done && $option === $question['answer'],
                                    'text-red-600 dark:text-red-400' => $done && $option !== $question['answer'] && $this->attempt->answers[$position] === $option,
                                ])>{{ $option }}</span>
                            </label>
                        @endforeach
                    </div>

                    @if ($done && $question['reference'])
                        <flux:text class="mt-2 text-xs">{{ __('See :reference', ['reference' => $question['reference']]) }}</flux:text>
                    @endif
                </div>
            @endforeach

            <flux:error name="answers" />

            <div class="flex gap-2">
                @unless ($done)
                    <flux:button type="submit" variant="primary">{{ __('Submit answers') }}</flux:button>
                @endunless
                <flux:button variant="ghost" wire:click="close">{{ $done ? __('New quiz') : __('Cancel') }}</flux:button>
            </div>
        </form>
    @endif
</section>
