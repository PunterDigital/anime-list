<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;

/**
 * The apps an account is connected to over MCP (card 7046): Settings lists them, and whatever
 * ends API tokens (a new password, a deleted account) ends these too.
 */
class ConnectedApps
{
    /** An access token is short-lived; the app gets a new one with its refresh token. */
    public const ACCESS_HOURS = 1;

    /** A connection that isn't used for this long ends. */
    public const UNUSED_DAYS = 60;

    /** Apps with this scope can only read (card 7145); Registrar::OAUTH_SCOPE is for reading and changing. */
    public const READ_SCOPE = 'mcp:read';

    public const LOCAL = 'an app on this computer';

    /**
     * @return list<array{id: string, name: string, host: string, read_only: bool, last_used_at: string|null}>
     */
    public static function for(User $user): array
    {
        return self::live($user)
            ->with('client')
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn ($token) => $token->client !== null)
            ->groupBy('client_id')
            ->map(fn (Collection $tokens) => [
                'id' => $tokens[0]->client_id,
                'name' => $tokens[0]->client->name,
                'host' => self::hosts($tokens[0]->client->redirect_uris),
                // Connected twice, it can do what either of them allows.
                'read_only' => $tokens->every(fn ($token) => ! $token->can(Registrar::OAUTH_SCOPE)),
                // A used connection gets a new token every hour, so this is at most an hour old.
                'last_used_at' => $tokens[0]->created_at?->toISOString(),
            ])
            ->values()
            ->all();
    }

    /** Where the app sends people back to: its name is only what it says about itself. */
    public static function host(string $redirectUri): string
    {
        $host = (string) parse_url($redirectUri, PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) ? self::LOCAL : $host;
    }

    /**
     * Every place the app can send people back to, this computer first (card 7147).
     *
     * @param  array<int, string>  $redirectUris
     */
    private static function hosts(array $redirectUris): string
    {
        return collect($redirectUris)
            ->map(fn (string $uri) => self::host($uri))
            ->filter()
            ->unique()
            ->sortBy(fn (string $host) => $host === self::LOCAL ? 0 : 1)
            ->implode(', ');
    }

    public static function disconnect(User $user, string $clientId): bool
    {
        $connected = self::live($user)->where('client_id', $clientId)->exists();
        self::revoke($user, $clientId);

        return $connected;
    }

    public static function disconnectAll(User $user): void
    {
        self::revoke($user);
    }

    /** For an account that is erased for good. */
    public static function erase(User $user): void
    {
        DB::transaction(function () use ($user) {
            Passport::refreshToken()->newQuery()->whereIn('access_token_id', self::tokens($user)->select('id'))->delete();
            Passport::authCode()->newQuery()->where('user_id', $user->id)->delete();
            self::tokens($user)->delete();
        });
    }

    private static function revoke(User $user, ?string $clientId = null): void
    {
        $ofClient = fn (Builder $query) => $query->when($clientId !== null, fn ($q) => $q->where('client_id', $clientId));

        DB::transaction(function () use ($user, $ofClient) {
            Passport::authCode()->newQuery()->where('user_id', $user->id)->tap($ofClient)->update(['revoked' => true]);
            Passport::refreshToken()->newQuery()
                ->whereIn('access_token_id', self::tokens($user)->tap($ofClient)->select('id'))
                ->update(['revoked' => true]);
            self::tokens($user)->tap($ofClient)->update(['revoked' => true]);
        });
    }

    /** Tokens that still work, or can still be renewed. Renewing one revokes it. */
    private static function live(User $user): Builder
    {
        return self::tokens($user)
            ->where('revoked', false)
            ->where(fn (Builder $q) => $q
                ->where('expires_at', '>', now())
                ->orWhereIn('id', Passport::refreshToken()->newQuery()
                    ->where('revoked', false)->where('expires_at', '>', now())->select('access_token_id')));
    }

    private static function tokens(User $user): Builder
    {
        return Passport::token()->newQuery()->where('user_id', $user->id);
    }
}
