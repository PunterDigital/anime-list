<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Sentry\Severity;

use function Sentry\captureMessage;

/** The one place that changes who is an admin (card 7162): `is_admin` can't be filled from a form. */
class AdminAccess
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function grant(User $user): void
    {
        if (! $user->is_admin) {
            $user->forceFill(['is_admin' => true])->save();
            $this->tell('granted', $user);
        }
    }

    /** False when this is the last admin: then nobody could open the admin pages any more. */
    public function revoke(User $user): bool
    {
        if (! $user->is_admin) {
            return true;
        }

        $done = DB::transaction(function () use ($user): bool {
            // Locked, so two admins can't take it away from each other at the same moment.
            $admins = User::query()->where('is_admin', true)->orderBy('id')->lockForUpdate()->pluck('id');

            if ($admins->diff([$user->id])->isEmpty()) {
                return false;
            }

            return $user->forceFill(['is_admin' => false])->save();
        });

        if ($done) {
            $this->tell('revoked', $user);
        }

        return $done;
    }

    /** In the audit trail, and as a message in Sentry: this should never come as a surprise (card 7113). */
    private function tell(string $what, User $user): void
    {
        $this->audit->admin("admin-access.{$what}", "user:{$user->id}", app()->runningInConsole() ? ['from' => 'command line'] : []);
        captureMessage("Admin access {$what} for account {$user->id}", Severity::warning());
    }
}
