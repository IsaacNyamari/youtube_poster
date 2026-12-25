<?php

use App\Models\User;
use App\Services\Shorts\Module;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Users')] class extends Component {
    /** @var array<int, string> The module access shown for each user: maths, bible or both. */
    public array $access = [];

    /**
     * Livewire actions do not pass through the route's middleware again, so check on every request.
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->is_admin, 403);
    }

    public function mount(): void
    {
        foreach ($this->users as $user) {
            $this->access[$user->id] = count($user->allowedModules()) > 1 ? 'both' : ($user->allowedModules()[0] ?? Module::MATHS);
        }
    }

    /**
     * Accounts waiting for approval come first. Administrators always have everything, so they are not listed.
     */
    #[Computed]
    public function users()
    {
        return User::query()->where('is_admin', false)->orderByRaw('approved_at is not null')->latest('id')->get();
    }

    public function approve(int $id): void
    {
        $this->member($id)->forceFill(['approved_at' => now()])->save();
        unset($this->users);

        Flux::toast(variant: 'success', text: __('Account approved.'));
    }

    public function revoke(int $id): void
    {
        $this->member($id)->forceFill(['approved_at' => null])->save();
        unset($this->users);

        Flux::toast(text: __('Access removed.'));
    }

    /**
     * Delete an account that was never approved.
     */
    public function reject(int $id): void
    {
        $user = $this->member($id);
        abort_if($user->approved_at !== null, 403);

        $user->delete();
        unset($this->users);

        Flux::toast(text: __('Account deleted.'));
    }

    public function updatedAccess(string $value, int|string $id): void
    {
        $modules = match ($value) {
            'both' => [Module::MATHS, Module::BIBLE],
            Module::MATHS, Module::BIBLE => [$value],
            default => abort(422),
        };

        $this->member((int) $id)->forceFill(['modules' => $modules])->save();
        unset($this->users);

        Flux::toast(variant: 'success', text: __('Module access saved.'));
    }

    private function member(int $id): User
    {
        return User::query()->where('is_admin', false)->findOrFail($id);
    }
}; ?>

<section class="w-full max-w-4xl space-y-6">
    <div>
        <flux:heading size="xl">{{ __('Users') }}</flux:heading>
        <flux:subheading>{{ __('Approve new accounts and choose which modules each person can use.') }}</flux:subheading>
    </div>

    <div class="space-y-3">
        @forelse ($this->users as $user)
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="user-{{ $user->id }}">
                <div class="min-w-0 flex-1 basis-52">
                    <div class="truncate text-sm font-medium">{{ $user->name }}</div>
                    <div class="truncate text-xs text-zinc-500">{{ $user->email }} · {{ __('Joined') }} {{ $user->created_at->diffForHumans() }}</div>
                    <div class="mt-1 flex gap-1">
                        <flux:badge size="sm" :color="$user->approved_at ? 'green' : 'amber'">{{ $user->approved_at ? __('Approved') : __('Waiting') }}</flux:badge>
                        @unless ($user->hasVerifiedEmail())
                            <flux:badge size="sm">{{ __('Email not verified') }}</flux:badge>
                        @endunless
                    </div>
                </div>

                <flux:select wire:model.live="access.{{ $user->id }}" :aria-label="__('Module access')" class="max-w-40">
                    <flux:select.option value="maths">{{ __('Maths') }}</flux:select.option>
                    <flux:select.option value="bible">{{ __('Bible') }}</flux:select.option>
                    <flux:select.option value="both">{{ __('Both') }}</flux:select.option>
                </flux:select>

                @if ($user->approved_at)
                    <flux:button size="sm" wire:click="revoke({{ $user->id }})" wire:confirm="{{ __('Remove this account\'s access?') }}">
                        {{ __('Remove access') }}
                    </flux:button>
                @else
                    <flux:button size="sm" variant="primary" wire:click="approve({{ $user->id }})">{{ __('Approve') }}</flux:button>
                    <flux:button size="sm" variant="danger" wire:click="reject({{ $user->id }})" wire:confirm="{{ __('Delete this account? This cannot be undone.') }}">
                        {{ __('Reject') }}
                    </flux:button>
                @endif
            </div>
        @empty
            <flux:text>{{ __('No other accounts yet.') }}</flux:text>
        @endforelse
    </div>
</section>
