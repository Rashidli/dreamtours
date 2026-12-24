<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A business expense (CRM §21): for one departure, shared across departures (split by ExpenseAllocation),
 * or business-wide overhead. Only approved expenses count in profit. Never deleted — voided with a reason.
 */
class Expense extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\DashboardStudio\Studio::dataChanged());
    }

    public const SCOPES = ['departure' => 'One trip date', 'shared' => 'Shared by several dates', 'overhead' => 'Business overhead'];

    public const ALLOCATIONS = ['equal' => 'Equally', 'passengers' => 'By passengers'];

    public const STATUSES = ['pending' => ['Waiting for approval', 'warning'], 'approved' => ['Approved', 'success'], 'rejected' => ['Rejected', 'secondary'], 'void' => ['Void', 'secondary']];

    public const METHODS = ['card' => 'Company card', 'etransfer' => 'Interac e-Transfer', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque', 'other' => 'Other'];

    protected $fillable = ['spent_on', 'payee', 'expense_category_id', 'scope', 'tour_departure_id', 'allocation', 'description', 'amount', 'tax_amount', 'currency', 'method', 'reference', 'receipt_path', 'status', 'status_reason', 'approved_by', 'approved_at', 'created_by'];

    protected $casts = ['spent_on' => 'date', 'amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'approved_at' => 'datetime'];

    public function activityLabel(): string { return $this->payee.' '.money($this->amount, $this->currency).' ('.$this->spent_on?->toDateString().')'; }

    public function category() { return $this->belongsTo(ExpenseCategory::class, 'expense_category_id'); }

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    public function allocations() { return $this->hasMany(ExpenseAllocation::class); }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
