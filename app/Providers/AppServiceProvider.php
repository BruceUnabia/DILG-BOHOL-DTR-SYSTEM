<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\AccessCodeRequest;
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
            && (! $user->isWorkplaceReviewer() || $user->workplace_id !== null));
        Gate::define('hr', fn (User $user): bool => $user->is_active && $user->isHumanResources());
        Gate::define('cluster-users', fn (User $user): bool => $user->isClusterHead() && $user->can('admin'));
        Gate::define('review-access-codes', fn (User $user): bool => $user->is_active
            && ($user->isHumanResources() || ($user->isClusterHead() && $user->workplace_id !== null)));
        Gate::define('monitor-attendance', fn (User $user): bool => $user->is_active
            && in_array($user->role, [UserRole::HumanResources, UserRole::ProvincialDirector], true));
        Gate::define('office-operations', fn (User $user): bool => $user->is_active
            && ($user->isHumanResources() || ($user->isWorkplaceReviewer() && $user->workplace_id !== null)));
        Gate::define('review-attendance-requests', fn (User $user): bool => $user->is_active
            && ($user->isHumanResources() || ($user->isWorkplaceReviewer() && $user->workplace_id !== null)));
        Gate::define('view-office-records', fn (User $user): bool => $user->can('admin') && ! $user->isClusterHead());

        Gate::define('view-account-picture', function (User $viewer, User $subject): bool {
            if (! $viewer->is_active || $viewer->is($subject)) {
                return $viewer->is_active;
            }
            if (! $viewer->hasVerifiedEmail() || ! $viewer->can('admin')) {
                return false;
            }
            if ($viewer->isClusterHead()) {
                return match ($subject->role) {
                    UserRole::FieldOfficer => $viewer->canAccessWorkplace($subject->employee?->default_workplace_id),
                    UserRole::Employee => AccessCodeRequest::query()->forReviewer($viewer)
                        ->where('user_id', $subject->id)->where('employee_id', $subject->employee?->id)->exists(),
                    default => false,
                };
            }

            return $viewer->canAccessWorkplace($subject->role->recordsAttendance()
                ? $subject->employee?->default_workplace_id
                : $subject->workplace_id);
        });

        Gate::define('employee', fn (User $user): bool => $user->is_active
            && $user->role->recordsAttendance()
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
