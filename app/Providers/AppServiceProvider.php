<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Observers\TaskAssigneeCalendarObserver;
use App\Observers\TaskCalendarObserver;
use App\Policies\CalendarEventPolicy;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            DevCommands::register('php -d upload_max_filesize=5M -d post_max_size=8M artisan serve', 'server');
        }

        Gate::policy(CalendarEvent::class, CalendarEventPolicy::class);
        Task::observe(TaskCalendarObserver::class);
        TaskAssignee::observe(TaskAssigneeCalendarObserver::class);

        View::composer('layouts.dashboard', function (ViewContract $view): void {
            $user = auth()->user();
            $branches = collect();

            if ($user?->isSuperAdmin()) {
                $branches = Branch::query()
                    ->orderByDesc('is_active')
                    ->orderBy('code')
                    ->orderBy('id')
                    ->get(['id', 'name', 'is_active']);
            } elseif ($user?->isBranchAdmin() && $user->branch_id !== null) {
                $branches = Branch::query()
                    ->whereKey($user->branch_id)
                    ->get(['id', 'name', 'is_active']);
            }

            $view->with('navigationBranches', $branches);
        });
    }
}
