<?php

namespace App\Models;

use App\Enums\Status;
use App\Enums\UnitType;
use App\Models\Concerns\HasUniqueSlug;
use Database\Factories\OrganizationalUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;

#[Fillable([
    'parent_id', 'code', 'name', 'short_name', 'slug', 'description', 'unit_type',
    'status', 'plantilla_only', 'sort_order', 'email', 'telephone', 'address', 'website_url',
])]
class OrganizationalUnit extends Model
{
    /** @use HasFactory<OrganizationalUnitFactory> */
    use HasFactory, HasUniqueSlug;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'unit_type' => UnitType::class,
            'plantilla_only' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', Status::Active);
    }

    /**
     * Offices people work in and pick from: leaves out the ones that exist
     * only as a plantilla place of assignment.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWorkingOffices(Builder $query): Builder
    {
        return $query->where('plantilla_only', false);
    }

    /**
     * The regional office's own order (Offices → Sort order), never the id.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInOrder(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    /** @return BelongsTo<OrganizationalUnit, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<OrganizationalUnit, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Systems listed under this office in the dashboard directory besides
     * the ones it manages (application_listings).
     */
    public function listedApplications(): MorphToMany
    {
        return $this->morphToMany(Application::class, 'listable', 'application_listings')->withTimestamps();
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * The office a unit's people belong to, for connected systems: the unit
     * itself, or its nearest ancestor that is a regional unit, field office or
     * satellite office (so a section under a field office counts as that
     * field office).
     *
     * @param  Collection<int, self>  $units  every unit, keyed by id
     */
    public static function officeIn(Collection $units, ?int $unitId): ?self
    {
        for ($unit = $units->get($unitId); $unit !== null; $unit = $units->get($unit->parent_id)) {
            if ($unit->unit_type !== UnitType::Other) {
                return $unit;
            }
        }

        return null;
    }

    /**
     * This unit's ancestor chain, nearest first.
     *
     * @return Collection<int, self>
     */
    public function ancestors(): Collection
    {
        $ancestors = collect();
        $unit = $this->parent;

        while ($unit) {
            $ancestors->push($unit);
            $unit = $unit->parent;
        }

        return $ancestors;
    }

    /**
     * Every unit below this one in the hierarchy, depth-first.
     *
     * @return Collection<int, self>
     */
    public function descendants(): Collection
    {
        return $this->children->flatMap(
            fn (self $child) => collect([$child])->merge($child->descendants()),
        );
    }

    /**
     * Whether re-parenting this unit under $candidateParent would make the
     * unit its own ancestor (directly, or via a descendant) — the two ways
     * an adjacency-list hierarchy can become circular.
     */
    public function wouldCreateCycleIfParentedTo(?self $candidateParent): bool
    {
        if (! $candidateParent) {
            return false;
        }

        if ($candidateParent->id === $this->id) {
            return true;
        }

        return $this->descendants()->contains('id', $candidateParent->id);
    }
}
