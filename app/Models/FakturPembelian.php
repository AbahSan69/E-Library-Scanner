<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FakturPembelian extends Model
{
    protected $table = 'faktur_pembelian';
    protected $fillable = ['no_faktur', 'tanggal', 'supplier', 'sumber_dana', 'catatan', 'total'];
    protected $casts = ['tanggal' => 'date'];

    // Daftar placeholder, ganti sesuai sumber dana yang dipakai
    public const SUMBER_DANA = ['BOS Reguler', 'BOS Kinerja', 'APBD', 'Hibah', 'Mandiri', 'Lainnya'];

    public function details()
    {
        return $this->hasMany(FakturPembelianDetail::class, 'faktur_id');
    }
}
