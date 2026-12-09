<?php

use App\Models\ProjectActivity;
use App\Models\ProjectActivityAssignee;
use App\Models\ProjectActivityEvidence;
use App\Models\ProjectActivityActivity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithPagination, WithFileUploads;

    // Available projects
    public $projects = [];

    // Search and filters
    public string $search = '';
    public string $typeFilter = 'all';
    public string $statusFilter = 'all';

    // Form visibility
    public bool $showForm = false;
    public $editingActivityId = null;
    public $viewingActivityId = null;

    // Activity details
    public $project_id = '';
    public $activity_type = 'task';
    public $name = '';
    public $description = '';
    public $start_date = '';
    public $target_date = '';
    public $revised_target_date = '';
    public $progress = 0;
    public $status = 'not_started';
    public $remarks = '';

    // Multiple persons in charge
    public array $assignees = [
        ['person_in_charge' => ''],
    ];

    // Reset pagination when filters change
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    // Close the activity form
    public function closeForm(): void
    {
        $this->resetValidation();

        $this->showForm = false;
        $this->editingActivityId = null;

        $this->reset([
            'project_id',
            'name',
            'description',
            'start_date',
            'target_date',
            'revised_target_date',
            'remarks',
            'evidenceFiles',
        ]);

        $this->activity_type = 'task';
        $this->progress = 0;
        $this->status = 'not_started';

        $this->assignees = [
            ['person_in_charge' => ''],
        ];
    }

    // Open a fresh activity form
    public function openForm(): void
    {
        $this->resetValidation();

        $this->reset([
            'editingActivityId',
            'viewingActivityId',
            'project_id',
            'name',
            'description',
            'start_date',
            'target_date',
            'revised_target_date',
            'remarks',
            'evidenceFiles',
        ]);

        $this->activity_type = 'task';
        $this->progress = 0;
        $this->status = 'not_started';

        $this->assignees = [
            ['person_in_charge' => ''],
        ];

        $this->showForm = true;
    }

    // Add another Person in Charge
    public function addAssignee(): void
    {
        $this->assignees[] = [
            'person_in_charge' => '',
        ];
    }

    // Remove a Person in Charge
    public function removeAssignee(int $index): void
    {
        if (count($this->assignees) <= 1) {
            return;
        }

        if (isset($this->assignees[$index])) {
            array_splice($this->assignees, $index, 1);
        }
    }

    // Evidence uploads
    public array $evidenceFiles = [];

    // Validate evidence files before saving
    public function updatedEvidenceFiles(): void
    {
        $this->validate([
            'evidenceFiles.*' => [
                'file',
                'max:10240',
                'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
            ],
        ]);
    }

    // Save a new project activity
    public function saveActivity(): void
    {
    $this->resetValidation();

    // Check that the selected project has Activity Tracking enabled.
    $projectExists = Project::where('id', $this->project_id)
        ->where('activity_tracking_enabled', true)
        ->exists();

    if (!$projectExists) {
        $this->addError('project_id', 'Please select a valid project.');
        return;
    }

    // Validate activity details.
    $validated = $this->validate([
        'project_id' => 'required|exists:projects,id',
        'activity_type' => 'required|in:task,milestone,deliverable',
        'name' => 'required|string|max:255',
        'description' => 'nullable|string',
        'start_date' => 'nullable|date',
        'target_date' => 'nullable|date',
        'revised_target_date' => 'nullable|date',
        'progress' => 'required|integer|min:0|max:100',
        'status' => 'required|in:not_started,in_progress,on_hold,completed',
        'remarks' => 'nullable|string',
        'assignees' => 'required|array|min:1',
        'assignees.*.person_in_charge' => 'required|string|max:255',
        'evidenceFiles.*' => 'file|max:10240|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
    ]);

        // Save the activity and its PICs together.
        DB::transaction(function () use ($validated) {
            $activity = ProjectActivity::create([
                'project_id' => $validated['project_id'],
                'activity_type' => $validated['activity_type'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'start_date' => $validated['start_date'] ?? null,
                'target_date' => $validated['target_date'] ?? null,
                'revised_target_date' => filled($validated['revised_target_date'] ?? null)
                    ? $validated['revised_target_date']
                    : null,
                'progress' => $validated['progress'],
                'status' => $validated['status'],
                'remarks' => $validated['remarks'] ?? null,
            ]);

            $activity->assignees()->createMany(
                $validated['assignees']
            );

            // Save uploaded evidence files.
            foreach ($this->evidenceFiles as $file) {
                $path = $file->store(
                    'project-activity-evidence',
                    'public'
                );

                ProjectActivityEvidence::create([
                    'project_activity_id' => $activity->id,
                    'uploaded_by' => Auth::id(),
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]);
            }


            ProjectActivityActivity::create([
                'project_activity_id' => $activity->id,
                'user_id' => Auth::id(),
                'activity_type' => 'created',
                'description' => 'Project activity created.',
            ]);
        });

        $this->showForm = false;
        $this->resetPage();

        session()->flash('success', 'Activity created successfully.');
    }

    // Update an existing project activity
    public function updateActivity(): void
    {
        $activity = ProjectActivity::with('assignees')
            ->findOrFail($this->editingActivityId);

        $this->resetValidation();

        $projectExists = Project::where('id', $this->project_id)
            ->where('activity_tracking_enabled', true)
            ->exists();

        if (!$projectExists) {
            $this->addError('project_id', 'Please select a valid project.');
            return;
        }

        $validated = $this->validate([
            'activity_type' => 'required|in:task,milestone,deliverable',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'start_date' => 'nullable|date',
            'target_date' => 'nullable|date',
            'revised_target_date' => 'nullable|date',
            'progress' => 'required|integer|min:0|max:100',
            'status' => 'required|in:not_started,in_progress,on_hold,completed',
            'remarks' => 'nullable|string',
            'assignees' => 'required|array|min:1',
            'assignees.*.person_in_charge' => 'required|string|max:255',
            'evidenceFiles.*' => 'file|max:10240|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
        ]);

        DB::transaction(function () use ($activity, $validated) {
            $oldValues = $activity->only([
                'project_id',
                'activity_type',
                'name',
                'description',
                'start_date',
                'target_date',
                'revised_target_date',
                'progress',
                'status',
                'remarks',
            ]);

            $activity->update([
                'activity_type' => $validated['activity_type'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'start_date' => $validated['start_date'] ?? null,
                'target_date' => $validated['target_date'] ?? null,
                'revised_target_date' => filled($validated['revised_target_date'] ?? null)
                    ? $validated['revised_target_date']
                    : null,
                'progress' => $validated['progress'],
                'status' => $validated['status'],
                'remarks' => $validated['remarks'] ?? null,
            ]);

            $activity->assignees()->delete();

            $activity->assignees()->createMany(
                $validated['assignees']
            );

            // Save newly uploaded evidence files.
            foreach ($this->evidenceFiles as $file) {
                $path = $file->store(
                    'project-activity-evidence',
                    'public'
                );

                ProjectActivityEvidence::create([
                    'project_activity_id' => $activity->id,
                    'uploaded_by' => Auth::id(),
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]);
            }

            ProjectActivityActivity::create([
                'project_activity_id' => $activity->id,
                'user_id' => Auth::id(),
                'activity_type' => 'updated',
                'description' => 'Project activity updated.',
                'changes' => [
                    'before' => $oldValues,
                    'after' => $activity->only(array_keys($oldValues)),
                ],
            ]);
        });

        $this->showForm = false;
        $this->editingActivityId = null;
        $this->evidenceFiles = [];
        $this->resetPage();

        session()->flash('success', 'Activity updated successfully.');
    }

    // Load an existing activity for editing
    public function editActivity(int $id): void
    {
        $activity = ProjectActivity::with('assignees')
            ->findOrFail($id);

        $this->resetValidation();

        $this->editingActivityId = $activity->id;
        $this->viewingActivityId = null;

        $this->project_id = $activity->project_id;
        $this->activity_type = $activity->activity_type;
        $this->name = $activity->name;
        $this->description = $activity->description;
        $this->start_date = $activity->start_date?->format('Y-m-d');
        $this->target_date = $activity->target_date?->format('Y-m-d');
        $this->revised_target_date = $activity->revised_target_date?->format('Y-m-d');
        $this->progress = $activity->progress;
        $this->status = $activity->status;
        $this->remarks = $activity->remarks;

        $this->assignees = $activity->assignees
            ->map(fn ($assignee) => [
                'person_in_charge' => $assignee->person_in_charge,
            ])
            ->toArray();

        if (empty($this->assignees)) {
            $this->assignees = [
                ['person_in_charge' => ''],
            ];
        }

        $this->evidenceFiles = [];
        $this->showForm = true;
    }

    // View activity details
    public function viewActivity(int $id): void
    {
        $activity = ProjectActivity::with([
            'project',
            'assignees',
            'evidences',
            'activities.user',
        ])
            ->whereHas('project', function ($query) {
                $query->where('activity_tracking_enabled', true);
            })
            ->findOrFail($id);

        $this->viewingActivityId = $activity->id;
        $this->editingActivityId = null;
        $this->showForm = false;
    }

    // Retrieve the selected activity for the details view
    public function getSelectedActivityProperty()
    {
        if (!$this->viewingActivityId) {
            return null;
        }

        return ProjectActivity::with([
            'project',
            'assignees',
            'evidences.uploader',
            'activities.user',
        ])
            ->whereHas('project', function ($query) {
                $query->where('activity_tracking_enabled', true);
            })
            ->find($this->viewingActivityId);
    }

    // Calculate Project Activity dashboard summary
    public function getSummaryProperty(): array
    {
        $activities = ProjectActivity::whereHas('project', function ($query) {
            $query->where('activity_tracking_enabled', true);
        });

        return [
            'total' => (clone $activities)->count(),

            'in_progress' => (clone $activities)
                ->where('status', 'in_progress')
                ->count(),

            'completed' => (clone $activities)
                ->where('status', 'completed')
                ->count(),

            'overdue' => (clone $activities)
                ->whereNotIn('status', ['completed'])
                ->whereRaw('COALESCE(revised_target_date, target_date) < ?', [today()->toDateString()])
                ->count(),
        ];
    }

    // Retrieve and filter project activities
    public function getActivitiesProperty()
    {
        return ProjectActivity::query()
            ->with(['project', 'assignees'])
            ->whereHas('project', function ($query) {
                $query->where('activity_tracking_enabled', true);
            })
            ->when(trim($this->search) !== '', function ($query) {
                $search = trim($this->search);

                $query->where(function ($q) use ($search) {
                    $q->where('activity_code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('project', function ($projectQuery) use ($search) {
                            $projectQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('project_code', 'like', "%{$search}%");
                        });
                });
            })
            ->when($this->projectFilter !== 'all', function ($query) {
                $query->where('project_id', $this->projectFilter);
            })
            ->when($this->typeFilter !== 'all', function ($query) {
                $query->where('activity_type', $this->typeFilter);
            })
            ->when($this->statusFilter !== 'all', function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->orderByDesc('created_at')
            ->paginate(10);
    }

    public function mount(): void
    {
        $this->projects = Project::where('activity_tracking_enabled', true)
            ->orderBy('name')
            ->get();
    }
};
?>

<div class="space-y-6">

    <!-- Page Heading -->
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
                Project Activity
            </h1>

            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Monitor project tasks, milestones and deliverables.
            </p>
        </div>

        <button
            type="button"
            wire:click="openForm"
            class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#205642]"
        >
            + Add Activity
        </button>

    </div>

    <!-- Activity Summary Cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

        <!-- Total Activities -->
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                Total Activities
            </p>

            <p class="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
                {{ $this->summary['total'] }}
            </p>
        </div>

        <!-- In Progress -->
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                In Progress
            </p>

            <p class="mt-2 text-3xl font-bold text-blue-600 dark:text-blue-400">
                {{ $this->summary['in_progress'] }}
            </p>
        </div>

        <!-- Completed -->
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                Completed
            </p>

            <p class="mt-2 text-3xl font-bold text-green-600 dark:text-green-400">
                {{ $this->summary['completed'] }}
            </p>
        </div>

        <!-- Overdue -->
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                Overdue
            </p>

            <p class="mt-2 text-3xl font-bold text-red-600 dark:text-red-400">
                {{ $this->summary['overdue'] }}
            </p>
        </div>

    </div>

    <!-- Search and Filters -->
    <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">

            <!-- Search -->
            <div>
                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Search Activities
                </label>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search ID, activity or project..."
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-[#286B57] focus:ring-[#286B57] dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                />
            </div>

            <!-- Project Filter -->
            <div>
                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Project
                </label>

                <select
                    wire:model.live="projectFilter"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                >
                    <option value="all">All Projects</option>

                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}">
                            {{ $project->project_code }} - {{ $project->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Activity Type Filter -->
            <div>
                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Activity Type
                </label>

                <select
                    wire:model.live="typeFilter"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                >
                    <option value="all">All Types</option>
                    <option value="task">Task</option>
                    <option value="milestone">Milestone</option>
                    <option value="deliverable">Deliverable</option>
                </select>
            </div>

            <!-- Status Filter -->
            <div>
                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Status
                </label>

                <select
                    wire:model.live="statusFilter"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                >
                    <option value="all">All Statuses</option>
                    <option value="not_started">Not Started</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                    <option value="on_hold">On Hold</option>
                </select>
            </div>

        </div>

    </div>

    <!-- Activity Table -->
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-[#1B2A21]">

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">

                <thead class="bg-gray-50 text-xs uppercase text-gray-600 dark:bg-[#202E26] dark:text-gray-300">
                    <tr>
                        <th class="px-5 py-4">Activity ID</th>
                        <th class="px-5 py-4">Activity</th>
                        <th class="px-5 py-4">Project</th>
                        <th class="px-5 py-4">Person in Charge</th>
                        <th class="px-5 py-4">Target Date</th>
                        <th class="px-5 py-4">Progress</th>
                        <th class="px-5 py-4">Status</th>
                        <th class="px-5 py-4 text-center">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">

                    @forelse ($this->activities as $activity)
                        <tr class="hover:bg-gray-50 dark:hover:bg-[#26382D]">

                            <!-- Activity ID -->
                            <td class="whitespace-nowrap px-5 py-4 font-semibold text-[#286B57] dark:text-[#8BC9A8]">
                                {{ $activity->activity_code }}
                            </td>

                            <!-- Activity -->
                            <td class="px-5 py-4">
                                <p class="font-semibold text-gray-900 dark:text-white">
                                    {{ $activity->name }}
                                </p>

                                <p class="mt-1 text-xs capitalize text-gray-500 dark:text-gray-400">
                                    {{ $activity->activity_type }}
                                </p>
                            </td>

                            <!-- Project -->
                            <td class="px-5 py-4">
                                <p class="font-medium text-gray-900 dark:text-white">
                                    {{ $activity->project->project_code }}
                                </p>

                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $activity->project->name }}
                                </p>
                            </td>

                            <!-- Person in Charge -->
                            <td class="px-5 py-4 text-gray-700 dark:text-gray-300">
                                @forelse ($activity->assignees as $assignee)
                                    <p>{{ $assignee->person_in_charge }}</p>
                                @empty
                                    <span class="text-gray-400">Not assigned</span>
                                @endforelse
                            </td>

                            <!-- Target Date -->
                            <td class="whitespace-nowrap px-5 py-4 text-gray-700 dark:text-gray-300">
                                @php
                                    $targetDate = $activity->revised_target_date ?? $activity->target_date;
                                @endphp

                                {{ $targetDate?->format('d M Y') ?? 'Not set' }}

                                @if ($targetDate && $targetDate->isPast() && $activity->status !== 'completed')
                                    <p class="mt-1 text-xs font-semibold text-red-600 dark:text-red-400">
                                        Overdue
                                    </p>
                                @endif
                            </td>

                            <!-- Progress -->
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2">
                                    <div class="h-2 w-20 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-600">
                                        <div
                                            class="h-full rounded-full bg-[#286B57]"
                                            style="width: {{ $activity->progress }}%"
                                        ></div>
                                    </div>

                                    <span class="text-xs font-medium text-gray-700 dark:text-gray-300">
                                        {{ $activity->progress }}%
                                    </span>
                                </div>
                            </td>

                            <!-- Status -->
                            <td class="px-5 py-4">
                                @php
                                    $statusStyles = [
                                        'not_started' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                                        'in_progress' => 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
                                        'pending_verification' => 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
                                        'completed' => 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-300',
                                        'on_hold' => 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
                                    ];
                                @endphp

                                <span class="inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyles[$activity->status] ?? 'bg-gray-100 text-gray-700' }}">
                                    {{ ucwords(str_replace('_', ' ', $activity->status)) }}
                                </span>
                            </td>

                            <!-- Action -->
                            <td class="whitespace-nowrap px-5 py-4 text-center">
                                <button
                                    type="button"
                                    wire:click="viewActivity({{ $activity->id }})"
                                    class="font-medium text-[#286B57] hover:underline dark:text-[#8BC9A8]"
                                >
                                    View
                                </button>

                                <button
                                    type="button"
                                    wire:click="editActivity({{ $activity->id }})"
                                    class="ml-3 font-medium text-blue-600 hover:underline dark:text-blue-400"
                                >
                                    Edit
                                </button>
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center text-gray-500 dark:text-gray-400">
                                No project activities found.
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>
        </div>

        <!-- Pagination -->
        <div class="border-t border-gray-200 px-5 py-4 dark:border-gray-700">
            {{ $this->activities->links() }}
        </div>

    </div>

    <!-- Add / Edit Activity Form -->
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">

            <div class="my-8 max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-xl border border-gray-200 
            bg-white p-6 shadow-xl dark:border-gray-700 dark:bg-[#1B2A21]">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">
                    {{ $editingActivityId ? 'Edit Activity' : 'Add New Activity' }}
                </h2>

                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Enter the project activity details below.
                </p>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                <!-- Project -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Project *
                    </label>

                    <select
                        wire:model="project_id"
                        @disabled($editingActivityId)
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    >
                        <option value="">Select Project</option>

                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">
                                {{ $project->project_code }} - {{ $project->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('project_id')
                        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Activity Type -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Activity Type *
                    </label>

                    <select
                        wire:model="activity_type"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    >
                        <option value="task">Task</option>
                        <option value="milestone">Milestone</option>
                        <option value="deliverable">Deliverable</option>
                    </select>
                </div>

                <!-- Activity Name -->
                <div class="md:col-span-2">
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Activity Description *
                    </label>

                    <input
                        type="text"
                        wire:model="name"
                        placeholder="Enter activity name"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />

                    @error('name')
                        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Description -->
                <div class="md:col-span-2">
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Description
                    </label>

                    <textarea
                        wire:model="description"
                        rows="3"
                        placeholder="Describe the activity..."
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    ></textarea>
                </div>

                <!-- Start Date -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Start Date
                    </label>

                    <input
                        type="date"
                        wire:model="start_date"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />
                </div>

                <!-- Target Date -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Due Date
                    </label>

                    <input
                        type="date"
                        wire:model="target_date"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />
                </div>

                <!-- Revised Target Date -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Revised Target Date
                    </label>

                    <input
                        type="date"
                        wire:model="revised_target_date"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />
                </div>

                <!-- Progress -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Progress (%) *
                    </label>

                    <input
                        type="number"
                        wire:model="progress"
                        min="0"
                        max="100"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />

                    @error('progress')
                        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Status -->
                <div>
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Implementation Status *
                    </label>

                    <select
                        wire:model="status"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    >
                        <option value="not_started">Not Started</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="on_hold">On Hold</option>
                    </select>
                </div>

                <!-- Persons in Charge -->
                <div class="md:col-span-2">
                    <div class="mb-3 flex items-center justify-between">
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            Persons in Charge *
                        </label>

                        <button
                            type="button"
                            wire:click="addAssignee"
                            class="text-sm font-semibold text-[#286B57] hover:underline dark:text-[#8BC9A8]"
                        >
                            + Add PIC
                        </button>
                    </div>

                    @foreach ($assignees as $index => $assignee)
                        <div class="mb-3 flex items-center gap-3" wire:key="assignee-{{ $index }}">
                            <input
                                type="text"
                                wire:model="assignees.{{ $index }}.person_in_charge"
                                placeholder="Enter person's name"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                            />

                            @if (count($assignees) > 1)
                                <button
                                    type="button"
                                    wire:click="removeAssignee({{ $index }})"
                                    class="rounded-lg px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                                >
                                    Remove
                                </button>
                            @endif
                        </div>

                        @error("assignees.$index.person_in_charge")
                            <p class="mb-2 text-sm text-red-500">{{ $message }}</p>
                        @enderror
                    @endforeach
                </div>

                <!-- Evidence Upload -->
                <div class="md:col-span-2">
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Evidence / Supporting Documents
                    </label>

                    <input
                        type="file"
                        wire:model="evidenceFiles"
                        multiple
                        accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />

                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        PDF, Word, Excel and image files. Maximum 10 MB per file.
                    </p>

                    @error('evidenceFiles.*')
                        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror

                    <div wire:loading wire:target="evidenceFiles" class="mt-2 text-sm text-[#286B57]">
                        Uploading files...
                    </div>
                </div>

                <!-- Remarks -->
                <div class="md:col-span-2">
                    <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Remarks
                    </label>

                    <textarea
                        wire:model="remarks"
                        rows="3"
                        placeholder="Additional remarks..."
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    ></textarea>
                </div>

            </div>

            <!-- Form Actions -->
            <div class="mt-6 flex justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-700">

                <button
                    type="button"
                    wire:click="closeForm"
                    class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-[#26382D]"
                >
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="{{ $editingActivityId ? 'updateActivity' : 'saveActivity' }}"
                    wire:loading.attr="disabled"
                    wire:target="saveActivity,updateActivity"
                    class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#205642] disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="saveActivity,updateActivity">
                        {{ $editingActivityId ? 'Update Activity' : 'Save Activity' }}
                    </span>

                    <span wire:loading wire:target="saveActivity,updateActivity">
                        Saving...
                    </span>
                </button>

            </div>

        </div>
    </div>
    @endif

    <!-- View Activity Details -->
    @if ($viewingActivityId && $this->selectedActivity)
        @php
            $activity = $this->selectedActivity;
        @endphp

        <div class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-[#1B2A21]">

            <!-- Details Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-xl font-bold text-gray-900 dark:text-white">
                        Activity Details
                    </h2>

                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Complete information about this project activity.
                    </p>
                </div>

                <div class="flex gap-2">

                    <button
                        type="button"
                        wire:click="editActivity({{ $activity->id }})"
                        class="rounded-lg bg-[#286B57] px-4 py-2 text-sm font-semibold text-white hover:bg-[#205642]"
                    >
                        Edit Activity
                    </button>

                    <button
                        type="button"
                        wire:click="$set('viewingActivityId', null)"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-[#26382D]"
                    >
                        Close
                    </button>

                </div>

            </div>

            <!-- Activity Identity -->
            <div class="mt-6 rounded-lg bg-[#F3F7F5] p-5 dark:bg-[#202E26]">

                <p class="text-sm font-semibold text-[#286B57] dark:text-[#8BC9A8]">
                    {{ $activity->activity_code }}
                </p>

                <h3 class="mt-2 text-xl font-bold text-gray-900 dark:text-white">
                    {{ $activity->name }}
                </h3>

                <p class="mt-1 text-sm capitalize text-gray-600 dark:text-gray-400">
                    {{ $activity->activity_type }}
                </p>

            </div>

            <!-- Description and Project Information -->
            <div class="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2">

                <!-- Description -->
                <div class="rounded-lg border border-gray-200 p-5 dark:border-gray-700">
                    <h4 class="mb-3 text-sm font-semibold text-gray-900 dark:text-white">
                        Description
                    </h4>

                    <p class="whitespace-pre-line text-sm text-gray-600 dark:text-gray-400">
                        {{ $activity->description ?: 'No description provided.' }}
                    </p>
                </div>

                <!-- Project -->
                <div class="rounded-lg border border-gray-200 p-5 dark:border-gray-700">
                    <h4 class="mb-3 text-sm font-semibold text-gray-900 dark:text-white">
                        Project Information
                    </h4>

                    <p class="text-sm font-semibold text-[#286B57] dark:text-[#8BC9A8]">
                        {{ $activity->project->project_code }}
                    </p>

                    <p class="mt-1 text-sm text-gray-900 dark:text-white">
                        {{ $activity->project->name }}
                    </p>

                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        Client: {{ $activity->project->client->name ?? 'Not available' }}
                    </p>
                </div>
                
                <!-- Persons in Charge -->
                <div class="mt-6 rounded-lg border border-gray-200 p-5 dark:border-gray-700">

                    <h4 class="mb-4 text-sm font-semibold text-gray-900 dark:text-white">
                        Persons in Charge
                    </h4>

                    <div class="flex flex-wrap gap-3">

                        @forelse ($activity->assignees as $assignee)
                            <div class="rounded-lg bg-[#F3F7F5] px-4 py-3 dark:bg-[#202E26]">
                                <p class="text-sm font-medium text-gray-800 dark:text-gray-200">
                                    {{ $assignee->person_in_charge }}
                                </p>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                No person assigned.
                            </p>
                        @endforelse

                    </div>

                </div>

                <!-- Schedule and Progress -->
                <div class="mt-6 rounded-lg border border-gray-200 p-5 dark:border-gray-700">

                    <h4 class="mb-4 text-sm font-semibold text-gray-900 dark:text-white">
                        Schedule and Progress
                    </h4>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">

                        <!-- Start Date -->
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Start Date
                            </p>

                            <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $activity->start_date?->format('d M Y') ?? 'Not set' }}
                            </p>
                        </div>

                        <!-- Original Target Date -->
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Target Completion Date
                            </p>

                            <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $activity->target_date?->format('d M Y') ?? 'Not set' }}
                            </p>
                        </div>

                        <!-- Revised Target Date -->
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Revised Target Date
                            </p>

                            <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $activity->revised_target_date?->format('d M Y') ?? 'Not revised' }}
                            </p>
                        </div>

                        <!-- Implementation Status -->
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Implementation Status
                            </p>

                            <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">
                                {{ ucwords(str_replace('_', ' ', $activity->status)) }}
                            </p>
                        </div>

                    </div>

                    <!-- Progress Bar -->
                    <div class="mt-6">

                        <div class="mb-2 flex items-center justify-between">
                            <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                                Overall Progress
                            </p>

                            <p class="text-sm font-bold text-[#286B57] dark:text-[#8BC9A8]">
                                {{ $activity->progress }}%
                            </p>
                        </div>

                        <div class="h-3 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-600">
                            <div
                                class="h-full rounded-full bg-[#286B57]"
                                style="width: {{ $activity->progress }}%"
                            ></div>
                        </div>

                    </div>

                </div>

                <!-- Evidence / Supporting Documents -->
                <div class="mt-6 rounded-lg border border-gray-200 p-5 dark:border-gray-700">

                    <h4 class="mb-4 text-sm font-semibold text-gray-900 dark:text-white">
                        Evidence / Supporting Documents
                    </h4>

                    <div class="space-y-3">

                        @forelse ($activity->evidences as $evidence)
                            <div class="flex flex-col gap-2 rounded-lg bg-[#F3F7F5] p-4 sm:flex-row sm:items-center sm:justify-between dark:bg-[#202E26]">

                                <div>
                                    <p class="text-sm font-medium text-gray-900 dark:text-white">
                                        {{ $evidence->original_name }}
                                    </p>

                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Uploaded {{ $evidence->created_at->format('d M Y, h:i A') }}
                                    </p>
                                </div>

                                <span class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $evidence->file_size ? number_format($evidence->file_size / 1024, 1) . ' KB' : 'File' }}
                                </span>

                            </div>
                        @empty
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                No evidence or supporting documents uploaded.
                            </p>
                        @endforelse

                    </div>

                </div>
                
                <!-- Update History -->
                <div class="mt-6 rounded-lg border border-gray-200 p-5 dark:border-gray-700">

                    <h4 class="mb-4 text-sm font-semibold text-gray-900 dark:text-white">
                        Update History
                    </h4>

                    <div class="space-y-4">

                        @forelse ($activity->activities as $history)
                            <div class="border-l-2 border-[#286B57] pl-4">

                                <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ ucwords(str_replace('_', ' ', $history->activity_type)) }}
                                </p>

                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                    {{ $history->description ?: 'No additional details.' }}
                                </p>

                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $history->user?->name ?? 'System' }}
                                    |
                                    {{ $history->created_at->format('d M Y, h:i A') }}
                                </p>

                            </div>
                        @empty
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                No update history available.
                            </p>
                        @endforelse

                    </div>

                </div>

            </div>
        @endif
    </div>
</div>