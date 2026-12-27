<?php

namespace App\Concerns\Models;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait HasAttendanceReview
{
    /** @return list<RequestStatus> */
    private static function reviewableStatuses(UserRole $role, UserRole $reviewer): array
    {
        return $role->reviewableStatusesFor($reviewer);
    }

    /** @param Builder<static> $query */
    public function scopeAwaitingReviewBy(Builder $query, User $reviewer): void
    {
        if (! $reviewer->can('review-attendance-requests')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $requests) use ($reviewer) {
            foreach ([UserRole::Employee, UserRole::FieldOfficer, UserRole::Opd] as $role) {
                $statuses = self::reviewableStatuses($role, $reviewer->role);
                if ($statuses === []) {
                    continue;
                }

                $requests->orWhere(fn (Builder $group) => $group->whereIn('status', $statuses)
                    ->whereHas('employee', function (Builder $employees) use ($role, $reviewer) {
                        $employees->withinReviewAssignment($reviewer);
                        if ($reviewer->isHumanResources()) {
                            $employees->where(function (Builder $assigned) use ($role) {
                                $assigned->whereRelation('user', 'role', $role);
                                if ($role === UserRole::Employee) {
                                    $assigned->orWhereDoesntHave('user');
                                }
                            });
                        }
                    }));
            }
        });
    }
}
