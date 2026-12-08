<?php

namespace App\Models;

use Database\Factories\TaskTypeImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['task_type_id', 'path', 'name', 'position'])]
class TaskTypeImage extends Model
{
    /** @use HasFactory<TaskTypeImageFactory> */
    use HasFactory;

    public function taskType(): BelongsTo
    {
        return $this->belongsTo(TaskType::class);
    }

    /**
     * Relative URL so images keep working regardless of APP_URL.
     */
    public function url(): string
    {
        return '/storage/'.$this->path;
    }

    public function deleteFile(): void
    {
        Storage::disk('public')->delete($this->path);
    }
}
