<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class ProjectActivityActivity extends Model
{
    protected static function booted(): void
    {
        static::creating(function ($activity) {
            $activity->user_name = Auth::user()?->name;
        });
    }
    protected $fillable = [
        'project_activity_id',
        'user_id',
        'user_name',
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

    public function projectActivity(): BelongsTo
    {
        return $this->belongsTo(ProjectActivity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
