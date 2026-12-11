<?php
declare(strict_types=1);

namespace App;

class Audit
{
    public static function log(string $action, string $entity, $entityId = null, $old = null, $new = null, ?array $actor = null): void
    {
        try {
            $u = $actor ?? Auth::user();
            Db::insert('audit_logs', [
                'user_id' => $u['id'] ?? null,
                'role' => $u['role'] ?? null,
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId,
                'old_value' => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
                'new_value' => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
                'ip' => client_ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            error_log('[audit] ' . $e->getMessage());
        }
    }
}
