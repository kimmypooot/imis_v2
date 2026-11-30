<?php

namespace App\Support\HR;

/**
 * Position titles that carry the former title as a parenthetical, such as
 * "Senior Personnel Specialist (Senior Human Resource Specialist)". Leave
 * shows and prints them without it.
 */
class PositionTitles
{
    /** "Senior Personnel Specialist (Senior Human Resource Specialist)" → "Senior Personnel Specialist"; null stays null. */
    public static function withoutFormer(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }

        return trim((string) preg_replace('/\s*\([^()]+\)\s*$/', '', $title));
    }
}
