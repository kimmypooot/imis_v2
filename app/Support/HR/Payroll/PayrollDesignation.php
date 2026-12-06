<?php

namespace App\Support\HR\Payroll;

/**
 * The short designation the accounting office writes beside a name on the
 * General Payroll ("HRS I", "ADA VI", "Supvg. HRS", "DIV"), taken from its
 * "Final Payroll" workbook. A title with the former name in parentheses
 * ("Personnel Specialist I (Human Resource Specialist I)") is read by
 * whichever of the two the table knows. A title it does not know is
 * shortened to its initials and level, so nothing is ever printed in full at
 * payroll size.
 */
class PayrollDesignation
{
    /** The title without its level, in lower case, and what the workbook writes for it. */
    private const KNOWN = [
        'human resource specialist' => 'HRS',
        'senior human resource specialist' => 'SrHRS',
        'supervising human resource specialist' => 'Supvg. HRS',
        'chief human resource specialist' => 'CHRS',
        'administrative aide' => 'ADA',
        'administrative assistant' => 'ADAS',
        'administrative officer' => 'AO',
        'accountant' => 'ACCT',
        'attorney' => 'ATTY',
        'director' => 'D',
    ];

    /** Words that are not part of the initials of a title. */
    private const SKIPPED = ['of', 'and', 'the', '&'];

    public static function of(?string $title): string
    {
        $title = trim((string) $title);

        if ($title === '') {
            return '';
        }

        $candidates = [$title];

        if (preg_match('/\(([^()]+)\)\s*$/u', $title, $inner)) {
            $candidates = [trim((string) preg_replace('/\s*\([^()]+\)\s*$/u', '', $title)), trim($inner[1])];
        }

        foreach ($candidates as $candidate) {
            [$base, $level] = self::split($candidate);

            if (isset(self::KNOWN[mb_strtolower($base)])) {
                return self::join(self::KNOWN[mb_strtolower($base)], $level);
            }
        }

        [$base, $level] = self::split($candidates[0]);

        return self::join(self::initials($base), $level);
    }

    /**
     * @return array{string, string} the title without its level, and the level ("VI", "2") if it has one
     */
    private static function split(string $title): array
    {
        preg_match('/^(.*?)(?:\s+([IVX]+|\d+))?$/u', $title, $parts);

        return [trim($parts[1]), $parts[2] ?? ''];
    }

    private static function join(string $short, string $level): string
    {
        // A director's level joins the letter, as in "DIV".
        $glue = $short === 'D' ? '' : ' ';

        return $level === '' ? $short : $short.$glue.$level;
    }

    private static function initials(string $title): string
    {
        $words = array_filter(preg_split('/\s+/u', $title) ?: [], fn (string $word) => ! in_array(mb_strtolower($word), self::SKIPPED, true));

        return implode('', array_map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)), $words));
    }
}
