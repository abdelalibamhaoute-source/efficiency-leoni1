<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Journal des actions sensibles : qui a fait quoi, sur quel compte, et quand.
 */
class AuditLogger
{
    public static function record(?User $actor, string $action, ?Model $subject = null, array $details = []): void
    {
        AuditLog::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'details' => $details ?: null,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
