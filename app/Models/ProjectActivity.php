<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectActivity extends Model
{
    protected $fillable = [
        'company_id',
        'implementation_year_id',

        // Existing fields (temporary during redesign)
        'activity_code',
        'activity_type',
        'name',
        'description',
        'start_date',
        'target_date',
        'revised_target_date',
        'remarks',

        // Implementation schedule fields
        'row_type',
        'schedule_no',
        'parent_id',
        'sort_order',
        'expected_participants',
        'duration_days',
        'actual_start_date',
        'actual_end_date',
        'progress',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'target_date' => 'date',
            'revised_target_date' => 'date',
            'actual_start_date' => 'date',
            'actual_end_date' => 'date',
            'duration_days' => 'decimal:1',
            'sort_order' => 'integer',
            'progress' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ProjectActivity $activity) {
            if ($activity->activity_code) {
                return;
            }

            $number = static::where('company_id', $activity->company_id)
                ->count() + 1;

            do {
                $activityCode = 'ACT-' . str_pad(
                    (string) $number,
                    3,
                    '0',
                    STR_PAD_LEFT
                );

                $number++;
            } while (
                static::where('company_id', $activity->company_id)
                    ->where('activity_code', $activityCode)
                    ->exists()
            );

            $activity->activity_code = $activityCode;
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function implementationYear(): BelongsTo
    {
        return $this->belongsTo(ImplementationYear::class);
    }

    // A phase can contain multiple activities.
    public function children(): HasMany
    {
        return $this->hasMany(
            ProjectActivity::class,
            'parent_id'
        )->orderBy('sort_order');
    }

    // An activity belongs to one phase.
    public function parent(): BelongsTo
    {
        return $this->belongsTo(
            ProjectActivity::class,
            'parent_id'
        );
    }

    // Existing relationships (temporary during redesign).
    public function assignees(): HasMany
    {
        return $this->hasMany(ProjectActivityAssignee::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(ProjectActivityEvidence::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivityActivity::class);
    }
}
