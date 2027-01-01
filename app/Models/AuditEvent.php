<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of the audit trail (card 7113), written by App\Services\AuditTrail.
 *
 * @property int|null $user_id
 * @property int|null $actor_id
 * @property string $event
 * @property string|null $subject
 * @property array<string, mixed>|null $details
 * @property Carbon $created_at
 */
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    public const KEEP_DAYS = 90;

    protected $fillable = ['user_id', 'actor_id', 'event', 'subject', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
