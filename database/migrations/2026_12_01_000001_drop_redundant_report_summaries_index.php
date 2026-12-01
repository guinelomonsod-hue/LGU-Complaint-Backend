<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX_NAME = 'report_summaries_report_id_summary_type_index';

    public function up(): void
    {
        Schema::table('report_summaries', function (Blueprint $table) {
            $table->dropIndex(self::INDEX_NAME);
        });
    }

    public function down(): void
    {
        Schema::table('report_summaries', function (Blueprint $table) {
            $table->index(
                ['report_id', 'summary_type'],
                self::INDEX_NAME
            );
        });
    }
};
