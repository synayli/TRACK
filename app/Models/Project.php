<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $fillable = [
        'client_id',
        'project_code',
        'name',
        'description',
        'start_date',
        'end_date',
        'status',
        'risk_tracking_enabled',
        'audit_tracking_enabled',
        'activity_tracking_enabled',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'risk_tracking_enabled' => 'boolean',
            'audit_tracking_enabled' => 'boolean',
            'activity_tracking_enabled' => 'boolean',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function risks(): HasMany
    {
        return $this->hasMany(Risk::class);
    }

    public function riskTreatments(): HasMany
    {
        return $this->hasMany(RiskTreatment::class);
    }

    public function projectActivities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class);
    }
}
