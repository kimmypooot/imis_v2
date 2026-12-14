<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\CompensationItem;
use App\Models\EmploymentCertificate;
use App\Support\HR\EmploymentCertificates\CompensationItems;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The compensation items on Certificates of Employment (the rows below the
 * basic salary): add, change, turn off, delete and reorder. Certificates
 * already issued keep their own rows.
 */
class CompensationItemController extends Controller
{
    public function store(Request $request, CompensationItems $items): RedirectResponse
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $item = $items->save(null, $request->validate($items->rules()));
        $this->audit()->record(AuditEvent::CompensationItemSaved, "Added the compensation item {$item->name}", $item, $items->present($item));

        return back()->with('status', "**{$item->name}** was added.");
    }

    public function update(Request $request, CompensationItem $item, CompensationItems $items): RedirectResponse
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $items->save($item, $request->validate($items->rules()));
        $this->audit()->record(AuditEvent::CompensationItemSaved, "Changed the compensation item {$item->name}", $item, $items->present($item));

        return back()->with('status', "**{$item->name}** was saved.");
    }

    public function move(Request $request, CompensationItem $item, CompensationItems $items): RedirectResponse
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $items->move($item, $data['direction']);

        return back();
    }

    public function destroy(CompensationItem $item, CompensationItems $items): RedirectResponse
    {
        $this->authorize('manage', EmploymentCertificate::class);

        $name = $item->name;
        $items->delete($item);
        $this->audit()->record(AuditEvent::CompensationItemDeleted, "Deleted the compensation item {$name}", null, ['compensation_item_id' => $item->id, 'name' => $name]);

        return back()->with('status', "**{$name}** was deleted. Certificates already issued keep it.");
    }
}
