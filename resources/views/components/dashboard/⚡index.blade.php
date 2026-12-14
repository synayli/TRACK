<?php
use App\Models\Company;
use App\Models\RiskTreatment;
use App\Models\AuditFinding;
use App\Models\ProjectActivity;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
new class extends Component
{
    public string $selectedCompanyId = '';
    public function mount(): void
    {
        $this->selectedCompanyId = (string) Auth::user()->company_id;
    }
    public function updatedSelectedCompanyId($value): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);
        Company::query()
            ->whereNotIn('id', [2, 3])
            ->findOrFail($value);
    }
    public function with(): array
    {
        $user = Auth::user();
        $companyId = $user->company_id;
        if ($user->isSuperAdmin()) {
            $companyId = $this->selectedCompanyId;
        }
        $today = today();
        // =========================================
        // 1. Retrieve company records
        // =========================================

        $risks = RiskTreatment::where('company_id', $companyId)->get();

        $findings = AuditFinding::where('company_id', $companyId)
            ->with('actions')
            ->get();

        $actions = $findings->flatMap(
            fn ($finding) => $finding->actions
        );

        $activities = ProjectActivity::where('company_id', $companyId)
            ->where('row_type', 'activity')
            ->get();

        $phases = ProjectActivity::where('company_id', $companyId)
            ->where('row_type', 'phase')
            ->with('children')
            ->orderBy('sort_order')
            ->get();

        // =========================================
        // 2. Overdue calculations
        // =========================================

        $isRiskOverdue = function ($risk) use ($today) {
            $dueDate = $risk->revised_target_date ?? $risk->target_date;

            return $risk->status !== 'closed'
                && $dueDate
                && $dueDate->lt($today);
        };

        $isActionOverdue = function ($action) use ($today) {
            $dueDate = $action->revised_completion_date
                ?? $action->completion_date;

            return $action->status !== 'closed'
                && $dueDate
                && $dueDate->lt($today);
        };

        $isActivityOverdue = function ($activity) use ($today) {
            if (
                $activity->status === 'completed'
                || !$activity->actual_start_date
                || !$activity->duration_days
            ) {
                return false;
            }

            $expectedEnd = $activity->actual_start_date
                ->copy()
                ->addDays((int) ceil($activity->duration_days) - 1);

            return $expectedEnd->lt($today);
        };

        // =========================================
        // 3. Risk Treatment Plan statistics
        // =========================================

        $riskLevelLabels = [
            'very_high' => 'Very High',
            'high' => 'High',
            'medium' => 'Medium',
            'low' => 'Low',
            'very_low' => 'Very Low',
        ];
        $riskLevelStats = collect($riskLevelLabels)->mapWithKeys(
            function ($label, $key) use ($risks, $isRiskOverdue) {
                $levelRisks = $risks->filter(
                    fn ($risk) =>
                        strtolower(str_replace(
                            [' ', '-'],
                            '_',
                            (string) $risk->risk_level
                        )) === $key
                );

                $notStarted = $levelRisks->filter(
                    fn ($risk) => $risk->status === 'not_started'
                        && !$isRiskOverdue($risk)
                )->count();

                $inProgress = $levelRisks->filter(
                    fn ($risk) => $risk->status === 'in_progress'
                        && !$isRiskOverdue($risk)
                )->count();

                $pendingVerification = $levelRisks->filter(
                    fn ($risk) => $risk->status === 'pending_verification'
                        && !$isRiskOverdue($risk)
                )->count();

                $onHold = $levelRisks->filter(
                    fn ($risk) => $risk->status === 'on_hold'
                        && !$isRiskOverdue($risk)
                )->count();

                return [
                    $key => [
                        'label' => $label,
                        'total' => $levelRisks->count(),
                        'not_started' => $notStarted,
                        'in_progress' => $inProgress,
                        'pending_verification' => $pendingVerification,
                        'on_hold' => $onHold,
                        'complete' => $levelRisks->where('status', 'closed')->count(),
                        'open' => $notStarted + $inProgress + $pendingVerification + $onHold,
                        'overdue' => $levelRisks->filter($isRiskOverdue)->count(),
                        'average_progress' => $levelRisks->count()
                            ? (int) round($levelRisks->avg('progress'))
                            : 0,
                    ],
                ];
            }
        )->all();

        $notStartedRisks = $risks->filter(
            fn ($risk) => $risk->status === 'not_started'
                && !$isRiskOverdue($risk)
        )->count();

        $inProgressRisks = $risks->filter(
            fn ($risk) => $risk->status === 'in_progress'
                && !$isRiskOverdue($risk)
        )->count();

        $pendingVerificationRisks = $risks->filter(
            fn ($risk) => $risk->status === 'pending_verification'
                && !$isRiskOverdue($risk)
        )->count();

        $onHoldRisks = $risks->filter(
            fn ($risk) => $risk->status === 'on_hold'
                && !$isRiskOverdue($risk)
        )->count();

        $riskStats = [
            'total' => $risks->count(),
            'not_started' => $notStartedRisks,
            'in_progress' => $inProgressRisks,
            'pending_verification' => $pendingVerificationRisks,
            'on_hold' => $onHoldRisks,
            'open' => $notStartedRisks + $inProgressRisks
                + $pendingVerificationRisks + $onHoldRisks,
            'completed' => $risks->where('status', 'closed')->count(),
            'overdue' => $risks->filter($isRiskOverdue)->count(),
            'average_progress' => $risks->count()
                ? (int) round($risks->avg('progress'))
                : 0,
            'risk_levels' => $riskLevelStats,
        ];

        // =========================================
        // 4. Audit Findings statistics
        // =========================================

        $auditStats = [
            'total_findings' => $findings->count(),

            'internal_nc' => $findings
                ->where('audit_type', 'internal')
                ->where('finding_category', 'nc')
                ->count(),

            'internal_ofi' => $findings
                ->where('audit_type', 'internal')
                ->where('finding_category', 'ofi')
                ->count(),

            'external_nc' => $findings
                ->where('audit_type', 'external')
                ->where('finding_category', 'nc')
                ->count(),

            'external_ofi' => $findings
                ->where('audit_type', 'external')
                ->where('finding_category', 'ofi')
                ->count(),

            'total_actions' => $actions->count(),

            'completed' => $actions
                ->where('status', 'closed')
                ->count(),

            'in_progress' => $actions->filter(
                fn ($action) => $action->status === 'in_progress'
                    && !$isActionOverdue($action)
            )->count(),

            'pending_verification' => $actions->filter(
                fn ($action) => $action->status === 'pending_verification'
                    && !$isActionOverdue($action)
            )->count(),

            'not_started' => $actions->filter(
                fn ($action) => $action->status === 'not_started'
                    && !$isActionOverdue($action)
            )->count(),

            'on_hold' => $actions->filter(
                fn ($action) => $action->status === 'on_hold'
                    && !$isActionOverdue($action)
            )->count(),

            'overdue' => $actions->filter($isActionOverdue)->count(),

            'average_progress' => $actions->count()
                ? (int) round($actions->avg('progress'))
                : 0,
        ];
        // =========================================
        // 5. Project Activity statistics
        // =========================================

        $activityStats = [
            'total' => $activities->count(),

            'completed' => $activities
                ->where('status', 'completed')
                ->count(),

            'in_progress' => $activities->filter(
                fn ($activity) => $activity->status === 'in_progress'
                    && !$isActivityOverdue($activity)
            )->count(),

            'planned' => $activities->filter(
                fn ($activity) => $activity->status === 'plan'
                    && !$isActivityOverdue($activity)
            )->count(),

            'overdue' => $activities->filter($isActivityOverdue)->count(),

            'average_progress' => $activities->count()
                ? (int) round($activities->avg('progress'))
                : 0,
        ];

        // =========================================
        // 6. Project Activity phase breakdown
        // =========================================

        $phaseStats = $phases->map(function ($phase) {
            $phaseActivities = $phase->children;

            return [
                'id' => $phase->id,
                'name' => $phase->name,
                'total' => $phaseActivities->count(),
                'completed' => $phaseActivities->where('status', 'completed')->count(),

                'average_progress' => $phaseActivities->count()
                    ? (int) round($phaseActivities->avg('progress'))
                    : 0,
            ];
        });

        // =========================================
        // 7. Overall TRACK statistics
        // =========================================

        // Each RTP treatment, audit action plan and
        // project activity counts as one work item.

        $overdue = $riskStats['overdue']
            + $auditStats['overdue']
            + $activityStats['overdue'];

        $total = $riskStats['total']
            + $auditStats['total_actions']
            + $activityStats['total']
            - $overdue;

        $completed = $riskStats['completed']
            + $auditStats['completed']
            + $activityStats['completed'];

        $inProgress = $riskStats['in_progress']
            + $auditStats['in_progress']
            + $activityStats['in_progress'];

        $progressSum = $risks->reject($isRiskOverdue)->sum('progress')
            + $actions->reject($isActionOverdue)->sum('progress')
            + $activities->reject($isActivityOverdue)->sum('progress');

        $overallProgress = $total > 0
            ? (int) round($progressSum / $total)
            : 0;
        return [
            'companies' => Auth::user()->isSuperAdmin()
                ? Company::query()
                    ->whereNotIn('id', [2, 3])
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'riskStats' => $riskStats,
            'auditStats' => $auditStats,
            'activityStats' => $activityStats,
            'phaseStats' => $phaseStats,

            'overview' => [
                'total' => $total,
                'completed' => $completed,
                'in_progress' => $inProgress,
                'not_completed' => $total - $completed,
                'overdue' => $overdue,
                'progress' => $overallProgress,
            ],
        ];
    }
};
?>

<div class="flex flex-col gap-7">

    {{-- ========================================= --}}
    {{-- DASHBOARD HEADING --}}
    {{-- ========================================= --}}

    <div>
        <h1 class="text-2xl font-bold text-[#204D3D] dark:text-[#D9E9DF]">
            TRACK Dashboard
        </h1>
        @if (auth()->user()->isSuperAdmin())
            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="flex items-center gap-2.5 shrink-0">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#E5F0E9] text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 21h18" />
                            <path d="M5 21V7l8-4v18" />
                            <path d="M19 21V11l-6-4" />
                            <path d="M9 9v.01M9 12v.01M9 15v.01M9 18v.01M16 13v.01M16 16v.01M16 19v.01" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            Company View
                        </p>
                        <p class="text-sm font-semibold text-[#204D3D] dark:text-[#D9E9DF]">
                            Select company
                        </p>
                    </div>
                </div>
                <div class="relative w-full sm:w-72">
                    <select
                        wire:model.live="selectedCompanyId"
                        class="w-full appearance-none rounded-lg border border-[#D5E3DA] bg-white py-2.5 pl-3 pr-10 text-sm font-medium text-[#263B33] shadow-sm outline-none transition hover:border-[#286B57] focus:border-[#286B57] focus:ring-2 focus:ring-[#286B57]/20 dark:border-[#466453] dark:bg-[#24382C] dark:text-white"
                    >
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">
                                {{ $company->name }}
                            </option>
                        @endforeach
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[#668174] dark:text-[#B7ED4B]">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m7 10 5 5 5-5" />
                        </svg>
                    </div>
                </div>
            </div>
        @endif
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Overall overview of your company's risk treatments, audit findings and project activities.
        </p>
    </div>


    {{-- ========================================= --}}
    {{-- OVERALL TRACK PROGRESS --}}
    {{-- ========================================= --}}

    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-6 dark:border-[#355443] dark:bg-[#17251D]">

        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">

            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-[#286B57] dark:text-[#A9D5BA]">
                    Overall TRACK Progress
                </p>

                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Combined progress across all three trackers
                </p>
            </div>

            <div class="text-left sm:text-right">
                <p class="text-4xl font-bold text-[#286B57] dark:text-[#B7ED4B]">
                    {{ $overview['progress'] }}%
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Overall completion
                </p>
            </div>

        </div>

        <div class="mt-5 h-4 w-full overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
            <div
                class="h-full rounded-full bg-[#286B57] transition-all duration-500 dark:bg-[#8EBF9F]"
                style="width: {{ $overview['progress'] }}%"
            ></div>
        </div>

        <div class="mt-3 flex justify-between text-xs text-gray-500 dark:text-gray-400">
            <span>0%</span>
            <span>100%</span>
        </div>
        <div class="mt-6 grid grid-cols-4 gap-2 border-t border-[#C8DCCF] pt-5 dark:border-[#355443]">
            <div>
                <p class="text-center text-2xl font-bold text-[#286B57] dark:text-white">
                    {{ $overview['total'] }}
                </p>
                <p class="text-center mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Total Work Items
                </p>
            </div>
            <div>
                <p class="text-center text-2xl font-bold text-green-600">
                    {{ $overview['completed'] }}
                </p>
                <p class="text-center mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Completed
                </p>
            </div>
            <div>
                <p class="text-center text-2xl font-bold text-blue-600">
                    {{ $overview['in_progress'] }}
                </p>
                <p class="text-center mt-1 text-sm text-gray-500 dark:text-gray-400">
                    In Progress
                </p>
            </div>
            <div>
                <p class="text-center text-2xl font-bold text-red-600">
                    {{ $overview['overdue'] }}
                </p>
                <p class="text-center mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Overdue
                </p>
            </div>

        </div>

        <p class="mt-5 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
            Overall progress is calculated using the average progress of each individual RTP treatment, audit action plan and project activity. Overdue items are counted separately from their current status.
        </p>

    </div>

    {{-- ========================================= --}}
    {{-- TRACKER OVERVIEW --}}
    {{-- ========================================= --}}

    <div>
        <div class="mb-4">
            <h2 class="text-lg font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                Tracker Overview
            </h2>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Progress and current status of each management tracker.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">

            {{-- RTP CARD --}}

            <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-4 dark:border-[#355443] dark:bg-[#17251D]">

                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-[#286B57] dark:text-[#A9D5BA]">
                        Risk Treatment Plan
                    </h3>

                    <span class="rounded-lg bg-[#DCE9E1] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                        RTP
                    </span>
                </div>

                <div class="mt-3 flex items-end justify-between">
                    <div>
                        <p class="text-3xl font-bold text-gray-800 dark:text-white">
                            {{ $riskStats['total'] }}
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            Risk Treatments
                        </p>
                    </div>

                    <p class="text-2xl font-bold text-[#286B57] dark:text-[#B7ED4B]">
                        {{ $riskStats['average_progress'] }}%
                    </p>
                </div>

                <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
                    <div
                        class="h-full rounded-full bg-[#286B57] dark:bg-[#8EBF9F]"
                        style="width: {{ $riskStats['average_progress'] }}%"
                    ></div>
                </div>
                <div class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Not Started</span>
                        <span class="font-semibold text-gray-600">{{ $riskStats['not_started'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">In Progress</span>
                        <span class="font-semibold text-blue-600">{{ $riskStats['in_progress'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Pending Verification</span>
                        <span class="font-semibold text-amber-600">{{ $riskStats['pending_verification'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">On Hold</span>
                        <span class="font-semibold text-orange-600">{{ $riskStats['on_hold'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Complete</span>
                        <span class="font-semibold text-green-600">{{ $riskStats['completed'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Overdue</span>
                        <span class="font-semibold text-red-600">{{ $riskStats['overdue'] }}</span>
                    </div>
                </div>

                <a href="{{ route('risk-treatments.index') }}"
                   class="mt-4 inline-flex text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                    <span>View Risk Treatments</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="1.8"
                        stroke-linecap="round" stroke-linejoin="round"
                        class="size-4 shrink-0">
                        <path d="m9 18 6-6-6-6" />
                    </svg>
                </a>

            </div>


            {{-- AUDIT CARD --}}

            <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-4 dark:border-[#355443] dark:bg-[#17251D]">

                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-[#286B57] dark:text-[#A9D5BA]">
                        Audit Findings
                    </h3>

                    <span class="rounded-lg bg-[#DCE9E1] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                        AUDIT
                    </span>
                </div>

                <div class="mt-3 flex items-end justify-between">
                    <div>
                        <p class="text-3xl font-bold text-gray-800 dark:text-white">
                            {{ $auditStats['total_findings'] }}
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            Audit Findings
                        </p>
                    </div>

                    <p class="text-2xl font-bold text-[#286B57] dark:text-[#B7ED4B]">
                        {{ $auditStats['average_progress'] }}%
                    </p>
                </div>

                <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
                    <div
                        class="h-full rounded-full bg-[#286B57] dark:bg-[#8EBF9F]"
                        style="width: {{ $auditStats['average_progress'] }}%"
                    ></div>
                </div>

                <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    {{ $auditStats['total_actions'] }} Action Plans
                </p>

                <div class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Not Started</span>
                        <span class="font-semibold text-gray-600 dark:text-gray-300">{{ $auditStats['not_started'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">In Progress</span>
                        <span class="font-semibold text-blue-600">{{ $auditStats['in_progress'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Pending Verification</span>
                        <span class="font-semibold text-amber-600">{{ $auditStats['pending_verification'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">On Hold</span>
                        <span class="font-semibold text-orange-600">{{ $auditStats['on_hold'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Complete</span>
                        <span class="font-semibold text-green-600">{{ $auditStats['completed'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Overdue Action Plans</span>
                        <span class="font-semibold text-red-600">{{ $auditStats['overdue'] }}</span>
                    </div>
                </div>

                <a href="{{ route('audit-findings.index') }}"
                   class="mt-4 inline-flex text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                    <span>View Audit Findings</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="1.8"
                        stroke-linecap="round" stroke-linejoin="round"
                        class="size-4 shrink-0">
                        <path d="m9 18 6-6-6-6" />
                    </svg>
                </a>

            </div>


            {{-- PROJECT ACTIVITY CARD --}}

            <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-4 dark:border-[#355443] dark:bg-[#17251D]">

                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-[#286B57] dark:text-[#A9D5BA]">
                        Project Activity
                    </h3>

                    <span class="rounded-lg bg-[#DCE9E1] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                        ACTIVITY
                    </span>
                </div>

                <div class="mt-3 flex items-end justify-between">
                    <div>
                        <p class="text-3xl font-bold text-gray-800 dark:text-white">
                            {{ $activityStats['total'] }}
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            Total Activities
                        </p>
                    </div>

                    <p class="text-2xl font-bold text-[#286B57] dark:text-[#B7ED4B]">
                        {{ $activityStats['average_progress'] }}%
                    </p>
                </div>

                <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
                    <div
                        class="h-full rounded-full bg-[#286B57] dark:bg-[#8EBF9F]"
                        style="width: {{ $activityStats['average_progress'] }}%"
                    ></div>
                </div>

                <div class="mt-4 space-y-2 text-sm">

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Complete</span>
                        <span class="font-semibold text-green-600">{{ $activityStats['completed'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">In Progress</span>
                        <span class="font-semibold text-blue-600">{{ $activityStats['in_progress'] }}</span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Planned</span>
                        <span class="font-semibold text-gray-600 dark:text-gray-300">{{ $activityStats['planned'] }}</span>
                    </div>

                    <div class="pt-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600 dark:text-gray-300">Overdue</span>
                            <span class="font-semibold text-red-600">{{ $activityStats['overdue'] }}</span>
                        </div>
                    </div>

                </div>

                <a href="{{ route('project-activities.index') }}"
                   class="mt-4 inline-flex text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                    <span>View Project Activities</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="1.8"
                        stroke-linecap="round" stroke-linejoin="round"
                        class="size-4 shrink-0">
                        <path d="m9 18 6-6-6-6" />
                    </svg>
                </a>

            </div>

        </div>
    </div>


    {{-- ========================================= --}}
    {{-- DETAILED RTP BREAKDOWN --}}
    {{-- ========================================= --}}

    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">

        <div class="mb-5">
            <h2 class="text-lg font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                Risk Treatment Plan Breakdown
            </h2>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Distribution of risk treatments by risk level, including their progress and overdue status.
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1100px] text-sm">
                <thead class="bg-[#286B57] text-xs uppercase text-white dark:bg-[#204D3D]">
                    <tr>
                        <th class="px-4 py-3 text-left">Risk Level</th>
                        <th class="px-4 py-3 text-center">Total</th>
                        <th class="px-4 py-3 text-center">Not Started</th>
                        <th class="px-4 py-3 text-center">In Progress</th>
                        <th class="px-4 py-3 text-center">Pending Verification</th>
                        <th class="px-4 py-3 text-center">On Hold</th>
                        <th class="px-4 py-3 text-center">Complete</th>
                        <th class="px-4 py-3 text-center">Overdue</th>
                        <th class="px-4 py-3 text-left">Average Progress</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-[#D7E3DB] dark:divide-[#355443]">

                    @foreach ($riskStats['risk_levels'] as $level)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-gray-700 dark:text-gray-200">
                                {{ $level['label'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-gray-700 dark:text-gray-200">
                                {{ $level['total'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-gray-600 dark:text-gray-300">
                                {{ $level['not_started'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-blue-600">
                                {{ $level['in_progress'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-amber-600">
                                {{ $level['pending_verification'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-orange-600">
                                {{ $level['on_hold'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-green-600">
                                {{ $level['complete'] }}
                            </td>

                            <td class="px-4 py-3 text-center text-red-600">
                                {{ $level['overdue'] }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
                                        <div
                                            class="h-full rounded-full bg-[#286B57] dark:bg-[#8EBF9F]"
                                            style="width: {{ $level['average_progress'] }}%"
                                        ></div>
                                    </div>

                                    <span class="w-10 text-right font-semibold text-gray-700 dark:text-gray-200">
                                        {{ $level['average_progress'] }}%
                                    </span>
                                </div>
                            </td>
                        </tr>
                    @endforeach

                </tbody>

            </table>
        </div>

        <div class="mt-4 text-right">
            <a href="{{ route('risk-treatments.index') }}"
               class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                <span>Open Risk Treatment Plan</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.8"
                    stroke-linecap="round" stroke-linejoin="round"
                    class="size-4 shrink-0">
                    <path d="m9 18 6-6-6-6" />
                </svg>
            </a>
        </div>

    </div>


    {{-- ========================================= --}}
    {{-- DETAILED AUDIT BREAKDOWN --}}
    {{-- ========================================= --}}

    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">

        <div class="mb-5">
            <h2 class="text-lg font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                Audit Findings Breakdown
            </h2>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Findings by audit type and category, together with corrective action plan progress.
            </p>
        </div>
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div class="rounded-lg border border-[#D7E3DB] bg-white p-4 dark:border-[#355443] dark:bg-[#1D3025]">
                <p class="text-xs font-medium text-center text-gray-500 dark:text-gray-400">Internal NC</p>
                <p class="mt-2 text-2xl font-bold text-center text-gray-800 dark:text-white">
                    {{ $auditStats['internal_nc'] }}
                </p>
            </div>
            <div class="rounded-lg border border-[#D7E3DB] bg-white p-4 dark:border-[#355443] dark:bg-[#1D3025]">
                <p class="text-xs font-medium text-center text-gray-500 dark:text-gray-400">Internal OFI</p>
                <p class="mt-2 text-2xl font-bold text-center text-gray-800 dark:text-white">
                    {{ $auditStats['internal_ofi'] }}
                </p>
            </div>
            <div class="rounded-lg border border-[#D7E3DB] bg-white p-4 dark:border-[#355443] dark:bg-[#1D3025]">
                <p class="text-xs font-medium text-center text-gray-500 dark:text-gray-400">External NC</p>
                <p class="mt-2 text-2xl font-bold text-center text-gray-800 dark:text-white">
                    {{ $auditStats['external_nc'] }}
                </p>
            </div>
            <div class="rounded-lg border border-[#D7E3DB] bg-white p-4 dark:border-[#355443] dark:bg-[#1D3025]">
                <p class="text-xs font-medium text-center text-gray-500 dark:text-gray-400">External OFI</p>
                <p class="mt-2 text-2xl font-bold text-center text-gray-800 dark:text-white">
                    {{ $auditStats['external_ofi'] }}
                </p>
            </div>

        </div>

        <div class="mt-6 border-t border-[#C8DCCF] pt-5 dark:border-[#355443]">

            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                <div>
                    <h3 class="font-semibold text-gray-800 dark:text-white">
                        Action Plan Progress
                    </h3>

                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $auditStats['total_actions'] }} action plans across all audit findings
                    </p>
                </div>

                <p class="text-2xl font-bold text-[#286B57] dark:text-[#B7ED4B]">
                    {{ $auditStats['average_progress'] }}%
                </p>
            </div>

            <div class="mt-3 h-3 overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
                <div
                    class="h-full rounded-full bg-[#286B57] dark:bg-[#8EBF9F]"
                    style="width: {{ $auditStats['average_progress'] }}%"
                ></div>
            </div>
            <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <div>
                    <p class="text-center text-xl font-bold text-gray-700 dark:text-gray-200">
                        {{ $auditStats['not_started'] }}
                    </p>
                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">Not Started</p>
                </div>
                <div>
                    <p class="text-center text-xl font-bold text-blue-600">
                        {{ $auditStats['in_progress'] }}
                    </p>
                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">In Progress</p>
                </div>
                <div>
                    <p class="text-center text-xl font-bold text-amber-600">
                        {{ $auditStats['pending_verification'] }}
                    </p>
                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">Pending Verification</p>
                </div>
                <div>
                    <p class="text-center text-xl font-bold text-orange-600">
                        {{ $auditStats['on_hold'] }}
                    </p>
                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">On Hold</p>
                </div>
                <div>
                    <p class="text-center text-xl font-bold text-green-600">
                        {{ $auditStats['completed'] }}
                    </p>
                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">Complete</p>
                </div>
                <div>
                    <p class="text-center text-xl font-bold text-red-600">
                        {{ $auditStats['overdue'] }}
                    </p>
                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">Overdue</p>
                </div>
            </div>
        </div>
        <div class="mt-5 text-right">
            <a href="{{ route('audit-findings.index') }}"
               class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                <span>Open Audit Findings</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.8"
                    stroke-linecap="round" stroke-linejoin="round"
                    class="size-4 shrink-0">
                    <path d="m9 18 6-6-6-6" />
                </svg>
            </a>
        </div>

    </div>


    {{-- ========================================= --}}
    {{-- PROJECT ACTIVITY PHASE BREAKDOWN --}}
    {{-- ========================================= --}}

    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">

        <div class="mb-5">
            <h2 class="text-lg font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                Project Activity by Phase
            </h2>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Progress of activities under each implementation schedule phase.
            </p>
        </div>

        <div class="space-y-5">

            @foreach ($phaseStats as $phase)
                <div>

                    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">

                        <div>
                            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                                {{ $phase['name'] }}
                            </p>

                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ $phase['completed'] }} of {{ $phase['total'] }} activities completed
                            </p>
                        </div>

                        <p class="text-sm font-bold text-[#286B57] dark:text-[#B7ED4B]">
                            {{ $phase['average_progress'] }}%
                        </p>

                    </div>

                    <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-[#DCE7E0] dark:bg-[#304438]">
                        <div
                            class="h-full rounded-full bg-[#286B57] transition-all duration-500 dark:bg-[#8EBF9F]"
                            style="width: {{ $phase['average_progress'] }}%"
                        ></div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-6 grid grid-cols-5 gap-2 pt-5">
            <div>
                <p class="text-center text-xl font-bold text-gray-800 dark:text-white">
                    {{ $activityStats['total'] }}
                </p>
                <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                    Total Activities
                </p>
            </div>
            <div>
                <p class="text-center text-xl font-bold text-gray-600 dark:text-gray-300">
                    {{ $activityStats['planned'] }}
                </p>
                <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                    Planned
                </p>
            </div>
            <div>
                <p class="text-center text-xl font-bold text-blue-600">
                    {{ $activityStats['in_progress'] }}
                </p>
                <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                    In Progress
                </p>
            </div>
            <div>
                <p class="text-center text-xl font-bold text-green-600">
                    {{ $activityStats['completed'] }}
                </p>
                <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                    Complete
                </p>
            </div>
            <div>
                <p class="text-center text-xl font-bold text-red-600">
                    {{ $activityStats['overdue'] }}
                </p>
                <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                    Overdue
                </p>
            </div>

        </div>

        <div class="mt-5 text-right">
            <a href="{{ route('project-activities.index') }}"
               class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                <span>Open Project Activities</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.8"
                    stroke-linecap="round" stroke-linejoin="round"
                    class="size-4 shrink-0">
                    <path d="m9 18 6-6-6-6" />
                </svg>
            </a>
        </div>

    </div>


    {{-- ========================================= --}}
    {{-- ATTENTION REQUIRED --}}
    {{-- ========================================= --}}

    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">

        <div class="mb-5">
            <h2 class="text-lg font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                Attention Required
            </h2>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Items that may require follow-up or management attention.
            </p>
        </div>

        @if ($overview['overdue'] > 0)

            <div class="space-y-3">

                @if ($riskStats['overdue'] > 0)
                    <a href="{{ route('risk-treatments.index') }}"
                       class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-4 transition hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30 dark:hover:bg-red-950/50">

                        <div>
                            <p class="font-semibold text-red-800 dark:text-red-300">
                                Overdue Risk Treatments
                            </p>
                            <p class="mt-1 text-xs text-red-700 dark:text-red-400">
                                Risk treatments past their target dates
                            </p>
                        </div>

                        <span class="text-xl font-bold text-red-600">
                            {{ $riskStats['overdue'] }}
                        </span>

                    </a>
                @endif

                @if ($auditStats['overdue'] > 0)
                    <a href="{{ route('audit-findings.index') }}"
                       class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-4 transition hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30 dark:hover:bg-red-950/50">

                        <div>
                            <p class="font-semibold text-red-800 dark:text-red-300">
                                Overdue Audit Action Plans
                            </p>
                            <p class="mt-1 text-xs text-red-700 dark:text-red-400">
                                Action plans past their completion dates
                            </p>
                        </div>

                        <span class="text-xl font-bold text-red-600">
                            {{ $auditStats['overdue'] }}
                        </span>

                    </a>
                @endif

                @if ($activityStats['overdue'] > 0)
                    <a href="{{ route('project-activities.index') }}"
                       class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-4 transition hover:bg-red-100 dark:border-red-900 dark:bg-red-950/30 dark:hover:bg-red-950/50">

                        <div>
                            <p class="font-semibold text-red-800 dark:text-red-300">
                                Overdue Project Activities
                            </p>
                            <p class="mt-1 text-xs text-red-700 dark:text-red-400">
                                Activities past their expected end dates
                            </p>
                        </div>

                        <span class="text-xl font-bold text-red-600">
                            {{ $activityStats['overdue'] }}
                        </span>

                    </a>
                @endif
            </div>

        @else

            <div class="rounded-lg border border-[#C8DCCF] bg-white p-5 text-center dark:border-[#355443] dark:bg-[#1D3025]">
                <p class="font-semibold text-green-700 dark:text-green-400">
                    No outstanding attention items
                </p>

                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    There are currently no overdue items.
                </p>
            </div>

        @endif

    </div>

</div>
