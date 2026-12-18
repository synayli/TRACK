<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    public function implementationYears(): HasMany
    {
        return $this->hasMany(ImplementationYear::class)->orderBy('year', 'desc');
    }

    protected static function booted(): void
    {
        static::created(function (Company $company) {
            DB::transaction(function () use ($company) {
                $year = $company->implementationYears()->create([
                    'year' => now()->year,
                ]);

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
                        'implementation_year_id' => $year->id,
                        'row_type' => 'phase',
                        'schedule_no' => ($index + 1) . '.',
                        'sort_order' => $index,
                        'name' => $phaseName,
                        'progress' => 0,
                        'status' => 'plan',
                    ]);
                }
            });
        });
    }
}
