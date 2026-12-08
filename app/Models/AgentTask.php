<?php

namespace App\Models;

use Database\Factories\AgentTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['agent_id', 'timer_id', 'body', 'notes', 'completed', 'position'])]
class AgentTask extends Model
{
    /** @use HasFactory<AgentTaskFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed' => 'boolean',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function timer(): BelongsTo
    {
        return $this->belongsTo(Timer::class);
    }
}
