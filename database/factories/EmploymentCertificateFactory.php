<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmploymentCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmploymentCertificate>
 */
class EmploymentCertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'control_number' => 'COE-2027-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'employee_id' => Employee::factory(),
            'issue_date' => '2027-01-20',
            'addressee' => fake()->name(),
            'honorific' => 'Mr.',
            'surname' => fake()->lastName(),
            'sex' => 'male',
            'service_since' => '2022-05-10',
            'position_title' => 'Administrative Aide VI',
            'employment_status' => 'permanent',
            'salary_grade' => 6,
            'step' => 1,
            'monthly_salary' => 18255,
            'compensation' => [
                ['label' => 'Basic Salary', 'monthly' => 18255.0, 'annual' => 219060.0],
                ['label' => 'Clothing Allowance', 'monthly' => null, 'annual' => 7000.0],
            ],
            'annual_total' => 226060,
            'purpose' => 'for whatever legal purpose this may serve him',
            'signatory_name' => 'JUAN DELA CRUZ',
            'signatory_position' => 'Chief Personnel Specialist (Chief Human Resource Specialist)',
            'signatory_office' => 'Human Resource Division',
        ];
    }
}
