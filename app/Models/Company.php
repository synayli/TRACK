<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'name',
        'code',
        'email_domain',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function projectActivities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class);
    }

    protected static function booted(): void
    {
        static::created(function (Company $company) {
            if ($company->projectActivities()
                ->where('row_type', 'phase')
                ->exists()) {
                return;
            }

            $phases = [
                'ISMS MEETING AND TRAINING',
                'DOCUMENT REVIEW',
                'RISK ASSESSMENT',
                'IMPLEMENTATION MONITORING',
                'ISMS INTERNAL AUDIT',
                'DISASTER RECOVERY PLAN',
                'ISMS SURVEILLANCE AUDIT',
            ];

            foreach ($phases as $index => $phaseName) {
                $company->projectActivities()->create([
                    'row_type' => 'phase',
                    'schedule_no' => ($index + 1) . '.',
                    'sort_order' => $index,
                    'name' => $phaseName,
                    'progress' => 0,
                    'status' => 'plan',
                ]);
            }
        });
    }
}