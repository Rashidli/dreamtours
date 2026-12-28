<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An issued invoice. Its printed content is the frozen `snapshot`; a mistake is voided, never edited or deleted. */
class Invoice extends Model
{
    use Concerns\RecordsActivity;

    protected $fillable = ['number', 'booking_id', 'issued_on', 'due_on', 'currency', 'total', 'balance', 'status', 'void_reason', 'snapshot', 'created_by'];

    protected $casts = ['issued_on' => 'date', 'due_on' => 'date', 'total' => 'decimal:2', 'balance' => 'decimal:2', 'snapshot' => 'array'];

    /** The copy holds personal details; the history keeps the number and amounts only. */
    protected array $activityIgnore = ['snapshot'];

    public function booking() { return $this->belongsTo(Booking::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function isVoided(): bool { return $this->status === 'voided'; }

    public function activityLabel(): string { return 'Invoice '.$this->number; }
}
