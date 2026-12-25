<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PagesResults;
use App\Http\Controllers\Controller;
use App\Http\Resources\PersonResource;
use App\Models\Person;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Voice actors and their roles (card 7045). */
class PersonController extends Controller
{
    use PagesResults;

    public function index(Request $request): JsonResponse
    {
        $request->validate($this->pageRules() + ['search' => ['nullable', 'string', 'max:200']]);

        $search = trim((string) $request->string('search'));

        $page = Person::query()
            ->where('role_count', '>', 0)
            ->when($search !== '', fn ($q) => $q->searchName($search))
            ->orderByDesc('role_count')
            ->orderBy('name_full')
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return response()->json($this->pageOf($page, array_map(
            fn (Person $person): array => $this->person($person, $person->role_count, $request),
            $page->items(),
        )));
    }

    public function show(Request $request, Person $person): JsonResponse
    {
        $request->validate($this->pageRules());

        $page = $person->listableRoles()
            ->orderByDesc('character_voice_actor.id')
            ->paginate($this->perPage($request));

        return response()->json([
            'person' => $this->person($person, $page->total(), $request),
            'roles' => $this->pageOf($page, array_map(Person::roleFields(...), $page->items())),
        ]);
    }

    /** @return array<string, mixed> */
    private function person(Person $person, int $roles, Request $request): array
    {
        return [...(new PersonResource($person))->resolve($request), 'role_count' => $roles];
    }
}
