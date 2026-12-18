<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImplementationYear extends Model
{
    protected $fillable = [
        'company_id',
        'year',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function projectActivities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class);
    }

    public function riskTreatments(): HasMany
    {
        return $this->hasMany(RiskTreatment::class);
    }

    public function auditFindings(): HasMany
    {
        return $this->hasMany(AuditFinding::class);
    }
}