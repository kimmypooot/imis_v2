<?php

namespace App\Notifications;

use App\Notifications\Concerns\EmailsWhenWanted;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Exec-3: something on the Executive Dashboard needs top management's
 * attention — a figure fell behind its target, or a system's figures
 * stopped arriving (or came back). Shown under the bell; totals only.
 */
class ExecutiveAlert extends Notification implements ShouldQueueAfterCommit
{
    use EmailsWhenWanted, Queueable;

    public const KIND = 'executive';

    public function __construct(
        private readonly string $title,
        private readonly string $message,
        /** The message for the email, when it must leave out remarks (NotificationTemplates::emailMessage). */
        private readonly ?string $emailMessage = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'executive', 'title' => $this->title, 'message' => $this->message, 'url' => '/executive'];
    }
}
