<?php

use App\Models\Project;
use App\Models\Risk;
use App\Models\RiskTreatment;
use App\Models\RiskTreatmentActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination, WithFileUploads;

    public string $search = '';
    public string $projectFilter = '';
    public string $levelFilter = '';
    public string $statusFilter = '';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;

    public ?int $editingRiskId = null;

    public string $project_id = '';
    public string $risk_id = '';
    public string $description = '';
    public string $risk_level = 'medium';
    public string $treatment_action = '';
    public string $assigned_to = '';
    public string $target_date = '';
    public string $revised_target_date = '';
    public string $status = 'not_started';
    public int $progress = 0;
    public string $progress_remarks = '';
    public string $issue_status = 'no_issue';
    public string $issue_blocker = '';
    public string $action_resolution = '';
    public string $evidence_reference = '';
    public string $remarks = '';

    public array $evidenceFiles = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedProjectFilter(): void
    {
        $this->resetPage();
    }

    public function updatedLevelFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedProjectId(): void
    {
        $this->risk_id = '';
        $this->risk_level = 'medium';
    }

    public function updatedRiskId(): void
    {
        $risk = Risk::query()
            ->where('project_id', $this->project_id)
            ->where('risk_id', $this->risk_id)
            ->first();

        if ($risk) {
            $this->risk_level = $risk->risk_level;
        } else {
            $this->risk_level = 'medium';
        }
    }

    private function resetForm(): void
    {
        $this->project_id = '';
        $this->risk_id = '';
        $this->description = '';
        $this->risk_level = 'medium';
        $this->treatment_action = '';
        $this->assigned_to = '';
        $this->target_date = '';
        $this->revised_target_date = '';
        $this->status = 'not_started';
        $this->progress = 0;
        $this->progress_remarks = '';
        $this->issue_status = 'no_issue';
        $this->issue_blocker = '';
        $this->action_resolution = '';
        $this->evidence_reference = '';
        $this->remarks = '';
        $this->evidenceFiles = [];
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->resetForm();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingRiskId = null;
    }

    private function validationRules(): array
    {
        return [
            'project_id' => [
                'required',
                Rule::exists('projects', 'id')
                    ->where('risk_tracking_enabled', true),
            ],

           'risk_id' => [
                'required',
                'string',
                'max:255',
                Rule::exists('risks', 'risk_id')
                    ->where('project_id', $this->project_id),
            ],

            'description' => ['required', 'string'],

            'risk_level' => [
                'required',
                Rule::in([
                    'very_high',
                    'high',
                    'medium',
                    'low',
                    'very_low',
                ]),
            ],

            'treatment_action' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'target_date' => ['nullable', 'date'],
            'revised_target_date' => [
                'nullable',
                'date',
                'after_or_equal:target_date',
            ],

            'status' => [
                'required',
                Rule::in([
                    'not_started',
                    'in_progress',
                    'pending_verification',
                    'closed',
                    'on_hold',
                ]),
            ],

            'progress' => ['required', 'integer', 'min:0', 'max:100'],
            'progress_remarks' => ['nullable', 'string'],

            'issue_status' => [
                'required',
                Rule::in(['no_issue', 'open', 'resolved']),
            ],

            'issue_blocker' => ['nullable', 'string'],
            'action_resolution' => ['nullable', 'string'],
            'evidence_reference' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],

            'evidenceFiles' => ['nullable', 'array', 'max:5'],

            'evidenceFiles.*' => [
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
                'max:10240',
            ],
        ];
    }

    private function prepareValidatedData(array $validated): array
    {
        // Find the registered risk belonging to the selected project.
        $riskRecord = Risk::query()
            ->where('project_id', $validated['project_id'])
            ->where('risk_id', $validated['risk_id'])
            ->firstOrFail();

        // Save the actual relationship to the Risk Register.
        $validated['risk_record_id'] = $riskRecord->id;

        // Always use the risk level from the registered risk.
        $validated['risk_level'] = $riskRecord->risk_level;

        $validated['assigned_to'] = $validated['assigned_to'] ?: null;
        $validated['target_date'] = $validated['target_date'] ?: null;
        $validated['revised_target_date'] =
            $validated['revised_target_date'] ?: null;

        unset($validated['evidenceFiles']);

        return $validated;
    }

    private function uploadEvidence(RiskTreatment $risk, array $files): void
    {
        foreach ($files as $file) {
            $path = $file->store('risk-treatment-evidence', 'local');

            $risk->evidence()->create([
                'uploaded_by' => auth()->id(),
                'original_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
            ]);

            $risk->activities()->create([
                'user_id' => auth()->id(),
                'action' => 'evidence_uploaded',
                'description' => 'Uploaded evidence: '.$file->getClientOriginalName(),
                'new_values' => [
                    'file_name' => $file->getClientOriginalName(),
                ],
            ]);
        }
    }

    public function save(): void
    {
        $validated = $this->validate($this->validationRules());

        $files = $this->evidenceFiles;
        $validated = $this->prepareValidatedData($validated);

        $storedPaths = [];

        try {
            DB::transaction(function () use (
                $validated,
                $files,
                &$storedPaths
            ) {
                $risk = RiskTreatment::create($validated);

                $risk->activities()->create([
                    'user_id' => auth()->id(),
                    'action' => 'created',
                    'description' => 'Created risk treatment activity.',
                    'new_values' => $validated,
                ]);

                foreach ($files as $file) {
                    $path = $file->store('risk-treatment-evidence', 'local');

                    $storedPaths[] = $path;

                    $risk->evidence()->create([
                        'uploaded_by' => auth()->id(),
                        'original_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                    ]);

                    $risk->activities()->create([
                        'user_id' => auth()->id(),
                        'action' => 'evidence_uploaded',
                        'description' => 'Uploaded evidence: '.$file->getClientOriginalName(),
                        'new_values' => [
                            'file_name' => $file->getClientOriginalName(),
                        ],
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        $this->closeCreateModal();

        session()->flash(
            'success',
            'Risk treatment activity created successfully.'
        );
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();
        $this->resetForm();

        $risk = RiskTreatment::with([
            'evidence.uploader',
            'activities.user',
        ])->findOrFail($id);

        $this->editingRiskId = $risk->id;

        $this->project_id = (string) $risk->project_id;
        $this->risk_id = $risk->risk_id;
        $this->description = $risk->description;
        $this->risk_level = $risk->risk_level;
        $this->treatment_action = $risk->treatment_action ?? '';
        $this->assigned_to = $risk->assigned_to
            ? (string) $risk->assigned_to
            : '';

        $this->target_date = $risk->target_date?->format('Y-m-d') ?? '';
        $this->revised_target_date =
            $risk->revised_target_date?->format('Y-m-d') ?? '';

        $this->status = $risk->status;
        $this->progress = $risk->progress;
        $this->progress_remarks = $risk->progress_remarks ?? '';
        $this->issue_status = $risk->issue_status;
        $this->issue_blocker = $risk->issue_blocker ?? '';
        $this->action_resolution = $risk->action_resolution ?? '';
        $this->evidence_reference = $risk->evidence_reference ?? '';
        $this->remarks = $risk->remarks ?? '';

        $this->showEditModal = true;
    }

    public function updateRisk(): void
    {
        $validated = $this->validate($this->validationRules());

        $files = $this->evidenceFiles;

        $validated = $this->prepareValidatedData($validated);

        $risk = RiskTreatment::findOrFail($this->editingRiskId);

        $oldValues = $risk->only(array_keys($validated));

        $storedPaths = [];

        try {
            DB::transaction(function () use (
                $risk,
                $validated,
                $oldValues,
                $files,
                &$storedPaths
            ) {
                $risk->update($validated);

                $newValues = $risk->fresh()->only(array_keys($validated));

                $changes = [];

                foreach ($newValues as $field => $newValue) {
                    if (($oldValues[$field] ?? null) != $newValue) {
                        $changes[$field] = [
                            'old' => $oldValues[$field] ?? null,
                            'new' => $newValue,
                        ];
                    }
                }

                if (!empty($changes)) {
                    $risk->activities()->create([
                        'user_id' => auth()->id(),
                        'action' => 'updated',
                        'description' => 'Updated risk treatment activity.',
                        'old_values' => collect($changes)
                            ->map(fn ($change) => $change['old'])
                            ->all(),
                        'new_values' => collect($changes)
                            ->map(fn ($change) => $change['new'])
                            ->all(),
                    ]);
                }

                foreach ($files as $file) {
                    $path = $file->store('risk-treatment-evidence', 'local');

                    $storedPaths[] = $path;

                    $risk->evidence()->create([
                        'uploaded_by' => auth()->id(),
                        'original_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                    ]);

                    $risk->activities()->create([
                        'user_id' => auth()->id(),
                        'action' => 'evidence_uploaded',
                        'description' => 'Uploaded evidence: '.$file->getClientOriginalName(),
                        'new_values' => [
                            'file_name' => $file->getClientOriginalName(),
                        ],
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        $this->closeEditModal();

        session()->flash(
            'success',
            'Risk treatment activity updated successfully.'
        );
    }

    public function deleteEvidence(int $evidenceId): void
    {
        $evidence = \App\Models\RiskTreatmentEvidence::query()
            ->where('risk_treatment_id', $this->editingRiskId)
            ->findOrFail($evidenceId);

        $risk = RiskTreatment::findOrFail($this->editingRiskId);

        $fileName = $evidence->original_name;
        $filePath = $evidence->file_path;

        DB::transaction(function () use ($evidence, $risk, $fileName) {
            $evidence->delete();

            $risk->activities()->create([
                'user_id' => auth()->id(),
                'action' => 'evidence_deleted',
                'description' => 'Deleted evidence: '.$fileName,
                'old_values' => [
                    'file_name' => $fileName,
                ],
            ]);
        });

        Storage::disk('local')->delete($filePath);

        session()->flash('success', 'Evidence deleted successfully.');
    }

    public function with(): array
    {
        $query = RiskTreatment::query()
            ->with(['project.client', 'assignee'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('risk_id', 'like', '%'.$this->search.'%')
                        ->orWhere('description', 'like', '%'.$this->search.'%')
                        ->orWhereHas('project', function ($projectQuery) {
                            $projectQuery
                                ->where('name', 'like', '%'.$this->search.'%')
                                ->orWhere('project_code', 'like', '%'.$this->search.'%');
                        });
                });
            })
            ->when($this->projectFilter, fn ($query) =>
                $query->where('project_id', $this->projectFilter)
            )
            ->when($this->levelFilter, fn ($query) =>
                $query->where('risk_level', $this->levelFilter)
            )
            ->when($this->statusFilter, fn ($query) =>
                $query->where('status', $this->statusFilter)
            );

        $risks = $query->latest()->paginate(10);

        $allRisks = RiskTreatment::query();

        return [
            'risks' => $risks,

            'riskIdSuggestions' => $this->project_id
                ? Risk::query()
                    ->where('project_id', $this->project_id)
                    ->orderBy('risk_id')
                    ->pluck('risk_id')
                : collect(),

            'projects' => Project::where('risk_tracking_enabled', true)
                ->orderBy('name')
                ->get(),

            'staff' => User::orderBy('name')->get(),

            'totalRisks' => (clone $allRisks)->count(),

            'veryHighRisks' => (clone $allRisks)
                ->where('risk_level', 'very_high')->count(),

            'highRisks' => (clone $allRisks)
                ->where('risk_level', 'high')->count(),

            'openRisks' => (clone $allRisks)
                ->whereIn('status', [
                    'not_started',
                    'in_progress',
                    'pending_verification',
                    'on_hold',
                ])->count(),

            'closedRisks' => (clone $allRisks)
                ->where('status', 'closed')->count(),

            'overdueRisks' => (clone $allRisks)
                ->whereNotNull('target_date')
                ->whereRaw(
                    'COALESCE(revised_target_date, target_date) < ?',
                    [now()->toDateString()]
                )
                ->whereNotIn('status', ['closed'])
                ->count(),

            'openIssues' => (clone $allRisks)
                ->where('issue_status', 'open')->count(),

            'averageProgress' => round(
                (clone $allRisks)->avg('progress') ?? 0
            ),

            'implementationCounts' => [
                'not_started' => (clone $allRisks)->where('status', 'not_started')->count(),
                'in_progress' => (clone $allRisks)->where('status', 'in_progress')->count(),
                'pending_verification' => (clone $allRisks)->where('status', 'pending_verification')->count(),
                'closed' => (clone $allRisks)->where('status', 'closed')->count(),
                'on_hold' => (clone $allRisks)->where('status', 'on_hold')->count(),
            ],

            'issueCounts' => [
                'no_issue' => (clone $allRisks)->where('issue_status', 'no_issue')->count(),
                'open' => (clone $allRisks)->where('issue_status', 'open')->count(),
                'resolved' => (clone $allRisks)->where('issue_status', 'resolved')->count(),
            ],
        ];
    }
};
?>

<div class="min-h-screen bg-[#F3F7F5] px-4 py-8 text-[#263B33] dark:bg-[#17231D] dark:text-[#E4EEE8] sm:px-6 lg:px-8">

    <div class="mx-auto max-w-7xl space-y-7">

        {{-- Page Heading --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-medium text-[#719080] dark:text-[#A4B5AB]">
                    TRACK / Risk Management
                </p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">
                    Risk Treatment Plan
                </h1>
                <p class="mt-2 text-sm text-[#829188] dark:text-[#A4B5AB]">
                    Identify, monitor and manage project risks and their treatment actions.
                </p>
            </div>

            <button type="button" wire:click="openCreateModal"
                class="inline-flex items-center justify-center rounded-xl bg-[#286B57] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#205744]">
                + Add Risk
            </button>
        </div>

        {{-- Success Message --}}
        @if (session()->has('success'))
            <div class="rounded-xl border border-[#CDE5D5] bg-[#EAF5ED] px-5 py-3 text-sm font-medium text-[#386B4B] dark:border-[#365B47] dark:bg-[#203B2D] dark:text-[#B9E4C9]">
                {{ session('success') }}
            </div>
        @endif

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">

            <div class="rounded-2xl border border-[#E1EBE5] bg-white p-5 shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-sm font-medium text-[#829188] dark:text-[#A4B5AB]">Total Risks</p>
                <p class="mt-3 text-3xl font-bold">{{ $totalRisks }}</p>
                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">All recorded risks</p>
            </div>

            <div class="rounded-2xl border border-red-100 bg-white p-5 shadow-sm dark:border-red-900/50 dark:bg-[#22332B]">
                <p class="text-sm font-medium text-red-600 dark:text-red-400">Very High Risks</p>
                <p class="mt-3 text-3xl font-bold text-red-600 dark:text-red-400">{{ $veryHighRisks }}</p>
                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">Highest risk level</p>
            </div>

            <div class="rounded-2xl border border-orange-100 bg-white p-5 shadow-sm dark:border-orange-900/50 dark:bg-[#22332B]">
                <p class="text-sm font-medium text-orange-600 dark:text-orange-400">High Risks</p>
                <p class="mt-3 text-3xl font-bold text-orange-600 dark:text-orange-400">{{ $highRisks }}</p>
                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">High risk level</p>
            </div>

            <div class="rounded-2xl border border-[#E1EBE5] bg-white p-5 shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-sm font-medium text-[#829188] dark:text-[#A4B5AB]">Open Risks</p>
                <p class="mt-3 text-3xl font-bold text-[#B7791F]">{{ $openRisks }}</p>
                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">Require treatment or review</p>
            </div>

            <div class="rounded-2xl border border-[#E1EBE5] bg-white p-5 shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-sm font-medium text-[#829188] dark:text-[#A4B5AB]">Closed Risks</p>
                <p class="mt-3 text-3xl font-bold text-[#39805B]">{{ $closedRisks }}</p>
                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">Successfully closed</p>
            </div>

        </div>

        {{-- Additional Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-[#E1EBE5] bg-white p-4 dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-xs text-[#829188] dark:text-[#A4B5AB]">Overdue Risks</p>
                <p class="mt-1 text-2xl font-bold text-red-600">{{ $overdueRisks }}</p>
            </div>

            <div class="rounded-xl border border-[#E1EBE5] bg-white p-4 dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-xs text-[#829188] dark:text-[#A4B5AB]">Open Issues</p>
                <p class="mt-1 text-2xl font-bold text-orange-600">{{ $openIssues }}</p>
            </div>

            <div class="rounded-xl border border-[#E1EBE5] bg-white p-4 dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-xs text-[#829188] dark:text-[#A4B5AB]">Average Progress</p>
                <p class="mt-1 text-2xl font-bold text-[#39805B]">{{ $averageProgress }}%</p>
            </div>
        </div>

        {{-- Risk Register --}}
        <div class="overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">

            <div class="border-b border-[#E8EFEB] px-6 py-5 dark:border-[#35483E]">
                <h2 class="text-lg font-bold">Risk Register</h2>
                <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                    View and manage risks across your projects.
                </p>
            </div>

            {{-- Search and Filters --}}
            <div class="grid grid-cols-1 gap-3 border-b border-[#E8EFEB] bg-[#FAFCFB] p-5 dark:border-[#35483E] dark:bg-[#1D2D24] md:grid-cols-2 xl:grid-cols-4">

                <input type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search risk ID or description..."
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820]" />

                <select wire:model.live="projectFilter"
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm dark:border-[#45594E] dark:bg-[#192820]">
                    <option value="">All Projects</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}">{{ $project->name }} ({{ $project->project_code }})</option>
                    @endforeach
                </select>

                <select wire:model.live="levelFilter"
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm dark:border-[#45594E] dark:bg-[#192820]">
                    <option value="">All Risk Levels</option>
                    <option value="very_high">Very High</option>
                    <option value="high">High</option>
                    <option value="medium">Medium</option>
                    <option value="low">Low</option>
                    <option value="very_low">Very Low</option>
                </select>

                <select wire:model.live="statusFilter"
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm dark:border-[#45594E] dark:bg-[#192820]">
                    <option value="">All Statuses</option>
                    <option value="not_started">Not Started</option>
                    <option value="in_progress">In Progress</option>
                    <option value="pending_verification">Pending Verification</option>
                    <option value="closed">Closed</option>
                    <option value="on_hold">On Hold</option>
                </select>

            </div>

           
        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1400px] text-left text-sm">

                <thead class="bg-[#F5F8F6] text-xs uppercase tracking-wider text-[#718178] dark:bg-[#1D2D24] dark:text-[#A4B5AB]">
                    <tr>
                        <th class="px-6 py-4">Risk ID</th>
                        <th class="px-6 py-4">Project</th>
                        <th class="px-6 py-4">Description</th>
                        <th class="px-6 py-4">Risk Level</th>
                        <th class="px-6 py-4">Assigned To</th>
                        <th class="px-6 py-4">Target Date</th>
                        <th class="px-6 py-4">Days Remaining</th>
                        <th class="px-6 py-4">Schedule Status</th>
                        <th class="px-6 py-4">Progress</th>
                        <th class="px-6 py-4">Status</th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-[#E8EFEB] dark:divide-[#35483E]">

                    @forelse ($risks as $risk)
                        @php
                            $riskColors = [
                                'very_high' => 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
                                'high' => 'bg-orange-100 text-orange-700 dark:bg-orange-950 dark:text-orange-300',
                                'medium' => 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
                                'low' => 'bg-lime-100 text-lime-700 dark:bg-lime-950 dark:text-lime-300',
                                'very_low' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
                            ];

                            $statusColors = [
                                'not_started' => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                'in_progress' => 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
                                'pending_verification' => 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
                                'closed' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
                                'on_hold' => 'bg-orange-100 text-orange-700 dark:bg-orange-950 dark:text-orange-300',
                            ];

                            $scheduleColors = [
                                'On Track' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
                                'Overdue' => 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
                                'Closed' => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                'No Target Date' => 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
                            ];

                            // Use the revised date when available.
                            $effectiveDate = $risk->revised_target_date ?? $risk->target_date;

                            // Calculate days remaining.
                            $daysRemaining = $effectiveDate
                                ? (int) today()->diffInDays($effectiveDate, false)
                                : null;

                            // Determine schedule status.
                            if ($risk->status === 'closed') {
                                $scheduleStatus = 'Closed';
                            } elseif ($effectiveDate && $effectiveDate->lt(today())) {
                                $scheduleStatus = 'Overdue';
                            } elseif ($effectiveDate) {
                                $scheduleStatus = 'On Track';
                            } else {
                                $scheduleStatus = 'No Target Date';
                            }
                        @endphp

                        <tr class="transition hover:bg-[#F8FBF9] dark:hover:bg-[#293D32]">

                            {{-- Risk ID --}}
                            <td class="px-6 py-4 font-semibold text-[#386B59] dark:text-[#B9E4C9]">
                                {{ $risk->risk_id }}
                            </td>

                            {{-- Project --}}
                            <td class="px-6 py-4">
                                <p class="font-medium">{{ $risk->project->name }}</p>
                                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">
                                    {{ $risk->project->project_code }}
                                </p>
                            </td>

                            {{-- Description --}}
                            <td class="max-w-xs px-6 py-4">
                                <p class="line-clamp-2">{{ $risk->description }}</p>
                            </td>

                            {{-- Risk Level --}}
                            <td class="px-6 py-4">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $riskColors[$risk->risk_level] ?? '' }}">
                                    {{ ucwords(str_replace('_', ' ', $risk->risk_level)) }}
                                </span>
                            </td>

                            {{-- Assigned To --}}
                            <td class="px-6 py-4">
                                {{ $risk->assignee?->name ?? 'Unassigned' }}
                            </td>

                            {{-- Target Date --}}
                            <td class="px-6 py-4 text-[#718178] dark:text-[#A4B5AB]">
                                {{ $effectiveDate?->format('d M Y') ?? '—' }}

                                @if ($risk->revised_target_date)
                                    <p class="mt-1 text-xs text-[#B7791F]">Revised</p>
                                @endif
                            </td>

                            {{-- Days Remaining --}}
                            <td class="px-6 py-4">
                                @if ($daysRemaining !== null)
                                    <span class="font-semibold {{ $daysRemaining < 0 ? 'text-red-600 dark:text-red-400' : ($daysRemaining === 0 ? 'text-amber-600 dark:text-amber-400' : 'text-[#386B59] dark:text-[#B9E4C9]') }}">
                                        {{ $daysRemaining }}
                                    </span>
                                @else
                                    <span class="text-[#829188]">—</span>
                                @endif
                            </td>

                            {{-- Schedule Status --}}
                            <td class="px-6 py-4">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $scheduleColors[$scheduleStatus] }}">
                                    {{ $scheduleStatus }}
                                </span>
                            </td>

                            {{-- Progress --}}
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <div class="h-2 w-20 overflow-hidden rounded-full bg-[#E5EDE8] dark:bg-[#35483E]">
                                        <div class="h-full rounded-full bg-[#4C9873]" style="width: {{ $risk->progress }}%"></div>
                                    </div>
                                    <span class="text-xs font-medium">{{ $risk->progress }}%</span>
                                </div>
                            </td>

                            {{-- Implementation Status --}}
                            <td class="px-6 py-4">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusColors[$risk->status] ?? '' }}">
                                    {{ ucwords(str_replace('_', ' ', $risk->status)) }}
                                </span>
                            </td>

                            {{-- Actions --}}
                            <td class="px-6 py-4 text-right">
                                <button type="button"
                                    wire:click="openEditModal({{ $risk->id }})"
                                    class="rounded-lg border border-[#D5E3DC] bg-white px-3 py-2 text-xs font-semibold text-[#386B59] transition hover:bg-[#EDF5F0] dark:border-[#496353] dark:bg-[#24382D] dark:text-[#B9E4C9]">
                                    Edit
                                </button>
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="11" class="px-6 py-16 text-center">
                                <p class="text-sm font-semibold text-[#52665A] dark:text-[#C3D2C8]">
                                    No risk records found.
                                </p>
                                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">
                                    Add a risk to start managing your project's treatment plan.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>
    </div> {{-- Close Risk Register container --}}

    {{-- Shared Form Fields --}}
    @php
        $fieldClass = 'w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820]';
    @endphp

    {{-- Create Modal --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-[#17231E]/55 p-4 backdrop-blur-sm"
            wire:click.self="closeCreateModal"
            x-data
            @keydown.escape.window="$wire.closeCreateModal()">

            <div class="my-8 w-full max-w-3xl overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-2xl dark:border-[#45594E] dark:bg-[#22332B]">

                <div class="flex items-start justify-between border-b border-[#E8EFEB] px-6 py-5 dark:border-[#35483E]">
                    <div>
                        <h2 class="text-xl font-bold">Add Treatment Activity</h2>
                        <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                            Record a risk treatment activity and track its implementation.
                        </p>
                    </div>
                    <button type="button" wire:click="closeCreateModal"
                        class="rounded-lg p-2 text-[#829188] hover:bg-[#F0F5F2]">✕</button>
                </div>

                <form wire:submit="save">
                    <div class="max-h-[70vh] space-y-6 overflow-y-auto px-6 py-6">

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Risk Information</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Project *</label>
                                    <select wire:model.live="project_id" class="{{ $fieldClass }}">
                                        <option value="">Select a project</option>
                                        @foreach ($projects as $project)
                                            <option value="{{ $project->id }}">{{ $project->name }} ({{ $project->project_code }})</option>
                                        @endforeach
                                    </select>
                                    @error('project_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk ID *</label>

                                        <select
                                            wire:model.live="risk_id"
                                            class="{{ $fieldClass }}"
                                            @disabled(!$project_id)
                                        >
                                            <option value="">Select a Risk ID</option>

                                            @foreach ($riskIdSuggestions as $suggestion)
                                                <option value="{{ $suggestion }}">
                                                    {{ $suggestion }}
                                                </option>
                                            @endforeach
                                        </select>

                                        @if (!$project_id)
                                            <p class="mt-1 text-xs text-[#829188]">
                                                Select a project first to view its Risk IDs.
                                            </p>
                                        @elseif ($riskIdSuggestions->isEmpty())
                                            <p class="mt-1 text-xs text-[#829188]">
                                                No existing Risk IDs are recorded for this project yet.
                                            </p>
                                        @else
                                            <p class="mt-1 text-xs text-[#829188]">
                                                Select one of the existing Risk IDs for this project.
                                            </p>
                                        @endif

                                        @error('risk_id')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk Level</label>
                                        <div class="{{ $fieldClass }} bg-gray-100 cursor-not-allowed">
                                            {{ ucwords(str_replace('_', ' ', $risk_level)) }}
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Treatment Activity *</label>
                                    <textarea wire:model="description" rows="4" placeholder="Describe this specific treatment activity..." class="{{ $fieldClass }}"></textarea>
                                    @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Risk Owner (Person in Charge)</label>
                                    <select wire:model="assigned_to" class="{{ $fieldClass }}">
                                        <option value="">Unassigned</option>
                                        @foreach ($staff as $person)
                                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('assigned_to') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Implementation Details</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Treatment Action</label>
                                    <textarea wire:model="treatment_action" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('treatment_action') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Target Completion Date</label>
                                        <input type="date" wire:model="target_date" class="{{ $fieldClass }}">
                                        @error('target_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Revised Target Date</label>
                                        <input type="date" wire:model="revised_target_date" class="{{ $fieldClass }}">
                                        @error('revised_target_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Implementation Status</label>
                                        <select wire:model="status" class="{{ $fieldClass }}">
                                            <option value="not_started">Not Started</option>
                                            <option value="in_progress">In Progress</option>
                                            <option value="pending_verification">Pending Verification</option>
                                            <option value="closed">Closed</option>
                                            <option value="on_hold">On Hold</option>
                                        </select>
                                        @error('status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Progress (%)</label>
                                        <input type="number" wire:model="progress" min="0" max="100" class="{{ $fieldClass }}">
                                        @error('progress') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Progress Update</label>
                                    <textarea
                                        wire:model="progress_remarks"
                                        rows="3"
                                        class="{{ $fieldClass }}"
                                        placeholder="Describe the latest progress, updates or pending actions..."
                                    ></textarea>
                                    @error('progress_remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Issue Tracking</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Issue Status</label>
                                    <select wire:model="issue_status" class="{{ $fieldClass }}">
                                        <option value="no_issue">No Issue</option>
                                        <option value="open">Open</option>
                                        <option value="resolved">Resolved</option>
                                    </select>
                                    @error('issue_status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Issue / Blocker</label>
                                    <textarea wire:model="issue_blocker" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('issue_blocker') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Action / Resolution</label>
                                    <textarea wire:model="action_resolution" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('action_resolution') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Evidence and Follow-up</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Evidence / Reference</label>
                                    <input type="text" wire:model="evidence_reference" class="{{ $fieldClass }}">
                                    @error('evidence_reference') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Upload Supporting Evidence</label>
                                    <input type="file" wire:model="evidenceFiles" multiple
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                                        class="{{ $fieldClass }}">

                                    <p class="mt-2 text-xs text-[#789087]">PDF, DOC, DOCX, XLS, XLSX, JPG or PNG. Maximum 5 files, 10 MB each.</p>

                                    <div wire:loading wire:target="evidenceFiles" class="mt-2 text-xs text-[#527565]">Uploading files...</div>

                                    @error('evidenceFiles') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    @foreach ($errors->get('evidenceFiles.*') as $messages)
                                        @foreach ($messages as $message)
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @endforeach
                                    @endforeach

                                    @foreach ($evidenceFiles as $index => $file)
                                        <div class="mt-2 flex items-center justify-between rounded-lg bg-[#EDF4EF] px-3 py-2 text-xs dark:bg-[#263B30]">
                                            <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                                            <button type="button" wire:click="$set('evidenceFiles', [])" class="ml-3 font-semibold text-red-600">Clear</button>
                                        </div>
                                    @endforeach
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Remarks / Follow-up</label>
                                    <textarea wire:model="remarks" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-[#E8EFEB] bg-[#FAFCFB] px-6 py-4 dark:border-[#35483E] dark:bg-[#1D2D24] sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeCreateModal"
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold">Cancel</button>

                        <button type="submit" wire:loading.attr="disabled" wire:target="save"
                            class="rounded-xl bg-[#286B57] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#205744] disabled:opacity-60">
                            <span wire:loading.remove wire:target="save">Save Activity</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Edit Modal --}}
    @if ($showEditModal && $editingRiskId)
        @php
            $editingRisk = \App\Models\RiskTreatment::with([
                'evidence.uploader',
                'activities.user',
            ])->find($editingRiskId);
        @endphp

        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-[#17231E]/55 p-4 backdrop-blur-sm"
            wire:click.self="closeEditModal"
            x-data
            @keydown.escape.window="$wire.closeEditModal()">

            <div class="my-8 w-full max-w-3xl overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-2xl dark:border-[#45594E] dark:bg-[#22332B]">

                <div class="flex items-start justify-between border-b border-[#E8EFEB] px-6 py-5 dark:border-[#35483E]">
                    <div>
                        <h2 class="text-xl font-bold">Edit Treatment Activity</h2>
                        <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                            Update risk information, implementation progress and evidence.
                        </p>
                    </div>
                    <button type="button" wire:click="closeEditModal"
                        class="rounded-lg p-2 text-[#829188] hover:bg-[#F0F5F2]">✕</button>
                </div>

                <form wire:submit="updateRisk">
                    <div class="max-h-[70vh] space-y-6 overflow-y-auto px-6 py-6">

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Risk Information</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Project *</label>
                                    <select wire:model.live="project_id" class="{{ $fieldClass }}">
                                        <option value="">Select a project</option>
                                        @foreach ($projects as $project)
                                            <option value="{{ $project->id }}">{{ $project->project_code }} — {{ $project->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('project_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk ID *</label>

                                        <select
                                            wire:model.live="risk_id"
                                            class="{{ $fieldClass }}"
                                            @disabled(!$project_id)
                                        >
                                            <option value="">Select a Risk ID</option>

                                            @foreach ($riskIdSuggestions as $suggestion)
                                                <option value="{{ $suggestion }}">
                                                    {{ $suggestion }}
                                                </option>
                                            @endforeach
                                        </select>

                                        @if (!$project_id)
                                            <p class="mt-1 text-xs text-[#829188]">
                                                Select a project first to view its Risk IDs.
                                            </p>
                                        @elseif ($riskIdSuggestions->isEmpty())
                                            <p class="mt-1 text-xs text-[#829188]">
                                                No existing Risk IDs are recorded for this project yet.
                                            </p>
                                        @else
                                            <p class="mt-1 text-xs text-[#829188]">
                                                Select one of the existing Risk IDs for this project.
                                            </p>
                                        @endif

                                        @error('risk_id')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk Level</label>
                                        <div class="{{ $fieldClass }} bg-gray-100 cursor-not-allowed">
                                            {{ ucwords(str_replace('_', ' ', $risk_level)) }}
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Treatment Activity *</label>
                                    <textarea wire:model="description" rows="4" class="{{ $fieldClass }}"></textarea>
                                    @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Risk Owner (Person in Charge)</label>
                                    <select wire:model="assigned_to" class="{{ $fieldClass }}">
                                        <option value="">Unassigned</option>
                                        @foreach ($staff as $person)
                                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('assigned_to') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Implementation Details</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Treatment Action</label>
                                    <textarea wire:model="treatment_action" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('treatment_action') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Target Completion Date</label>
                                        <input type="date" wire:model="target_date" class="{{ $fieldClass }}">
                                        @error('target_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Revised Target Date</label>
                                        <input type="date" wire:model="revised_target_date" class="{{ $fieldClass }}">
                                        @error('revised_target_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Implementation Status</label>
                                        <select wire:model="status" class="{{ $fieldClass }}">
                                            <option value="not_started">Not Started</option>
                                            <option value="in_progress">In Progress</option>
                                            <option value="pending_verification">Pending Verification</option>
                                            <option value="closed">Closed</option>
                                            <option value="on_hold">On Hold</option>
                                        </select>
                                        @error('status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Progress (%)</label>
                                        <input type="number" wire:model="progress" min="0" max="100" class="{{ $fieldClass }}">
                                        @error('progress') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Progress Update</label>
                                    <textarea
                                        wire:model="progress_remarks"
                                        rows="3"
                                        class="{{ $fieldClass }}"
                                        placeholder="Describe the latest progress, updates or pending actions..."
                                    ></textarea>
                                    @error('progress_remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Issue Tracking</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Issue Status</label>
                                    <select wire:model="issue_status" class="{{ $fieldClass }}">
                                        <option value="no_issue">No Issue</option>
                                        <option value="open">Open</option>
                                        <option value="resolved">Resolved</option>
                                    </select>
                                    @error('issue_status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Issue / Blocker</label>
                                    <textarea wire:model="issue_blocker" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('issue_blocker') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Action / Resolution</label>
                                    <textarea wire:model="action_resolution" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('action_resolution') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Evidence and Follow-up</h3>

                            <div class="space-y-4">
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Evidence / Reference</label>
                                    <input type="text" wire:model="evidence_reference" class="{{ $fieldClass }}">
                                    @error('evidence_reference') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                {{-- Existing Evidence --}}
                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Existing Evidence</label>

                                    @forelse ($editingRisk?->evidence ?? [] as $evidence)
                                        <div wire:key="evidence-{{ $evidence->id }}"
                                            class="mb-2 flex flex-col gap-2 rounded-xl border border-[#E1EBE5] bg-[#F8FAF9] p-3 dark:border-[#45594E] dark:bg-[#192820] sm:flex-row sm:items-center sm:justify-between">

                                            <div class="min-w-0">
                                                <a href="{{ route('risk-treatment-evidence.download', $evidence->id) }}"
                                                    class="break-all text-sm font-semibold text-[#386B59] hover:underline dark:text-[#B9E4C9]">
                                                    {{ $evidence->original_name }}
                                                </a>
                                                <p class="mt-1 text-xs text-[#829188]">
                                                    Uploaded {{ $evidence->created_at?->format('d M Y, h:i A') }}
                                                    @if ($evidence->uploader)
                                                        by {{ $evidence->uploader->name }}
                                                    @endif
                                                </p>
                                            </div>

                                            <button type="button"
                                                wire:click="deleteEvidence({{ $evidence->id }})"
                                                wire:confirm="Are you sure you want to delete this evidence file?"
                                                class="shrink-0 rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">
                                                Delete
                                            </button>
                                        </div>
                                    @empty
                                        <p class="rounded-lg bg-[#F8FAF9] p-3 text-xs text-[#829188] dark:bg-[#192820]">
                                            No evidence uploaded yet.
                                        </p>
                                    @endforelse
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Upload Additional Evidence</label>
                                    <input type="file" wire:model="evidenceFiles" multiple
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                                        class="{{ $fieldClass }}">

                                    <p class="mt-2 text-xs text-[#789087]">PDF, DOC, DOCX, XLS, XLSX, JPG or PNG. Maximum 5 files, 10 MB each.</p>

                                    <div wire:loading wire:target="evidenceFiles" class="mt-2 text-xs text-[#527565]">Uploading files...</div>

                                    @error('evidenceFiles') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    @foreach ($errors->get('evidenceFiles.*') as $messages)
                                        @foreach ($messages as $message)
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @endforeach
                                    @endforeach

                                    @foreach ($evidenceFiles as $index => $file)
                                        <div class="mt-2 flex items-center justify-between rounded-lg bg-[#EDF4EF] px-3 py-2 text-xs dark:bg-[#263B30]">
                                            <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                                            <button type="button" wire:click="$set('evidenceFiles', [])" class="ml-3 font-semibold text-red-600">Clear</button>
                                        </div>
                                    @endforeach
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Remarks / Follow-up</label>
                                    <textarea wire:model="remarks" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        {{-- Activity History --}}
                        <div class="border-t border-[#E8EFEB] pt-6 dark:border-[#35483E]">
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Activity History</h3>

                            <div class="space-y-3">
                                @forelse ($editingRisk?->activities ?? [] as $activity)
                                    <div class="rounded-xl border border-[#E1EBE5] bg-[#F8FAF9] p-4 dark:border-[#45594E] dark:bg-[#192820]">
                                        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                            <p class="text-sm font-semibold">
                                                {{ ucwords(str_replace('_', ' ', $activity->action)) }}
                                            </p>
                                            <p class="text-xs text-[#829188]">
                                                {{ $activity->created_at?->format('d M Y, h:i A') }}
                                            </p>
                                        </div>
                                        <p class="mt-1 text-sm text-[#52665A] dark:text-[#C3D2C8]">
                                            {{ $activity->description ?? 'Record updated.' }}
                                        </p>
                                        <p class="mt-2 text-xs text-[#829188]">
                                            By: {{ $activity->user?->name ?? 'System / unavailable user' }}
                                        </p>
                                    </div>
                                @empty
                                    <p class="rounded-lg bg-[#F8FAF9] p-3 text-xs text-[#829188] dark:bg-[#192820]">
                                        No activity history recorded yet.
                                    </p>
                                @endforelse
                            </div>
                        </div>

                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-[#E8EFEB] bg-[#FAFCFB] px-6 py-4 dark:border-[#35483E] dark:bg-[#1D2D24] sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeEditModal"
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold">Cancel</button>

                        <button type="submit" wire:loading.attr="disabled" wire:target="updateRisk"
                            class="rounded-xl bg-[#286B57] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#205744] disabled:opacity-60">
                            <span wire:loading.remove wire:target="updateRisk">Update Activity</span>
                            <span wire:loading wire:target="updateRisk">Updating...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    </div> {{-- Close mx-auto container --}}
</div> {{-- Close main page container --}}
