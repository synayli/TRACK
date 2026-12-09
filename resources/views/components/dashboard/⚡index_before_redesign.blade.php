<?php

use App\Models\RiskTreatment;
use App\Models\AuditFinding;
use App\Models\ProjectActivity;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    public function with(): array
    {
        $companyId = Auth::user()->company_id;

        // Get records belonging only to the logged-in user's company.
        $risks = RiskTreatment::where('company_id', $companyId);

        $findings = AuditFinding::where('company_id', $companyId)
            ->with('actions')
            ->get();

        // Count actual activities, excluding phase headings.
        $activities = ProjectActivity::where('company_id', $companyId)
            ->where('row_type', 'activity');

        // RTP overdue calculation.
        $overdueRisks = (clone $risks)
            ->whereNotIn('status', ['closed'])
            ->whereRaw(
                'COALESCE(revised_target_date, target_date) < ?',
                [today()->toDateString()]
            );

        // Project Activity overdue calculation.
        $overdueActivities = (clone $activities)
            ->whereNotIn('status', ['completed'])
            ->whereNotNull('actual_start_date')
            ->whereNotNull('duration_days')
            ->whereRaw(
                'DATE_ADD(actual_start_date, INTERVAL CEIL(duration_days) - 1 DAY) < ?',
                [today()->toDateString()]
            );

        // Audit Finding status calculations.
        $completedFindings = $findings->filter(
            fn ($finding) =>
                $finding->actions->isNotEmpty()
                && $finding->actions->every(
                    fn ($action) => $action->status === 'closed'
                )
        );

        $inProgressFindings = $findings->filter(
            fn ($finding) =>
                $finding->actions->contains('status', 'in_progress')
        );

        $overdueFindings = $findings->filter(
            fn ($finding) =>
                $finding->actions->contains(
                    fn ($action) => (
                        $dueDate = $action->revised_completion_date
                            ?? $action->completion_date
                    )
                    && $action->status !== 'closed'
                    && $dueDate->lt(today())
                )
        );

        // Individual tracker statistics.
        $riskStats = [
            'total' => (clone $risks)->count(),
            'completed' => (clone $risks)->where('status', 'closed')->count(),
            'in_progress' => (clone $risks)->where('status', 'in_progress')->count(),
            'overdue' => (clone $overdueRisks)->count(),
        ];

        $auditStats = [
            'total' => $findings->count(),
            'completed' => $completedFindings->count(),
            'in_progress' => $inProgressFindings->count(),
            'overdue' => $overdueFindings->count(),
        ];

        $activityStats = [
            'total' => (clone $activities)->count(),
            'completed' => (clone $activities)->where('status', 'completed')->count(),
            'in_progress' => (clone $activities)->where('status', 'in_progress')->count(),
            'overdue' => (clone $overdueActivities)->count(),
        ];

        // Combined statistics for the dashboard overview.
        $total = $riskStats['total']
            + $auditStats['total']
            + $activityStats['total'];

        $completed = $riskStats['completed']
            + $auditStats['completed']
            + $activityStats['completed'];

        $inProgress = $riskStats['in_progress']
            + $auditStats['in_progress']
            + $activityStats['in_progress'];

        $overdue = $riskStats['overdue']
            + $auditStats['overdue']
            + $activityStats['overdue'];

        return [
            'riskStats' => $riskStats,
            'auditStats' => $auditStats,
            'activityStats' => $activityStats,

            'overview' => [
                'total' => $total,
                'completed' => $completed,
                'in_progress' => $inProgress,
                'overdue' => $overdue,
            ],
        ];
    }
};
?>

<div>
        <div class="flex flex-col gap-6">

            {{-- Dashboard heading --}}
            <div>
                <h1 class="text-2xl font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                    TRACK Dashboard
                </h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Overview of your company's risk, audit and project activities.
                </p>
            </div>

            {{-- Overall summary --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

                @foreach ([
                    ['label' => 'Total Items', 'value' => $overview['total'], 'color' => 'text-[#286B57]'],
                    ['label' => 'Completed', 'value' => $overview['completed'], 'color' => 'text-green-600'],
                    ['label' => 'In Progress', 'value' => $overview['in_progress'], 'color' => 'text-blue-600'],
                    ['label' => 'Overdue', 'value' => $overview['overdue'], 'color' => 'text-red-600'],
                ] as $item)
                    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                            {{ $item['label'] }}
                        </p>
                        <p class="mt-2 text-3xl font-bold {{ $item['color'] }}">
                            {{ $item['value'] }}
                        </p>
                    </div>
                @endforeach

            </div>

            {{-- Tracker summaries --}}
            <div>
                <h2 class="mb-4 text-lg font-bold text-[#204D3D] dark:text-[#D9E9DF]">
                    Tracker Overview
                </h2>

                <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">

                    {{-- Risk Treatment Plan --}}
                    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">
                        <div class="flex items-center justify-between">
                            <h3 class="font-bold text-[#286B57] dark:text-[#A9D5BA]">
                                Risk Treatment Plan
                            </h3>
                            <span class="rounded-lg bg-[#DCE9E1] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                                RTP
                            </span>
                        </div>

                        <p class="mt-5 text-3xl font-bold text-gray-800 dark:text-white">
                            {{ $riskStats['total'] }}
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Total Risk Treatments</p>

                        <div class="mt-5 space-y-3 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">Completed</span>
                                <span class="font-semibold text-green-600">{{ $riskStats['completed'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">In Progress</span>
                                <span class="font-semibold text-blue-600">{{ $riskStats['in_progress'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">Overdue</span>
                                <span class="font-semibold text-red-600">{{ $riskStats['overdue'] }}</span>
                            </div>
                        </div>

                        <a href="{{ route('risk-treatments.index') }}"
                        class="mt-6 inline-flex text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                            View Risk Treatments →
                        </a>
                    </div>

                    {{-- Audit Findings --}}
                    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">
                        <div class="flex items-center justify-between">
                            <h3 class="font-bold text-[#286B57] dark:text-[#A9D5BA]">
                                Audit Findings
                            </h3>
                            <span class="rounded-lg bg-[#DCE9E1] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                                AUDIT
                            </span>
                        </div>

                        <p class="mt-5 text-3xl font-bold text-gray-800 dark:text-white">
                            {{ $auditStats['total'] }}
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Total Audit Findings</p>

                        <div class="mt-5 space-y-3 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">Completed</span>
                                <span class="font-semibold text-green-600">{{ $auditStats['completed'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">In Progress</span>
                                <span class="font-semibold text-blue-600">{{ $auditStats['in_progress'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">Overdue</span>
                                <span class="font-semibold text-red-600">{{ $auditStats['overdue'] }}</span>
                            </div>
                        </div>

                        <a href="{{ route('audit-findings.index') }}"
                        class="mt-6 inline-flex text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                            View Audit Findings →
                        </a>
                    </div>

                    {{-- Project Activity --}}
                    <div class="rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] p-5 dark:border-[#355443] dark:bg-[#17251D]">
                        <div class="flex items-center justify-between">
                            <h3 class="font-bold text-[#286B57] dark:text-[#A9D5BA]">
                                Project Activity
                            </h3>
                            <span class="rounded-lg bg-[#DCE9E1] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#294638] dark:text-[#B7ED4B]">
                                ACTIVITY
                            </span>
                        </div>

                        <p class="mt-5 text-3xl font-bold text-gray-800 dark:text-white">
                            {{ $activityStats['total'] }}
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Total Activities</p>

                        <div class="mt-5 space-y-3 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">Completed</span>
                                <span class="font-semibold text-green-600">{{ $activityStats['completed'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">In Progress</span>
                                <span class="font-semibold text-blue-600">{{ $activityStats['in_progress'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600 dark:text-gray-300">Overdue</span>
                                <span class="font-semibold text-red-600">{{ $activityStats['overdue'] }}</span>
                            </div>
                        </div>

                        <a href="{{ route('project-activities.index') }}"
                        class="mt-6 inline-flex text-sm font-semibold text-[#286B57] hover:underline dark:text-[#B7ED4B]">
                            View Project Activities →
                        </a>
                    </div>

                </div>
            </div>

        </div>
</div>