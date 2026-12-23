<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class RiskTreatmentActivity extends Model
{
    protected static function booted(): void
    {
        static::creating(function ($activity) {
            $activity->user_name = Auth::user()?->name;
        });
    }
    protected $fillable = [
        'risk_treatment_id',
        'user_id',
        'user_name',
        'action',
        'description',
        'old_values',
        'new_values',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function riskTreatment(): BelongsTo
    {
        return $this->belongsTo(RiskTreatment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
