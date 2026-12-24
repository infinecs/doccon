<?php

namespace App\Notifications\Messages;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * An email with this system's own extras: a status label above the heading, a table of
 * facts, and a quoted remark. The layout is in resources/views/vendor/notifications.
 */
class SystemMail extends MailMessage
{
    public const INFO = 'info';

    public const WARNING = 'warning';

    public const SUCCESS = 'success';

    public const DANGER = 'danger';

    /**
     * @param  string  $tone  One of the constants above.
     */
    public function status(string $label, string $tone = self::INFO): static
    {
        $this->viewData['status'] = ['label' => $label, 'tone' => $tone];

        return $this;
    }

    /**
     * @param  array<string, string|null>  $details  Name => value. Empty ones are left out.
     */
    public function details(array $details): static
    {
        $this->viewData['details'] = array_filter($details, fn (?string $value) => filled($value));

        return $this;
    }

    /**
     * Something a person wrote, like a comment or a reason, shown exactly as typed.
     */
    public function quote(string $title, ?string $text): static
    {
        if (filled($text)) {
            $this->viewData['quote'] = ['title' => $title, 'text' => $text];
        }

        return $this;
    }
}
