<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A campaign landing page (CRM §20) at /lp/{slug}: ordered sections, optionally tied to a tour / date.
 * The promotional price is display only; bookings always use the date's real price. See App\Support\LandingPages.
 */
class LandingPage extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    public const KINDS = ['single' => 'One tour', 'multi' => 'Compare tours', 'promo' => 'Promotion (no tour)'];

    public const STATUSES = ['draft' => ['Draft', 'secondary'], 'published' => ['Published', 'success'], 'archived' => ['Archived', 'secondary']];

    protected $fillable = ['slug', 'name', 'kind', 'status', 'tour_id', 'tour_ids', 'tour_departure_id', 'headline', 'subtitle', 'hero_image', 'hero_image_mobile', 'promo_price', 'promo_label', 'sections', 'campaign_name', 'utm_source', 'utm_medium', 'utm_campaign', 'assigned_user_id', 'conversion_send_to', 'seo_title', 'seo_description', 'noindex', 'published_at', 'created_by', 'updated_by'];

    protected $casts = ['tour_ids' => 'array', 'sections' => 'array', 'promo_price' => 'decimal:2', 'noindex' => 'boolean', 'published_at' => 'datetime'];

    public function activityLabel(): string { return $this->name.' (/lp/'.$this->slug.')'; }

    public function tour() { return $this->belongsTo(Tour::class)->withTrashed(); }

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    public function assignee() { return $this->belongsTo(User::class, 'assigned_user_id'); }

    public function leads() { return $this->hasMany(Lead::class); }

    public function url(): string { return route('front.landing.show', $this->slug); }
}
