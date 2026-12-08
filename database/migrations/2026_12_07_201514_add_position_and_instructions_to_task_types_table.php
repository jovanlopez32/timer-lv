<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_types', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->after('name');
            $table->longText('instructions')->nullable()->after('position');
        });

        // Existing rows had no ordering, so seed positions from the previous
        // alphabetical order to keep the builder showing them as before.
        DB::table('task_types')
            ->orderBy('brand_id')
            ->orderBy('name')
            ->get(['id', 'brand_id'])
            ->groupBy('brand_id')
            ->each(function ($taskTypes): void {
                foreach ($taskTypes->values() as $index => $taskType) {
                    DB::table('task_types')
                        ->where('id', $taskType->id)
                        ->update(['position' => $index + 1]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('task_types', function (Blueprint $table) {
            $table->dropColumn(['position', 'instructions']);
        });
    }
};
