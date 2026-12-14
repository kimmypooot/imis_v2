<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Enums\EmploymentStatus;
use App\Http\Controllers\Controller;
use App\Models\BiometricImport;
use App\Models\BiometricPunch;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\HrUpdate;
use App\Support\HR\Dtr\BiometricImporter;
use App\Support\HR\Dtr\DtrSheets;
use App\Support\HR\Dtr\UploadMonitor;
use App\Support\Notifications\NotificationTemplates;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR: HRD uploads the biometric devices' .dat logs. Each punch is kept
 * once, so uploading a device's full history again only adds what is new.
 * A punch belongs to the employee whose record carries its biometric ID;
 * IDs no one has yet are listed so HRD can fill them in on the profiles.
 */
class BiometricImportController extends Controller
{
    public function show(Request $request, BiometricImporter $importer, UploadMonitor $monitor): Response
    {
        $this->authorize('viewAny', BiometricPunch::class);

        // HRD uploads on the first working day, for the month that just ended.
        $month = $request->filled('month') ? DtrSheets::parseMonth($request->query('month')) : now()->subMonthNoOverflow()->startOfMonth();

        return Inertia::render('Admin/HR/Dtr/Import', [
            'imports' => BiometricImport::query()
                ->with('user:id,name')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (BiometricImport $import) => [
                    'id' => $import->id,
                    'file_name' => $import->file_name,
                    'uploader' => $import->user->name,
                    'rows_read' => $import->rows_read,
                    'rows_new' => $import->rows_new,
                    'rows_duplicate' => $import->rows_duplicate,
                    'rows_skipped' => $import->rows_skipped,
                    'rows_ignored' => $import->rows_ignored,
                    'import_month' => $import->import_month,
                    'rows_outside_month' => $import->rows_outside_month,
                    'rows_before_start' => $import->rows_before_start,
                    'new_by_month' => $import->new_by_month ?? [],
                    'first_punch_at' => $import->first_punch_at?->toDateTimeString(),
                    'last_punch_at' => $import->last_punch_at?->toDateTimeString(),
                    'created_at' => $import->created_at->toDateTimeString(),
                ])->values(),
            'staffCount' => Employee::query()->whereNull('separation_date')->where('employment_status', EmploymentStatus::Permanent)->count(),
            'result' => session('import_result'),
            // Punches dated before this are skipped on upload (HR → HR Settings).
            'punchesFrom' => Settings::get('dtr_punches_from'),
            'month' => $month->format('Y-m'),
            'monthLabel' => $month->format('F Y'),
            'monitor' => $monitor->forMonth($month),
            'unmatched' => $importer->unmatchedIds(),
            'punches' => BiometricPunch::query()->count(),
            'canManage' => $request->user()->can('manage', BiometricPunch::class),
        ]);
    }

    /**
     * What uploading the chosen file would do, without saving anything:
     * new punches against those already on file, what would be skipped,
     * and whose punches it holds. Shown in a dialog before uploading.
     */
    public function preview(Request $request, BiometricImporter $importer): JsonResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $request->validate(['file' => ['required', 'file', 'extensions:dat,txt', 'max:5120'], 'known_only' => ['sometimes', 'boolean'], 'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]], ['month.required' => 'Choose the month this log is for.'], ['file' => 'attendance log']);

        return response()->json($importer->preview($request->file('file')->getRealPath(), $request->boolean('known_only'), $request->string('month')->toString()));
    }

    public function store(Request $request, BiometricImporter $importer): RedirectResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $request->validate(['file' => ['required', 'file', 'extensions:dat,txt', 'max:5120'], 'known_only' => ['sometimes', 'boolean'], 'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]], ['month.required' => 'Choose the month this log is for.'], ['file' => 'attendance log']);

        $file = $request->file('file');
        $import = $importer->import($file->getRealPath(), $file->getClientOriginalName(), $request->user(), $request->boolean('known_only'), $request->string('month')->toString());
        $ignored = $importer->ignored;
        $unmatched = $importer->unmatchedIds()->count();

        $this->audit()->record(AuditEvent::BiometricLogImported, "Uploaded the attendance log {$import->file_name}", $import, [
            'file' => $import->file_name,
            'hash' => $import->file_hash,
            'rows_read' => $import->rows_read,
            'rows_new' => $import->rows_new,
            'rows_duplicate' => $import->rows_duplicate,
            'rows_skipped' => $import->rows_skipped,
            'unmatched_ids' => $unmatched,
        ]);

        $notified = $this->tellEmployees($import, $request->user());

        return to_route('admin.hr.dtr.import')->with('import_result', [
            'file_name' => $import->file_name,
            'rows_read' => $import->rows_read,
            'rows_new' => $import->rows_new,
            'rows_duplicate' => $import->rows_duplicate,
            'rows_skipped' => $import->rows_skipped,
            'unmatched' => $unmatched,
            'ignored' => $ignored,
            'month' => $import->import_month,
            'outside_month' => $import->rows_outside_month,
            'before_start' => $import->rows_before_start,
            'new_by_month' => $import->new_by_month ?? [],
            'notified' => $notified,
            'first_punch_at' => $import->first_punch_at?->toDateString(),
            'last_punch_at' => $import->last_punch_at?->toDateString(),
        ])->with('status', sprintf(
            '**%d** punches read, **%d** new, **%d** already on file%s.%s%s',
            $import->rows_read, $import->rows_new, $import->rows_duplicate,
            ($import->rows_skipped ? ", **{$import->rows_skipped}** rows skipped as unreadable" : '').($ignored ? ", **{$ignored}** left out (ID not on any profile)" : ''),
            $unmatched ? " **{$unmatched}** ".str('ID')->plural($unmatched).' in the logs '.($unmatched === 1 ? 'is' : 'are').' not on any employee\'s profile yet (see below).' : '',
            $notified ? " **{$notified}** ".str('employee')->plural($notified).' notified.' : '',
        ));
    }

    /**
     * Removes the stored punches of IDs that no employee's profile carries.
     * IDs that have since been given to an employee are skipped.
     */
    public function clearIds(Request $request, BiometricImporter $importer): RedirectResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['string', 'max:32']]);

        $cleared = $importer->purgeUnmatched($data['ids']);

        $this->audit()->record(AuditEvent::BiometricPunchesCleared, 'Cleared punches of biometric IDs that belong to no employee', null, [
            'ids' => $cleared['ids'],
            'punches' => $cleared['punches'],
        ]);

        $count = count($cleared['ids']);

        return to_route('admin.hr.dtr.import')->with('status', $count
            ? sprintf('Cleared %s %s from %d %s.', number_format($cleared['punches']), str('punch')->plural($cleared['punches']), $count, str('ID')->plural($count))
            : 'Nothing cleared: those IDs now belong to an employee.');
    }

    /**
     * Tells every employee in service, under the bell, that the logs are in
     * and who uploaded them. An upload that added nothing new stays quiet.
     */
    private function tellEmployees(BiometricImport $import, User $uploader): int
    {
        if ($import->rows_new === 0 || $import->first_punch_at === null) {
            return 0;
        }

        $from = $import->first_punch_at->format('M j, Y');
        $to = $import->last_punch_at->format('M j, Y');
        $period = $from === $to ? $from : "{$from} to {$to}";

        // Only the people this upload brought new punches for, not everyone in service.
        $ids = BiometricPunch::query()->where('biometric_import_id', $import->id)->distinct()->pluck('biometric_id');
        $recipients = User::query()->whereIn('id', Employee::query()->whereNull('separation_date')->where('employment_status', EmploymentStatus::Permanent)->whereIn('biometric_id', $ids)->select('user_id'))->get();
        foreach ($recipients as $user) {
            $user->notify(new HrUpdate(...NotificationTemplates::render('biometric_uploaded', [
                'uploader' => $uploader->name,
                'period' => $period,
            ]), url: '/my/dtr'));
        }

        return $recipients->count();
    }
}
