<?php

namespace App\Models;

use Database\Factories\TaskTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'brand_id', 'position', 'instructions', 'keywords', 'agent_notes_enabled'])]
class TaskType extends Model
{
    /** @use HasFactory<TaskTypeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'agent_notes_enabled' => 'boolean',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function timers(): HasMany
    {
        return $this->hasMany(Timer::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(TaskTypeImage::class)->orderBy('position');
    }

    /**
     * Admin reordering is the only source of truth for the order agents see.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('name');
    }

    public function nextPosition(): int
    {
        return (int) static::where('brand_id', $this->brand_id)->max('position') + 1;
    }
}
