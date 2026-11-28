<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One change of a customer's marketing permission (CRM §19 / CASL). Never edited. */
class MarketingConsent extends Model
{
    public const UPDATED_AT = null;

    public const CHANNELS = ['email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    protected $fillable = ['customer_id', 'channel', 'status', 'purpose', 'source', 'ip', 'user_id'];

    public function customer() { return $this->belongsTo(Customer::class); }

    public function user() { return $this->belongsTo(User::class); }
}
