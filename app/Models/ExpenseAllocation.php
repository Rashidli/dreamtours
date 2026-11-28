<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The part of a shared expense that one departure carries. */
class ExpenseAllocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['expense_id', 'tour_departure_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function expense() { return $this->belongsTo(Expense::class); }

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }
}
