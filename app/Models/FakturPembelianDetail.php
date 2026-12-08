<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FakturPembelianDetail extends Model
{
    protected $table = 'faktur_pembelian_detail';
    protected $fillable = ['faktur_id', 'buku_id', 'qty', 'harga', 'subtotal'];

    public function faktur()
    {
        return $this->belongsTo(FakturPembelian::class, 'faktur_id');
    }

    public function buku()
    {
        return $this->belongsTo(Buku::class, 'buku_id');
    }
}
