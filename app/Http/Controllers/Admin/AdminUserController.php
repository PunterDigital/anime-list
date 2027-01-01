<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountDeletionScheduled;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AdminAccess;
use App\Support\MailDelivery;
use App\Support\SiteUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AdminUserController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $query = $this->term($request);

        if ($query === '') {
            return response()->json(['data' => []]);
        }

        $users = User::query()
            ->select(['id', 'name', 'username', 'avatar_url'])
            ->where(function ($q) use ($query) {
                $q->where('username', 'like', "%{$query}%")
                    ->orWhere('name', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%");
            })
            ->orderBy('username')
            ->limit(10)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'avatar_url' => $user->avatar_url,
            ]);

        return response()->json(['data' => $users]);
    }

    public function index(Request $request): Response
    {
        $query = User::query()
            ->select(['id', 'name', 'username', 'email', 'avatar_url', 'is_admin', 'list_is_public', 'created_at'])
            ->withCount('animeList as anime_count');

        if ($search = $this->term($request)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            });
        }

        $paginator = $query->latest()->paginate(20)->withQueryString()->through(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'is_admin' => $user->is_admin,
            'list_is_public' => $user->list_is_public,
            'created_at' => $user->created_at->toIso8601String(),
            'anime_count' => $user->anime_count,
        ]);

        return Inertia::render('Admin/UsersPage', [
            'users' => [
                'data' => $paginator->items(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'links' => [
                    'first' => $paginator->url(1),
                    'last' => $paginator->url($paginator->lastPage()),
                    'prev' => $paginator->previousPageUrl(),
                    'next' => $paginator->nextPageUrl(),
                ],
            ],
            'filters' => [
                'search' => $search ?: null,
            ],
        ]);
    }

    /** In a header and not in the address: it is often somebody's email (card 7164). */
    private function term(Request $request): string
    {
        return trim(rawurldecode((string) $request->header('X-Search')));
    }

    /** The route asks for a recently confirmed password (card 7162). */
    public function toggleAdmin(Request $request, User $user, AdminAccess $access): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('status', 'error')->with('message', 'You cannot change your own admin access.');
        }

        if (! $user->is_admin) {
            $access->grant($user);

            return back()->with('message', "Admin access granted for {$user->name}.");
        }

        if (! $access->revoke($user)) {
            return back()->with('status', 'error')->with('message', "{$user->name} is the last admin.");
        }

        return back()->with('message', "Admin access revoked for {$user->name}.");
    }

    /** Closes the account now, and `accounts:erase-closed` erases it after 14 days (card 6933). */
    public function destroy(Request $request, User $user, AccountDeletionService $accounts): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('status', 'error')->with('message', 'You cannot delete your own account.');
        }

        $accounts->close($user, byAdmin: true);
        $erasedOn = $accounts->erasedOn($user)->format('F j, Y');
        $done = "{$user->name}'s account is closed, and everything in it is erased on {$erasedOn}.";

        if (! $this->tell($user, $erasedOn)) {
            return back()->with('status', 'error')->with('message', "{$done} The email to {$user->email} could not be sent: tell them yourself.");
        }

        return back()->with('message', "{$done} We've emailed them about it.");
    }

    /** The account is closed either way: a mail service that is down must not undo that. */
    private function tell(User $user, string $erasedOn): bool
    {
        if (! MailDelivery::isSetUp()) {
            return false;
        }

        try {
            Mail::to($user->email)->send(new AccountDeletionScheduled($user->username, $erasedOn, SiteUrl::route('login')));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
