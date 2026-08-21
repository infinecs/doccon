@props(['confirmLabel' => 'Delete', 'pendingLabel' => 'Deleting…'])

<div
    x-data="{
        open: false,
        title: '',
        message: '',
        confirmLabel: @js($confirmLabel),
        pendingLabel: @js($pendingLabel),
        pending: false,
        action: null,
        params: [],
        show(detail) {
            this.title = detail.title ?? 'Are you sure?';
            this.message = detail.message ?? '';
            this.confirmLabel = detail.confirmLabel ?? @js($confirmLabel);
            this.action = detail.action;
            this.params = detail.params ?? [];
            this.open = true;
        },
        confirm() {
            this.pending = true;
            $wire.call(this.action, ...this.params).finally(() => {
                this.pending = false;
                this.open = false;
            });
        },
    }"
    @confirm-modal.window="show($event.detail)"
>
    <div
        x-show="open"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-900/50 px-4"
        @click.self="if (! pending) open = false"
        @keydown.escape.window="if (! pending) open = false"
    >
        <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900" x-text="title"></h2>
            <p class="mt-2 text-sm text-gray-600" x-text="message"></p>

            <div class="mt-6 flex justify-end gap-3">
                <button
                    type="button"
                    @click="open = false"
                    :disabled="pending"
                    class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-50"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    @click="confirm()"
                    :disabled="pending"
                    class="inline-flex items-center rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-500 disabled:opacity-50"
                >
                    <span x-show="! pending" x-text="confirmLabel"></span>
                    <span x-show="pending" x-cloak x-text="pendingLabel"></span>
                </button>
            </div>
        </div>
    </div>
</div>
