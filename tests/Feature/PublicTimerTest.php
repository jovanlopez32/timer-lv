<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentTask;
use App\Models\Brand;
use App\Models\TaskType;
use App\Models\Timer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicTimerTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_returns_the_landing_page(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_it_shows_the_agent_timer_page_with_task_types_of_its_brand(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'luis-hurtado']);
        TaskType::factory()->count(3)->create(['brand_id' => $brand->id]);
        TaskType::factory()->count(2)->create();

        $this->get('/luis-hurtado')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PublicTimer')
                ->where('agent.slug', 'luis-hurtado')
                ->where('agent.id', $agent->id)
                ->has('taskTypes', 3)
                ->where('activeTimer', null),
            );
    }

    public function test_it_starts_a_timer_and_creates_a_session(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'luis-hurtado']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", [
            'task_type_id' => $taskType->id,
        ])->assertRedirect("/{$agent->slug}");

        $this->assertDatabaseCount('timers', 1);
        $this->assertDatabaseCount('timer_sessions', 1);

        $timer = Timer::first();
        $this->assertFalse($timer->completed);
        $this->assertEquals($agent->id, $timer->agent_id);
        $this->assertEquals($taskType->id, $timer->task_type_id);
        $this->assertNull($timer->sessions->first()->ended_at);
    }

    public function test_it_rejects_a_task_type_from_another_brand(): void
    {
        $brand = Brand::factory()->create();
        $otherBrand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $foreignTaskType = TaskType::factory()->create(['brand_id' => $otherBrand->id]);

        $this->post("/{$agent->slug}/timers", [
            'task_type_id' => $foreignTaskType->id,
        ])->assertSessionHasErrors('task_type_id');

        $this->assertDatabaseCount('timers', 0);
    }

    public function test_it_pauses_a_running_session(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 10:00:00');
        $timer = Timer::first();

        $this->post("/timers/{$timer->id}/pause")
            ->assertRedirect("/{$agent->slug}");

        $session = $timer->sessions()->first();
        $this->assertNotNull($session->ended_at);
        $this->assertEquals('2026-05-23 10:00:00', $session->ended_at->format('Y-m-d H:i:s'));
    }

    public function test_it_resumes_after_a_pause_creating_a_new_session(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 10:00:00');
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");

        Carbon::setTestNow('2026-05-23 11:00:00');
        $this->post("/timers/{$timer->id}/resume")
            ->assertRedirect("/{$agent->slug}");

        $this->assertEquals(2, $timer->sessions()->count());
        $this->assertNull($timer->currentSession()->ended_at);
    }

    public function test_it_completes_a_timer_and_calculates_decimal_hours(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 10:00:00');
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");

        Carbon::setTestNow('2026-05-23 11:00:00');
        $this->post("/timers/{$timer->id}/resume");

        Carbon::setTestNow('2026-05-23 12:00:00');
        $this->post("/timers/{$timer->id}/complete")
            ->assertRedirect("/{$agent->slug}");

        $timer->refresh();
        $this->assertTrue($timer->completed);
        $this->assertEquals(3.0, (float) $timer->decimal_hours);
        $this->assertEquals('2026-05-23 12:00:00', $timer->ended_at->format('Y-m-d H:i:s'));
    }

    public function test_it_calculates_decimal_hours_with_half_hour(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 11:30:00');
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/complete");

        $timer->refresh();
        $this->assertEquals(3.5, (float) $timer->decimal_hours);
    }

    public function test_show_returns_a_correct_elapsed_seconds_snapshot_for_running_timer(): void
    {
        Carbon::setTestNow('2026-05-23 10:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'snapshot-agent']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 10:05:00');

        $this->get('/snapshot-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeTimer.is_running', true)
                ->where('activeTimer.elapsed_seconds', 300),
            );
    }

    public function test_show_returns_paused_elapsed_seconds_without_advancing(): void
    {
        Carbon::setTestNow('2026-05-23 10:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'paused-agent']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 10:05:00');
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");

        Carbon::setTestNow('2026-05-23 11:00:00');

        $this->get('/paused-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeTimer.is_running', false)
                ->where('activeTimer.elapsed_seconds', 300),
            );
    }

    public function test_it_prevents_starting_a_second_timer_for_the_same_agent(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id])
            ->assertRedirect();

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id])
            ->assertSessionHasErrors('task_type_id');

        $this->assertDatabaseCount('timers', 1);
    }

    public function test_it_rejects_parking_a_running_timer(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        $timer = Timer::first();

        $this->post("/timers/{$timer->id}/park")
            ->assertSessionHasErrors('timer');

        $this->assertNull($timer->fresh()->parked_at);
    }

    public function test_it_parks_a_paused_timer(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 09:00:00');
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");

        Carbon::setTestNow('2026-05-23 09:05:00');
        $this->post("/timers/{$timer->id}/park")
            ->assertRedirect("/{$agent->slug}");

        $timer->refresh();
        $this->assertNotNull($timer->parked_at);
        $this->assertEquals('2026-05-23 09:05:00', $timer->parked_at->format('Y-m-d H:i:s'));
    }

    public function test_parked_timer_elapsed_seconds_stay_frozen(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'parker']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        Carbon::setTestNow('2026-05-23 08:10:00');
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");
        $this->post("/timers/{$timer->id}/park");

        Carbon::setTestNow('2026-05-23 12:00:00');

        $this->get('/parker')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeTimer', null)
                ->has('parkedTimers', 1)
                ->where('parkedTimers.0.elapsed_seconds', 600)
                ->where('parkedTimers.0.id', $timer->id),
            );
    }

    public function test_a_parked_timer_does_not_block_starting_a_new_one(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $otherTaskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");
        $this->post("/timers/{$timer->id}/park");

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $otherTaskType->id])
            ->assertRedirect("/{$agent->slug}");

        $this->assertDatabaseCount('timers', 2);
    }

    public function test_unpark_is_blocked_when_another_active_timer_exists(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $otherTaskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $first = Timer::first();
        $this->post("/timers/{$first->id}/pause");
        $this->post("/timers/{$first->id}/park");

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $otherTaskType->id]);

        $this->post("/timers/{$first->id}/unpark")
            ->assertSessionHasErrors('timer');

        $this->assertNotNull($first->fresh()->parked_at);
    }

    public function test_unpark_restores_a_parked_timer_as_paused(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $timer = Timer::first();
        $this->post("/timers/{$timer->id}/pause");
        $this->post("/timers/{$timer->id}/park");

        $this->post("/timers/{$timer->id}/unpark")
            ->assertRedirect("/{$agent->slug}");

        $timer->refresh();
        $this->assertNull($timer->parked_at);
        $this->assertFalse($timer->completed);
        $this->assertNull($timer->currentSession());
    }

    public function test_task_types_follow_the_admin_order(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'ordered-agent']);
        TaskType::factory()->create(['brand_id' => $brand->id, 'name' => 'Zeta', 'position' => 1]);
        TaskType::factory()->create(['brand_id' => $brand->id, 'name' => 'Alpha', 'position' => 2]);

        $this->get('/ordered-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('taskTypes.0.name', 'Zeta')
                ->where('taskTypes.1.name', 'Alpha'),
            );
    }

    public function test_task_types_expose_instructions_and_reference_images(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'docs-agent']);
        $taskType = TaskType::factory()->create([
            'brand_id' => $brand->id,
            'position' => 1,
            'instructions' => '<p>Open <strong>Figma</strong></p>',
        ]);
        $taskType->images()->create([
            'path' => 'task-types/mock.png',
            'name' => 'mock.png',
            'position' => 1,
        ]);

        $this->get('/docs-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('taskTypes.0.instructions', '<p>Open <strong>Figma</strong></p>')
                ->where('taskTypes.0.images.0.url', '/storage/task-types/mock.png')
                ->where('taskTypes.0.images.0.name', 'mock.png'),
            );
    }

    public function test_task_types_expose_keywords_for_the_agent_page(): void
    {
        $brand = Brand::factory()->create();
        Agent::factory()->forBrand($brand->id)->create(['slug' => 'keyword-agent']);
        TaskType::factory()->create([
            'brand_id' => $brand->id,
            'position' => 1,
            'keywords' => ['Live chat', 'Tickets'],
        ]);

        $this->get('/keyword-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('taskTypes.0.keywords', ['Live chat', 'Tickets']),
            );
    }

    public function test_it_converts_a_pasted_list_into_tasks(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'list-agent']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post('/list-agent/timers', ['task_type_id' => $taskType->id]);
        $timer = Timer::first();

        $this->post('/list-agent/tasks', [
            'items' => ["On the header add Inventory\nAlso update the footer", 'On the homepage fix the sliders'],
        ])->assertRedirect('/list-agent');

        $this->assertSame(2, $timer->tasks()->count());
        $this->assertDatabaseHas('agent_tasks', [
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
            'body' => "On the header add Inventory\nAlso update the footer",
            'position' => 1,
        ]);
        $this->assertDatabaseHas('agent_tasks', [
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
            'body' => 'On the homepage fix the sliders',
            'position' => 2,
        ]);
    }

    public function test_a_checklist_made_before_starting_is_adopted_by_the_timer(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'eager-agent']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post('/eager-agent/tasks', ['items' => ['On the header add Inventory']])
            ->assertRedirect('/eager-agent');

        $this->assertDatabaseHas('agent_tasks', [
            'agent_id' => $agent->id,
            'timer_id' => null,
            'body' => 'On the header add Inventory',
        ]);

        $this->get('/eager-agent')
            ->assertInertia(fn ($page) => $page->has('tasks', 1));

        $this->post('/eager-agent/timers', ['task_type_id' => $taskType->id]);

        $timer = Timer::first();
        $this->assertSame(1, $timer->tasks()->count());
        $this->assertDatabaseMissing('agent_tasks', [
            'agent_id' => $agent->id,
            'timer_id' => null,
        ]);
    }

    public function test_it_clears_a_pending_checklist(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();

        $this->post("/{$agent->slug}/tasks", ['items' => ['On the header add Inventory']]);

        $this->delete("/{$agent->slug}/tasks")
            ->assertRedirect("/{$agent->slug}");

        $this->assertDatabaseCount('agent_tasks', 0);
    }

    public function test_it_rejects_an_empty_task_list(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);

        $this->post("/{$agent->slug}/tasks", ['items' => []])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('agent_tasks', 0);
    }

    public function test_it_saves_task_notes_and_completion(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $timer = Timer::factory()->create(['agent_id' => $agent->id]);
        $task = AgentTask::factory()->create([
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
        ]);

        $this->patch("/tasks/{$task->id}", [
            'notes' => 'Use the mock-up from the client.',
            'completed' => true,
        ])->assertRedirect("/{$agent->slug}");

        $task->refresh();
        $this->assertSame('Use the mock-up from the client.', $task->notes);
        $this->assertTrue($task->completed);
    }

    public function test_it_deletes_a_single_task(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $timer = Timer::factory()->create(['agent_id' => $agent->id]);
        $task = AgentTask::factory()->create([
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
        ]);

        $this->delete("/tasks/{$task->id}")
            ->assertRedirect("/{$agent->slug}");

        $this->assertDatabaseMissing('agent_tasks', ['id' => $task->id]);
    }

    public function test_it_clears_the_checklist_of_the_active_task(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $timer = Timer::factory()->create(['agent_id' => $agent->id]);
        AgentTask::factory()->count(3)->create([
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
        ]);
        $otherAgentTask = AgentTask::factory()->create();

        $this->delete("/{$agent->slug}/tasks")
            ->assertRedirect("/{$agent->slug}");

        $this->assertSame(0, $timer->tasks()->count());
        $this->assertDatabaseHas('agent_tasks', ['id' => $otherAgentTask->id]);
    }

    public function test_the_timer_page_exposes_the_checklist(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'checklist-agent']);
        $timer = Timer::factory()->create(['agent_id' => $agent->id]);
        AgentTask::factory()->create([
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
            'body' => 'On the header add Inventory',
            'notes' => 'Use DS mock-up',
            'position' => 1,
        ]);

        $this->get('/checklist-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('tasks', 1)
                ->where('tasks.0.body', 'On the header add Inventory')
                ->where('tasks.0.notes', 'Use DS mock-up')
                ->where('tasks.0.completed', false),
            );
    }

    public function test_the_timer_page_exposes_notes_for_task_types_that_allow_them(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'notes-agent']);
        $taskType = TaskType::factory()->create([
            'brand_id' => $brand->id,
            'agent_notes_enabled' => true,
        ]);

        $this->post('/notes-agent/timers', ['task_type_id' => $taskType->id]);

        $timer = Timer::first();

        $this->patch("/timers/{$timer->id}/notes", [
            'notes' => 'Client asked for the darker hero.',
        ])->assertRedirect('/notes-agent');

        $this->assertSame('Client asked for the darker hero.', $timer->fresh()->notes);

        $this->get('/notes-agent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeTimer.notes', 'Client asked for the darker hero.')
                ->where('activeTimer.task_type.agent_notes_enabled', true)
                ->where('taskTypes.0.agent_notes_enabled', true),
            );
    }

    public function test_notes_are_rejected_for_task_types_that_do_not_allow_them(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $timer = Timer::factory()->create(['agent_id' => $agent->id]);

        $this->patch("/timers/{$timer->id}/notes", [
            'notes' => 'Sneaked in.',
        ])->assertForbidden();

        $this->assertNull($timer->fresh()->notes);
    }

    public function test_notes_cannot_be_saved_on_a_completed_timer(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['agent_notes_enabled' => true]);
        $timer = Timer::factory()
            ->for($taskType, 'taskType')
            ->completed(2.0)
            ->create(['agent_id' => $agent->id]);

        $this->patch("/timers/{$timer->id}/notes", [
            'notes' => 'Too late.',
        ])->assertStatus(422);

        $this->assertNull($timer->fresh()->notes);
    }

    public function test_the_timer_window_shows_the_active_timer(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create(['slug' => 'timer-window-agent']);
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post('/timer-window-agent/timers', ['task_type_id' => $taskType->id]);
        $timer = Timer::first();

        $this->get('/timer-window-agent/timer-window')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('AgentTimerWindow')
                ->where('agent.slug', 'timer-window-agent')
                ->where('activeTimer.id', $timer->id)
                ->where('activeTimer.is_running', true)
                ->where('accent', $brand->color),
            );
    }

    public function test_the_timer_window_shows_nothing_without_an_active_timer(): void
    {
        $brand = Brand::factory()->create();
        Agent::factory()->forBrand($brand->id)->create(['slug' => 'idle-agent']);

        $this->get('/idle-agent/timer-window')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('AgentTimerWindow')
                ->where('activeTimer', null),
            );
    }

    public function test_timer_actions_sent_from_the_window_stay_in_the_window(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $timer = Timer::first();

        $this->post("/timers/{$timer->id}/pause", [], ['X-Timer-Window' => 'true'])
            ->assertRedirect("/{$agent->slug}/timer-window");

        $this->post("/timers/{$timer->id}/resume", [], ['X-Timer-Window' => 'true'])
            ->assertRedirect("/{$agent->slug}/timer-window");

        $this->post("/timers/{$timer->id}/pause", [], ['X-Timer-Window' => 'true'])
            ->assertRedirect("/{$agent->slug}/timer-window");

        $this->post("/timers/{$timer->id}/park", [], ['X-Timer-Window' => 'true'])
            ->assertRedirect("/{$agent->slug}/timer-window");
    }

    public function test_completing_from_the_window_redirects_back_with_the_summary(): void
    {
        Carbon::setTestNow('2026-05-23 08:00:00');

        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $timer = Timer::first();

        Carbon::setTestNow('2026-05-23 09:30:00');

        $this->post("/timers/{$timer->id}/complete", [], ['X-Timer-Window' => 'true'])
            ->assertRedirect("/{$agent->slug}/timer-window")
            ->assertSessionHas('completedHours', 1.5);
    }

    public function test_a_parked_task_hides_its_checklist_but_keeps_it(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $timer = Timer::first();
        AgentTask::factory()->create([
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
        ]);

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 1));

        $this->post("/timers/{$timer->id}/pause");
        $this->post("/timers/{$timer->id}/park");

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 0));

        $this->assertSame(1, $timer->tasks()->count());

        $this->post("/timers/{$timer->id}/unpark");

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 1));
    }

    public function test_parking_a_task_takes_the_pending_list_with_it(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $taskType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $taskType->id]);
        $timer = Timer::first();

        // A list pasted while no timer is running stays pending; parking the
        // task takes it along so the checklist hides from the page.
        $pending = AgentTask::factory()->create([
            'agent_id' => $agent->id,
            'timer_id' => null,
        ]);

        $this->post("/timers/{$timer->id}/pause");
        $this->post("/timers/{$timer->id}/park");

        $this->assertSame($timer->id, $pending->fresh()->timer_id);

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 0));

        $this->post("/timers/{$timer->id}/unpark");

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 1));
    }

    public function test_a_completed_task_hides_its_checklist_but_keeps_it(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $timer = Timer::factory()->create(['agent_id' => $agent->id]);
        AgentTask::factory()->create([
            'timer_id' => $timer->id,
            'agent_id' => $agent->id,
        ]);

        $this->post("/timers/{$timer->id}/complete");

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 0));

        $this->assertSame(1, $timer->tasks()->count());
    }

    public function test_each_task_keeps_its_own_checklist(): void
    {
        $brand = Brand::factory()->create();
        $agent = Agent::factory()->forBrand($brand->id)->create();
        $firstType = TaskType::factory()->create(['brand_id' => $brand->id]);
        $secondType = TaskType::factory()->create(['brand_id' => $brand->id]);

        $this->post("/{$agent->slug}/timers", ['task_type_id' => $firstType->id]);
        $first = Timer::first();
        AgentTask::factory()->create([
            'timer_id' => $first->id,
            'agent_id' => $agent->id,
            'body' => 'Only for the first task',
        ]);

        $this->post("/timers/{$first->id}/pause");
        $this->post("/timers/{$first->id}/park");
        $this->post("/{$agent->slug}/timers", ['task_type_id' => $secondType->id]);

        $this->get("/{$agent->slug}")
            ->assertInertia(fn ($page) => $page->has('tasks', 0));

        $this->assertSame(1, $first->tasks()->count());
    }
}
