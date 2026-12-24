<?php

use App\Models\BibleCharacter;
use App\Models\BibleCollection;
use App\Models\BibleDailyVerse;
use App\Models\BibleFact;
use App\Models\BibleQuestion;
use App\Models\BibleQuote;
use App\Models\BibleTranslation;
use App\Models\Video;
use App\Services\Bible\BibleReference;
use App\Services\Bible\BibleVideoFactory;
use App\Services\Bible\CuratedContent;
use App\Services\Bible\DailyVerseSelector;
use App\Services\Bible\Scripture;
use App\Services\Shorts\ShortsSettings;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Bible content')] class extends Component {
    use WithPagination;

    private const DATASETS = [
        'characters' => BibleCharacter::class,
        'quotes' => BibleQuote::class,
        'facts' => BibleFact::class,
        'collections' => BibleCollection::class,
    ];

    #[Url]
    public string $tab = 'characters';

    #[Locked]
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array{source: string, topic: string, testament: string, no_repeat_days: int} */
    public array $verseRules = ['source' => 'collections', 'topic' => '', 'testament' => '', 'no_repeat_days' => 365];

    /**
     * Livewire actions do not pass through the route's middleware again, so check on every request.
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->is_admin, 403);
    }

    public function mount(): void
    {
        $this->verseRules = DailyVerseSelector::rules();
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function records()
    {
        return match (true) {
            isset(self::DATASETS[$this->tab]) => self::DATASETS[$this->tab]::query()->orderByRaw("status = 'approved'")->latest('id')->paginate(15),
            $this->tab === 'questions' => BibleQuestion::query()->latest('id')->paginate(15),
            $this->tab === 'verses' => BibleDailyVerse::query()->whereDate('date', '>=', now()->subDays(3))->orderBy('date')->paginate(15),
            default => null,
        };
    }

    #[Computed]
    public function translations()
    {
        return BibleTranslation::query()->orderBy('code')->get();
    }

    /**
     * Field name => [label, type].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    #[Computed]
    public function fields(): array
    {
        return match ($this->tab) {
            'characters' => [
                'name' => ['Name', 'text'],
                'identity' => ['Biblical identity', 'text'],
                'references' => ['Related references, one per line (e.g. Genesis 6:9)', 'lines'],
                'facts' => ['Verified facts, one per line', 'lines'],
                'events' => ['Events, one per line: description | reference', 'lines'],
                'difficulty' => ['Difficulty', 'difficulty'],
            ],
            'quotes' => [
                'speaker' => ['Speaker (not the book\'s author)', 'text'],
                'reference' => ['Reference', 'text'],
                'excerpt' => ['Words spoken, copied exactly from the verse', 'lines'],
                'difficulty' => ['Difficulty', 'difficulty'],
            ],
            'facts' => [
                'statement' => ['Statement', 'text'],
                'is_true' => ['The statement is true', 'boolean'],
                'reference' => ['Reference that proves the answer', 'text'],
                'difficulty' => ['Difficulty', 'difficulty'],
            ],
            'collections' => [
                'name' => ['Name', 'text'],
                'topic' => ['Topic', 'text'],
                'references' => ['Verses, one reference per line', 'lines'],
            ],
            'verses' => [
                'reference' => ['Verse reference', 'text'],
                'reflection' => ['Devotional reflection (written by you)', 'lines'],
            ],
            default => [],
        };
    }

    public function edit(?int $id = null): void
    {
        $this->resetErrorBag();
        $this->editingId = $id;
        $record = $id ? $this->find($id) : null;

        foreach ($this->fields as $name => [, $type]) {
            $value = $record?->{$name};

            $this->form[$name] = match (true) {
                $name === 'events' => implode("\n", array_map(fn (array $event): string => "{$event['description']} | {$event['reference']}", $value ?? [])),
                is_array($value) => implode("\n", $value),
                $type === 'boolean' => (bool) ($value ?? true),
                $type === 'difficulty' => $value ?? 'easy',
                default => (string) $value,
            };
        }

        Flux::modal('bible-record')->show();
    }

    public function save(CuratedContent $content): void
    {
        abort_unless($this->fields !== [], 404);

        if ($this->tab === 'verses') {
            $this->saveDailyVerse();

            return;
        }

        $rules = [];

        foreach ($this->fields as $name => [, $type]) {
            $rules["form.{$name}"] = match (true) {
                $type === 'boolean' => ['boolean'],
                $type === 'difficulty' => [Rule::in(config('bible.difficulties'))],
                in_array($name, ['facts', 'events', 'topic'], true) => ['nullable', 'string', 'max:5000'],
                $type === 'lines' => ['required', 'string', 'max:5000'],
                default => ['required', 'string', 'max:200'],
            };
        }

        $record = $this->editingId ? $this->find($this->editingId) : new (self::DATASETS[$this->tab]);

        if (isset($rules['form.name'])) {
            $rules['form.name'][] = Rule::unique($record->getTable(), 'name')->ignore($record->getKey());
        }

        $this->validate($rules);
        $data = array_intersect_key($this->form, $this->fields);

        foreach (['references', 'facts'] as $list) {
            if (isset($data[$list])) {
                $data[$list] = $this->lines((string) $data[$list]);
            }
        }

        if (isset($data['events'])) {
            $data['events'] = array_map(function (string $line): array {
                [$description, $reference] = array_map('trim', explode('|', $line, 2)) + [1 => ''];

                if ($description === '' || $reference === '') {
                    throw ValidationException::withMessages(['form.events' => __('Write each event as: description | reference')]);
                }

                return ['description' => $description, 'reference' => $reference];
            }, $this->lines((string) $data['events']));
        }

        if ($this->tab === 'quotes') {
            $data['excerpt'] = trim((string) $data['excerpt']);
        }

        // An edited record has to be checked and approved again.
        if ($record->exists) {
            $content->withdraw($record);
        }

        $record->fill($data + ['status' => 'pending'])->save();

        unset($this->records);
        Flux::modal('bible-record')->close();
        Flux::toast(variant: 'success', text: __('Saved. Approve it to use it in questions.'));
    }

    public function approve(int $id, CuratedContent $content): void
    {
        $errors = $content->approve($this->find($id));
        unset($this->records);

        Flux::toast(variant: $errors ? 'danger' : 'success', text: $errors ? implode(' ', $errors) : __('Approved.'));
    }

    public function approveAll(CuratedContent $content): void
    {
        abort_unless(isset(self::DATASETS[$this->tab]), 404);

        $approved = 0;
        $pending = self::DATASETS[$this->tab]::query()->where('status', 'pending')->get();

        foreach ($pending as $record) {
            $approved += $content->approve($record) === [] ? 1 : 0;
        }

        unset($this->records);
        Flux::toast(text: __(':approved of :total pending records passed the checks and were approved.', ['approved' => $approved, 'total' => $pending->count()]));
    }

    public function unapprove(int $id, CuratedContent $content): void
    {
        $record = $this->find($id);
        $record->update(['status' => 'pending']);
        $content->withdraw($record);
        unset($this->records);
    }

    public function delete(int $id, CuratedContent $content): void
    {
        abort_unless(isset(self::DATASETS[$this->tab]), 404);

        $record = $this->find($id);
        $content->withdraw($record);
        $record->delete();
        unset($this->records);
    }

    public function toggleQuestion(int $id, CuratedContent $content): void
    {
        $question = BibleQuestion::findOrFail($id);
        $disable = $question->status === BibleQuestion::APPROVED;
        $question->update(['status' => $disable ? BibleQuestion::DISABLED : BibleQuestion::APPROVED]);

        if ($disable) {
            $content->removeUnpublishedVideos($question);
        }

        unset($this->records);
    }

    public function saveRules(): void
    {
        $this->validate([
            'verseRules.source' => ['required', Rule::in(['collections', 'bible'])],
            'verseRules.topic' => ['nullable', 'string', 'max:60'],
            'verseRules.testament' => ['nullable', Rule::in(['old', 'new'])],
            'verseRules.no_repeat_days' => ['required', 'integer', 'min:0', 'max:3650'],
        ]);

        ShortsSettings::set('bible_verse_rules', $this->verseRules);
        Flux::toast(variant: 'success', text: __('Rules saved. They apply to dates that have no verse yet.'));
    }

    public function activate(int $id): void
    {
        $translation = BibleTranslation::findOrFail($id);
        BibleTranslation::query()->update(['is_active' => false]);
        $translation->update(['is_active' => true]);
        unset($this->translations);
    }

    private function saveDailyVerse(): void
    {
        $this->validate(['form.reference' => 'required|string|max:64', 'form.reflection' => 'nullable|string|max:3000']);

        $daily = BibleDailyVerse::findOrFail($this->editingId);
        $verse = app(Scripture::class)->find((string) $this->form['reference']);

        if ($verse === null) {
            throw ValidationException::withMessages(['form.reference' => __('No such verse in the translation in use.')]);
        }

        $changedVerse = $verse->reference() !== $daily->reference;
        $daily->update(['reference' => $verse->reference(), 'reflection' => trim((string) $this->form['reflection']) ?: null]);

        // Bring videos that are not on YouTube yet up to date.
        Video::query()->withoutGlobalScopes()
            ->where('bible_daily_verse_id', $daily->id)
            ->whereNotIn('publish_status', [Video::PUBLISH_PUBLISHING, Video::PUBLISH_PUBLISHED])
            ->get()
            ->each(function (Video $video) use ($daily, $changedVerse): void {
                if ($changedVerse) {
                    // The picture shows the old verse, so it is removed and made again by the next run.
                    \Illuminate\Support\Facades\DB::table('user_settings')->where(['user_id' => $video->user_id, 'key' => 'bible_verse_log'])->delete();
                    $video->delete();
                } else {
                    $video->update(['description' => app(BibleVideoFactory::class)->verseDescription($daily, $video->tags ?? [])]);
                }
            });

        unset($this->records);
        Flux::modal('bible-record')->close();
        Flux::toast(variant: 'success', text: __('Daily verse saved.'));
    }

    private function find(int $id): Model
    {
        $model = self::DATASETS[$this->tab] ?? ($this->tab === 'verses' ? BibleDailyVerse::class : abort(404));

        return $model::query()->findOrFail($id);
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: [])));
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl">{{ __('Bible content') }}</flux:heading>
        <flux:subheading>{{ __('Review, edit and approve what questions and daily verses are built from.') }}</flux:subheading>
    </div>

    <div class="flex flex-wrap gap-1">
        @foreach (['characters' => 'Characters', 'quotes' => 'Quotes', 'facts' => 'True or false', 'collections' => 'Verse collections', 'questions' => 'Questions', 'verses' => 'Daily verses', 'settings' => 'Rules and translations'] as $key => $label)
            <flux:button size="sm" :variant="$tab === $key ? 'primary' : 'ghost'" wire:click="$set('tab', '{{ $key }}')">{{ __($label) }}</flux:button>
        @endforeach
    </div>

    @if (in_array($tab, ['characters', 'quotes', 'facts', 'collections']))
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="plus" wire:click="edit">{{ __('Add') }}</flux:button>
            <flux:button size="sm" icon="check" wire:click="approveAll">{{ __('Approve all that pass the checks') }}</flux:button>
        </div>
    @endif

    @if ($tab === 'settings')
        <form wire:submit="saveRules" class="max-w-xl space-y-4">
            <flux:heading size="lg">{{ __('Daily verse rules') }}</flux:heading>
            <flux:select wire:model="verseRules.source" :label="__('Choose from')">
                <flux:select.option value="collections">{{ __('Approved verse collections') }}</flux:select.option>
                <flux:select.option value="bible">{{ __('The whole Bible') }}</flux:select.option>
            </flux:select>
            <flux:input wire:model="verseRules.topic" :label="__('Only this topic (collections)')" />
            <flux:select wire:model="verseRules.testament" :label="__('Testament')">
                <flux:select.option value="">{{ __('Both') }}</flux:select.option>
                <flux:select.option value="old">{{ __('Old Testament') }}</flux:select.option>
                <flux:select.option value="new">{{ __('New Testament') }}</flux:select.option>
            </flux:select>
            <flux:input type="number" min="0" max="3650" wire:model="verseRules.no_repeat_days" :label="__('Days before a verse may repeat')" />
            <flux:button type="submit" variant="primary">{{ __('Save rules') }}</flux:button>
        </form>

        <div class="max-w-xl space-y-2">
            <flux:heading size="lg">{{ __('Translations') }}</flux:heading>
            @forelse ($this->translations as $translation)
                <div class="flex items-center gap-3" wire:key="t-{{ $translation->id }}">
                    <flux:text>{{ $translation->code }}: {{ $translation->name }}</flux:text>
                    @if ($translation->is_active)
                        <flux:badge size="sm" color="green">{{ __('in use') }}</flux:badge>
                    @else
                        <flux:button size="xs" wire:click="activate({{ $translation->id }})">{{ __('Use') }}</flux:button>
                    @endif
                </div>
            @empty
                <flux:text>{{ __('None yet. Run: php artisan bible:import path/to/bible.json --code=KJV') }}</flux:text>
            @endforelse
        </div>
    @else
        <div class="space-y-3">
            @forelse ($this->records as $record)
                <div class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700" wire:key="{{ $tab }}-{{ $record->id }}">
                    <div class="min-w-0 flex-1 text-sm [overflow-wrap:anywhere]">
                        @switch($tab)
                            @case('characters')
                                <div class="font-medium">{{ $record->name }}</div>
                                <div>{{ $record->identity }}</div>
                                @foreach ($record->events as $event)
                                    <div class="text-zinc-500">{{ $event['description'] }} ({{ $event['reference'] }})</div>
                                @endforeach
                                @break
                            @case('quotes')
                                <div class="font-medium">{{ $record->speaker }} · {{ $record->reference }}</div>
                                <div class="text-zinc-500">"{{ $record->excerpt }}"</div>
                                @break
                            @case('facts')
                                <div class="font-medium">{{ $record->statement }}</div>
                                <div class="text-zinc-500">{{ $record->is_true ? __('True') : __('False') }} · {{ $record->reference }}</div>
                                @break
                            @case('collections')
                                <div class="font-medium">{{ $record->name }} <span class="text-zinc-500">{{ $record->topic }}</span></div>
                                <div class="text-zinc-500">{{ implode(', ', $record->references) }}</div>
                                @break
                            @case('questions')
                                <div class="font-medium">{{ $record->prompt }}</div>
                                @if ($record->passage)
                                    <div class="italic">{{ $record->passage }}</div>
                                @endif
                                <div class="text-zinc-500">{{ implode(' · ', $record->options) }}</div>
                                <div class="text-zinc-500">{{ __('Answer') }}: <strong>{{ $record->answer }}</strong> · {{ $record->category }} · {{ $record->difficulty }} {{ $record->reference ? '· '.$record->reference : '' }}</div>
                                @break
                            @case('verses')
                                <div class="font-medium">{{ $record->date->format('D, M j Y') }} · {{ $record->reference }}</div>
                                <div class="whitespace-pre-line text-zinc-500">{{ $record->reflection ?: __('No reflection written.') }}</div>
                                @break
                        @endswitch
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($tab === 'questions')
                            <flux:badge size="sm" :color="$record->status === 'approved' ? 'green' : 'zinc'">{{ $record->status }}</flux:badge>
                            <flux:button size="xs" wire:click="toggleQuestion({{ $record->id }})">{{ $record->status === 'approved' ? __('Disable') : __('Enable') }}</flux:button>
                        @elseif ($tab === 'verses')
                            <flux:button size="xs" wire:click="edit({{ $record->id }})">{{ __('Edit') }}</flux:button>
                        @else
                            <flux:badge size="sm" :color="$record->status === 'approved' ? 'green' : 'amber'">{{ $record->status }}</flux:badge>
                            @if ($record->status === 'approved')
                                <flux:button size="xs" wire:click="unapprove({{ $record->id }})">{{ __('Unapprove') }}</flux:button>
                            @else
                                <flux:button size="xs" variant="primary" wire:click="approve({{ $record->id }})">{{ __('Approve') }}</flux:button>
                            @endif
                            <flux:button size="xs" wire:click="edit({{ $record->id }})">{{ __('Edit') }}</flux:button>
                            <flux:button size="xs" variant="danger" x-on:click="$dispatch('confirm-action', { heading: {{ \Illuminate\Support\Js::from(__('Delete record')) }}, message: {{ \Illuminate\Support\Js::from(__('Delete this record and the questions built from it?')) }}, label: {{ \Illuminate\Support\Js::from(__('Delete')) }}, run: () => $wire.delete({{ $record->id }}) })">{{ __('Delete') }}</flux:button>
                        @endif
                    </div>
                </div>
            @empty
                <flux:text>{{ __('Nothing here yet.') }}</flux:text>
            @endforelse

            @if ($this->records)
                <flux:pagination :paginator="$this->records" />
            @endif
        </div>
    @endif

    <flux:modal name="bible-record" class="w-full max-w-xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit') : __('Add') }}</flux:heading>

            @foreach ($this->fields as $name => [$label, $type])
                <div wire:key="field-{{ $tab }}-{{ $name }}">
                    @if ($type === 'lines')
                        <flux:textarea wire:model="form.{{ $name }}" :label="__($label)" rows="3" />
                    @elseif ($type === 'boolean')
                        <flux:checkbox wire:model="form.{{ $name }}" :label="__($label)" />
                    @elseif ($type === 'difficulty')
                        <flux:select wire:model="form.{{ $name }}" :label="__($label)">
                            @foreach (config('bible.difficulties') as $level)
                                <flux:select.option :value="$level">{{ ucfirst($level) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @else
                        <flux:input wire:model="form.{{ $name }}" :label="__($label)" />
                    @endif
                </div>
            @endforeach

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
