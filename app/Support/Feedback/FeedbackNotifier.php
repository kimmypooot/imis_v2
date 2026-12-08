<?php

namespace App\Support\Feedback;

use App\Enums\PermissionName;
use App\Models\Feedback;
use App\Models\User;
use App\Notifications\FeedbackUpdate;
use App\Support\Notifications\NotificationTemplates;
use Illuminate\Support\Facades\Notification;

/**
 * The bell notifications around feedback: new feedback goes to those who
 * can read it (as does the sender's answer); replies, "resolved" and
 * "applied" go to the person who sent it.
 */
class FeedbackNotifier
{
    public function received(Feedback $feedback): void
    {
        $this->tellReaders('feedback_received', $feedback);
    }

    public function answered(Feedback $feedback): void
    {
        $this->tellReaders('feedback_answered', $feedback);
    }

    private function tellReaders(string $template, Feedback $feedback): void
    {
        $sender = $feedback->user;

        $recipients = User::query()->where('status', 'active')
            ->whereHas('activeRoles.permissions', fn ($query) => $query->where('name', PermissionName::FeedbackView->value))
            ->when($sender, fn ($query) => $query->whereKeyNot($sender->id))
            ->get();

        Notification::send($recipients, new FeedbackUpdate(...NotificationTemplates::render($template, [
            'type' => $feedback->type->value,
            'sender' => $sender?->name ?? 'Someone',
            'subject' => $feedback->subject,
        ]), url: "/admin/feedback/{$feedback->id}", kind: 'feedback_received'));
    }

    public function applied(Feedback $feedback): void
    {
        $feedback->user?->notify(new FeedbackUpdate(...NotificationTemplates::render('feedback_applied', [
            'type' => $feedback->type->value,
            'subject' => $feedback->subject,
        ]), url: "/my/feedback#feedback-{$feedback->id}"));
    }

    public function resolved(Feedback $feedback): void
    {
        $feedback->user?->notify(new FeedbackUpdate(...NotificationTemplates::render('feedback_resolved', [
            'type' => $feedback->type->value,
            'subject' => $feedback->subject,
        ]), url: "/my/feedback#feedback-{$feedback->id}"));
    }

    public function replied(Feedback $feedback): void
    {
        $feedback->user?->notify(new FeedbackUpdate(...NotificationTemplates::render('feedback_replied', [
            'type' => $feedback->type->value,
            'subject' => $feedback->subject,
        ]), url: "/my/feedback#feedback-{$feedback->id}"));
    }
}
