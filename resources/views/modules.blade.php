<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => __('Choose a module')])
    </head>
    <body class="flex min-h-screen flex-col bg-white dark:bg-zinc-800">
        <header class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-8">
            <x-app-logo href="{{ route('modules') }}" />

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit" variant="ghost" size="sm" icon="arrow-right-start-on-rectangle" data-test="logout-button">
                    {{ __('Sign out') }}
                </flux:button>
            </form>
        </header>

        <main class="flex flex-1 flex-col items-center justify-center gap-8 px-4 py-10">
            <div class="space-y-2 text-center">
                <flux:heading size="xl" level="1">{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</flux:heading>
                <flux:subheading>{{ __('Choose a module. You can switch at any time.') }}</flux:subheading>
            </div>

            <div class="grid w-full max-w-2xl grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach ([
                    ['maths.index', 'calculator', __('Maths'), __('Number puzzles and maths questions'), [__('42 maths topics and the odd-number puzzle'), __('Generate videos in batches'), __('Scheduled to your channel')], __('Open Maths')],
                    ['bible.index', 'book-open', __('Bible'), __('Daily verse and Bible quizzes'), [__('King James text stored in the app'), __('Verse of the day and quiz videos'), __('Take quizzes and track scores')], __('Open Bible')],
                ] as [$route, $icon, $name, $summary, $points, $action])
                    <a href="{{ route($route) }}" class="flex flex-col gap-4 rounded-2xl border border-zinc-200 p-6 transition hover:border-accent focus-visible:outline-2 focus-visible:outline-accent dark:border-zinc-700 dark:bg-zinc-900">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                            <flux:icon :name="$icon" class="size-6" />
                        </span>
                        <div>
                            <flux:heading size="lg">{{ $name }}</flux:heading>
                            <flux:text class="mt-1">{{ $summary }}</flux:text>
                        </div>
                        <ul class="list-disc space-y-1 ps-4 text-sm text-zinc-600 dark:text-zinc-400">
                            @foreach ($points as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                        <span class="mt-auto flex items-center gap-2 text-sm font-semibold">
                            {{ $action }} <flux:icon.arrow-right class="size-4" />
                        </span>
                    </a>
                @endforeach
            </div>
        </main>

        @fluxScripts
    </body>
</html>
