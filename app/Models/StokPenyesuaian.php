<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StokPenyesuaian extends Model
{
    protected $table = 'stok_penyesuaian';
    protected $fillable = ['buku_id', 'stok_sebelum', 'stok_sesudah', 'selisih', 'alasan', 'user_id'];

    public function buku()
    {
        return $this->belongsTo(Buku::class, 'buku_id');
    }
}