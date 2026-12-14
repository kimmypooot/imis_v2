<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmailTemplate\UpdateNotificationTemplateRequest;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Notifications\TestEmail;
use App\Support\Mail\EmailTemplates;
use App\Support\Notifications\NotificationTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;

/**
 * Admin → Email Templates → Notifications: the title and message of each
 * bell notification (NotificationTemplates), which the email repeats.
 * Listed by EmailTemplateController::index; seen with `settings.view`,
 * changed with `settings.update`. Saving and resetting are audited; a test
 * goes only to the signed-in administrator, with sample values.
 */
class NotificationTemplateController extends Controller
{
    public function update(UpdateNotificationTemplateRequest $request, string $key): RedirectResponse
    {
        EmailTemplate::query()->updateOrCreate(['key' => NotificationTemplates::STORAGE_PREFIX.$key], [
            'subject' => $request->validated('title'),
            'intro' => $request->validated('message'),
            'button' => null,
            'outro' => null,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit()->record(AuditEvent::EmailTemplateUpdated, 'Changed the notification "'.NotificationTemplates::DEFINITIONS[$key]['label'].'"', null, ['notification' => $key]);

        return back()->with('status', 'Notification saved.');
    }

    public function destroy(string $key): RedirectResponse
    {
        $this->authorize('update', Setting::class);

        EmailTemplate::query()->where('key', NotificationTemplates::STORAGE_PREFIX.$key)->delete();
        $this->audit()->record(AuditEvent::EmailTemplateUpdated, 'Put back the default wording of the notification "'.NotificationTemplates::DEFINITIONS[$key]['label'].'"', null, ['notification' => $key, 'reset' => true]);

        return back()->with('status', 'Default wording restored.');
    }

    /** Sends the saved wording, with sample values, to the administrator's own email. */
    public function test(Request $request, string $key): RedirectResponse
    {
        $this->authorize('update', Setting::class);

        if (blank($request->user()->email)) {
            return back()->with('error', 'Your account has no email address.');
        }

        Notification::route('mail', $request->user()->email)->notify(new TestEmail($this->sampleMail($key, NotificationTemplates::get($key))));

        return back()->with('status', "Test sent to **{$request->user()->email}**.");
    }

    /**
     * The notification as the bell shows it and the email exactly as it
     * will look, with sample values: the saved wording, or the draft.
     */
    public function preview(Request $request, string $key): JsonResponse
    {
        $this->authorize('viewAny', Setting::class);

        $draft = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);
        $saved = NotificationTemplates::get($key);
        $wording = ['title' => $draft['title'] ?? $saved['title'], 'message' => $draft['message'] ?? $saved['message']];
        $mail = $this->sampleMail($key, $wording);

        return response()->json([
            'bell' => NotificationTemplates::fill($wording, NotificationTemplates::DEFINITIONS[$key]['placeholders']),
            'subject' => $mail->subject,
            'from' => ['name' => config('mail.from.name'), 'address' => config('mail.from.address')],
            'to' => $request->user()->email,
            'html' => (string) $mail->render(),
        ]);
    }

    /**
     * @param  array{title: string, message: string}  $wording
     */
    private function sampleMail(string $key, array $wording): MailMessage
    {
        $sample = NotificationTemplates::DEFINITIONS[$key]['placeholders'];
        $filled = NotificationTemplates::fill($wording, $sample);

        return EmailTemplates::mail(
            'notification',
            ['first_name' => 'Juan', 'name' => 'Juan S. Dela Cruz', 'title' => $filled['title']],
            url('/'),
            before: [NotificationTemplates::emailMessage($wording, $sample) ?? $filled['message']],
            details: ['Received' => now()->format('F j, Y, g:i A')],
        );
    }
}
