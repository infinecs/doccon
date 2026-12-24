<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public bool $notify_email_pending_approval = true;

    public bool $notify_email_document_reviewed = true;

    public bool $notify_email_folder_access_granted = true;

    public bool $notify_email_document_commented = true;

    public bool $notify_email_read_request = true;

    public bool $notify_email_review_due = true;

    public function mount(): void
    {
        $user = Auth::user();
        $this->notify_email_pending_approval = $user->notify_email_pending_approval;
        $this->notify_email_document_reviewed = $user->notify_email_document_reviewed;
        $this->notify_email_folder_access_granted = $user->notify_email_folder_access_granted;
        $this->notify_email_document_commented = $user->notify_email_document_commented;
        $this->notify_email_read_request = $user->notify_email_read_request;
        $this->notify_email_review_due = $user->notify_email_review_due;
    }

    public function updateNotificationPreferences(): void
    {
        Auth::user()->update([
            'notify_email_pending_approval' => $this->notify_email_pending_approval,
            'notify_email_document_reviewed' => $this->notify_email_document_reviewed,
            'notify_email_folder_access_granted' => $this->notify_email_folder_access_granted,
            'notify_email_document_commented' => $this->notify_email_document_commented,
            'notify_email_read_request' => $this->notify_email_read_request,
            'notify_email_review_due' => $this->notify_email_review_due,
        ]);

        $this->dispatch('notification-preferences-updated');
    }
}; ?>

<section>
    <header>
        <h2 class="text-base font-semibold text-gray-900">{{ __('Email notifications') }}</h2>
        <p class="mt-1 text-sm text-gray-500">{{ __('Choose which events send you an email. In-app notifications are always on.') }}</p>
    </header>

    <form wire:submit="updateNotificationPreferences" class="mt-6 space-y-4">
        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="notify_email_pending_approval" class="mt-0.5 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">Documents awaiting my approval</span>
                <span class="block text-sm text-gray-500">When someone uploads a file that needs your review, and when it's still waiting two days later.</span>
            </span>
        </label>

        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="notify_email_document_reviewed" class="mt-0.5 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">My documents get approved or rejected</span>
                <span class="block text-sm text-gray-500">When a reviewer acts on something you uploaded.</span>
            </span>
        </label>

        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="notify_email_folder_access_granted" class="mt-0.5 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">I'm given access to a folder</span>
                <span class="block text-sm text-gray-500">When someone shares a folder with you or your team.</span>
            </span>
        </label>

        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="notify_email_document_commented" class="mt-0.5 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">Someone comments on my document</span>
                <span class="block text-sm text-gray-500">When another user leaves a comment on a file you own.</span>
            </span>
        </label>

        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="notify_email_read_request" class="mt-0.5 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">I'm asked to read a document</span>
                <span class="block text-sm text-gray-500">When you need to read a file and confirm it, including new versions and reminders.</span>
            </span>
        </label>

        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="notify_email_review_due" class="mt-0.5 rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">A document is due for review</span>
                <span class="block text-sm text-gray-500">When a document you own or approve has to be reviewed within 30 days, or is overdue.</span>
            </span>
        </label>

        <div class="flex items-center gap-4 pt-2">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            <x-action-message class="me-3" on="notification-preferences-updated">
                {{ __('Saved.') }}
            </x-action-message>
        </div>
    </form>
</section>
