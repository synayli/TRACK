<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Risk extends Model
{
    protected $fillable = [
        'project_id',
        'risk_id',
        'description',
        'risk_level',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function riskTreatments(): HasMany
    {
        return $this->hasMany(RiskTreatment::class, 'risk_record_id');
    }
}
