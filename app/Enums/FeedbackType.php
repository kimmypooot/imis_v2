<?php

namespace App\Enums;

/**
 * What the sender is offering: something broken, an idea to change or add
 * something, or a general comment.
 */
enum FeedbackType: string
{
    case Problem = 'problem';
    case Suggestion = 'suggestion';
    case Comment = 'comment';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function hint(): string
    {
        return match ($this) {
            self::Problem => 'Something is broken or wrong.',
            self::Suggestion => 'An idea to change or add something.',
            self::Comment => 'Anything else you want to tell us.',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, hint: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label(), 'hint' => $case->hint()],
            self::cases(),
        );
    }
}
