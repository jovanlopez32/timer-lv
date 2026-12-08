<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_tasks', function (Blueprint $table) {
            $table->foreignId('timer_id')
                ->nullable()
                ->after('agent_id')
                ->constrained()
                ->cascadeOnDelete();
        });

        // Existing lists belonged to the agent, so hand them to a timer that
        // can still show them: the active or parked one first, then the most
        // recent task the agent worked on.
        DB::table('agent_tasks')
            ->select('id', 'agent_id')
            ->orderBy('id')
            ->get()
            ->each(function (object $task): void {
                $timerId = DB::table('timers')
                    ->where('agent_id', $task->agent_id)
                    ->orderBy('completed')
                    ->orderByDesc('id')
                    ->value('id');

                if ($timerId !== null) {
                    DB::table('agent_tasks')
                        ->where('id', $task->id)
                        ->update(['timer_id' => $timerId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('agent_tasks', function (Blueprint $table) {
            $table->dropForeign(['timer_id']);
            $table->dropColumn('timer_id');
        });
    }
};
