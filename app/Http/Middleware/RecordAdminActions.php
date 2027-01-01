<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuditTrail;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Every change through the admin pages goes into the audit trail (card 7113), also one that was refused. */
class RecordAdminActions
{
    /** Small settings, worth reading back. Texts, addresses and passwords never go in. */
    private const INPUTS = ['shown', 'nsfw', 'status', 'batches', 'anilist_id', 'anime_id'];

    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe()) {
            $this->audit->admin($request->route()->getName() ?? 'admin', $this->subject($request), $this->details($request, $response));
        }

        return $response;
    }

    private function subject(Request $request): ?string
    {
        $parts = [];
        foreach ($request->route()->parameters() as $name => $value) {
            $parts[] = $value instanceof Model
                ? Str::kebab(class_basename($value)).':'.$value->getKey()
                : $name.':'.$value;
        }

        // These two name somebody in the form, not in the address.
        $username = $request->input('username');
        if (is_string($username) && ($id = User::where('username', $username)->value('id'))) {
            $parts[] = "user:{$id}";
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    /** @return array<string, mixed> */
    private function details(Request $request, Response $response): array
    {
        $refused = $request->hasSession()
            && array_intersect(['errors', 'error'], (array) $request->session()->get('_flash.new', [])) !== [];

        return [
            'result' => $response->getStatusCode(),
            ...($refused ? ['refused' => true] : []),
            ...array_filter(
                $request->only(self::INPUTS),
                fn (mixed $value): bool => is_bool($value) || is_int($value) || (is_string($value) && strlen($value) <= 40),
            ),
        ];
    }
}
