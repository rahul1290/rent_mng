<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    /**
     * Record an audit log entry.
     *
     * @param string $action
     * @param string $auditableType
     * @param int $auditableId
     * @param array|null $oldValues
     * @param array|null $newValues
     * @param string|null $reason
     * @param int|null $ownerId
     * @return AuditLog
     */
    public function log(
        string $action,
        string $auditableType,
        int $auditableId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?int $ownerId = null
    ): AuditLog {
        $user = Auth::user();
        $request = request();

        return AuditLog::create([
            'owner_id' => $ownerId ?: ($user ? $user->id : null),
            'user_id' => $user ? $user->id : null,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
            'ip_address' => $request ? $request->ip() : null,
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }
}
