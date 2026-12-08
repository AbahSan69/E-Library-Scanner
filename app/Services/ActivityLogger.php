<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ActivityLogger
{
    protected const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'konfirmasi_password',
        'remember_token',
        '_token',
        'token',
        'kiosk_pin',
        'pin',
    ];

    public function log(
        string $action,
        ?Model $subject = null,
        ?string $description = null,
        ?array $before = null,
        ?array $after = null,
        ?int $userId = null
    ): ?ActivityLog {
        if (!Schema::hasTable('activity_logs')) {
            return null;
        }

        $req = app()->bound('request') ? request() : null;

        return ActivityLog::create([
            'user_id'        => $userId ?? auth()->id(),
            'action'         => $action,
            'subject_type'   => $subject ? get_class($subject) : null,
            'subject_id'     => $subject ? $subject->getKey() : null,
            'description'    => $description,
            'before_summary' => $before ? $this->scrubSensitive($before) : null,
            'after_summary'  => $after ? $this->scrubSensitive($after) : null,
            'ip_address'     => $req ? $req->ip() : null,
            'user_agent'     => $req ? substr((string) $req->userAgent(), 0, 255) : null,
            'created_at'     => now(),
        ]);
    }

    protected function scrubSensitive(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            $clean[$key] = is_array($value) ? $this->scrubSensitive($value) : $value;
        }
        return $clean;
    }
}
