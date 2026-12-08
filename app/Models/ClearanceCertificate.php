<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClearanceCertificate extends Model
{
    use HasFactory;

    protected $table = 'clearance_certificates';

    protected $fillable = [
        'siswa_id',
        'academic_year_id',
        'certificate_number',
        'status',
        'obligation_snapshot',
        'issued_at',
        'issued_by',
        'notes',
    ];

    protected $casts = [
        'obligation_snapshot' => 'array',
        'issued_at'           => 'datetime',
    ];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id')->withTrashed();
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
