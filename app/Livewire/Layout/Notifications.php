<?php

namespace App\Livewire\Layout;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

class Notifications extends Component
{
    public bool $dark = false;

    #[Computed]
    public function unreadCount(): int
    {
        return Auth::user()->unreadNotifications()->count();
    }

    #[Computed]
    public function recent()
    {
        return Auth::user()->notifications()->latest()->limit(10)->get();
    }

    public function markAsRead(string $id): void
    {
        Auth::user()->notifications()->whereKey($id)->first()?->markAsRead();

        unset($this->unreadCount, $this->recent);
    }

    public function markAllAsRead(): void
    {
        Auth::user()->unreadNotifications->markAsRead();

        unset($this->unreadCount, $this->recent);
    }

    public function render()
    {
        return view('livewire.layout.notifications');
    }
}
