<?php

use App\Http\Controllers\Admin\ActiveWorkController;
use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\Admin\TaskTypeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\PublicTimerController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('admin')->group(function () {
        Route::get('active-work', [ActiveWorkController::class, 'index'])->name('active-work.index');
        Route::patch('active-work/{timer:id}', [ActiveWorkController::class, 'update'])->name('active-work.update');
        Route::get('reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportsController::class, 'export'])->name('reports.export');
        Route::patch('reports/{timer:id}', [ReportsController::class, 'update'])->name('reports.update');
        Route::delete('reports/{timer:id}', [ReportsController::class, 'destroy'])->name('reports.destroy');
        Route::get('stats', [StatsController::class, 'index'])->name('stats.index');

        Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
        Route::post('brands', [BrandController::class, 'store'])->name('brands.store');
        Route::patch('brands/{brand:id}', [BrandController::class, 'update'])->name('brands.update');
        Route::delete('brands/{brand:id}', [BrandController::class, 'destroy'])->name('brands.destroy');

        Route::get('agents', [AgentController::class, 'index'])->name('agents.index');
        Route::post('agents', [AgentController::class, 'store'])->name('agents.store');
        Route::patch('agents/{agent:id}', [AgentController::class, 'update'])->name('agents.update');
        Route::delete('agents/{agent:id}', [AgentController::class, 'destroy'])->name('agents.destroy');

        Route::get('task-types', [TaskTypeController::class, 'index'])->name('task-types.index');
        Route::post('task-types', [TaskTypeController::class, 'store'])->name('task-types.store');
        Route::patch('task-types/reorder', [TaskTypeController::class, 'reorder'])->name('task-types.reorder');
        Route::patch('task-types/{taskType:id}', [TaskTypeController::class, 'update'])->whereNumber('taskType')->name('task-types.update');
        Route::delete('task-types/{taskType:id}', [TaskTypeController::class, 'destroy'])->whereNumber('taskType')->name('task-types.destroy');
        Route::delete('task-types/{taskType:id}/images/{image:id}', [TaskTypeController::class, 'destroyImage'])->whereNumber(['taskType', 'image'])->name('task-types.images.destroy');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::patch('users/{user:id}', [UserController::class, 'update'])->name('users.update');
        Route::put('users/{user:id}/password', [UserController::class, 'updatePassword'])->name('users.update-password');
        Route::delete('users/{user:id}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});

require __DIR__.'/settings.php';

Route::post('timers/{timer}/pause', [PublicTimerController::class, 'pause'])->name('agent.timer.pause');
Route::post('timers/{timer}/resume', [PublicTimerController::class, 'resume'])->name('agent.timer.resume');
Route::post('timers/{timer}/park', [PublicTimerController::class, 'park'])->name('agent.timer.park');
Route::post('timers/{timer}/unpark', [PublicTimerController::class, 'unpark'])->name('agent.timer.unpark');
Route::post('timers/{timer}/complete', [PublicTimerController::class, 'complete'])->name('agent.timer.complete');
Route::patch('timers/{timer}/notes', [PublicTimerController::class, 'updateNotes'])->name('agent.timer.notes');
Route::post('{agent}/timers', [PublicTimerController::class, 'start'])->name('agent.timer.start');
Route::post('{agent}/tasks', [PublicTimerController::class, 'storeTasks'])->name('agent.tasks.store');
Route::delete('{agent}/tasks', [PublicTimerController::class, 'clearTasks'])->name('agent.tasks.clear');
Route::get('{agent}/tasks-window', [PublicTimerController::class, 'tasksWindow'])->name('agent.tasks.window');
Route::get('{agent}/timer-window', [PublicTimerController::class, 'timerWindow'])->name('agent.timer.window');
Route::patch('tasks/{task}', [PublicTimerController::class, 'updateTask'])->name('agent.tasks.update');
Route::delete('tasks/{task}', [PublicTimerController::class, 'destroyTask'])->name('agent.tasks.destroy');
Route::get('{agent}', [PublicTimerController::class, 'show'])->name('agent.timer');
