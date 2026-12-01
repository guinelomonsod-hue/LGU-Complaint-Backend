<?php

use App\Support\ComplaintTrackingNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->string('tracking_number', 22)->nullable();
        });

        // Deploy during a brief complaint-write pause so concurrent inserts
        // cannot arrive without a number between this backfill and the index.
        DB::table('complaints')
            ->whereNull('tracking_number')
            ->orderBy('id')
            ->chunkById(200, function ($complaints): void {
                foreach ($complaints as $complaint) {
                    do {
                        $number = ComplaintTrackingNumber::generate();
                    } while (DB::table('complaints')->where('tracking_number', $number)->exists());

                    DB::table('complaints')
                        ->where('id', $complaint->id)
                        ->whereNull('tracking_number')
                        ->update(['tracking_number' => $number]);
                }
            }, 'id');

        Schema::table('complaints', function (Blueprint $table) {
            $table->unique('tracking_number', 'complaints_tracking_number_unique');
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Complaint tracking numbers may already have been shared; retire them through a reviewed forward migration instead of dropping them.'
        );
    }
};
