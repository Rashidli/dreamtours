<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A file of a guide (map, PDF, photo), kept in private storage and served after an access check. */
class GuideFile extends Model
{
    protected $fillable = ['guide_id', 'path', 'original_name', 'mime', 'size'];

    public function guide() { return $this->belongsTo(Guide::class)->withTrashed(); }

    public function sizeLabel(): string { return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, round($this->size / 1024)).' KB'; }
}
