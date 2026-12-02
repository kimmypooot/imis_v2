<?php

namespace App\Enums;

/**
 * Nature of an employee's appointment (CSC appointment status). Job Order
 * and Contract of Service workers are not government employees and hold
 * no plantilla item, but HR still keeps their records.
 */
enum EmploymentStatus: string
{
    case Permanent = 'permanent';
    case Temporary = 'temporary';
    case Coterminous = 'coterminous';
    case Casual = 'casual';
    case Contractual = 'contractual';
    case JobOrder = 'job_order';
    case ContractOfService = 'contract_of_service';

    public function label(): string
    {
        return match ($this) {
            self::Permanent => 'Permanent',
            self::Temporary => 'Temporary',
            self::Coterminous => 'Coterminous',
            self::Casual => 'Casual',
            self::Contractual => 'Contractual',
            self::JobOrder => 'Job Order',
            self::ContractOfService => 'Contract of Service',
        };
    }

    /**
     * HR-4: the statuses that occupy a plantilla item.
     *
     * @return array<int, self>
     */
    public static function onPlantilla(): array
    {
        return [self::Permanent, self::Temporary, self::Coterminous];
    }

    /** Permanent, temporary and coterminous staff hold a plantilla item; the rest hold none. */
    public function holdsPlantillaItem(): bool
    {
        return in_array($this, self::onPlantilla(), true);
    }

    /**
     * The statuses that hold no plantilla item: casual and contractual
     * appointments, and Job Order / Contract of Service workers. They're
     * kept on the Non-Plantilla page, never on the plantilla.
     *
     * @return array<int, self>
     */
    public static function nonPlantilla(): array
    {
        return [self::Casual, self::Contractual, self::JobOrder, self::ContractOfService];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function nonPlantillaOptions(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::nonPlantilla());
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function plantillaOptions(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::onPlantilla());
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }

    /** The key of a record whose status hasn't been set yet, in lists filtered by status. */
    public const NOT_SET = 'not_set';

    /**
     * Every status, then "Not set": what a list's status filter offers.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function filterOptions(): array
    {
        return [...self::options(), ['value' => self::NOT_SET, 'label' => 'Not set']];
    }

    /** The status filter's key for an employee: the status value, or "not_set". */
    public static function filterKey(?self $status): string
    {
        return $status?->value ?? self::NOT_SET;
    }
}
