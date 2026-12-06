<?php

namespace App\Support\Executive;

use App\Enums\PermissionName;
use App\Enums\Status;
use App\Models\Application;
use App\Models\ExecutiveSnapshot;
use App\Models\ExecutiveTarget;
use App\Models\User;
use App\Support\Executive\Sources\MetricSource;
use App\Support\Executive\Sources\SystemFeedSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the Executive Dashboard shows, built only from saved snapshots
 * (MetricCollector) plus each system's maintenance flag:
 * - `systems`: one status tile per active system, IMIS first;
 * - `sections`: each source's figures with their trend over the last
 *   30 days, the change since then, and where each stands against its
 *   target.
 * Links into a module are kept only for viewers with that module's
 * permission. Totals only, so viewing isn't audited.
 *
 * IMIS's own health and portal usage are for the people who run IMIS, not
 * for top management: only viewers who manage the dashboard
 * (`executive.manage`) get those sections, marked `technical`, and the
 * counts at the top leave them out for everyone else.
 */
class ExecutiveDashboard
{
    public const TREND_DAYS = 30;

    /** Sources about running IMIS itself, kept from viewers who don't manage the dashboard. */
    public const TECHNICAL_SOURCES = ['imis', 'portal'];

    /** Figures older than this are flagged as not current (collection runs every 30 minutes). */
    public const STALE_MINUTES = 120;

    /** @var Collection<string, Collection<int, ExecutiveSnapshot>>|null */
    private ?Collection $history = null;

    /** @var Collection<string, ExecutiveSnapshot>|null */
    private ?Collection $latest = null;

    public function __construct(
        private readonly User $viewer,
        private readonly MetricCollector $collector,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $targets = ExecutiveTarget::query()->get()->keyBy('metric');
        $sources = collect($this->collector->sources())
            ->filter(fn (MetricSource $source) => $this->mayView($source->key()))
            ->all();

        $built = [
            'systems' => $this->systems(),
            'sections' => collect($sources)
                ->map(fn (MetricSource $source) => $this->section($source, $targets))
                ->values()->all(),
            'lastCollectedAt' => $this->latest()->max('collected_at')?->toIso8601String(),
        ];

        return [...$built, 'summary' => self::summarize($built)];
    }

    public static function isTechnical(string $source): bool
    {
        return in_array($source, self::TECHNICAL_SOURCES, true);
    }

    private function manages(): bool
    {
        return $this->viewer->hasPermission(PermissionName::ExecutiveManage->value);
    }

    private function mayView(string $source): bool
    {
        return ! self::isTechnical($source) || $this->manages();
    }

    /** The reason a collection failed is for those who manage the dashboard; everyone else gets a plain line. */
    private function errorFor(?string $error): string
    {
        return $this->manages() && $error ? $error : 'The latest figures could not be received.';
    }

    /**
     * Counts for the top of the page and the weekly summary.
     *
     * @param  array<string, mixed>  $built  what build() returned
     * @return array<string, int>
     */
    public static function summarize(array $built): array
    {
        $metrics = collect($built['sections'])->flatMap(fn (array $section) => $section['metrics']);

        return [
            'systems' => count($built['systems']),
            'systemsNeedingAttention' => collect($built['systems'])->whereNotIn('state', ['ok', 'not_connected'])->count(),
            'onTrack' => $metrics->where('status', TargetStatus::ON_TRACK)->count(),
            'atRisk' => $metrics->where('status', TargetStatus::AT_RISK)->count(),
            'behind' => $metrics->where('status', TargetStatus::BEHIND)->count(),
            'withTargets' => $metrics->whereNotNull('target')->count(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function systems(): array
    {
        $tiles = [$this->imisTile()];

        $applications = Application::query()->where('status', Status::Active)
            ->orderBy('sort_order')->orderBy('name')->get();

        foreach ($applications as $application) {
            // Systems that don't share figures say nothing to top management; those who run IMIS still see them.
            if (! $application->feed_url && ! $application->under_maintenance && ! $this->manages()) {
                continue;
            }

            $tiles[] = $this->systemTile($application);
        }

        return $tiles;
    }

    /**
     * @return array<string, mixed>
     */
    private function imisTile(): array
    {
        $snapshot = $this->latest()->get('imis');
        $metrics = collect($snapshot?->succeeded() ? $snapshot->metrics : [])->keyBy('key');
        $failing = (int) ($metrics['health.failing']['value'] ?? 0);
        $warnings = (int) ($metrics['health.warnings']['value'] ?? 0);

        [$state, $detail] = match (true) {
            $snapshot === null => ['waiting', 'No figures yet'],
            ! $snapshot->succeeded() => ['failing', 'Could not check IMIS'],
            $failing > 0 => ['down', $this->manages() && ($metrics['health.failing']['note'] ?? null)
                ? 'Not working: '.$metrics['health.failing']['note']
                : 'Part of IMIS is not working. ICT should be told.'],
            $warnings > 0 => ['attention', 'Working, but ICT should take a look'],
            default => ['ok', 'Working normally'],
        };

        return $this->tile('imis', 'IMIS', 'shield', $state, $detail, $snapshot?->collected_at);
    }

    /**
     * @return array<string, mixed>
     */
    private function systemTile(Application $application): array
    {
        $snapshot = $application->feed_url ? $this->latest()->get(SystemFeedSource::keyFor($application)) : null;

        [$state, $detail] = match (true) {
            $application->under_maintenance => ['maintenance', $application->maintenance_message ?: 'Under maintenance'],
            ! $application->feed_url => ['not_connected', 'Not sharing figures yet'],
            $snapshot === null => ['waiting', 'No figures yet'],
            ! $snapshot->succeeded() => ['failing', $this->failingSince(SystemFeedSource::keyFor($application))],
            $this->isStale($snapshot->collected_at) => ['stale', 'Figures are out of date'],
            default => ['ok', 'Figures are up to date'],
        };

        return $this->tile("system:{$application->id}", $application->short_name ?: $application->name, $application->icon ?: 'grid', $state, $detail, $snapshot?->collected_at, $application->name);
    }

    /**
     * @return array<string, mixed>
     */
    private function tile(string $key, string $name, string $icon, string $state, string $detail, ?Carbon $updatedAt, ?string $fullName = null): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'fullName' => $fullName ?? $name,
            'icon' => $icon,
            'state' => $state,
            'detail' => $detail,
            'updatedAt' => $updatedAt?->toIso8601String(),
        ];
    }

    private function failingSince(string $source): string
    {
        $lastGood = $this->history()->get($source, collect())->last();

        return $lastGood
            ? 'Last figures from '.$lastGood->collected_at->timezone('Asia/Manila')->format('M j, g:i A')
            : 'No figures received yet';
    }

    /**
     * @param  Collection<string, ExecutiveTarget>  $targets
     * @return array<string, mixed>
     */
    private function section(MetricSource $source, Collection $targets): array
    {
        $latest = $this->latest()->get($source->key());
        $good = $this->history()->get($source->key(), collect());
        $current = $good->last();

        if ($latest === null) {
            return [
                'key' => $source->key(), 'label' => $source->label(), 'kind' => $source->kind(),
                'technical' => self::isTechnical($source->key()),
                'state' => 'waiting', 'collectedAt' => null, 'error' => null, 'metrics' => [],
            ];
        }

        $state = match (true) {
            ! $latest->succeeded() => 'failing',
            $this->isStale($latest->collected_at) => 'stale',
            default => 'ok',
        };

        $series = $this->dailySeries($good);

        return [
            'key' => $source->key(),
            'label' => $source->label(),
            'kind' => $source->kind(),
            'technical' => self::isTechnical($source->key()),
            'state' => $state,
            'collectedAt' => $current?->collected_at->toIso8601String(),
            'error' => $latest->succeeded() ? null : $this->errorFor($latest->error),
            'metrics' => collect($current?->metrics ?? [])
                ->map(fn (array $metric) => $this->metric($source->key(), $metric, $series, $targets))
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $metric
     * @param  Collection<string, ExecutiveSnapshot>  $series  last good snapshot per day
     * @param  Collection<string, ExecutiveTarget>  $targets
     * @return array<string, mixed>
     */
    private function metric(string $source, array $metric, Collection $series, Collection $targets): array
    {
        $key = TargetStatus::key($source, $metric['key']);
        $target = $targets->get($key);
        $trend = $series->map(fn (ExecutiveSnapshot $snapshot, string $day) => [
            'date' => $day,
            'value' => collect($snapshot->metrics)->firstWhere('key', $metric['key'])['value'] ?? null,
        ])->values();
        $first = $trend->first(fn (array $point) => $point['value'] !== null);
        $visible = isset($metric['href']) && ($metric['permission'] === null || $this->viewer->hasPermission($metric['permission']));

        return [
            'id' => $key,
            'key' => $metric['key'],
            'label' => $metric['label'],
            'value' => $metric['value'],
            'unit' => $metric['unit'],
            'period' => $metric['period'],
            'note' => $metric['note'],
            'breakdown' => $metric['breakdown'],
            'href' => $visible ? $metric['href'] : null,
            'trend' => $trend->count() > 1 ? $trend->all() : [],
            'change' => $first && $metric['value'] !== null && $trend->count() > 1
                ? ['since' => $first['date'], 'value' => round($metric['value'] - $first['value'], 2)]
                : null,
            'target' => $target ? [
                'value' => $target->target,
                'direction' => $target->direction,
                'tolerance' => $target->tolerance,
                'note' => $target->note,
            ] : null,
            'status' => TargetStatus::of($metric['value'], $target),
        ];
    }

    /**
     * The last good snapshot of each day, oldest first.
     *
     * @param  Collection<int, ExecutiveSnapshot>  $good
     * @return Collection<string, ExecutiveSnapshot>
     */
    private function dailySeries(Collection $good): Collection
    {
        return $good->groupBy(fn (ExecutiveSnapshot $snapshot) => $snapshot->collected_at->timezone('Asia/Manila')->toDateString())
            ->map(fn (Collection $day) => $day->last());
    }

    private function isStale(Carbon $at): bool
    {
        return $at->lt(now()->subMinutes(self::STALE_MINUTES));
    }

    /**
     * Each source's latest snapshot, good or failed.
     *
     * @return Collection<string, ExecutiveSnapshot>
     */
    private function latest(): Collection
    {
        return $this->latest ??= ExecutiveSnapshot::query()
            ->whereIn('id', ExecutiveSnapshot::query()->selectRaw('MAX(id)')->groupBy('source'))
            ->get()->keyBy('source');
    }

    /**
     * Each source's good snapshots over the trend window, oldest first.
     *
     * @return Collection<string, Collection<int, ExecutiveSnapshot>>
     */
    private function history(): Collection
    {
        return $this->history ??= ExecutiveSnapshot::query()
            ->where('status', ExecutiveSnapshot::OK)
            ->where('collected_at', '>=', now()->subDays(self::TREND_DAYS))
            ->orderBy('collected_at')->orderBy('id')
            ->get()->groupBy('source');
    }
}
