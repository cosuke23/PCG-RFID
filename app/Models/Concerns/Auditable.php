<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes an audit_logs row on create, update and delete.
 * Hidden attributes (password, remember_token) are never logged.
 */
trait Auditable
{
    protected static function bootAuditable(): void
    {
        static::created(fn (Model $m) => AuditLog::record('created', $m, self::auditValues($m, $m->getAttributes())));

        static::updated(function (Model $m) {
            $changes = [];
            foreach (self::auditValues($m, $m->getChanges()) as $key => $new) {
                $changes[$key] = ['from' => $m->getRawOriginal($key), 'to' => $new];
            }
            if ($changes) {
                AuditLog::record('updated', $m, $changes);
            }
        });

        static::deleted(fn (Model $m) => AuditLog::record('deleted', $m));
    }

    private static function auditValues(Model $m, array $values): array
    {
        $skip = [...$m->getHidden(), 'created_at', 'updated_at', 'id'];
        $values = array_diff_key($values, array_flip($skip));
        if (in_array('password', array_keys($m->getChanges()), true)) {
            $values['password'] = '(changed)';
        }

        return $values;
    }
}
