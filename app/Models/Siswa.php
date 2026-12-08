<?php

namespace App\Models;

use App\Models\Concerns\StatusAnggota;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Siswa extends Model
{
    use HasFactory, SoftDeletes, StatusAnggota;

    protected $table = 'siswa';

    protected $fillable = [
        'nis',
        'nisn',
        'barcode',
        'nama',
        'kelas',
        'jenis_kelamin',
        'tanggal_lahir',
        'alamat',
        'no_hp',
        'foto_path',
        'status',
        'status_changed_at',
        'status_note',
        'tahun_lulus',
        'graduated_at',
    ];

    protected $casts = [
        'status_changed_at' => 'datetime',
        'graduated_at'      => 'datetime',
    ];

    protected static function booted()
    {
        static::saving(function (self $siswa) {
            if (empty($siswa->barcode)) {
                $siswa->barcode = static::generateUniqueBarcode($siswa->nis, $siswa->nisn, $siswa->exists ? $siswa->id : null);
            }
        });
    }

    public static function generateUniqueBarcode(?string $nis, ?string $nisn, ?int $ignoreId = null): string
    {
        $raw = preg_replace('/[^A-Za-z0-9]/', '', (string) ($nis ?: $nisn));
        if ($raw === '') {
            $raw = strtoupper(substr(uniqid(), -6));
        }

        $base = 'SIS-' . $raw;
        $candidate = $base;
        $suffix = 1;

        while (
            static::withTrashed()
                ->where('barcode', $candidate)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $suffix++;
            $candidate = "{$base}-{$suffix}";
        }

        return $candidate;
    }

    /**
     * Cari anggota berdasarkan kode barcode kartu (SIS-xxx), NISN, atau NIS.
     */
    public static function findByIdentity(string $identity, bool $withTrashed = false): ?self
    {
        $v = trim($identity);
        if ($v === '') {
            return null;
        }

        $query = $withTrashed ? static::withTrashed() : static::query();

        return $query->where(function ($q) use ($v) {
            $q->where('barcode', $v)
              ->orWhere('nisn', $v)
              ->orWhere('nis', $v);
        })->first();
    }

    public function getKodeKartuAttribute(): string
    {
        return (string) ($this->barcode ?: ('SIS-' . $this->nisn));
    }

    public function peminjaman()
    {
        return $this->hasMany(Peminjaman::class, 'siswa_id');
    }

    public function denda()
    {
        return $this->hasMany(Denda::class, 'siswa_id');
    }

    public function clearanceCertificates()
    {
        return $this->hasMany(ClearanceCertificate::class, 'siswa_id');
    }

    public function kunjungan()
    {
        return $this->hasMany(BukuTamu::class, 'siswa_id');
    }
}
