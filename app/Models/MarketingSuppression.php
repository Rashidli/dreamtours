<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Do-not-contact entry: an email or phone that never receives marketing (CRM §19). */
class MarketingSuppression extends Model
{
    protected $fillable = ['value', 'kind', 'reason', 'created_by'];

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
