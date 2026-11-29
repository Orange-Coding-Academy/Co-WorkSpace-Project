<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bookings made with an active membership are linked to it and need no payment.
     */
    public function up(): void
    {
        if (Schema::hasColumn('bookings', 'membership_id')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('membership_id')
                ->nullable()
                ->after('room_id')
                ->constrained('memberships')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('bookings', 'membership_id')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('membership_id');
        });
    }
};
