<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\TaskType;
use App\Models\Timer;
use App\Models\TimerSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_task_types_routes(): void
    {
        $this->get('/admin/task-types')->assertRedirect(route('login'));
    }

    public function test_admin_can_list_task_types(): void
    {
        $user = User::factory()->create();
        TaskType::factory()->count(3)->create();

        $this->actingAs($user)
            ->get('/admin/task-types')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/TaskTypes')
                ->has('taskTypes', 3)
                ->has('brands'),
            );
    }

    public function test_admin_can_create_a_task_type(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'name' => 'Development',
                'brand_id' => $brand->id,
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertDatabaseHas('task_types', [
            'name' => 'Development',
            'brand_id' => $brand->id,
        ]);
    }

    public function test_task_type_keywords_are_normalized_when_saved(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'name' => 'Support',
                'brand_id' => $brand->id,
                'keywords' => ['  Live chat ', '', 'live chat', 'Tickets'],
            ])
            ->assertRedirect('/admin/task-types');

        $taskType = TaskType::query()->where('name', 'Support')->firstOrFail();

        $this->assertSame(['Live chat', 'Tickets'], $taskType->keywords);

        $this->actingAs($user)
            ->get('/admin/task-types')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('taskTypes.0.keywords', ['Live chat', 'Tickets']),
            );
    }

    public function test_task_type_keywords_can_be_updated_and_cleared(): void
    {
        $user = User::factory()->create();
        $taskType = TaskType::factory()->create(['keywords' => ['Old term']]);

        $this->actingAs($user)
            ->patch("/admin/task-types/{$taskType->id}", [
                'name' => $taskType->name,
                'brand_id' => $taskType->brand_id,
                'keywords' => ['New term'],
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertSame(['New term'], $taskType->fresh()->keywords);

        $this->actingAs($user)
            ->patch("/admin/task-types/{$taskType->id}", [
                'name' => $taskType->name,
                'brand_id' => $taskType->brand_id,
                'keywords' => [],
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertNull($taskType->fresh()->keywords);
    }

    public function test_agent_notes_can_be_enabled_when_creating_a_task_type(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'name' => 'Development',
                'brand_id' => $brand->id,
                'agent_notes_enabled' => true,
            ])
            ->assertRedirect('/admin/task-types');

        $taskType = TaskType::query()->where('name', 'Development')->firstOrFail();

        $this->assertTrue($taskType->agent_notes_enabled);

        $this->actingAs($user)
            ->get('/admin/task-types')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('taskTypes.0.agent_notes_enabled', true),
            );
    }

    public function test_agent_notes_can_be_toggled_when_updating_a_task_type(): void
    {
        $user = User::factory()->create();
        $taskType = TaskType::factory()->create(['agent_notes_enabled' => true]);

        // The modal always sends the checkbox, so an absent key also means off.
        $this->actingAs($user)
            ->patch("/admin/task-types/{$taskType->id}", [
                'name' => $taskType->name,
                'brand_id' => $taskType->brand_id,
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertFalse($taskType->fresh()->agent_notes_enabled);

        $this->actingAs($user)
            ->patch("/admin/task-types/{$taskType->id}", [
                'name' => $taskType->name,
                'brand_id' => $taskType->brand_id,
                'agent_notes_enabled' => true,
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertTrue($taskType->fresh()->agent_notes_enabled);
    }

    public function test_task_type_name_is_unique_per_brand(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();
        TaskType::factory()->create(['name' => 'QA', 'brand_id' => $brand->id]);

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'name' => 'QA',
                'brand_id' => $brand->id,
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_task_type_name_can_repeat_across_brands(): void
    {
        $user = User::factory()->create();
        $brandA = Brand::factory()->create();
        $brandB = Brand::factory()->create();
        TaskType::factory()->create(['name' => 'QA', 'brand_id' => $brandA->id]);

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'name' => 'QA',
                'brand_id' => $brandB->id,
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertDatabaseHas('task_types', [
            'name' => 'QA',
            'brand_id' => $brandB->id,
        ]);
    }

    public function test_deleting_a_task_type_requires_the_admins_password(): void
    {
        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}")
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('task_types', ['id' => $taskType->id]);
    }

    public function test_deleting_a_task_type_rejects_the_wrong_password(): void
    {
        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}", ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('task_types', ['id' => $taskType->id]);
    }

    public function test_admin_can_delete_a_task_type_with_the_correct_password(): void
    {
        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}", ['password' => 'password'])
            ->assertRedirect('/admin/task-types');

        $this->assertDatabaseMissing('task_types', ['id' => $taskType->id]);
    }

    public function test_deleting_a_task_type_cascades_its_timers_and_sessions(): void
    {
        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();
        $timer = Timer::factory()->for($taskType, 'taskType')->completed(2.0)->create();
        TimerSession::factory()->for($timer)->create();

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}", ['password' => 'password'])
            ->assertRedirect('/admin/task-types');

        $this->assertDatabaseMissing('timers', ['id' => $timer->id]);
        $this->assertDatabaseMissing('timer_sessions', ['timer_id' => $timer->id]);
    }

    public function test_new_task_types_are_appended_to_the_end_of_their_brand(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();
        TaskType::factory()->create(['brand_id' => $brand->id, 'position' => 3]);

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'brand_id' => $brand->id,
                'name' => 'Fresh task',
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertDatabaseHas('task_types', [
            'name' => 'Fresh task',
            'position' => 4,
        ]);
    }

    public function test_admin_can_reorder_task_types(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();
        [$first, $second, $third] = TaskType::factory()
            ->count(3)
            ->for($brand)
            ->sequence(
                ['position' => 1],
                ['position' => 2],
                ['position' => 3],
            )
            ->create();

        $this->actingAs($user)
            ->patch('/admin/task-types/reorder', [
                'ids' => [$third->id, $first->id, $second->id],
            ])
            ->assertRedirect('/admin/task-types');

        $this->assertEquals(1, $third->refresh()->position);
        $this->assertEquals(2, $first->refresh()->position);
        $this->assertEquals(3, $second->refresh()->position);
    }

    public function test_reordering_rejects_unknown_task_types(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/admin/task-types/reorder', ['ids' => [99999]])
            ->assertSessionHasErrors('ids.0');
    }

    public function test_instructions_are_sanitized_when_saved(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'brand_id' => $brand->id,
                'name' => 'With instructions',
                'instructions' => '<h2>Steps</h2><p onclick="alert(1)">Open <strong>Figma</strong></p>'
                    .'<script>alert(1)</script><a href="javascript:alert(1)">bad</a>'
                    .'<a href="https://example.com">good</a><span>plain</span>',
            ])
            ->assertRedirect('/admin/task-types');

        $instructions = TaskType::where('name', 'With instructions')->firstOrFail()->instructions;

        $this->assertStringContainsString('<h2>Steps</h2>', $instructions);
        $this->assertStringContainsString('<strong>Figma</strong>', $instructions);
        $this->assertStringContainsString('href="https://example.com"', $instructions);
        $this->assertStringContainsString('rel="noopener noreferrer"', $instructions);
        $this->assertStringContainsString('plain', $instructions);
        $this->assertStringNotContainsString('<script', $instructions);
        $this->assertStringNotContainsString('javascript:', $instructions);
        $this->assertStringNotContainsString('onclick', $instructions);
        $this->assertStringNotContainsString('<span', $instructions);
    }

    public function test_admin_can_upload_reference_images_for_a_task_type(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $brand = Brand::factory()->create();

        $this->actingAs($user)
            ->post('/admin/task-types', [
                'brand_id' => $brand->id,
                'name' => 'With screenshot',
                'images' => [UploadedFile::fake()->image('mock-up.png')],
            ])
            ->assertRedirect('/admin/task-types');

        $image = TaskType::where('name', 'With screenshot')->firstOrFail()->images()->firstOrFail();

        $this->assertSame('mock-up.png', $image->name);
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_admin_can_delete_a_reference_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();
        Storage::disk('public')->put('task-types/old.png', 'contents');
        $image = $taskType->images()->create([
            'path' => 'task-types/old.png',
            'name' => 'old.png',
            'position' => 1,
        ]);

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}/images/{$image->id}")
            ->assertRedirect('/admin/task-types');

        $this->assertDatabaseMissing('task_type_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing('task-types/old.png');
    }

    public function test_an_image_from_another_task_type_cannot_be_deleted(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();
        $otherTaskType = TaskType::factory()->create();
        $image = $otherTaskType->images()->create([
            'path' => 'task-types/other.png',
            'name' => 'other.png',
            'position' => 1,
        ]);

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}/images/{$image->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('task_type_images', ['id' => $image->id]);
    }

    public function test_deleting_a_task_type_removes_its_image_files(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $taskType = TaskType::factory()->create();
        Storage::disk('public')->put('task-types/legacy.png', 'contents');
        $taskType->images()->create([
            'path' => 'task-types/legacy.png',
            'name' => 'legacy.png',
            'position' => 1,
        ]);

        $this->actingAs($user)
            ->delete("/admin/task-types/{$taskType->id}", ['password' => 'password'])
            ->assertRedirect('/admin/task-types');

        Storage::disk('public')->assertMissing('task-types/legacy.png');
        $this->assertDatabaseMissing('task_type_images', ['task_type_id' => $taskType->id]);
    }

    public function test_the_edit_modal_can_spoof_patch_with_files(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $taskType = TaskType::factory()->create(['name' => 'Legacy name']);

        // Same shape the modal sends: multipart body with _method=patch, the
        // rich text HTML and an images[] array.
        $this->actingAs($user)
            ->post("/admin/task-types/{$taskType->id}", [
                '_method' => 'patch',
                'brand_id' => $taskType->brand_id,
                'name' => 'Renamed by modal',
                'instructions' => '<p>Follow the <strong>guide</strong></p>',
                'images' => [UploadedFile::fake()->image('guide.png')],
            ])
            ->assertRedirect('/admin/task-types');

        $taskType->refresh();

        $this->assertSame('Renamed by modal', $taskType->name);
        $this->assertSame('<p>Follow the <strong>guide</strong></p>', $taskType->instructions);
        $this->assertCount(1, $taskType->images);
        Storage::disk('public')->assertExists($taskType->images->first()->path);
    }
}
