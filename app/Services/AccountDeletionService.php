<?php

namespace App\Services;

use App\Models\User;
use App\Support\ConnectedApps;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * People deleting their own account (card 6697): it closes at once, can be brought back for
 * GRACE_DAYS by signing in, and is then erased by `accounts:erase-closed`.
 *
 * A closed account is soft-deleted, so the profile, the list, the rating, sign-in and the API
 * already treat it as gone, and it has `closed_at`.
 *
 * An account that an admin deletes (card 6933) goes the same way, with `closed_by_admin`: its
 * owner can't bring it back, and signing in only lets them download their data. Those deleted
 * before that card have no `closed_at`: nothing restores one, and only
 * `accounts:erase-old-deleted`, run by hand, erases them (card 7108).
 */
class AccountDeletionService
{
    public const GRACE_DAYS = 14;

    /** Card 7108 is about the accounts deleted before this day (UTC), and no others. */
    public const OLD_DELETED_BEFORE = '2026-12-25';

    /**
     * @param  string|null  $password  what the owner just typed, when they confirmed with it
     */
    public function close(User $user, ?string $password = null, bool $byAdmin = false): void
    {
        DB::transaction(function () use ($user, $password, $byAdmin) {
            $user->forceFill([
                'closed_at' => now(),
                'closed_by_admin' => $byAdmin,
                ...$this->endOtherSessions($user, $password),
            ])->save();
            // Nothing that had access has it again when the account comes back (card 7121).
            $user->tokens()->delete();
            ConnectedApps::disconnectAll($user);

            $user->delete();
        });

        // Its profile and list are in there while the list is public.
        Cache::forget('sitemap:xml');
    }

    /** A closed account that isn't due to be erased yet, whoever closed it. */
    public function findClosed(string $email): ?User
    {
        return $this->closed()->where('email', Str::lower($email))->first();
    }

    public function findClosedById(int $id): ?User
    {
        return $this->closed()->find($id);
    }

    public function isClosed(User $user): bool
    {
        return $user->trashed() && $user->closed_at !== null && $user->closed_at->gt($this->cutoff());
    }

    /**
     * @return User|null null when it is too late, or when an admin closed it
     */
    public function restore(int $id): ?User
    {
        // Locked, so the erase job and this can't both have it.
        $user = DB::transaction(function () use ($id) {
            $user = $this->closed()->where('closed_by_admin', false)->lockForUpdate()->find($id);
            $user?->forceFill(['closed_at' => null])->restore();

            return $user;
        });

        Cache::forget('sitemap:xml');

        return $user;
    }

    public function erasedOn(User $user): Carbon
    {
        return $user->closed_at->copy()->addDays(self::GRACE_DAYS);
    }

    /**
     * Ids of the accounts whose time is up.
     *
     * @return list<int>
     */
    public function due(): array
    {
        return User::onlyTrashed()
            ->whereNotNull('closed_at')
            ->where('closed_at', '<=', $this->cutoff())
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    /**
     * Erases one closed account for good. The foreign keys take the list, playlists, votes,
     * recommendations, roles and passkeys along; the rest has no foreign key and goes here.
     * Contact messages and blog posts stay, without their link to the account.
     */
    public function erase(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $user = User::onlyTrashed()
                ->whereNotNull('closed_at')
                ->where('closed_at', '<=', $this->cutoff())
                ->lockForUpdate()
                ->find($id);

            return $user !== null && $this->eraseEverythingOf($user);
        });
    }

    /**
     * The accounts an admin deleted before card 6933.
     *
     * @return Collection<int, User>
     */
    public function oldDeleted(): Collection
    {
        return $this->oldDeletedQuery()->withCount('animeList')->orderBy('id')->get();
    }

    /** Erases one of them, when it still is one: not closed by its owner and not brought back. */
    public function eraseOldDeleted(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $user = $this->oldDeletedQuery()->lockForUpdate()->find($id);

            return $user !== null && $this->eraseEverythingOf($user);
        });
    }

    /** Only inside a transaction that holds the account's row. */
    private function eraseEverythingOf(User $user): bool
    {
        $user->tokens()->delete();
        ConnectedApps::erase($user);
        DB::table('features')->where('scope', User::class.'|'.$user->id)->delete();
        DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();
        $this->deleteStoredSessions($user);

        if (! $user->forceDelete()) {
            throw new RuntimeException("Account {$user->id} could not be erased.");
        }

        return true;
    }

    /**
     * Bringing the account back must not sign an old browser in again. The new remember token
     * ends "Keep me signed in". A session is tied to the password's hash (AuthenticateSession),
     * so hashing the same password again ends those; after a passkey we don't have the
     * password, and only the sessions in the database can be ended.
     *
     * @return array<string, string>
     */
    private function endOtherSessions(User $user, ?string $password): array
    {
        $this->deleteStoredSessions($user);

        return [
            'remember_token' => Str::random(60),
            ...($password !== null ? ['password' => Hash::make($password)] : []),
        ];
    }

    private function deleteStoredSessions(User $user): void
    {
        if (Schema::hasTable(config('session.table'))) {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        }
    }

    private function closed()
    {
        return User::onlyTrashed()->whereNotNull('closed_at')->where('closed_at', '>', $this->cutoff());
    }

    private function oldDeletedQuery()
    {
        return User::onlyTrashed()
            ->whereNull('closed_at')
            ->where('closed_by_admin', false)
            ->where('deleted_at', '<', Carbon::parse(self::OLD_DELETED_BEFORE, 'UTC'));
    }

    private function cutoff(): Carbon
    {
        return now()->subDays(self::GRACE_DAYS);
    }
}
