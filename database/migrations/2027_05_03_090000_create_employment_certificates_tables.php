<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Certificates of Employment with the annual gross compensation table.
 *
 * `compensation_items` are the rows below the basic salary, which HRD
 * maintains (Admin → HR → Certificates of Employment → Compensation
 * items): a fixed monthly amount (shown monthly and ×12), a fixed annual
 * amount, or a multiple of the monthly basic salary (a bonus). They start
 * as the rows of HRD's December 2024 certificate; HRD updates the amounts.
 *
 * `employment_certificates` keeps everything a certificate printed, so a
 * later change to the plantilla, a schedule or the items never alters one
 * already issued. Filed once its signed copy is in the 201 File.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compensation_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('basis', 20);
            $table->decimal('amount', 12, 2)->nullable();
            $table->decimal('multiplier', 5, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employment_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('control_number', 20)->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plantilla_appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issue_date');
            $table->string('addressee', 255);
            $table->string('honorific', 20)->nullable();
            $table->string('surname', 100);
            $table->string('sex', 10)->nullable();
            $table->date('service_since');
            $table->string('position_title', 255);
            $table->string('employment_status', 30);
            $table->unsignedTinyInteger('salary_grade');
            $table->unsignedTinyInteger('step');
            $table->decimal('monthly_salary', 12, 2);
            $table->json('compensation');
            $table->decimal('annual_total', 14, 2);
            $table->string('purpose', 255);
            $table->foreignId('signatory_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signatory_name', 255);
            $table->string('signatory_position', 255);
            $table->string('signatory_office', 255);
            $table->string('signature_path', 255)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('employee_document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('filed_at')->nullable();
            $table->timestamps();

            $table->index('issue_date');
        });

        $now = now();
        DB::table('compensation_items')->insert(collect(self::startingItems())->values()->map(fn (array $item, int $index) => [
            'name' => $item[0],
            'basis' => $item[1],
            'amount' => $item[1] === 'salary_multiple' ? null : $item[2],
            'multiplier' => $item[1] === 'salary_multiple' ? $item[2] : null,
            'sort_order' => ($index + 1) * 10,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_certificates');
        Schema::dropIfExists('compensation_items');
    }

    /**
     * The rows of HRD's certificate (December 2024), below the basic salary.
     *
     * @return array<int, array{0: string, 1: string, 2: float}>
     */
    private static function startingItems(): array
    {
        return [
            ['Personnel Economic Relief Allowance (PERA)', 'monthly', 2000],
            ['Rice Allowance', 'monthly', 2000],
            ['Basic Commodity Assistance (BCA)', 'monthly', 2500],
            ['Amelioration Allowance', 'annual', 11250],
            ['Clothing Allowance', 'annual', 7000],
            ['Service Recognition Incentive (SRI)', 'annual', 20000],
            ['Collective Negotiation Agreement (CNA) Incentive', 'annual', 30000],
            ['Mid-Year Bonus', 'salary_multiple', 1],
            ['Mid-Year Economic Assistance (MYEA)', 'salary_multiple', 1],
            ['Employee Performance Incentive (EPI)', 'annual', 35000],
            ['Year-End Bonus', 'salary_multiple', 1],
            ['Year-End Cash Gift', 'annual', 5000],
            ['Year-End Economic Assistance (YEEA)', 'salary_multiple', 1],
            ['Special Welfare Assistance (SWA)', 'salary_multiple', 1],
            ['Yuletide Assistance', 'annual', 16000],
            ['Rice Subsidy Allowance', 'annual', 6000],
            ['Birthday Cash Gift', 'annual', 5500],
            ['Anniversary Bonus', 'annual', 5000],
            ['Grocery Allowance', 'annual', 4000],
            ['Employee Development Assistance (EDA)', 'annual', 20000],
            ['Employee Imperatives Assistance (EIA)', 'annual', 25000],
            ['Performance Enhancement Incentive (PEI)', 'annual', 5000],
        ];
    }
};
