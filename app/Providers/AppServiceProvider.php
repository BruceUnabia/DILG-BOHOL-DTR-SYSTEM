<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
    }

    protected function configureAuthorization(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->is_active && $user->isAdmin()
            && (! $user->isOfficeAdmin() || $user->workplace_id !== null));
        Gate::define('hr', fn (User $user): bool => $user->is_active && $user->isHumanResources());
        Gate::define('monitor-attendance', fn (User $user): bool => $user->is_active
            && in_array($user->role, [UserRole::HumanResources, UserRole::ProvincialDirector], true));
        Gate::define('office-operations', fn (User $user): bool => $user->is_active
            && ($user->isHumanResources() || ($user->isOfficeAdmin() && $user->workplace_id !== null)));

        Gate::define('view-account-picture', fn (User $viewer, User $subject): bool => $viewer->is_active && (
            $viewer->id === $subject->id || ($viewer->hasVerifiedEmail() && $viewer->can('admin')
                && $viewer->canAccessWorkplace($subject->role === UserRole::Employee
                    ? $subject->employee?->default_workplace_id
                    : $subject->workplace_id))
        ));

        Gate::define('employee', fn (User $user): bool => $user->is_active
            && $user->role === UserRole::Employee
            && $user->employee !== null
            && $user->employee->is_active);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
