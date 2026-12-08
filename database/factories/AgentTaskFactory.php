<?php

namespace Database\Factories;

use App\Models\AgentTask;
use App\Models\Timer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentTask>
 */
class AgentTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'timer_id' => Timer::factory(),
            // The checklist belongs to a task, so the agent follows the timer.
            'agent_id' => fn (array $attributes) => Timer::find($attributes['timer_id'])->agent_id,
            'body' => fake()->sentence(8),
            'notes' => null,
            'completed' => false,
            'position' => fake()->numberBetween(1, 20),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'completed' => true,
        ]);
    }
}
