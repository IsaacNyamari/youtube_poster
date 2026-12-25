<x-layouts::auth :title="__('Waiting for approval')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Waiting for approval')"
            :description="__('Your account has been created. An administrator has to approve it before you can use it.')"
        />

        <form method="POST" action="{{ route('logout') }}" class="text-center">
            @csrf
            <flux:button type="submit" variant="ghost" data-test="logout-button">
                {{ __('Sign out') }}
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
