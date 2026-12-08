<?php

namespace Database\Factories;

use App\Models\TaskType;
use App\Models\TaskTypeImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskTypeImage>
 */
class TaskTypeImageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_type_id' => TaskType::factory(),
            'path' => 'task-types/'.fake()->uuid().'.png',
            'name' => fake()->word().'.png',
            'position' => fake()->numberBetween(1, 5),
        ];
    }
}
