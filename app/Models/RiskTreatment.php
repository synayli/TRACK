<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiskTreatment extends Model
{
    
protected $fillable = [
    'company_id',
    'implementation_year_id',
    'risk_id',
    'description',
    'risk_level',
    'residual_risk',
    'treatment_action',
    'assigned_to',
    'risk_owner_name',
    'target_date',
    'revised_target_date',
    'status',
    'progress',
    'progress_remarks',
    'issue_status',
    'issue_blocker',
    'action_resolution',
    'evidence_reference',
    'remarks',
];

    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'revised_target_date' => 'date',
            'progress' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function implementationYear(): BelongsTo
    {
        return $this->belongsTo(ImplementationYear::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(RiskTreatmentEvidence::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(RiskTreatmentActivity::class)->latest();
    }
}
