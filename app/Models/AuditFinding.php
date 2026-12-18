<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditFinding extends Model
{
    protected $fillable = [
        'company_id',
        'implementation_year_id',
        'audit_type',
        'auditor',
        'finding_category',
        'clause',
        'description',
        'root_cause_analysis',
        'corrective',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function implementationYear(): BelongsTo
    {
        return $this->belongsTo(ImplementationYear::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(AuditFindingAction::class);
    }

    public function correctives(): HasMany
    {
        return $this->hasMany(AuditFindingCorrective::class);
    }

    public function assignees(): HasMany
    {
        return $this->hasMany(AuditFindingAssignee::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(AuditFindingActivity::class)
            ->with(['user', 'action'])
            ->latest();
    }
}
