<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A reusable message text with {Variable} placeholders (CRM §14). Every save keeps the earlier text as a version. */
class MessageTemplate extends Model
{
    protected $fillable = ['key', 'name', 'description', 'channel', 'subject', 'body', 'is_active', 'version', 'updated_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function versions() { return $this->hasMany(MessageTemplateVersion::class)->orderByDesc('version'); }

    public function updatedBy() { return $this->belongsTo(User::class, 'updated_by'); }
}
