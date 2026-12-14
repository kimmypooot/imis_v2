<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Enums\HolidayType;
use App\Enums\UnitType;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR-6a: official holidays, entered by HR from each year's proclamations.
 * Regular and special non-working days are skipped when counting leave.
 */
class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LeaveType::class);

        $year = $request->integer('year', (int) now()->year);
        $year = $year >= 1990 && $year <= 2100 ? $year : (int) now()->year;

        $years = Holiday::query()->where('repeats_annually', false)->pluck('date')->map(fn ($date) => (int) substr((string) $date, 0, 4))
            ->push((int) now()->year)->push((int) now()->year + 1)->push($year)->unique()->sortDesc()->values();

        return Inertia::render('Admin/HR/Leave/Holidays', [
            'year' => $year,
            'years' => $years,
            'repeating' => Holiday::query()->where('repeats_annually', true)->orderBy('date')->get()->map(fn (Holiday $holiday) => $this->row($holiday, $year)),
            'holidays' => Holiday::query()->where('repeats_annually', false)->whereYear('date', $year)->orderBy('date')->get()->map(fn (Holiday $holiday) => $this->row($holiday, $year)),
            'typeOptions' => HolidayType::options(),
            'officeOptions' => $this->officeOptions(),
            'canManage' => $request->user()->can('manage', LeaveType::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage', LeaveType::class);

        $holiday = Holiday::query()->create($this->validated($request));
        $this->audit()->record(AuditEvent::HolidaySaved, "Added the {$holiday->label}", $holiday);

        return back()->with('status', "**{$holiday->name}** was added.");
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $this->authorize('manage', LeaveType::class);

        $holiday->fill($this->validated($request, $holiday))->save();
        $this->audit()->recordChanges(AuditEvent::HolidaySaved, "Updated the {$holiday->label}", $holiday);

        return back()->with('status', "**{$holiday->name}** was saved.");
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $this->authorize('manage', LeaveType::class);

        $holiday->delete();
        $this->audit()->record(AuditEvent::HolidayDeleted, "Removed the {$holiday->label}", null, ['date' => $holiday->date->toDateString(), 'name' => $holiday->name]);

        return back()->with('status', "**{$holiday->name}** was removed.");
    }

    /**
     * A repeating holiday is shown by month and day only; its form date is
     * placed in the year being viewed (or the placeholder year for a
     * February 29 the year lacks), since only the month and day are kept.
     *
     * @return array<string, mixed>
     */
    private function row(Holiday $holiday, int $year): array
    {
        $date = $holiday->date;

        if ($holiday->repeats_annually && checkdate($date->month, $date->day, $year)) {
            $date = $date->copy()->setYear($year);
        }

        return [
            'id' => $holiday->id,
            'date' => $date->toDateString(),
            'month_day' => $holiday->date->format('F j'),
            'name' => $holiday->name,
            'type' => $holiday->type->value,
            'type_label' => $holiday->type->label(),
            'day_off' => $holiday->type->isDayOff(),
            'repeats_annually' => $holiday->repeats_annually,
            'proclamation' => $holiday->proclamation,
            'offices' => array_map('strval', $holiday->offices ?? []),
            'applies_to' => $this->appliesTo($holiday),
        ];
    }

    /**
     * The places a holiday can be limited to: the Regional Office (every
     * division and unit in it, one choice) and each field and satellite
     * office.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function officeOptions(): array
    {
        return collect([['value' => Holiday::REGIONAL, 'label' => 'Regional Office (all divisions and units)']])
            ->merge(OrganizationalUnit::query()->active()->workingOffices()->whereIn('unit_type', [UnitType::FieldOffice, UnitType::SatelliteOffice])->inOrder()->get()
                ->map(fn (OrganizationalUnit $unit) => ['value' => (string) $unit->id, 'label' => $unit->name]))
            ->all();
    }

    private function appliesTo(Holiday $holiday): string
    {
        if (empty($holiday->offices)) {
            return 'All offices';
        }

        $labels = collect($this->officeOptions())->pluck('label', 'value');

        return collect($holiday->offices)->map(fn ($office) => $labels->get((string) $office, (string) $office))->implode(', ');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Holiday $holiday = null): array
    {
        $date = (string) $request->input('date');
        $storedDate = $request->boolean('repeats_annually') && strlen($date) >= 10 ? Holiday::repeatingDate(substr($date, 5, 5)) : $date;

        $data = $request->validate([
            'date' => ['required', 'date', 'after:1990-01-01'],
            'name' => ['required', 'string', 'max:255', Rule::unique('holidays', 'name')->where('date', $storedDate)->ignore($holiday)],
            'type' => ['required', Rule::enum(HolidayType::class)],
            'repeats_annually' => ['boolean'],
            'proclamation' => ['nullable', 'string', 'max:255'],
            'offices' => ['nullable', 'array'],
            'offices.*' => ['string', Rule::in(collect($this->officeOptions())->pluck('value')->all())],
        ]);

        $data['offices'] = empty($data['offices']) ? null : array_values(array_unique($data['offices']));

        return $data;
    }
}
