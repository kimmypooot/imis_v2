<?php

namespace App\Http\Controllers;

use App\Enums\LdModality;
use App\Enums\LdType;
use App\Http\Controllers\Concerns\SavesPdsSections;
use App\Models\Employee;
use App\Support\HR\LearningDevelopment\LdRecords;
use App\Support\HR\Pds\PdsPrintout;
use App\Support\HR\Pds\PdsReader;
use App\Support\HR\Pds\PdsSchema;
use App\Support\HR\Pds\PdsWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR-2 self-service: every employee keeps their own PDS (CS Form No.
 * 212, Revised 2026) current and prints it; they sign and take
 * the oath on paper. Needs an HR-1 employee record first.
 */
class MyPdsController extends Controller
{
    use SavesPdsSections;

    public function show(Request $request, PdsReader $reader): Response
    {
        $employee = $this->employee($request);

        return Inertia::render('Portal/MyPds', [
            'schema' => $employee ? PdsSchema::forEditor() : null,
            'pds' => $employee ? $reader->read($employee) : null,
            'photoUrl' => $employee ? $this->photoUrl($employee) : null,
            // For adding a training from Section VI: the same entry form as My Learning & Development.
            'ld' => $employee ? [
                'typeOptions' => LdType::options(),
                'modalityOptions' => LdModality::options(),
                'certificateKilobytes' => LdRecords::CERTIFICATE_KILOBYTES,
            ] : null,
        ]);
    }

    public function update(Request $request, string $section, PdsWriter $writer): RedirectResponse
    {
        $employee = $this->requireEmployee($request);
        $this->authorize('updatePds', $employee);

        return $this->savePdsSection($request, $employee, $section, $writer);
    }

    public function print(Request $request, PdsReader $reader, PdsPrintout $printout): Response
    {
        $employee = $this->requireEmployee($request);

        return Inertia::render('HR/PdsPrint', $printout->page(
            $reader->read($employee),
            $this->photoUrl($employee),
            route('my.pds.print.xlsx', [], false),
        ));
    }

    /** Your current PDS on CSC's own workbook (CS Form No. 212). */
    public function workbook(Request $request, PdsReader $reader, PdsPrintout $printout): HttpResponse
    {
        $employee = $this->requireEmployee($request);

        return $printout->download($reader->read($employee), $employee->pdsProfile?->photo_path);
    }

    private function employee(Request $request): ?Employee
    {
        return $request->user()->employee;
    }

    private function requireEmployee(Request $request): Employee
    {
        return $this->employee($request) ?? abort(404);
    }

    private function photoUrl(Employee $employee): ?string
    {
        $path = $employee->pdsProfile?->photo_path;

        // The path changes with every upload, so it doubles as a cache key.
        return $path ? '/my/pds/photo?v='.substr(md5($path), 0, 8) : null;
    }
}
