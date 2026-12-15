<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contractors', function (Blueprint $t) {
            // Individuals in Canada only. Null for companies and other countries.
            $t->string('work_eligibility', 32)->nullable()->after('id_type');
        });
    }

    public function down(): void
    {
        Schema::table('contractors', function (Blueprint $t) {
            $t->dropColumn('work_eligibility');
        });
    }
};