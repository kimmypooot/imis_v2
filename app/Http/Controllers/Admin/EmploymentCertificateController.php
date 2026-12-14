<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Enums\CompensationBasis;
use App\Http\Controllers\Controller;
use App\Models\CompensationItem;
use App\Models\Employee;
use App\Models\EmploymentCertificate;
use App\Support\HR\EmployeeDocuments;
use App\Support\HR\EmploymentCertificates\CompensationItems;
use App\Support\HR\EmploymentCertificates\EmploymentCertificates;
use App\Support\HR\Signatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Certificates of Employment with the annual gross compensation: issue,
 * print, sign (optionally, with the signatory's e-signature), and file the
 * signed copy in the 201 File. `?tab=` is certificates (the register),
 * issue, or items (the compensation items HRD keeps).
 */
class EmploymentCertificateController extends Controller
{
    public function index(Request $request, EmploymentCertificates $certificates, CompensationItems $items): Response
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $user = $request->user();
        $tab = in_array($request->query('tab'), ['certificates', 'issue', 'items'], true) ? $request->query('tab') : 'certificates';
        $years = EmploymentCertificate::query()->distinct()->pluck('issue_date')
            ->map(fn ($date) => (int) substr((string) $date, 0, 4))
            ->push((int) today()->year)->unique()->sortDesc()->values();
        $year = $request->integer('year') ?: (int) today()->year;

        $draft = null;
        $draftError = null;
        $employee = null;
        if ($tab === 'issue' && $request->filled('employee')) {
            $employee = Employee::query()->with('user')->find($request->integer('employee'));
            try {
                $draft = $employee ? $certificates->draft($employee) : null;
            } catch (ValidationException $exception) {
                $draftError = collect($exception->errors())->flatten()->first();
            }
        }
        // Who signs depends on whose certificate it is (the head of HRD's own goes to the Director IV).
        $signatories = $draft ? $certificates->signatoryOptions($employee) : collect();

        return Inertia::render('Admin/HR/EmploymentCertificates/Index', [
            'tab' => $tab,
            'filters' => ['year' => $year],
            'years' => $years,
            'certificates' => $tab === 'certificates' ? EmploymentCertificate::query()
                ->whereYear('issue_date', $year)
                ->with('employee.user')
                ->orderByDesc('issue_date')->orderByDesc('id')->get()
                ->map(fn (EmploymentCertificate $certificate) => $certificates->present($certificate, $user)) : [],
            'employees' => $tab === 'issue' ? $certificates->employeeOptions() : [],
            'draft' => $draft,
            'draftError' => $draftError,
            'signatories' => $signatories,
            'noSignatoryReason' => $draft && $signatories->isEmpty() ? $certificates->noSignatoryReason($employee) : null,
            'items' => $tab === 'items' || $tab === 'issue'
                ? CompensationItem::query()->ordered()->get()->map(fn (CompensationItem $item) => $items->present($item)) : [],
            'bases' => collect(CompensationBasis::cases())->map(fn (CompensationBasis $basis) => ['value' => $basis->value, 'label' => $basis->label()]),
            'hasSignature' => Signatures::exists($user->signature_path),
            'today' => today()->toDateString(),
        ]);
    }

    /**
     * The certificate as it would print, without issuing it: the same
     * validation and wording as issuing, nothing saved or numbered.
     */
    public function preview(Request $request, EmploymentCertificates $certificates): JsonResponse
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $data = $this->validateCertificate($request, $certificates);
        $employee = Employee::query()->with('user')->findOrFail($data['employee_id']);

        return response()->json(['certificate' => $certificates->printable($certificates->make($employee, $data, $request->user()))]);
    }

    public function store(Request $request, EmploymentCertificates $certificates): RedirectResponse
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $data = $this->validateCertificate($request, $certificates);
        $employee = Employee::query()->with('user')->findOrFail($data['employee_id']);
        $certificate = $certificates->issue($employee, $data, $request->user());

        $this->audit()->record(AuditEvent::EmploymentCertificateIssued, "Issued {$certificate->label}", $certificate, [
            'employee_id' => $employee->id,
            'annual_total' => (float) $certificate->annual_total,
        ]);

        return to_route('admin.hr.employment-certificates.index', ['tab' => 'certificates', 'year' => $certificate->issue_date->year])
            ->with('status', "Certificate **{$certificate->control_number}** for **{$employee->user->name}** was issued. Print it for signing.");
    }

    /** One certificate or several (`ids`), one page each. */
    public function print(Request $request, EmploymentCertificates $certificates): Response
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $ids = collect((array) $request->query('ids'))->map(fn ($id) => (int) $id)->filter()->unique()->take(200);
        abort_if($ids->isEmpty(), 404);

        $selected = EmploymentCertificate::query()->with('employee.user')->findMany($ids)->sortBy('control_number')->values();
        abort_if($selected->isEmpty(), 404);

        foreach ($selected as $certificate) {
            $this->authorize('view', $certificate);

            if ($certificate->employee->user_id !== $request->user()->id) {
                $this->audit()->record(AuditEvent::EmploymentCertificatePrinted, "Printed {$certificate->label}", $certificate->employee, ['employment_certificate_id' => $certificate->id]);
            }
        }

        return Inertia::render('HR/EmploymentCertificatePrint', [
            'certificates' => $selected->map(fn (EmploymentCertificate $certificate) => $certificates->printable($certificate)),
            'title' => $selected->count() === 1 ? $certificates->fileName($selected->first()) : $selected->count().' certificates of employment',
        ]);
    }

    /** The e-signature kept with a signed certificate, for the print page. */
    public function signature(EmploymentCertificate $certificate): StreamedResponse
    {
        $this->authorize('view', $certificate);
        abort_unless(Signatures::exists($certificate->signature_path), 404);

        return Storage::disk(Signatures::DISK)->response($certificate->signature_path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The signatory signs with their saved e-signature, after re-entering their password. */
    public function sign(Request $request, EmploymentCertificate $certificate, EmploymentCertificates $certificates): RedirectResponse
    {
        $this->authorize('sign', $certificate);

        $request->validate(['password' => ['required', 'string', 'current_password']], ['password.current_password' => 'That password is incorrect.']);
        $certificates->sign($certificate, $request->user());

        $this->audit()->record(AuditEvent::EmploymentCertificateSigned, "Signed {$certificate->label} with an e-signature", $certificate);

        return back()->with('status', "Certificate **{$certificate->control_number}** is signed. Print it, or save it as PDF.");
    }

    public function destroy(EmploymentCertificate $certificate, EmploymentCertificates $certificates): RedirectResponse
    {
        $this->authorize('delete', $certificate);

        $label = $certificate->label;
        $employee = $certificate->employee;
        $certificates->delete($certificate);

        $this->audit()->record(AuditEvent::EmploymentCertificateDeleted, "Deleted {$label}", $employee, ['employment_certificate_id' => $certificate->id]);

        return back()->with('status', 'The certificate was deleted.');
    }

    /** The signed copy, into the 201 File. */
    public function file(Request $request, EmploymentCertificate $certificate, EmploymentCertificates $certificates): RedirectResponse
    {
        $this->authorize('file', $certificate);

        $request->validate(
            ['file' => ['required', 'file', 'mimes:'.implode(',', EmployeeDocuments::EXTENSIONS), 'max:'.EmployeeDocuments::MAX_KILOBYTES]],
            ['file.mimes' => 'Upload a PDF, JPG or PNG file.'],
        );
        $certificates->file($certificate, $request->file('file'), $request->user());
        $certificate->load('document');

        $this->audit()->record(AuditEvent::EmploymentCertificateFiled, "Filed the signed {$certificate->label}", $certificate, ['employee_document_id' => $certificate->employee_document_id]);
        $this->audit()->record(AuditEvent::EmployeeDocumentUploaded, "Uploaded {$certificate->document->label}", $certificate->document, ['type' => $certificate->document->document_type->value, 'size' => $certificate->document->size]);

        return back()->with('status', "The signed certificate is now in **{$certificate->employee->user->name}**'s 201 File.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCertificate(Request $request, EmploymentCertificates $certificates): array
    {
        return $request->validate($certificates->rules(), [], [
            'issue_date' => 'date issued',
            'service_since' => 'employee since',
            'signatory_user_id' => 'signatory',
            'signatory_position' => 'signatory\'s position',
            'rows.*.label' => 'row name',
            'rows.*.monthly' => 'monthly amount',
            'rows.*.annual' => 'annual amount',
        ]);
    }
}
