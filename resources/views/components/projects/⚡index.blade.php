<?php

use App\Models\Client;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;

    public ?int $editingProjectId = null;

    public string $client_id = '';
    public string $name = '';
    public string $description = '';
    public string $start_date = '';
    public string $end_date = '';
    public string $status = 'planning';

    public bool $risk_tracking_enabled = true;
    public bool $audit_tracking_enabled = true;
    public bool $activity_tracking_enabled = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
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

        $this->resetValidation();
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->client_id = '';
        $this->name = '';
        $this->description = '';
        $this->start_date = '';
        $this->end_date = '';
        $this->status = 'planning';

        $this->risk_tracking_enabled = true;
        $this->audit_tracking_enabled = true;
        $this->activity_tracking_enabled = true;
    }

    private function validationRules(): array
    {
        return [
            'client_id' => ['required', 'exists:clients,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => [
                'required',
                Rule::in([
                    'planning',
                    'active',
                    'on_hold',
                    'completed',
                    'cancelled',
                ]),
            ],
            'risk_tracking_enabled' => ['boolean'],
            'audit_tracking_enabled' => ['boolean'],
            'activity_tracking_enabled' => ['boolean'],
        ];
    }

    private function prepareProjectData(array $validated): array
    {
        $validated['start_date'] = $validated['start_date'] ?: null;
        $validated['end_date'] = $validated['end_date'] ?: null;

        $validated['description'] = $validated['description'] ?: null;

        return $validated;
    }

    public function save(): void
    {
        $validated = $this->validate($this->validationRules());

        $validated = $this->prepareProjectData($validated);

        DB::transaction(function () use ($validated) {
            $client = Client::findOrFail($validated['client_id']);

            $project = Project::create([
                ...$validated,
                'project_code' => 'TMP-' . Str::uuid(),
            ]);

            $number = Project::where('client_id', $client->id)
                ->where('id', '<=', $project->id)
                ->count();

            do {
                $projectCode = 'PRJ-' . str_pad(
                    (string) $number,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                $number++;
            } while (
                Project::where('client_id', $client->id)
                    ->where('project_code', $projectCode)
                    ->where('id', '!=', $project->id)
                    ->exists()
            );

            $project->update([
                'project_code' => $projectCode,
            ]);
        });

        $this->closeCreateModal();

        session()->flash('success', 'Project created successfully.');
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();

        $project = Project::findOrFail($id);

        $this->editingProjectId = $project->id;

        $this->client_id = (string) $project->client_id;
        $this->name = $project->name;
        $this->description = $project->description ?? '';

        $this->start_date = $project->start_date?->format('Y-m-d') ?? '';
        $this->end_date = $project->end_date?->format('Y-m-d') ?? '';

        $this->status = $project->status;

        $this->risk_tracking_enabled = (bool) $project->risk_tracking_enabled;
        $this->audit_tracking_enabled = (bool) $project->audit_tracking_enabled;
        $this->activity_tracking_enabled = (bool) $project->activity_tracking_enabled;

        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingProjectId = null;

        $this->resetValidation();
        $this->resetForm();
    }

    public function updateProject(): void
    {
        $validated = $this->validate($this->validationRules());

        $validated = $this->prepareProjectData($validated);

        $project = Project::findOrFail($this->editingProjectId);

        $project->update($validated);

        $this->closeEditModal();

        session()->flash('success', 'Project updated successfully.');
    }

    public function with(): array
    {
        $projects = Project::query()
            ->with('client')
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('project_code', 'like', '%' . $this->search . '%')
                        ->orWhereHas('client', function ($clientQuery) {
                            $clientQuery->where(
                                'name',
                                'like',
                                '%' . $this->search . '%'
                            );
                        });
                });
            })
            ->latest()
            ->paginate(10);

        return [
            'projects' => $projects,

            'clients' => Client::where('status', 'active')
                ->orderBy('name')
                ->get(),

            'totalProjects' => Project::count(),

            'activeProjects' => Project::where('status', 'active')->count(),

            'completedProjects' => Project::where('status', 'completed')->count(),

            'onHoldProjects' => Project::where('status', 'on_hold')->count(),
        ];
    }
};
?>

<div class="min-h-screen bg-[#F3F7F5] px-4 py-8 text-[#263B33] dark:bg-[#17231E] dark:text-[#E4EEE8] sm:px-6 lg:px-8">

    <div class="mx-auto max-w-7xl space-y-8">

        {{-- Page heading --}}
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.15em] text-[#648477] dark:text-[#A0BFAF]">
                    Workspace
                </p>

                <h1 class="mt-1 text-3xl font-bold tracking-tight">
                    Projects
                </h1>

                <p class="mt-2 text-sm text-[#71847A] dark:text-[#A4B5AB]">
                    Manage your clients' projects and tracking modules.
                </p>
            </div>

            <button
                type="button"
                wire:click="openCreateModal"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#286B57] px-5 py-3 text-sm font-semibold text-white shadow-sm transition duration-200 hover:-translate-y-0.5 hover:bg-[#205744] hover:shadow-md focus:outline-none focus:ring-2 focus:ring-[#79A995] focus:ring-offset-2 dark:focus:ring-offset-[#17231E]"
            >
                <span class="text-lg leading-none">+</span>
                Add Project
            </button>
        </div>

        {{-- Success message --}}
        @if (session()->has('success'))
            <div class="rounded-xl border border-[#B9D9C8] bg-[#E5F3EA] px-4 py-3 text-sm font-medium text-[#286044] dark:border-[#365B47] dark:bg-[#203B2D] dark:text-[#B9E4C9]">
                {{ session('success') }}
            </div>
        @endif

        {{-- Summary cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

            <div class="rounded-2xl border border-[#E1EBE5] bg-white p-5 shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">
                <p class="text-sm font-medium text-[#71847A] dark:text-[#A4B5AB]">
                    Total Projects
                </p>
                <p class="mt-3 text-3xl font-bold">{{ $totalProjects }}</p>
                <p class="mt-1 text-xs text-[#8B9B92] dark:text-[#91A69A]">All registered projects</p>
            </div>

            <div class="rounded-2xl border border-[#D5E9DD] bg-[#F0F8F3] p-5 shadow-sm dark:border-[#365B47] dark:bg-[#203B2D]">
                <p class="text-sm font-medium text-[#477A5D] dark:text-[#B9E4C9]">
                    Active
                </p>
                <p class="mt-3 text-3xl font-bold text-[#286044] dark:text-[#C5EBD2]">{{ $activeProjects }}</p>
                <p class="mt-1 text-xs text-[#6E947B] dark:text-[#A0C7AE]">Currently ongoing</p>
            </div>

            <div class="rounded-2xl border border-[#DCE8E3] bg-[#F5F8F6] p-5 shadow-sm dark:border-[#40564A] dark:bg-[#293B32]">
                <p class="text-sm font-medium text-[#647B6D] dark:text-[#B3C6B9]">
                    Completed
                </p>
                <p class="mt-3 text-3xl font-bold text-[#426D57] dark:text-[#C4DDCC]">{{ $completedProjects }}</p>
                <p class="mt-1 text-xs text-[#82958A] dark:text-[#9FB3A6]">Successfully completed</p>
            </div>

            <div class="rounded-2xl border border-[#EDE5D1] bg-[#FAF7EF] p-5 shadow-sm dark:border-[#5A503B] dark:bg-[#393326]">
                <p class="text-sm font-medium text-[#92794A] dark:text-[#E1CD9E]">
                    On Hold
                </p>
                <p class="mt-3 text-3xl font-bold text-[#856C3E] dark:text-[#E8D5A8]">{{ $onHoldProjects }}</p>
                <p class="mt-1 text-xs text-[#A18D65] dark:text-[#C8B68D]">Temporarily paused</p>
            </div>

        </div>

        {{-- Project directory --}}
        <div class="overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">

            <div class="flex flex-col gap-4 border-b border-[#E8EFEB] px-6 py-5 dark:border-[#35483E] sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold">Project Directory</h2>
                    <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                        View and manage all registered projects.
                    </p>
                </div>

                <div class="w-full sm:w-80">
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search projects or clients..."
                        class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-2.5 text-sm text-[#263B33] outline-none transition placeholder:text-[#9AA9A1] focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8] dark:placeholder:text-[#82958A] dark:focus:border-[#75A892] dark:focus:ring-[#365B47]"
                    />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#F5F8F6] text-xs uppercase tracking-wider text-[#71847A] dark:bg-[#1D2D24] dark:text-[#A4B5AB]">
                        <tr>
                            <th class="px-6 py-4 font-semibold">Project</th>
                            <th class="px-6 py-4 font-semibold">Client</th>
                            <th class="px-6 py-4 font-semibold">Duration</th>
                            <th class="px-6 py-4 font-semibold">Modules</th>
                            <th class="px-6 py-4 font-semibold">Status</th>
                            <th class="px-6 py-4 text-right">Actions</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-[#EDF2EF] dark:divide-[#35483E]">

                    @forelse ($projects as $project)
                        <tr class="transition hover:bg-[#F8FBF9] dark:hover:bg-[#293B32]">

                            <td class="px-6 py-4">
                                <p class="font-semibold text-[#2D5141] dark:text-[#D1E5D8]">
                                    {{ $project->name }}
                                </p>
                                <p class="mt-1 text-xs text-[#91A097] dark:text-[#91A69A]">
                                    {{ $project->project_code }}
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium">{{ $project->client?->name ?? '—' }}</p>
                                <p class="mt-1 text-xs text-[#91A097] dark:text-[#91A69A]">
                                    {{ $project->client?->client_code ?? '' }}
                                </p>
                            </td>

                            <td class="px-6 py-4 text-[#71847A] dark:text-[#A4B5AB]">
                                <p>{{ $project->start_date?->format('d M Y') ?? 'Not set' }}</p>
                                <p class="mt-1 text-xs">
                                    to {{ $project->end_date?->format('d M Y') ?? 'Not set' }}
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($project->risk_tracking_enabled)
                                        <span class="rounded-md bg-[#E7F2EA] px-2 py-1 text-xs font-medium text-[#39714F] dark:bg-[#294B36] dark:text-[#B9E4C9]">Risk</span>
                                    @endif

                                    @if ($project->audit_tracking_enabled)
                                        <span class="rounded-md bg-[#E7F0EF] px-2 py-1 text-xs font-medium text-[#386E67] dark:bg-[#294542] dark:text-[#B8DCD5]">Audit</span>
                                    @endif

                                    @if ($project->activity_tracking_enabled)
                                        <span class="rounded-md bg-[#F0F1E6] px-2 py-1 text-xs font-medium text-[#6F7545] dark:bg-[#44462E] dark:text-[#D8DDB0]">Activities</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                @php
                                    $statusStyles = [
                                        'planning' => 'bg-[#F0F1E6] text-[#6F7545] dark:bg-[#44462E] dark:text-[#D8DDB0]',
                                        'active' => 'bg-[#E5F3EA] text-[#286044] dark:bg-[#294B36] dark:text-[#B9E4C9]',
                                        'on_hold' => 'bg-[#FAF1DD] text-[#92702D] dark:bg-[#4A3D26] dark:text-[#E8D5A8]',
                                        'completed' => 'bg-[#E6F0EB] text-[#426D57] dark:bg-[#294438] dark:text-[#C4DDCC]',
                                        'cancelled' => 'bg-[#F8E9E7] text-[#A14F45] dark:bg-[#4B302D] dark:text-[#EABCB5]',
                                    ];
                                @endphp

                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyles[$project->status] ?? 'bg-gray-100 text-gray-600' }}">
                                    {{ str($project->status)->replace('_', ' ')->title() }}
                                </span>
                            </td>

                            <td class="px-6 py-4 text-right">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $project->id }})"
                                    class="inline-flex items-center rounded-lg border border-[#D5E3DC] bg-white px-3 py-2 text-sm font-medium text-[#386B59] transition hover:border-[#386B59] hover:bg-[#EDF5F0] dark:border-[#496353] dark:bg-[#24382D] dark:text-[#B9E4C9] dark:hover:bg-[#304A3B]"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-[#EAF2ED] text-[#477A5D] dark:bg-[#294438] dark:text-[#B9E4C9]">
                                    <span class="text-2xl">▤</span>
                                </div>

                                <p class="mt-4 font-semibold text-[#40594B] dark:text-[#D1E5D8]">
                                    No projects found
                                </p>

                                <p class="mt-1 text-sm text-[#91A097] dark:text-[#91A69A]">
                                    Add your first project or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                    </tbody>
                </table>
            </div>

            @if ($projects->hasPages())
                <div class="border-t border-[#E8EFEB] px-6 py-4 dark:border-[#35483E]">
                    {{ $projects->links() }}
                </div>
            @endif

        </div>
    </div>

    {{-- Add Project Modal --}}
    @if ($showCreateModal)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-[#17231E]/55 p-4 backdrop-blur-sm"
            wire:click.self="closeCreateModal"
            x-data
            @keydown.escape.window="$wire.closeCreateModal()"
        >
            <div class="my-8 w-full max-w-2xl overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-2xl dark:border-[#45594E] dark:bg-[#22332B]">

                <div class="flex items-start justify-between border-b border-[#E8EFEB] px-6 py-5 dark:border-[#35483E]">
                    <div>
                        <h2 class="text-xl font-bold">Add New Project</h2>
                        <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                            Enter project details and choose the tracking modules.
                        </p>
                    </div>

                    <button type="button" wire:click="closeCreateModal"
                        class="rounded-lg p-2 text-[#829188] transition hover:bg-[#F0F5F2] hover:text-[#263B33] dark:hover:bg-[#35483E] dark:hover:text-white">
                        ✕
                    </button>
                </div>

                <form wire:submit="save">
                    <div class="max-h-[70vh] space-y-5 overflow-y-auto px-6 py-6">

                        <div class="rounded-xl border border-[#DCEBE1] bg-[#F1F7F3] px-4 py-3 dark:border-[#365B47] dark:bg-[#203B2D]">
                            <p class="text-sm font-medium text-[#477A5D] dark:text-[#B9E4C9]">
                                Project code will be generated automatically after saving.
                            </p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Client <span class="text-red-500">*</span></label>

                            <select wire:model="client_id"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]">
                                <option value="">Select a client</option>

                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}">
                                        {{ $client->client_code }} — {{ $client->name }}
                                    </option>
                                @endforeach
                            </select>

                            @error('client_id')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror

                            @if ($clients->isEmpty())
                                <p class="mt-2 text-xs text-amber-600 dark:text-amber-400">
                                    No active clients found. Add an active client before creating a project.
                                </p>
                            @endif
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Project Name <span class="text-red-500">*</span></label>

                            <input type="text" wire:model="name" placeholder="Enter project name"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none placeholder:text-[#9AA9A1] focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]" />

                            @error('name')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Description</label>

                            <textarea wire:model="description" rows="3" placeholder="Briefly describe this project..."
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none placeholder:text-[#9AA9A1] focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]"></textarea>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-2 block text-sm font-semibold">Start Date</label>

                                <input type="date" wire:model="start_date"
                                    class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]" />

                                @error('start_date')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold">End Date</label>

                                <input type="date" wire:model="end_date"
                                    class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]" />

                                @error('end_date')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Project Status</label>

                            <select wire:model="status"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]">
                                <option value="planning">Planning</option>
                                <option value="active">Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div>
                            <div class="mb-3">
                                <h3 class="text-sm font-bold">Tracking Modules</h3>
                                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">
                                    Choose which modules this project will use.
                                </p>
                            </div>

                            <div class="space-y-3">
                                @foreach ([
                                    'risk_tracking_enabled' => ['Risk Treatment Plan', 'Track risks and treatment actions.'],
                                    'audit_tracking_enabled' => ['Audit Findings', 'Track audit findings and corrective actions.'],
                                    'activity_tracking_enabled' => ['Project Activities', 'Track project tasks and deliverables.'],
                                ] as $field => $details)
                                    <label class="flex cursor-pointer items-center justify-between rounded-xl border border-[#E1EBE5] bg-[#FAFCFB] p-4 transition hover:border-[#A9CDB8] dark:border-[#45594E] dark:bg-[#192820] dark:hover:border-[#648477]">
                                        <div>
                                            <p class="text-sm font-semibold">{{ $details[0] }}</p>
                                            <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">{{ $details[1] }}</p>
                                        </div>

                                        <input type="checkbox" wire:model="{{ $field }}"
                                            class="h-5 w-5 rounded border-[#A9BDB0] text-[#286B57] focus:ring-[#75A892]" />
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-[#E8EFEB] bg-[#FAFCFB] px-6 py-4 dark:border-[#35483E] dark:bg-[#1D2D24] sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeCreateModal"
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold text-[#52665A] transition hover:bg-[#F0F5F2] dark:border-[#45594E] dark:text-[#C3D2C8] dark:hover:bg-[#35483E]">
                            Cancel
                        </button>

                        <button type="submit" wire:loading.attr="disabled" wire:target="save"
                            class="rounded-xl bg-[#286B57] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#205744] disabled:cursor-not-allowed disabled:opacity-60">
                            <span wire:loading.remove wire:target="save">Save Project</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Edit Project Modal --}}
    @if ($showEditModal)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-[#17231E]/55 p-4 backdrop-blur-sm"
            wire:click.self="closeEditModal"
            x-data
            @keydown.escape.window="$wire.closeEditModal()"
        >
            <div class="my-8 w-full max-w-2xl overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-2xl dark:border-[#45594E] dark:bg-[#22332B]">

                <div class="flex items-start justify-between border-b border-[#E8EFEB] px-6 py-5 dark:border-[#35483E]">
                    <div>
                        <h2 class="text-xl font-bold">Edit Project</h2>
                        <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                            Update project details, status and tracking modules.
                        </p>
                    </div>

                    <button type="button" wire:click="closeEditModal"
                        class="rounded-lg p-2 text-[#829188] transition hover:bg-[#F0F5F2] hover:text-[#263B33] dark:hover:bg-[#35483E] dark:hover:text-white">
                        ✕
                    </button>
                </div>

                <form wire:submit="updateProject">
                    <div class="max-h-[70vh] space-y-5 overflow-y-auto px-6 py-6">

                        <div class="rounded-xl border border-[#DCEBE1] bg-[#F1F7F3] px-4 py-3 dark:border-[#365B47] dark:bg-[#203B2D]">
                            <p class="text-sm font-medium text-[#477A5D] dark:text-[#B9E4C9]">
                                Project code remains unchanged when editing project details.
                            </p>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Client <span class="text-red-500">*</span></label>

                            <select wire:model="client_id"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]">
                                <option value="">Select a client</option>

                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}">
                                        {{ $client->client_code }} — {{ $client->name }}
                                    </option>
                                @endforeach
                            </select>

                            @error('client_id')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Project Name <span class="text-red-500">*</span></label>

                            <input type="text" wire:model="name" placeholder="Enter project name"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none placeholder:text-[#9AA9A1] focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]" />

                            @error('name')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Description</label>

                            <textarea wire:model="description" rows="3" placeholder="Briefly describe this project..."
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none placeholder:text-[#9AA9A1] focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]"></textarea>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-2 block text-sm font-semibold">Start Date</label>

                                <input type="date" wire:model="start_date"
                                    class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]" />

                                @error('start_date')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-semibold">End Date</label>

                                <input type="date" wire:model="end_date"
                                    class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]" />

                                @error('end_date')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold">Project Status</label>

                            <select wire:model="status"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-[#F8FAF9] px-4 py-3 text-sm text-[#263B33] outline-none focus:border-[#75A892] focus:ring-2 focus:ring-[#D5E9DD] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#E4EEE8]">
                                <option value="planning">Planning</option>
                                <option value="active">Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div>
                            <div class="mb-3">
                                <h3 class="text-sm font-bold">Tracking Modules</h3>
                                <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">
                                    Enable or disable tracking modules for this project.
                                </p>
                            </div>

                            <div class="space-y-3">
                                @foreach ([
                                    'risk_tracking_enabled' => ['Risk Treatment Plan', 'Track risks and treatment actions.'],
                                    'audit_tracking_enabled' => ['Audit Findings', 'Track audit findings and corrective actions.'],
                                    'activity_tracking_enabled' => ['Project Activities', 'Track project tasks and deliverables.'],
                                ] as $field => $details)
                                    <label class="flex cursor-pointer items-center justify-between rounded-xl border border-[#E1EBE5] bg-[#FAFCFB] p-4 transition hover:border-[#A9CDB8] dark:border-[#45594E] dark:bg-[#192820] dark:hover:border-[#648477]">
                                        <div>
                                            <p class="text-sm font-semibold">{{ $details[0] }}</p>
                                            <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">{{ $details[1] }}</p>
                                        </div>

                                        <input type="checkbox" wire:model="{{ $field }}"
                                            class="h-5 w-5 rounded border-[#A9BDB0] text-[#286B57] focus:ring-[#75A892]" />
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-[#E8EFEB] bg-[#FAFCFB] px-6 py-4 dark:border-[#35483E] dark:bg-[#1D2D24] sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeEditModal"
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold text-[#52665A] transition hover:bg-[#F0F5F2] dark:border-[#45594E] dark:text-[#C3D2C8] dark:hover:bg-[#35483E]">
                            Cancel
                        </button>

                        <button type="submit" wire:loading.attr="disabled" wire:target="updateProject"
                            class="rounded-xl bg-[#286B57] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#205744] disabled:cursor-not-allowed disabled:opacity-60">
                            <span wire:loading.remove wire:target="updateProject">Update Project</span>
                            <span wire:loading wire:target="updateProject">Updating...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

</div>
