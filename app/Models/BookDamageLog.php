<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookDamageLog extends Model
{
    use HasFactory;

    public const RINGAN_PERBAIKAN = 'ringan_perbaikan';
    public const BERAT_PERMANEN   = 'berat_permanen';

    protected $table = 'book_damage_logs';

    protected $fillable = [
        'buku_id',
        'book_copy_id',
        'siswa_id',
        'qty',
        'tanggal',
        'jenis_kerusakan',
        'sumber',
        'keterangan',
        'user_id',
    ];

    protected $casts = [
        'qty'     => 'integer',
        'tanggal' => 'date',
    ];

    public function buku()
    {
        return $this->belongsTo(Buku::class, 'buku_id');
    }

    public function bookCopy()
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
