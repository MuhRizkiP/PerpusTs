<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogService
{
    public function record(
        User $admin,
        string $action,
        string $targetType,
        string|int|null $targetId = null,
        mixed $detail = null
    ): void {
        $encodedDetail = null;
        if (is_array($detail) || is_object($detail)) {
            $encodedDetail = json_encode($detail, JSON_UNESCAPED_UNICODE);
        } elseif ($detail !== null) {
            $encodedDetail = (string) $detail;
        }

        AuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId !== null ? (string) $targetId : null,
            'detail' => $encodedDetail,
            'created_at' => now(),
        ]);
    }
}
