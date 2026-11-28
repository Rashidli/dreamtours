<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved audience: rules over customer data, combined with AND (all) or OR (any). See App\Support\Segments. */
class Segment extends Model
{
    use \App\Models\Concerns\RecordsActivity;

    protected $fillable = ['name', 'match', 'rules', 'description', 'created_by', 'updated_by'];

    protected $casts = ['rules' => 'array'];

    public function activityLabel(): string { return $this->name; }

    public function updatedBy() { return $this->belongsTo(User::class, 'updated_by'); }
}
