<?php

namespace App\Support\HR\EmploymentCertificates;

use App\Enums\CompensationBasis;
use App\Models\CompensationItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The only writer of the compensation items HRD keeps for Certificates of
 * Employment: the rows below the basic salary, in the order they print.
 * Changing an item never changes a certificate already issued (each keeps
 * its own rows).
 */
class CompensationItems
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'basis' => ['required', Rule::enum(CompensationBasis::class)],
            'amount' => ['exclude_if:basis,salary_multiple', 'required', 'numeric', 'min:0', 'max:9999999'],
            'multiplier' => ['exclude_unless:basis,salary_multiple', 'required', 'numeric', 'gt:0', 'max:99'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated by rules()
     */
    public function save(?CompensationItem $item, array $data): CompensationItem
    {
        $item ??= (new CompensationItem)->forceFill(['sort_order' => (int) CompensationItem::query()->max('sort_order') + 10]);
        $multiple = $data['basis'] === CompensationBasis::SalaryMultiple->value;

        $item->forceFill([
            'name' => trim($data['name']),
            'basis' => $data['basis'],
            'amount' => $multiple ? null : $data['amount'],
            'multiplier' => $multiple ? $data['multiplier'] : null,
            'is_active' => $data['is_active'],
        ])->save();

        return $item;
    }

    public function delete(CompensationItem $item): void
    {
        $item->delete();
    }

    /** Moves an item one place up or down, renumbering them all. */
    public function move(CompensationItem $item, string $direction): void
    {
        DB::transaction(function () use ($item, $direction) {
            $items = CompensationItem::query()->ordered()->lockForUpdate()->get()->values();
            $index = $items->search(fn (CompensationItem $entry) => $entry->is($item));
            $swap = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || ! $items->has($swap)) {
                return;
            }

            $ordered = $items->all();
            [$ordered[$index], $ordered[$swap]] = [$ordered[$swap], $ordered[$index]];

            foreach (array_values($ordered) as $position => $entry) {
                $entry->forceFill(['sort_order' => ($position + 1) * 10])->saveQuietly();
            }
        });
    }

    /**
     * The table as a certificate starts it: the basic salary, then each
     * active item worked out for that salary.
     *
     * @return array<int, array{label: string, monthly: ?float, annual: float}>
     */
    public function rowsFor(float $monthlySalary): array
    {
        $basic = ['label' => 'Basic Salary', 'monthly' => round($monthlySalary, 2), 'annual' => round($monthlySalary * 12, 2)];

        return [
            $basic,
            ...CompensationItem::query()->where('is_active', true)->ordered()->get()->map(fn (CompensationItem $item) => [
                'label' => $item->name,
                'monthly' => $item->monthlyFor($monthlySalary),
                'annual' => $item->annualFor($monthlySalary),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(CompensationItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'basis' => $item->basis->value,
            'basis_label' => $item->basis->label(),
            'amount' => $item->amount !== null ? (float) $item->amount : null,
            'multiplier' => $item->multiplier !== null ? (float) $item->multiplier : null,
            'is_active' => $item->is_active,
        ];
    }
}
