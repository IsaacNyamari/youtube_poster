{{--
    The one confirmation dialog of the app. Ask for it from any button inside a Livewire page:

    x-on:click="$dispatch('confirm-action', { heading: '…', message: '…', label: '…', run: () => $wire.method() })"

    The action runs only when the confirm button is pressed. Pass danger: false for actions that destroy nothing.
    It lives in the layout, so a page that refreshes itself cannot close or reset it.
--}}
<div
    x-data="{
        heading: '',
        message: '',
        label: '',
        danger: true,
        run: null,
        ask(detail) {
            this.heading = detail.heading;
            this.message = detail.message;
            this.label = detail.label;
            this.danger = detail.danger ?? true;
            this.run = detail.run;
            $flux.modal('confirm-action').show();
        },
        confirm() {
            const run = this.run;
            this.run = null;
            $flux.modal('confirm-action').close();
            run?.();
        },
    }"
    x-on:confirm-action.window="ask($event.detail)"
>
    <flux:modal name="confirm-action" class="w-full max-w-md" x-on:close="run = null">
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg"><span x-text="heading"></span></flux:heading>
                <flux:text><span x-text="message"></span></flux:text>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <div x-show="danger">
                    <flux:button variant="danger" x-on:click="confirm()"><span x-text="label"></span></flux:button>
                </div>
                <div x-show="! danger">
                    <flux:button variant="primary" x-on:click="confirm()"><span x-text="label"></span></flux:button>
                </div>
            </div>
        </div>
    </flux:modal>
</div>
