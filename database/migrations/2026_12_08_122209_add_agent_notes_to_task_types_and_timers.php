<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_types', function (Blueprint $table) {
            $table->boolean('agent_notes_enabled')->default(false)->after('keywords');
        });

        Schema::table('timers', function (Blueprint $table) {
            $table->longText('notes')->nullable()->after('decimal_hours');
        });
    }

    public function down(): void
    {
        Schema::table('task_types', function (Blueprint $table) {
            $table->dropColumn('agent_notes_enabled');
        });

        Schema::table('timers', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};
