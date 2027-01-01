<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Services\FeatureFlagService;
use App\Support\LastPage;
use App\Support\QueryText;
use App\Support\ShareTags;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PeopleController extends Controller
{
    public function __construct(
        private readonly FeatureFlagService $featureFlags,
    ) {}

    private function ensureFeatureEnabled(?Request $request = null): void
    {
        if (! $this->featureFlags->active('voice-actor-pages', $request?->user())) {
            abort(404);
        }
    }

    public function index(Request $request): Response
    {
        $this->ensureFeatureEnabled($request);

        $search = QueryText::from($request, 'search');

        // Card 5717: role_count (roles on listable anime) is stored and
        // refreshed hourly by people:refresh-role-counts; counting it here
        // per person took ~0.9 s.
        $query = Person::query()
            ->select(['id', 'slug', 'name_full', 'name_native', 'image_medium', 'role_count'])
            ->where('role_count', '>', 0);

        if ($search !== '') {
            $query->searchName($search);
        }

        $people = $query
            ->orderByDesc('role_count')
            ->orderBy('name_full')
            ->paginate(48)
            ->withQueryString();
        LastPage::orRedirect($people);

        return Inertia::render('PeopleIndexPage', [
            'people' => [
                'data' => $people->through(fn (Person $p) => [
                    'id' => $p->id,
                    'slug' => $p->slug,
                    'name_full' => $p->name_full,
                    'name_native' => $p->name_native,
                    'image_medium' => $p->image_medium,
                    'role_count' => (int) $p->role_count,
                ])->items(),
                'meta' => [
                    'current_page' => $people->currentPage(),
                    'last_page' => $people->lastPage(),
                    'total' => $people->total(),
                    'per_page' => $people->perPage(),
                ],
            ],
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function show(Request $request, Person $person, ShareTags $share): Response
    {
        $this->ensureFeatureEnabled($request);

        $description = "Browse anime roles voiced by {$person->name_full} on AniTrack.";
        $share->set(
            title: $person->name_full,
            description: $description,
            image: $person->image_large ?: $person->image_medium,
            type: 'profile',
        );

        $roles = $person->listableRoles()->paginate(24)->withQueryString();
        LastPage::orRedirect($roles);

        return Inertia::render('PersonDetailPage', [
            'person' => [
                'id' => $person->id,
                'slug' => $person->slug,
                'name_full' => $person->name_full,
                'name_native' => $person->name_native,
                'image_large' => $person->image_large,
                'image_medium' => $person->image_medium,
                'gender' => $person->gender,
                'birthdate' => $person->birthdate?->toDateString(),
                'site_url' => $person->site_url,
                'role_count' => $roles->total(),
            ],
            'roles' => [
                'data' => $roles->getCollection()->map(Person::roleFields(...))->values(),
                'meta' => [
                    'current_page' => $roles->currentPage(),
                    'last_page' => $roles->lastPage(),
                    'total' => $roles->total(),
                    'per_page' => $roles->perPage(),
                ],
            ],
            'og' => [
                'description' => $description,
                'url' => route('people.show', $person),
            ],
        ]);
    }
}
