<?php

namespace App\Notifications;

use App\Notifications\Concerns\EmailsWhenWanted;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Something about feedback: a reply to the person who sent it (kind
 * `feedback`), or new feedback arriving for those who manage it (kind
 * `feedback_received`). Shown under the bell; `url` is an in-app path.
 */
class FeedbackUpdate extends Notification implements ShouldQueueAfterCommit
{
    use EmailsWhenWanted, Queueable;

    public const KIND = 'feedback';

    public function __construct(
        private readonly string $title,
        private readonly string $message,
        private readonly string $url,
        private readonly string $kind = self::KIND,
        /** The message for the email, when it must leave out remarks (NotificationTemplates::emailMessage). */
        private readonly ?string $emailMessage = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, $this->kind);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'message' => $this->message, 'url' => $this->url];
    }
}
