<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New ID types such as "citizenship_certificate" (23 characters) are longer than the old
     * values. Widen contractors.id_type to 40 if it is shorter, so MySQL does not reject them.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('contractors', 'id_type')) {
            return;
        }
        $row = DB::selectOne(
            "SELECT CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contractors' AND COLUMN_NAME = 'id_type'"
        );
        if ($row && $row->len !== null && (int) $row->len < 40) {
            Schema::table('contractors', function ($table) {
                $table->string('id_type', 40)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Left wide on purpose: shrinking it could cut off stored values.
    }
};