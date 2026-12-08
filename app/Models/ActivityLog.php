<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ActivityLog extends Model
{
    protected $table = 'activity_logs';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'before_summary',
        'after_summary',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'before_summary' => 'array',
        'after_summary'  => 'array',
        'created_at'     => 'datetime',
    ];

    protected static function booted()
    {
        static::updating(function () {
            throw new LogicException('Log aktivitas bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Log aktivitas bersifat append-only dan tidak dapat dihapus.');
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
