<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditFindingAction extends Model
{
    protected $fillable = [
        'audit_finding_id',
        'action_plan',
        'person_in_charge',
        'completion_date',
        'progress',
        'status',
        'revised_completion_date',
        'evidence_reference',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'completion_date' => 'date',
            'revised_completion_date' => 'date',
            'progress' => 'integer',
        ];
    }

    public function auditFinding(): BelongsTo
    {
        return $this->belongsTo(AuditFinding::class);
    }
}
