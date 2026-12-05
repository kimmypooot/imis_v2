<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Compensatory Time Off cites CSC-DBM Joint Circular No. 2, s. 2004, as amended by No. 2-A, s. 2005. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('leave_types')->where('code', 'CTO')->update([
            'policy_reference' => 'CSC-DBM Joint Circular No. 2, s. 2004 (as amended by Joint Circular No. 2-A, s. 2005)',
        ]);
    }

    public function down(): void {}
};
