<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TextbookLoan extends Model
{
    protected $table = 'textbook_loans';

    protected $fillable = [
        'siswa_id',
        'buku_id',
        'book_copy_id',
        'academic_year_id',
        'borrowed_at',
        'due_date',
        'returned_at',
        'status',
        'notes',
        'created_by',
        'returned_by',
    ];

    protected $casts = [
        'borrowed_at' => 'date',
        'due_date'    => 'date',
        'returned_at' => 'datetime',
    ];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class)->withTrashed();
    }

    public function buku()
    {
        return $this->belongsTo(Buku::class, 'buku_id');
    }

    public function bookCopy()
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function scopeAktif($query)
    {
        return $query->whereIn('status', ['dipinjam', 'diperpanjang']);
    }
}
