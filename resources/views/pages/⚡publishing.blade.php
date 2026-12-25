<?php

use App\Models\Video;
use App\Services\Shorts\Module;
use App\Services\Shorts\PublishingSlots;
use App\Services\Shorts\PuzzleTopics;
use App\Services\Shorts\ShortsSettings;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Publishing')] class extends Component {
    #[Locked]
    public string $module = Module::MATHS;

    public string $postTimes = '';

    public int $postEveryDays = 1;

    public int $daysAhead = 3;

    public string $timezone = 'UTC';

    public bool $autoSchedule = true;

    public bool $autoGenerate = true;

    public int $generatePerDay = 6;

    /** @var list<string> */
    public array $autoTopics = [];

    public string $rescheduleFrom = '';

    public string $rescheduleTimes = '';

    public int $rescheduleEveryDays = 1;

    /** @var list<string> */
    public array $rescheduleWeekdays = ['1', '2', '3', '4', '5', '6', '7'];

    public bool $rescheduleUnscheduled = false;

    public function hydrate(): void
    {
        abort_unless(auth()->user()->canAccessModule($this->module), 403);
    }

    public function mount(): void
    {
        $this->module = Module::current();

        $settings = ShortsSettings::all();

        $this->postTimes = implode(', ', (array) $settings['post_times']);
        $this->postEveryDays = (int) $settings['post_every_days'];
        $this->daysAhead = (int) $settings['days_ahead'];
        $this->timezone = (string) $settings['timezone'];
        $this->autoSchedule = (bool) $settings['auto_schedule'];
        $this->autoGenerate = (bool) $settings['auto_generate'];
        $this->generatePerDay = (int) $settings['generate_per_day'];
        $this->autoTopics = array_values((array) $settings['auto_topics']);
        $this->rescheduleFrom = now($this->timezone)->addDay()->toDateString();
        $this->rescheduleTimes = $this->postTimes;
    }

    public function save(PublishingSlots $slots): void
    {
        $this->validate([
            'postTimes' => 'required|string',
            'postEveryDays' => 'required|integer|in:1,2,3,7',
            'daysAhead' => 'required|integer|min:1|max:'.PublishingSlots::MAX_DAYS_AHEAD,
            'timezone' => 'required|timezone',
            'generatePerDay' => 'required|integer|min:0|max:100',
            'autoTopics' => $this->module === Module::MATHS ? 'required|array|min:1' : 'array',
            'autoTopics.*' => Rule::in(PuzzleTopics::keys()),
        ], ['autoTopics.required' => __('Choose at least one topic.')]);

        $times = $slots->normalizeTimes(explode(',', $this->postTimes));

        if ($times === []) {
            $this->addError('postTimes', __('Enter at least one valid time such as 09:00, 15:30.'));

            return;
        }

        $timesChanged = $times !== array_values((array) ShortsSettings::get('post_times'))
            || $this->postEveryDays !== (int) ShortsSettings::get('post_every_days')
            || $this->timezone !== (string) ShortsSettings::get('timezone');

        ShortsSettings::set('post_times', $times);
        ShortsSettings::set('post_every_days', $this->postEveryDays);
        ShortsSettings::set('days_ahead', $this->daysAhead);
        ShortsSettings::set('timezone', $this->timezone);
        ShortsSettings::set('auto_schedule', $this->autoSchedule);

        // Automatic generation is a maths feature; Bible automation is set on its own page.
        if ($this->module === Module::MATHS) {
            ShortsSettings::set('auto_generate', $this->autoGenerate);
            ShortsSettings::set('generate_per_day', $this->generatePerDay);
            ShortsSettings::set('auto_topics', array_values($this->autoTopics));
        }

        $this->postTimes = implode(', ', $times);

        if ($timesChanged) {
            $moved = $slots->refit();

            Flux::toast(variant: 'success', text: __('Saved. :count scheduled videos were moved onto the new posting times.', ['count' => $moved]));

            return;
        }

        Flux::toast(variant: 'success', text: __('Publishing preferences saved.'));
    }

    public function reschedule(PublishingSlots $slots): void
    {
        $this->validate([
            'rescheduleFrom' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addDays(PublishingSlots::MAX_DAYS_AHEAD)->toDateString()],
            'rescheduleTimes' => 'required|string',
            'rescheduleEveryDays' => 'required|integer|min:1|max:90',
            'rescheduleWeekdays' => 'required|array|min:1',
            'rescheduleWeekdays.*' => 'integer|between:1,7',
        ]);

        $times = $slots->normalizeTimes(explode(',', $this->rescheduleTimes));

        if ($times === []) {
            $this->addError('rescheduleTimes', __('Enter at least one valid time such as 09:00, 15:30.'));

            return;
        }

        try {
            $count = $slots->reschedule(
                $this->rescheduleFrom,
                $times,
                $this->rescheduleEveryDays,
                array_map('intval', $this->rescheduleWeekdays),
                $this->rescheduleUnscheduled,
                Module::topics($this->module),
            );
        } catch (\RuntimeException $e) {
            $this->addError('rescheduleTimes', $e->getMessage());

            return;
        }

        unset($this->upcoming, $this->scheduled, $this->queue);

        Flux::toast(variant: 'success', text: __(':count videos rescheduled.', ['count' => $count]));
    }

    public function refitSchedule(PublishingSlots $slots): void
    {
        Flux::toast(variant: 'success', text: __(':count scheduled videos were moved onto the posting times.', ['count' => $slots->refit(Module::topics($this->module))]));
    }

    #[Computed]
    public function paused(): bool
    {
        return ShortsSettings::isPaused();
    }

    #[Computed]
    public function quotaBlockedUntil()
    {
        return ShortsSettings::quotaBlockedUntil();
    }

    public function togglePause(): void
    {
        ShortsSettings::set('paused', ! ShortsSettings::isPaused());
        unset($this->paused);
    }

    #[Computed]
    public function upcoming()
    {
        return Video::query()->forModule($this->module)
            ->whereIn('publish_status', [Video::PUBLISH_SCHEDULED, Video::PUBLISH_PUBLISHING])
            ->orderBy('scheduled_at')
            ->limit(30)
            ->get();
    }

    /**
     * @return array{count: int, last: ?Video}
     */
    #[Computed]
    public function scheduled(): array
    {
        $query = Video::query()->forModule($this->module)->where('publish_status', Video::PUBLISH_SCHEDULED);

        return [
            'count' => (clone $query)->count(),
            'last' => $query->latest('scheduled_at')->first(),
        ];
    }

    #[Computed]
    public function failed()
    {
        return Video::query()->forModule($this->module)->where('publish_status', Video::PUBLISH_FAILED)->latest('updated_at')->limit(50)->get();
    }

    #[Computed]
    public function queue(): array
    {
        return [
            'jobs' => auth()->user()->is_admin ? DB::table('jobs')->count() : 0,
            'failed' => auth()->user()->is_admin ? DB::table('failed_jobs')->count() : 0,
            'unscheduled' => Video::query()->forModule($this->module)->ready()->where('publish_status', Video::PUBLISH_PENDING)->count(),
        ];
    }

    public function fillSchedule(PublishingSlots $slots): void
    {
        Flux::toast(variant: 'success', text: __(':count videos scheduled.', ['count' => $slots->autoFill(Module::topics($this->module))]));
    }

    public function unschedule(int $id, PublishingSlots $slots): void
    {
        $slots->unschedule(Video::query()->forModule($this->module)->findOrFail($id));
    }

    public function publishNow(int $id, PublishingSlots $slots): void
    {
        try {
            $slots->publishNow(Video::query()->forModule($this->module)->findOrFail($id));
            Flux::toast(variant: 'success', text: __('Upload started.'));
        } catch (\Throwable $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    public function retry(int $id, PublishingSlots $slots): void
    {
        try {
            $slots->retry(Video::query()->forModule($this->module)->findOrFail($id));
            Flux::toast(variant: 'success', text: __('Upload queued again.'));
        } catch (\Throwable $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    public function retryAll(PublishingSlots $slots): void
    {
        $count = 0;

        foreach (Video::query()->forModule($this->module)->where('publish_status', Video::PUBLISH_FAILED)->cursor() as $video) {
            try {
                $slots->retry($video);
                $count++;
            } catch (\Throwable) {
                continue;
            }
        }

        Flux::toast(variant: 'success', text: __(':count uploads queued again.', ['count' => $count]));
    }

    public function retryFailedJobs(): void
    {
        abort_unless(auth()->user()->is_admin, 403);

        \Illuminate\Support\Facades\Artisan::call('queue:retry', ['id' => ['all']]);

        Flux::toast(text: __('Failed queue jobs were pushed back onto the queue.'));
    }
}; ?>

<section class="w-full space-y-6" wire:poll.15s>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __(':module publishing', ['module' => Module::name($this->module)]) }}</flux:heading>
            <flux:subheading>{{ __('Your :module upload queue. Posting times and pausing apply to your whole channel.', ['module' => Module::name($this->module)]) }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button icon="calendar-days" wire:click="fillSchedule">{{ __('Fill schedule now') }}</flux:button>
            <flux:button icon="arrows-right-left" x-on:click="$dispatch('confirm-action', { heading: {{ \Illuminate\Support\Js::from(__('Re-fit schedule')) }}, message: {{ \Illuminate\Support\Js::from(__('Move every upcoming scheduled video onto the current posting times?')) }}, label: {{ \Illuminate\Support\Js::from(__('Re-fit schedule')) }}, danger: false, run: () => $wire.refitSchedule() })">{{ __('Re-fit schedule') }}</flux:button>
            <flux:button wire:click="togglePause" :icon="$this->paused ? 'play' : 'pause'" :variant="$this->paused ? 'danger' : 'filled'">
                {{ $this->paused ? __('Resume publishing') : __('Pause publishing') }}
            </flux:button>
        </div>
    </div>

    @if ($this->paused)
        <flux:callout variant="warning" icon="pause-circle" :heading="__('Publishing is paused')">
            {{ __('No videos will be scheduled or uploaded until you resume.') }}
        </flux:callout>
    @endif

    @if ($this->quotaBlockedUntil)
        <flux:callout variant="warning" icon="clock" :heading="__('YouTube daily quota reached')">
            {{ __('Uploads resume automatically after :time UTC.', ['time' => $this->quotaBlockedUntil->utc()->format('M j, H:i')]) }}
        </flux:callout>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="space-y-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700 min-w-0 lg:col-span-1">
            <flux:heading>{{ __('Schedule preferences') }}</flux:heading>

            <flux:input wire:model="postTimes" :label="__('Posting times (24h, comma separated)')" placeholder="09:00, 15:00, 20:00" />

            <flux:select wire:model="postEveryDays" :label="__('Post on')">
                <flux:select.option value="1">{{ __('Every day') }}</flux:select.option>
                <flux:select.option value="2">{{ __('Every 2nd day') }}</flux:select.option>
                <flux:select.option value="3">{{ __('Every 3rd day') }}</flux:select.option>
                <flux:select.option value="7">{{ __('Once a week') }}</flux:select.option>
            </flux:select>

            <flux:input type="number" min="1" :max="\App\Services\Shorts\PublishingSlots::MAX_DAYS_AHEAD" wire:model="daysAhead" :label="__('Schedule this many days ahead')" :description="__('Up to two years. 180 is about six months.')" />

            <flux:select wire:model="timezone" :label="__('Time zone')">
                @foreach (timezone_identifiers_list() as $zone)
                    <flux:select.option :value="$zone">{{ $zone }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:checkbox wire:model="autoSchedule" :label="__('Automatically schedule unpublished videos every hour')" />

            @if ($module === Module::MATHS)
                <flux:checkbox wire:model="autoGenerate" :label="__('Automatically generate new videos every day')" />

                <flux:input type="number" min="0" max="100" wire:model="generatePerDay" :label="__('Videos to generate per day')" :description="__('Created once a day. Already queued today: :n.', ['n' => \App\Console\Commands\AutoGenerateVideos::generatedToday()])" />

                <flux:heading size="sm">{{ __('Topics for automatic videos') }}</flux:heading>
                <div class="max-h-56 space-y-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                    @foreach (PuzzleTopics::all() as $key => $label)
                        <flux:checkbox wire:model="autoTopics" :value="$key" :label="__($label)" />
                    @endforeach
                </div>
                <flux:error name="autoTopics" />
            @endif

            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </form>

        <div class="min-w-0 space-y-6 lg:col-span-2">
            <form wire:submit="reschedule" class="space-y-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div>
                    <flux:heading>{{ __('Reschedule your way') }}</flux:heading>
                    <flux:text class="mt-1 text-xs">{{ __('Moves all upcoming videos onto this pattern, keeping their order. Your saved posting times do not change.') }}</flux:text>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <flux:input type="date" wire:model="rescheduleFrom" :label="__('Starting on')" />
                    <flux:input wire:model="rescheduleTimes" :label="__('Times (comma separated)')" placeholder="09:00, 18:30" />
                    <flux:input type="number" min="1" max="90" wire:model="rescheduleEveryDays" :label="__('Every N days')" />
                </div>

                <flux:heading size="sm">{{ __('Only on these days') }}</flux:heading>
                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $day => $name)
                        <div><flux:checkbox wire:model="rescheduleWeekdays" value="{{ $day }}" :label="__($name)" /></div>
                    @endforeach
                </div>
                <flux:error name="rescheduleWeekdays" />

                <flux:checkbox wire:model="rescheduleUnscheduled" :label="__('Also schedule ready videos that have no time yet')" />

                <flux:button type="submit" variant="primary" icon="calendar-days">{{ __('Reschedule') }}</flux:button>
            </form>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <flux:heading>{{ __('Upcoming scheduled posts') }}</flux:heading>
                    <flux:text class="text-xs">{{ __(':n ready videos not yet scheduled', ['n' => $this->queue['unscheduled']]) }}</flux:text>
                </div>

                @if ($this->scheduled['last'])
                    <flux:text class="mb-2 text-xs">{{ __(':n scheduled, the last one on :date.', ['n' => $this->scheduled['count'], 'date' => $this->scheduled['last']->scheduled_at->setTimezone($timezone)->format('M j, Y')]) }}</flux:text>
                @endif

                <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($this->upcoming as $video)
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" wire:key="up-{{ $video->id }}">
                            <div class="min-w-0 basis-full sm:flex sm:basis-0 sm:grow sm:items-center sm:gap-3">
                                <div class="text-sm font-medium sm:w-40 sm:shrink-0">{{ $video->scheduled_at->setTimezone($timezone)->format('D, M j · H:i') }}</div>
                                <div class="min-w-0 truncate text-sm sm:flex-1">{{ $video->title }}</div>
                            </div>
                            <div class="ms-auto flex shrink-0 items-center gap-1">
                                @if ($video->publish_status === 'publishing')
                                    <flux:badge size="sm" color="blue">{{ __('uploading') }}</flux:badge>
                                @else
                                    <flux:button size="xs" variant="ghost" wire:click="publishNow({{ $video->id }})">{{ __('Now') }}</flux:button>
                                    <flux:button size="xs" variant="ghost" wire:click="unschedule({{ $video->id }})">{{ __('Remove') }}</flux:button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <flux:text class="py-2">{{ __('Nothing scheduled yet.') }}</flux:text>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <flux:heading>{{ __('Failed uploads') }}</flux:heading>
                    @if ($this->failed->isNotEmpty())
                        <flux:button size="sm" wire:click="retryAll">{{ __('Retry all') }}</flux:button>
                    @endif
                </div>

                <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($this->failed as $video)
                        <div class="flex items-start gap-3 py-2" wire:key="fail-{{ $video->id }}">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">{{ $video->title }}</div>
                                <div class="text-xs text-red-500 [overflow-wrap:anywhere]">{{ \Illuminate\Support\Str::limit($video->publish_error, 200) }}</div>
                            </div>
                            <flux:button size="xs" wire:click="retry({{ $video->id }})">{{ __('Retry') }}</flux:button>
                        </div>
                    @empty
                        <flux:text class="py-2">{{ __('No failed uploads.') }}</flux:text>
                    @endforelse
                </div>
            </div>

            @if (auth()->user()->is_admin)
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Queue (all users)') }}</flux:heading>
                <flux:text class="mt-1">
                    {{ __(':jobs queued job(s), :failed failed job(s).', ['jobs' => $this->queue['jobs'], 'failed' => $this->queue['failed']]) }}
                </flux:text>
                <flux:text class="mt-1 text-xs [overflow-wrap:anywhere]">{{ __('Run a worker: php artisan queue:work --queue=publish,default,render — and the scheduler: php artisan schedule:work') }}</flux:text>
                @if ($this->queue['failed'])
                    <flux:button size="sm" class="mt-3" wire:click="retryFailedJobs">{{ __('Retry failed queue jobs') }}</flux:button>
                @endif
            </div>
            @endif
        </div>
    </div>
</section>
