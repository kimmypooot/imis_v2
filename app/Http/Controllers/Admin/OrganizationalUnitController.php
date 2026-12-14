<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Enums\Status;
use App\Enums\UnitType;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrganizationalUnit\StoreOrganizationalUnitRequest;
use App\Http\Requests\OrganizationalUnit\UpdateOrganizationalUnitRequest;
use App\Http\Requests\OrganizationalUnit\UpdateOrganizationalUnitStatusRequest;
use App\Models\OrganizationalUnit;
use App\Support\HR\OfficeHeads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationalUnitController extends Controller
{
    public function index(Request $request, OfficeHeads $heads): Response
    {
        $this->authorize('viewAny', OrganizationalUnit::class);

        $units = OrganizationalUnit::query()
            ->with('parent:id,name,code')
            ->withCount('children')
            ->when($request->string('search')->trim()->value(), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($request->string('status')->value(), fn ($query, $status) => $query->where('status', $status))
            ->when($request->string('unit_type')->value(), fn ($query, $type) => $query->where('unit_type', $type))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return Inertia::render('Admin/OrganizationalUnits/Index', [
            // Who heads each office today (by position, or by designation).
            'organizationalUnits' => $this->inTreeOrder($units)->map(fn (array $entry) => [
                ...($unit = $entry['unit'])->toArray(),
                'depth' => $entry['depth'],
                'head' => ($head = $heads->all()[$unit->id] ?? null) ? [
                    'name' => $head['user']->name,
                    'position' => $head['user']->position,
                    'capacity' => $head['capacity']?->label(),
                ] : null,
            ]),
            'filters' => $request->only(['search', 'status', 'unit_type']),
            'statusOptions' => Status::options(),
            'unitTypeOptions' => UnitType::options(),
            'parentOptions' => $this->parentOptions(),
        ]);
    }

    public function store(StoreOrganizationalUnitRequest $request): RedirectResponse
    {
        $unit = OrganizationalUnit::create([
            ...$request->validated(),
            'slug' => OrganizationalUnit::generateUniqueSlug($request->validated('name')),
        ]);

        $this->audit()->record(AuditEvent::OrganizationalUnitCreated, "Created organizational unit {$unit->name}", $unit);

        return back()->with('status', "**{$unit->name}** was added.");
    }

    public function update(UpdateOrganizationalUnitRequest $request, OrganizationalUnit $organizationalUnit): RedirectResponse
    {
        $organizationalUnit->update($request->validated());

        $this->audit()->recordChanges(
            AuditEvent::OrganizationalUnitUpdated,
            "Updated organizational unit {$organizationalUnit->name}",
            $organizationalUnit,
        );

        return back()->with('status', "**{$organizationalUnit->name}** was saved.");
    }

    public function updateStatus(
        UpdateOrganizationalUnitStatusRequest $request,
        OrganizationalUnit $organizationalUnit,
    ): RedirectResponse {
        $organizationalUnit->update($request->validated());

        $this->audit()->recordChanges(
            AuditEvent::OrganizationalUnitStatusChanged,
            "{$this->activationVerb($organizationalUnit->status)} organizational unit {$organizationalUnit->name}",
            $organizationalUnit,
        );

        return back()->with('status', "**{$organizationalUnit->name}** was ".strtolower($this->activationVerb($organizationalUnit->status)).'.');
    }

    /**
     * Lists each office right after its parent (sub-offices one level
     * deeper), keeping the display order among siblings. An office whose
     * parent isn't in the list, e.g. filtered out by a search, shows at
     * the top level.
     *
     * @param  Collection<int, OrganizationalUnit>  $units
     * @return Collection<int, array{unit: OrganizationalUnit, depth: int}>
     */
    private function inTreeOrder(Collection $units): Collection
    {
        $listedIds = $units->pluck('id')->flip();
        $childrenOf = $units->groupBy(fn (OrganizationalUnit $unit) => $listedIds->has($unit->parent_id) ? $unit->parent_id : 0);
        $ordered = collect();

        $visit = function (int $parentId, int $depth) use (&$visit, $childrenOf, $ordered): void {
            foreach ($childrenOf->get($parentId, []) as $unit) {
                $ordered->push(['unit' => $unit, 'depth' => $depth]);
                $visit($unit->id, $depth + 1);
            }
        };
        $visit(0, 0);

        return $ordered;
    }

    /**
     * Eligible parents for the given unit — every unit except itself and
     * its own descendants (selecting either would create a cycle; the
     * update request re-validates this independently server-side too).
     *
     * @return array<int, array{id: int, name: string, code: string|null}>
     */
    private function parentOptions(?OrganizationalUnit $excluding = null): array
    {
        $excludedIds = $excluding
            ? $excluding->descendants()->push($excluding)->pluck('id')->all()
            : [];

        return OrganizationalUnit::query()
            ->whereNotIn('id', $excludedIds)
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->toArray();
    }
}
