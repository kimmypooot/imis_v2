<?php

namespace Tests\Unit;

use App\Support\HR\Payroll\PayrollDesignation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The short designations of the accounting office's "Final Payroll" workbook.
 */
class PayrollDesignationTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function titles(): array
    {
        return [
            'former title in parentheses' => ['Personnel Specialist I (Human Resource Specialist I)', 'HRS I'],
            'senior' => ['Senior Personnel Specialist (Senior Human Resource Specialist)', 'SrHRS'],
            'supervising' => ['Supervising Personnel Specialist (Supervising Human Resource Specialist)', 'Supvg. HRS'],
            'chief' => ['Chief Personnel Specialist (Chief Human Resource Specialist)', 'CHRS'],
            'aide' => ['Administrative Aide VI', 'ADA VI'],
            'assistant' => ['Administrative Assistant II', 'ADAS II'],
            'officer' => ['Administrative Officer IV', 'AO IV'],
            'attorney' => ['Attorney V', 'ATTY V'],
            'director' => ['Director IV', 'DIV'],
            'accountant' => ['Accountant III', 'ACCT III'],
            'a descriptor in parentheses is not a former title' => ['Administrative Aide VI (Clerk III)', 'ADA VI'],
            'unknown title falls back to initials' => ['Information Systems Analyst II', 'ISA II'],
            'blank' => ['', ''],
        ];
    }

    #[DataProvider('titles')]
    public function test_a_title_is_written_the_way_the_workbook_writes_it(string $title, string $expected): void
    {
        $this->assertSame($expected, PayrollDesignation::of($title));
    }

    public function test_no_title_gives_nothing(): void
    {
        $this->assertSame('', PayrollDesignation::of(null));
    }
}
