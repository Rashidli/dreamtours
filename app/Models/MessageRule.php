<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An automatic reminder (CRM §14): which template, how many days before departure, and on the balance due date. */
class MessageRule extends Model
{
    protected $fillable = ['key', 'name', 'message_template_id', 'days_before', 'on_due_date', 'is_active', 'updated_by'];

    protected $casts = ['days_before' => 'array', 'on_due_date' => 'boolean', 'is_active' => 'boolean'];

    public function template() { return $this->belongsTo(MessageTemplate::class, 'message_template_id'); }
}
