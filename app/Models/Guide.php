<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A destination guide (CRM Phase 2 "destination guide library"). Staff guides are for leaders and the office;
 * guest guides, once published, have a page on the website (/guides/{slug}) and can be linked in messages.
 * A guide belongs to a tour when linked to it, or when it is for the tour's destination (or a parent of it).
 */
class Guide extends Model
{
    use SoftDeletes, \App\Models\Concerns\RecordsActivity;

    public const AUDIENCES = ['staff' => ['Staff only', 'ri-lock-line'], 'guests' => ['For guests', 'ri-group-line']];

    protected $fillable = ['title', 'slug', 'destination_id', 'audience', 'is_published', 'summary', 'body', 'updated_by'];

    protected $casts = ['is_published' => 'boolean'];

    public function activityLabel(): string { return $this->title; }

    public function destination() { return $this->belongsTo(Destination::class); }

    public function files() { return $this->hasMany(GuideFile::class)->orderBy('id'); }

    public function tours() { return $this->belongsToMany(Tour::class); }

    public function updatedBy() { return $this->belongsTo(User::class, 'updated_by'); }

    public function isPublic(): bool { return $this->audience === 'guests' && $this->is_published && !$this->trashed(); }

    public function publicUrl(): ?string { return $this->isPublic() ? route('front.guides.show', $this->slug) : null; }
}
