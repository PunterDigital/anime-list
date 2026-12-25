<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'avatar_url' => $this->avatar_url,
            'bio' => $this->bio,
            // Card 6664: set from the browser at sign-up, so it says roughly where someone lives. Only they see it.
            'timezone' => $request->user()?->is($this->resource) ? $this->timezone : null,
            'list_is_public' => (bool) $this->list_is_public,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
