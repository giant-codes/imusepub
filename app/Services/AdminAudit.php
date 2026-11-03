<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AdminAudit
{
    public function record(?int $adminId, string $action, ?string $type = null, int|string|null $id = null, mixed $before = null, mixed $after = null, ?string $reason = null): void
    {
        DB::table('admin_audit_logs')->insert([
            'admin_id' => $adminId,
            'action' => $action,
            'target_type' => $type,
            'target_id' => $id === null ? null : (string) $id,
            'before_json' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_json' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
