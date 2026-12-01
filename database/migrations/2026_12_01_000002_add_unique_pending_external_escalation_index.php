<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDEX_NAME = 'complaint_escalations_unique_pending_external';

    public function up(): void
    {
        $hasDuplicates = DB::table('complaint_escalations')
            ->select('complaint_id')
            ->where('escalation_type', 'department_to_higher_authority')
            ->where('status', 'pending')
            ->groupBy('complaint_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            throw new RuntimeException(
                'Resolve duplicate pending external escalations before adding the unique index.'
            );
        }

        DB::statement("CREATE UNIQUE INDEX " . self::INDEX_NAME . "
            ON complaint_escalations (complaint_id)
            WHERE escalation_type = 'department_to_higher_authority'
              AND status = 'pending'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ' . self::INDEX_NAME);
    }
};
