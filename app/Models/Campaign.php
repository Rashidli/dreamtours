<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An email campaign to a segment (CRM §19). Recipients are messages with source "campaign:{id}". */
class Campaign extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    public const STATUSES = ['draft' => ['Draft', 'secondary'], 'scheduled' => ['Scheduled', 'info'], 'sending' => ['Sending', 'primary'], 'sent' => ['Sent', 'success'], 'cancelled' => ['Cancelled', 'warning']];

    protected $fillable = ['name', 'segment_id', 'segment_snapshot', 'channel', 'subject', 'body', 'status', 'scheduled_at', 'started_at', 'audience_count', 'rate_per_minute', 'created_by', 'updated_by', 'sent_by'];

    protected $casts = ['segment_snapshot' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime'];

    public function activityLabel(): string { return $this->name; }

    public function segment() { return $this->belongsTo(Segment::class); }

    public function sender() { return $this->belongsTo(User::class, 'sent_by'); }

    public function messages() { return Message::where('source', 'campaign:'.$this->id); }

    public function editable(): bool { return in_array($this->status, ['draft', 'scheduled'], true); }
}
