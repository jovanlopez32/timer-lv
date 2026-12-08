<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentTask;
use App\Models\Brand;
use App\Models\TaskType;
use App\Models\TaskTypeImage;
use App\Models\Timer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicTimerController extends Controller
{
    public function show(Agent $agent): Response
    {
        $agent->load(['brands' => fn ($q) => $q->orderBy('name')]);
        $brandIds = $agent->brands->pluck('id');

        $activeTimer = Timer::query()
            ->where('agent_id', $agent->id)
            ->active()
            ->with(['taskType.brand:id,name,color', 'taskType.images', 'sessions'])
            ->first();

        $parkedTimers = Timer::query()
            ->where('agent_id', $agent->id)
            ->parked()
            ->with(['taskType.brand:id,name,color', 'taskType.images', 'sessions'])
            ->orderBy('parked_at')
            ->get()
            ->map(fn (Timer $timer) => [
                'id' => $timer->id,
                'task_type' => $this->taskTypePayload($timer->taskType),
                'parked_at' => $timer->parked_at?->toIso8601String(),
                'elapsed_seconds' => $timer->elapsedSeconds(),
            ])
            ->all();

        $payload = null;

        if ($activeTimer) {
            $payload = [
                'id' => $activeTimer->id,
                'task_type_id' => $activeTimer->task_type_id,
                'task_type' => $this->taskTypePayload($activeTimer->taskType),
                'started_at' => $activeTimer->started_at->toIso8601String(),
                'elapsed_seconds' => $activeTimer->elapsedSeconds(),
                'is_running' => $activeTimer->currentSession() !== null,
                'notes' => $activeTimer->notes ?? '',
            ];
        }

        return Inertia::render('PublicTimer', [
            'agent' => [
                'id' => $agent->id,
                'name' => $agent->name,
                'slug' => $agent->slug,
                'brands' => $agent->brands->map(fn (Brand $brand) => [
                    'id' => $brand->id,
                    'name' => $brand->name,
                    'color' => $brand->color,
                ]),
            ],
            'taskTypes' => TaskType::query()
                ->whereIn('brand_id', $brandIds)
                ->with(['brand:id,name,color', 'images'])
                ->ordered()
                ->get(['id', 'name', 'brand_id', 'position', 'instructions', 'keywords', 'agent_notes_enabled'])
                ->map(fn (TaskType $taskType) => $this->taskTypePayload($taskType)),
            'activeTimer' => $payload,
            'parkedTimers' => $parkedTimers,
            // The checklist belongs to the task, so a parked or completed
            // timer keeps its list but the page does not show it. Lists made
            // before pressing start stay pending until a timer adopts them.
            'tasks' => $this->checklist($agent, $activeTimer)
                ->map(fn (AgentTask $task) => [
                    'id' => $task->id,
                    'timer_id' => $task->timer_id,
                    'body' => $task->body,
                    'notes' => $task->notes ?? '',
                    'completed' => $task->completed,
                ])
                ->all(),
        ]);
    }

    public function tasksWindow(Agent $agent): Response
    {
        $agent->load(['brands' => fn ($q) => $q->orderBy('name')]);

        $activeTimer = Timer::query()
            ->where('agent_id', $agent->id)
            ->active()
            ->with('taskType.brand:id,name,color')
            ->first();

        return Inertia::render('AgentTasksWindow', [
            'agent' => [
                'id' => $agent->id,
                'name' => $agent->name,
                'slug' => $agent->slug,
            ],
            // The window is a companion to the timer page, so it shows the
            // same list the page would: the active timer's checklist, or the
            // pending one while nothing runs.
            'tasks' => $this->checklist($agent, $activeTimer)
                ->map(fn (AgentTask $task) => [
                    'id' => $task->id,
                    'timer_id' => $task->timer_id,
                    'body' => $task->body,
                    'notes' => $task->notes ?? '',
                    'completed' => $task->completed,
                ])
                ->all(),
            'accent' => $activeTimer?->taskType?->brand?->color
                ?? $agent->brands->first()?->color,
        ]);
    }

    /**
     * Companion window for the timer page: a compact copy of the active
     * timer with the same controls. On the plain-http intranet the Document
     * PiP API does not exist, so this real window is what floats instead.
     */
    public function timerWindow(Agent $agent): Response
    {
        $agent->load(['brands' => fn ($q) => $q->orderBy('name')]);

        $activeTimer = Timer::query()
            ->where('agent_id', $agent->id)
            ->active()
            ->with(['taskType.brand:id,name,color', 'sessions'])
            ->first();

        return Inertia::render('AgentTimerWindow', [
            'agent' => [
                'id' => $agent->id,
                'name' => $agent->name,
                'slug' => $agent->slug,
            ],
            'activeTimer' => $activeTimer ? [
                'id' => $activeTimer->id,
                'task_type' => [
                    'id' => $activeTimer->taskType->id,
                    'name' => $activeTimer->taskType->name,
                ],
                'started_at' => $activeTimer->started_at->toIso8601String(),
                'elapsed_seconds' => $activeTimer->elapsedSeconds(),
                'is_running' => $activeTimer->currentSession() !== null,
            ] : null,
            'accent' => $activeTimer?->taskType?->brand?->color
                ?? $agent->brands->first()?->color,
        ]);
    }

    public function start(Request $request, Agent $agent): RedirectResponse
    {
        $brandIds = $agent->brands()->pluck('brands.id');

        $data = $request->validate([
            'task_type_id' => [
                'required',
                'integer',
                Rule::exists('task_types', 'id')
                    ->where(fn ($q) => $q->whereIn('brand_id', $brandIds)),
            ],
        ]);

        if (Timer::where('agent_id', $agent->id)->active()->exists()) {
            throw ValidationException::withMessages([
                'task_type_id' => 'This agent already has an active timer.',
            ]);
        }

        $timer = Timer::create([
            'agent_id' => $agent->id,
            'task_type_id' => $data['task_type_id'],
            'started_at' => now(),
            'completed' => false,
        ]);

        $timer->sessions()->create([
            'started_at' => now(),
        ]);

        // A list pasted while picking the task type belongs to the task that
        // just started.
        AgentTask::query()
            ->where('agent_id', $agent->id)
            ->whereNull('timer_id')
            ->update(['timer_id' => $timer->id]);

        return redirect()->route('agent.timer', $agent);
    }

    public function pause(Request $request, Timer $timer): RedirectResponse
    {
        abort_if($timer->completed, 422, 'Timer is already completed.');

        $session = $timer->currentSession();

        if ($session) {
            $session->update(['ended_at' => now()]);
        }

        return $this->timerRedirect($request, $timer);
    }

    public function resume(Request $request, Timer $timer): RedirectResponse
    {
        abort_if($timer->completed, 422, 'Timer is already completed.');

        if ($timer->currentSession()) {
            return $this->timerRedirect($request, $timer);
        }

        $timer->sessions()->create([
            'started_at' => now(),
        ]);

        return $this->timerRedirect($request, $timer);
    }

    public function park(Request $request, Timer $timer): RedirectResponse
    {
        abort_if($timer->completed, 422, 'Timer is already completed.');
        abort_if($timer->isParked(), 422, 'Timer is already parked.');

        if ($timer->currentSession() !== null) {
            throw ValidationException::withMessages([
                'timer' => 'Pause the timer before parking it.',
            ]);
        }

        $timer->update(['parked_at' => now()]);

        // The list on screen belongs to the task being parked, so it travels
        // with it and the checklist hides instead of lingering on the page.
        AgentTask::query()
            ->where('agent_id', $timer->agent_id)
            ->whereNull('timer_id')
            ->update(['timer_id' => $timer->id]);

        return $this->timerRedirect($request, $timer);
    }

    public function unpark(Timer $timer): RedirectResponse
    {
        abort_if($timer->completed, 422, 'Timer is already completed.');
        abort_if(! $timer->isParked(), 422, 'Timer is not parked.');

        $hasActive = Timer::query()
            ->where('agent_id', $timer->agent_id)
            ->active()
            ->exists();

        if ($hasActive) {
            throw ValidationException::withMessages([
                'timer' => 'Park the current active task before resuming another.',
            ]);
        }

        $timer->update(['parked_at' => null]);

        return redirect()->route('agent.timer', $timer->agent);
    }

    public function complete(Request $request, Timer $timer): RedirectResponse
    {
        abort_if($timer->completed, 422, 'Timer is already completed.');

        $session = $timer->currentSession();

        if ($session) {
            $session->update(['ended_at' => now()]);
        }

        $timer->load('sessions');

        $seconds = $timer->elapsedSeconds();
        $hours = round($seconds / 3600, 2);

        $timer->update([
            'ended_at' => now(),
            'decimal_hours' => $hours,
            'completed' => true,
        ]);

        return $this->timerRedirect($request, $timer)
            ->with('completedHours', $hours)
            ->with('completedSeconds', $seconds)
            ->with('completedTimerId', $timer->id);
    }

    /**
     * Free-form notes belong to the timer itself, but only task types the
     * admin opted in carry them: anything else never shows the panel, so
     * stray requests are refused instead of writing hidden data.
     */
    public function updateNotes(Request $request, Timer $timer): RedirectResponse
    {
        abort_if($timer->completed, 422, 'Timer is already completed.');
        abort_unless($timer->taskType->agent_notes_enabled, 403, 'This task type does not allow agent notes.');

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:20000'],
        ]);

        $timer->update(['notes' => $data['notes']]);

        return redirect()->route('agent.timer', $timer->agent);
    }

    public function storeTasks(Request $request, Agent $agent): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'string', 'max:1000'],
        ]);

        $timer = $this->activeTimer($agent);

        // Before starting, the list is stored as pending and the timer that
        // starts next takes it over.
        $position = $timer
            ? (int) $timer->tasks()->max('position')
            : (int) $agent->tasks()->whereNull('timer_id')->max('position');

        foreach ($data['items'] as $body) {
            $body = trim($body);

            if ($body === '') {
                continue;
            }

            AgentTask::create([
                'agent_id' => $agent->id,
                'timer_id' => $timer?->id,
                'body' => $body,
                'notes' => '',
                'position' => ++$position,
            ]);
        }

        return $this->tasksRedirect($request, $agent);
    }

    public function updateTask(Request $request, AgentTask $task): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['sometimes', 'string', 'max:1000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'completed' => ['sometimes', 'boolean'],
        ]);

        $task->update($data);

        return $this->tasksRedirect($request, $task->agent);
    }

    public function destroyTask(Request $request, AgentTask $task): RedirectResponse
    {
        $agent = $task->agent;
        $task->delete();

        return $this->tasksRedirect($request, $agent);
    }

    public function clearTasks(Request $request, Agent $agent): RedirectResponse
    {
        $timer = $this->activeTimer($agent);

        AgentTask::query()
            ->where('agent_id', $agent->id)
            ->where(function ($query) use ($timer): void {
                $query->whereNull('timer_id');

                if ($timer) {
                    $query->orWhere('timer_id', $timer->id);
                }
            })
            ->delete();

        return $this->tasksRedirect($request, $agent);
    }

    /**
     * Mutations sent from the floating timer window must land back on its
     * own page: the default redirect would drag the whole timer page into
     * the small window instead.
     */
    private function timerRedirect(Request $request, Timer $timer): RedirectResponse
    {
        if ($request->hasHeader('X-Timer-Window')) {
            return redirect()->route('agent.timer.window', $timer->agent);
        }

        return redirect()->route('agent.timer', $timer->agent);
    }

    /**
     * Mutations sent from the popped-out checklist window must land back on
     * its own page: the default redirect would drag the whole timer into
     * the small window instead.
     */
    private function tasksRedirect(Request $request, Agent $agent): RedirectResponse
    {
        if ($request->hasHeader('X-Tasks-Window')) {
            return redirect()->route('agent.tasks.window', $agent);
        }

        return redirect()->route('agent.timer', $agent);
    }

    /**
     * @return Collection<int, AgentTask>
     */
    private function checklist(Agent $agent, ?Timer $timer)
    {
        if ($timer) {
            return $timer->tasks()->get(['id', 'timer_id', 'body', 'notes', 'completed']);
        }

        return AgentTask::query()
            ->where('agent_id', $agent->id)
            ->whereNull('timer_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'timer_id', 'body', 'notes', 'completed']);
    }

    private function activeTimer(Agent $agent): ?Timer
    {
        return Timer::query()
            ->where('agent_id', $agent->id)
            ->active()
            ->first();
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     brand_id: int,
     *     brand: array{id: int, name: string, color: string},
     *     instructions: string|null,
     *     keywords: array<int, string>,
     *     agent_notes_enabled: bool,
     *     images: array<int, array{id: int, url: string, name: string}>
     * }
     */
    private function taskTypePayload(TaskType $taskType): array
    {
        return [
            'id' => $taskType->id,
            'name' => $taskType->name,
            'brand_id' => $taskType->brand_id,
            'brand' => [
                'id' => $taskType->brand->id,
                'name' => $taskType->brand->name,
                'color' => $taskType->brand->color,
            ],
            'instructions' => $taskType->instructions,
            'keywords' => $taskType->keywords ?? [],
            'agent_notes_enabled' => (bool) $taskType->agent_notes_enabled,
            'images' => $taskType->images->map(fn (TaskTypeImage $image) => [
                'id' => $image->id,
                'url' => $image->url(),
                'name' => $image->name,
            ])->all(),
        ];
    }
}
