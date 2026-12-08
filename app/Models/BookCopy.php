<?php

namespace App\Models;

use App\Enums\CopyStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookCopy extends Model
{
    use HasFactory;

    protected $table = 'book_copies';

    protected $fillable = [
        'title_id',
        'barcode',
        'copy_number',
        'status',
        'condition',
        'source_invoice_id',
        'source_invoice_line_id',
        'received_at',
        'retired_at',
        'retired_reason',
    ];

    protected $casts = [
        'copy_number' => 'integer',
        'received_at' => 'date',
        'retired_at'  => 'datetime',
    ];

    public function title()
    {
        return $this->belongsTo(Buku::class, 'title_id');
    }

    public function sourceInvoice()
    {
        return $this->belongsTo(FakturPembelian::class, 'source_invoice_id');
    }

    public function sourceInvoiceLine()
    {
        return $this->belongsTo(FakturPembelianDetail::class, 'source_invoice_line_id');
    }

    public function mutations()
    {
        return $this->hasMany(StockMutation::class, 'copy_id');
    }

    public function scopeRecorded($query)
    {
        return $query->whereIn('status', CopyStatus::recordedStatuses());
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', CopyStatus::TERSEDIA);
    }

    public function scopeBorrowed($query)
    {
        return $query->where('status', CopyStatus::DIPINJAM);
    }
}
