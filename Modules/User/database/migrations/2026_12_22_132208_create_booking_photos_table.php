<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('booking_photos'); // clears the half-made table a failed run leaves behind

        Schema::create('booking_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // A plain indexed uuid, like bookings.user_id. A real foreign key fails on some hosts when
            // the collation of the two tables differs (MySQL errno 150).
            $table->uuid('booking_id');
            $table->string('path', 255);                       // on the "public" disk
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->index(['booking_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_photos');
    }
};