<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the Human Resource Specialist positions to Personnel Specialist,
 * keeping the former title as the parenthetical: "Senior Human Resource
 * Specialist" becomes "Senior Personnel Specialist (Senior Human Resource
 * Specialist)", "Human Resource Specialist II" becomes "Personnel
 * Specialist II (Human Resource Specialist II)".
 *
 * Current titles and stored history alike: the Positions list, plantilla
 * items, staff accounts, committee members, payroll lines, Service Record
 * lines, NOSA/NOSI, certificates, SALN officers, CSC work experience in the
 * PDS and the certifying officer setting. Work experience in other agencies
 * keeps their title. A title already renamed is left alone, so running it
 * again changes nothing. Encrypted copies (signed PDS submissions, SALN
 * statements) and the audit trail stay as they were written.
 */
return new class extends Migration
{
    /** @var array<int, array{0: string, 1: string}> */
    private const COLUMNS = [
        ['positions', 'title'],
        ['plantilla_items', 'position_title'],
        ['users', 'position'],
        ['committee_members', 'position'],
        ['employment_certificates', 'position_title'],
        ['employment_certificates', 'signatory_position'],
        ['non_plantilla_contracts', 'designation'],
        ['payroll_entries', 'position'],
        ['salary_notices', 'position_title'],
        ['salary_notices', 'signatory_position'],
        ['salns', 'officer_title'],
        ['saln_versions', 'officer_title'],
        ['service_record_entries', 'designation'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::COLUMNS as [$table, $column]) {
                $this->renameIn($table, $column);
            }

            $this->renameIn('pds_work_experiences', 'position_title', fn ($query) => $query->where('agency', 'like', '%Civil Service%'));
            $this->renameIn('settings', 'value', fn ($query) => $query->where('key', 'hr_certifying_officer_position'));
        });
    }

    public function down(): void
    {
        // The former title stays in the parenthetical; nothing to undo.
    }

    private function renameIn(string $table, string $column, ?Closure $scope = null): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        DB::table($table)
            ->where($column, 'like', '%Human Resource Specialist%')
            ->where($column, 'not like', '%Personnel Specialist%')
            ->when($scope, $scope)
            ->select(['id', $column])
            ->orderBy('id')
            ->each(function (object $row) use ($table, $column) {
                $renamed = self::rename($row->{$column});
                if ($renamed !== $row->{$column}) {
                    DB::table($table)->where('id', $row->id)->update([$column => $renamed]);
                }
            });
    }

    /** "Chief Human Resource Specialist" → "Chief Personnel Specialist (Chief Human Resource Specialist)"; an all-capitals title stays in capitals. */
    public static function rename(string $title): string
    {
        return preg_replace_callback(
            '/\b(?:(chief|senior|supervising) human resource specialist\b|human resource specialist (ii|i)\b)/i',
            function (array $match) {
                $old = $match[0];
                $rank = $match[1] !== '' ? ucfirst(strtolower($match[1])) : null;
                $grade = strtoupper($match[2] ?? '');
                $new = $rank
                    ? "{$rank} Personnel Specialist ({$rank} Human Resource Specialist)"
                    : "Personnel Specialist {$grade} (Human Resource Specialist {$grade})";

                return $old === strtoupper($old) ? strtoupper($new) : $new;
            },
            $title,
        );
    }
};
