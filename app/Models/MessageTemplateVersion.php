<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An earlier text of a template. Never edited. */
class MessageTemplateVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['message_template_id', 'version', 'subject', 'body', 'user_id'];

    public function user() { return $this->belongsTo(User::class); }
}
