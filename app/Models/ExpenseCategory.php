<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Expense category (CRM §21), editable by the accountant; switched off rather than deleted. */
class ExpenseCategory extends Model
{
    protected $fillable = ['key', 'name', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    public function expenses() { return $this->hasMany(Expense::class); }
}
