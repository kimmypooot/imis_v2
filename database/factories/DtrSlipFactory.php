<?php

namespace Database\Factories;

use App\Models\DtrSlip;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DtrSlip>
 */
class DtrSlipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'type' => DtrSlip::OBAS,
            'verify_code' => Str::lower(Str::random(20)),
            'date_from' => '2026-10-27',
            'date_to' => '2026-10-27',
            'time_from' => '09:00:00',
            'time_to' => '12:00:00',
            'purpose' => 'Request for quotation to suppliers',
            'is_official' => true,
            'status' => DtrSlip::FILED,
        ];
    }

    public function passSlip(bool $official = false): static
    {
        return $this->state(fn () => ['type' => DtrSlip::PASS_SLIP, 'is_official' => $official, 'destination' => 'Bank']);
    }
}
