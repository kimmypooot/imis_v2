<?php

namespace App\Support\Settings;

use App\Enums\AuditEvent;
use App\Enums\SettingGroup;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Audit\AuditLogger;
use App\Support\HR\CertifyingOfficer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A settings group as the settings form shows it, and saving one. Shared
 * by System Settings (every group but Human Resources) and HR → HR
 * Settings (Human Resources only), so both present and audit a setting
 * the same way.
 */
class SettingForms
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  Collection<int, Setting>  $settings  the group's settings, in order
     * @return array{key: string, label: string, description: string, settings: array<int, array<string, mixed>>}
     */
    public function group(SettingGroup $group, Collection $settings): array
    {
        return [
            'key' => $group->value,
            'label' => $group->label(),
            'description' => $group->description(),
            'settings' => $settings->map(fn (Setting $setting) => $this->present($setting))->values()->all(),
        ];
    }

    /**
     * Saves validated values in one transaction, one audit entry per
     * changed setting; the settings cache is flushed once it commits (see
     * Setting::booted()).
     *
     * @param  array<int, array{0: Setting, 1: mixed}>  $submitted
     */
    public function save(array $submitted): void
    {
        DB::transaction(function () use ($submitted) {
            foreach ($submitted as [$setting, $value]) {
                $setting->value = $setting->type->serialize($value);
                $setting->save();

                $this->audit->recordChanges(
                    AuditEvent::SettingUpdated,
                    "Updated setting {$setting->label}",
                    $setting,
                    ['key' => $setting->key, 'group' => $setting->group],
                );
            }
        });
    }

    /**
     * The latest changes to these groups' settings, from the audit log:
     * which setting (and its group), from what to what, by whom and when.
     *
     * @param  array<int, SettingGroup>  $groups
     * @return array<int, array{id: int, setting: string, group: ?string, from: mixed, to: mixed, by: ?string, at: ?string}>
     */
    public function history(array $groups, int $limit = 8): array
    {
        $values = array_map(fn (SettingGroup $group) => $group->value, $groups);
        $labels = Setting::query()->whereIn('group', $values)->pluck('label', 'key');

        return AuditLog::query()
            ->with('actor:id,name')
            ->where('event', AuditEvent::SettingUpdated)
            ->whereIn('metadata->group', $values)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'setting' => $labels[$log->metadata['key'] ?? ''] ?? $log->target_label,
                'group' => SettingGroup::tryFrom((string) ($log->metadata['group'] ?? ''))?->label(),
                'from' => $log->metadata['changes']['value']['from'] ?? null,
                'to' => $log->metadata['changes']['value']['to'] ?? null,
                'by' => $log->actor?->name,
                'at' => $log->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Setting $setting): array
    {
        return [
            'key' => $setting->key,
            'label' => $setting->label,
            'description' => $setting->description,
            'type' => $setting->type->value,
            'value' => $setting->typedValue(),
            'editable' => $setting->editable,
            'required' => (bool) ($setting->constraints['required'] ?? false),
            'min' => $setting->constraints['min'] ?? null,
            'max' => $setting->constraints['max'] ?? null,
            'options' => $setting->constraints['options'] ?? null,
            'placeholders' => $this->placeholders($setting->key),
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }

    /**
     * What an empty field falls back to, keyed by another setting's value
     * in the same group, so the form can show it as a placeholder.
     *
     * @return array{setting: string, values: array<string, ?string>}|null
     */
    private function placeholders(string $key): ?array
    {
        return match ($key) {
            'hr_certifying_officer_name' => ['setting' => 'hr_certifying_officer_position', 'values' => app(CertifyingOfficer::class)->holders()],
            default => null,
        };
    }
}
