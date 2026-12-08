<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class BukuTamu extends Model
{
    protected $table = 'buku_tamu';

    protected $fillable = ['siswa_id', 'tanggal', 'jam_masuk', 'jam_keluar', 'keperluan', 'metode'];

    protected $casts = ['tanggal' => 'date'];

    public const KEPERLUAN = [
        'Membaca',
        'Meminjam / Mengembalikan Buku',
        'Mengerjakan Tugas',
        'Akses Komputer',
        'Diskusi Kelompok',
    ];

    public const METODE_KETIK   = 'Ketik NIS / Scanner';
    public const METODE_KAMERA  = 'Scan Kamera';
    public const METODE_MANUAL  = 'Manual (Admin)';

    public const METODE = [self::METODE_KETIK, self::METODE_KAMERA, self::METODE_MANUAL];

    public const JENJANG = [
        'X'   => 'Kelas X (Sepuluh)',
        'XI'  => 'Kelas XI (Sebelas)',
        'XII' => 'Kelas XII (Dua Belas)',
    ];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class)->withTrashed();
    }

    public function scopeFilter($query, array $f)
    {
        return $query
            ->when($f['tanggal'] ?? null, fn ($q, $v) => $q->whereDate('tanggal', $v))
            ->when($f['keperluan'] ?? null, fn ($q, $v) => $q->where('keperluan', $v))
            ->when($f['jenjang'] ?? null, function ($q, $v) {
                $q->whereHas('siswa', function ($s) use ($v) {
                    $s->where(function ($w) use ($v) {
                        match ($v) {
                            'X'   => $w->where(fn ($x) => $x->where('kelas', 'like', 'X%')->where('kelas', 'not like', 'XI%'))
                                       ->orWhere('kelas', 'like', '10%'),
                            'XI'  => $w->where(fn ($x) => $x->where('kelas', 'like', 'XI%')->where('kelas', 'not like', 'XII%'))
                                       ->orWhere('kelas', 'like', '11%'),
                            'XII' => $w->where('kelas', 'like', 'XII%')
                                       ->orWhere('kelas', 'like', '12%'),
                            default => $w,
                        };
                    });
                });
            })
            ->when($f['q'] ?? null, function ($q, $v) {
                $q->whereHas('siswa', fn ($s) => $s
                    ->where('nama', 'like', "%{$v}%")
                    ->orWhere('nisn', 'like', "%{$v}%")
                    ->orWhere('kelas', 'like', "%{$v}%"));
            });
    }

    public function getDurasiAttribute(): ?string
    {
        if (!$this->jam_keluar) {
            return null;
        }
        $m = (int) abs(Carbon::parse($this->jam_masuk)->diffInMinutes(Carbon::parse($this->jam_keluar)));

        return $m >= 60 ? intdiv($m, 60) . ' j ' . ($m % 60) . ' m' : $m . ' m';
    }
}