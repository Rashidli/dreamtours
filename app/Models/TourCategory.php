<?php
namespace App\Models;
use App\Models\Concerns\ResolvesMediaUrls;
use Astrotomic\Translatable\Contracts\Translatable as Contract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class TourCategory extends Model implements Contract {use \App\Models\Concerns\RecordsActivity; use Translatable, SoftDeletes, ResolvesMediaUrls; /** Trip types offered in the tour form, by slug, with the exact labels of the tour settings brief (§1). The website keeps each category's own name. */ public const TRIP_TYPES=['one-day'=>'One-Day Tour','multi-day'=>'Multi-Day Tour','international'=>'International Tour','cruises'=>'Cruise','vacation-package'=>'Vacation Package','all-inclusive'=>'All-Inclusive Resort','private'=>'Private & Custom Tour']; public array $translatedAttributes=['name','slug','description']; public function getTripTypeLabelAttribute(): string { return self::TRIP_TYPES[$this->slug] ?? $this->name; } protected $fillable=['type','image','is_active','sort_order']; protected $casts=['is_active'=>'boolean']; public function tours(){return $this->belongsToMany(Tour::class,'tour_category');} public function getImageAttribute(?string $value): ?string { return $this->mediaUrl($value); } }
