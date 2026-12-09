<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditFindingActivity extends Model
{
    protected $fillable = [
        'audit_finding_id',
        'audit_finding_action_id',
        'user_id',
        'activity_type',
        'description',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(AuditFinding::class, 'audit_finding_id');
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(AuditFindingAction::class, 'audit_finding_action_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

}
