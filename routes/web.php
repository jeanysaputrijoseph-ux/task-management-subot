<?php

use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SsoProjectBController;
use App\Http\Controllers\TaskAssigneeController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard-super-admin');
Route::redirect('/dashboard', '/dashboard-super-admin')->name('dashboard.legacy');

Route::post('/schedule/google/webhook', [GoogleCalendarController::class, 'webhook'])
    ->name('schedule.google.webhook');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});

Route::get('/sso/callback', [SsoProjectBController::class, 'callback'])
    ->middleware('throttle:10,1')
    ->name('sso.project-b.callback');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard-super-admin', DashboardController::class)->name('dashboard');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileController::class, 'updatePhoto'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyPhoto'])->name('profile.avatar.destroy');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/audit-trail', [AuditTrailController::class, 'index'])->name('audit-trail.index');
    Route::get('/audit-trail/export', [AuditTrailController::class, 'export'])->name('audit-trail.export');
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportsController::class, 'export'])->name('reports.export');
    Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule.index');
    Route::get('/schedule/participants', [ScheduleController::class, 'participants'])->name('schedule.participants.index');
    Route::get('/schedule/creators', [ScheduleController::class, 'creators'])->name('schedule.creators.index');
    Route::get('/schedule/events', [CalendarEventController::class, 'index'])->name('schedule.events.index');
    Route::post('/schedule/events', [CalendarEventController::class, 'store'])->name('schedule.events.store');
    Route::put('/schedule/events/{calendarEvent}', [CalendarEventController::class, 'update'])->name('schedule.events.update');
    Route::delete('/schedule/events/{calendarEvent}', [CalendarEventController::class, 'destroy'])->name('schedule.events.destroy');
    Route::get('/schedule/google/connect', [GoogleCalendarController::class, 'connect'])->name('schedule.google.connect');
    Route::get('/schedule/google/callback', [GoogleCalendarController::class, 'callback'])->name('schedule.google.callback');
    Route::delete('/schedule/google/disconnect', [GoogleCalendarController::class, 'disconnect'])->name('schedule.google.disconnect');
    Route::post('/schedule/google/sync', [GoogleCalendarController::class, 'sync'])->name('schedule.google.sync');
    Route::put('/reports/assignments/{assignment}/deadline', [TaskAssigneeController::class, 'updateDeadline'])->name('reports.assignments.deadline');
    Route::post('/reports/assignments/{assignment}/reassign', [TaskAssigneeController::class, 'reassign'])->name('reports.assignments.reassign');
    Route::post('/reports/assignments/{assignment}/cancel', [TaskAssigneeController::class, 'cancel'])->name('reports.assignments.cancel');
    Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
    Route::get('/branches/create', [BranchController::class, 'create'])->name('branches.create');
    Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    Route::patch('/branches/{branch}/status', [BranchController::class, 'updateStatus'])->name('branches.status');
    Route::get('/branches/{branch}/schedule', [ScheduleController::class, 'branch'])->name('branches.schedule');
    Route::get('/branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
    Route::prefix('branches/{branch}')->name('branches.')->scopeBindings()->group(function () {
        Route::get('/divisions/create', [DivisionController::class, 'create'])->name('divisions.create');
        Route::post('/divisions', [DivisionController::class, 'store'])->name('divisions.store');
        Route::get('/divisions/{division}/edit', [DivisionController::class, 'edit'])->name('divisions.edit');
        Route::put('/divisions/{division}', [DivisionController::class, 'update'])->name('divisions.update');
        Route::patch('/divisions/{division}/status', [DivisionController::class, 'updateStatus'])->name('divisions.status');
    });
    Route::get('/tasks/data', [TaskController::class, 'data'])->name('tasks.data');
    Route::get('/tasks/assignees', [TaskController::class, 'assignees'])->name('tasks.assignees');
    Route::post('/tasks/statuses', [TaskController::class, 'storeStatus'])->name('tasks.statuses.store');
    Route::put('/tasks/statuses/{status}', [TaskController::class, 'updateStatusDefinition'])->name('tasks.statuses.update');
    Route::delete('/tasks/statuses/{status}', [TaskController::class, 'destroyStatus'])->name('tasks.statuses.destroy');
    Route::get('/tasks/export', [TaskController::class, 'export'])->name('tasks.export');
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::patch('/tasks/{task}/status', [TaskController::class, 'updateStatus'])->name('tasks.status');
    Route::post('/tasks/{task}/comments', [TaskController::class, 'storeComment'])->name('tasks.comments.store');
    Route::patch('/tasks/{task}/comments/{comment}', [TaskController::class, 'updateComment'])->name('tasks.comments.update');
    Route::delete('/tasks/{task}/comments/{comment}', [TaskController::class, 'destroyComment'])->name('tasks.comments.destroy');
    Route::get('/tasks/{task}/attachments/{attachment}', [TaskController::class, 'downloadAttachment'])->name('tasks.attachments.download');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
});
