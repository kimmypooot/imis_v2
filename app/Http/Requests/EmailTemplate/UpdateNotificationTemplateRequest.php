<?php

namespace App\Http\Requests\EmailTemplate;

use App\Models\Setting;
use App\Support\Notifications\NotificationTemplates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The office's wording for one notification (title and message), shown
 * under the bell and in the email. Changing it goes with changing the
 * settings (`settings.update`). Placeholders must be ones the notification
 * offers, so a typo can't reach people as "{refrence_number}".
 */
class UpdateNotificationTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Setting::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $allowed = NotificationTemplates::placeholders($this->route('key'));

            foreach (['title', 'message'] as $field) {
                preg_match_all('/\{([a-z_]+)\}/', (string) $this->input($field), $matches);
                $unknown = array_diff($matches[1], $allowed);

                if ($unknown !== []) {
                    $validator->errors()->add($field, 'Unknown placeholder: {'.implode('}, {', $unknown).'}. This notification can use: {'.implode('}, {', $allowed).'}.');
                }
            }

            // The title is also the email's subject, which can't leave remarks out.
            preg_match_all('/\{([a-z_]+)\}/', (string) $this->input('title'), $matches);
            $private = array_intersect($matches[1], array_keys(NotificationTemplates::PRIVATE));
            if ($private !== []) {
                $validator->errors()->add('title', 'Remarks and notes can\'t go in the title, which is also the email\'s subject: move {'.implode('}, {', $private).'} to the message.');
            }
        });
    }
}
