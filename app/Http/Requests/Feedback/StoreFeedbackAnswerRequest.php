<?php

namespace App\Http\Requests\Feedback;

use App\Enums\FeedbackStatus;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The sender answering on their own feedback, until it is closed.
 */
class StoreFeedbackAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $feedback = $this->route('feedback');

        return $feedback->user_id === $this->user()->id && $feedback->status !== FeedbackStatus::Closed;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }
}
