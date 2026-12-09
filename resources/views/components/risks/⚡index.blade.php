<?php

use App\Models\Project;
use App\Models\Risk;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $projectFilter = '';
    public string $levelFilter = '';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;

    public ?int $editingRiskId = null;

    public string $project_id = '';
    public string $risk_id = '';
    public string $description = '';
    public string $risk_level = 'medium';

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

    public function resetForm(): void
    {
        $this->reset([
            'editingRiskId',
            'project_id',
            'risk_id',
            'description',
        ]);

        $this->risk_level = 'medium';
        $this->resetValidation();
    }

    public function openCreateModal(): void
    {
        $this->resetForm();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->resetForm();
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->resetForm();
    }

    protected function rules(): array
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
                Rule::unique('risks', 'risk_id')
                    ->where(fn ($query) => $query->where(
                        'project_id',
                        $this->project_id
                    ))
                    ->ignore($this->editingRiskId),
            ],

            'description' => [
                'required',
                'string',
            ],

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
        ];
    }

    protected function messages(): array
    {
        return [
            'risk_id.unique' => 'This Risk ID is already registered under the selected project.',
            'project_id.required' => 'Please select a project.',
            'risk_id.required' => 'Please enter a Risk ID.',
            'description.required' => 'Please enter the risk description.',
        ];
    }

    public function save(): void
    {
        $validated = $this->validate();

        Risk::create($validated);

        $this->closeCreateModal();

        session()->flash('success', 'Risk registered successfully.');
    }

    public function openEditModal(int $id): void
    {
        $risk = Risk::findOrFail($id);

        $this->editingRiskId = $risk->id;
        $this->project_id = (string) $risk->project_id;
        $this->risk_id = $risk->risk_id;
        $this->description = $risk->description;
        $this->risk_level = $risk->risk_level;

        $this->resetValidation();

        $this->showEditModal = true;
    }

    public function update(): void
    {
        $validated = $this->validate();

        $risk = Risk::findOrFail($this->editingRiskId);

        $risk->update($validated);

        $this->closeEditModal();

        session()->flash('success', 'Risk updated successfully.');
    }

    public function delete(int $id): void
    {
        $risk = Risk::findOrFail($id);

        if ($risk->riskTreatments()->exists()) {
            session()->flash(
                'error',
                'This risk cannot be deleted because it has associated Risk Treatment records.'
            );

            return;
        }

        $risk->delete();

        session()->flash('success', 'Risk deleted successfully.');
    }

    public function with(): array
    {
        $query = Risk::query()
            ->with('project.client');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('risk_id', 'like', '%' . $this->search . '%')
                    ->orWhere('description', 'like', '%' . $this->search . '%')
                    ->orWhereHas('project', function ($projectQuery) {
                        $projectQuery->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('project_code', 'like', '%' . $this->search . '%');
                    });
            });
        }

        if ($this->projectFilter !== '') {
            $query->where('project_id', $this->projectFilter);
        }

        if ($this->levelFilter !== '') {
            $query->where('risk_level', $this->levelFilter);
        }

        return [
            'risks' => $query
                ->latest()
                ->paginate(10),

            'projects' => Project::where('risk_tracking_enabled', true)
                ->orderBy('name')
                ->get(),

            'totalRisks' => Risk::count(),

            'veryHighRisks' => Risk::where('risk_level', 'very_high')->count(),

            'highRisks' => Risk::where('risk_level', 'high')->count(),

            'mediumRisks' => Risk::where('risk_level', 'medium')->count(),

            'lowRisks' => Risk::whereIn('risk_level', [
                'low',
                'very_low',
            ])->count(),
        ];
    }
};
?>

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">
                Risk Register
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Register and manage project risks for Risk Treatment tracking.
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreateModal"
            class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-teal-800"
        >
            <span class="mr-2">+</span>
            Register Risk
        </button>
    </div>

    {{-- Success Message --}}
    @if (session()->has('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-300">
            {{ session('success') }}
        </div>
    @endif

    {{-- Error Message --}}
    @if (session()->has('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Risks</p>
            <p class="mt-2 text-2xl font-bold text-gray-900 dark:text-white">
                {{ $totalRisks }}
            </p>
        </div>

        <div class="rounded-xl border border-red-200 bg-white p-5 shadow-sm dark:border-red-900 dark:bg-gray-800">
            <p class="text-sm text-gray-500 dark:text-gray-400">Very High</p>
            <p class="mt-2 text-2xl font-bold text-red-600">
                {{ $veryHighRisks }}
            </p>
        </div>

        <div class="rounded-xl border border-orange-200 bg-white p-5 shadow-sm dark:border-orange-900 dark:bg-gray-800">
            <p class="text-sm text-gray-500 dark:text-gray-400">High</p>
            <p class="mt-2 text-2xl font-bold text-orange-600">
                {{ $highRisks }}
            </p>
        </div>

        <div class="rounded-xl border border-yellow-200 bg-white p-5 shadow-sm dark:border-yellow-900 dark:bg-gray-800">
            <p class="text-sm text-gray-500 dark:text-gray-400">Medium</p>
            <p class="mt-2 text-2xl font-bold text-yellow-600">
                {{ $mediumRisks }}
            </p>
        </div>

        <div class="rounded-xl border border-green-200 bg-white p-5 shadow-sm dark:border-green-900 dark:bg-gray-800">
            <p class="text-sm text-gray-500 dark:text-gray-400">Low / Very Low</p>
            <p class="mt-2 text-2xl font-bold text-green-600">
                {{ $lowRisks }}
            </p>
        </div>

    </div>

    {{-- Risk Register Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">

        <div class="border-b border-gray-200 p-4 dark:border-gray-700">
            <div class="flex flex-col gap-3 lg:flex-row">

                <div class="flex-1">
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search Risk ID, description or project..."
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                    >
                </div>

                <select
                    wire:model.live="projectFilter"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                >
                    <option value="">All Projects</option>

                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}">
                            {{ $project->project_code }} - {{ $project->name }}
                        </option>
                    @endforeach
                </select>

                <select
                    wire:model.live="levelFilter"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                >
                    <option value="">All Risk Levels</option>
                    <option value="very_high">Very High</option>
                    <option value="high">High</option>
                    <option value="medium">Medium</option>
                    <option value="low">Low</option>
                    <option value="very_low">Very Low</option>
                </select>

            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">

                <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                    <tr>
                        <th class="px-5 py-4">Risk ID</th>
                        <th class="px-5 py-4">Project</th>
                        <th class="px-5 py-4">Risk Description</th>
                        <th class="px-5 py-4">Risk Level</th>
                        <th class="px-5 py-4 text-right">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">

                    @forelse ($risks as $risk)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/30">

                            <td class="whitespace-nowrap px-5 py-4 font-semibold text-gray-900 dark:text-white">
                                {{ $risk->risk_id }}
                            </td>

                            <td class="px-5 py-4">
                                <p class="font-medium text-gray-800 dark:text-gray-200">
                                    {{ $risk->project?->name ?? 'Unknown Project' }}
                                </p>

                                <p class="mt-1 text-xs text-gray-500">
                                    {{ $risk->project?->project_code }}
                                </p>
                            </td>

                            <td class="max-w-md px-5 py-4 text-gray-600 dark:text-gray-300">
                                {{ $risk->description }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4">
                                @php
                                    $levelStyles = [
                                        'very_high' => 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
                                        'high' => 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
                                        'medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
                                        'low' => 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
                                        'very_low' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                    ];

                                    $levelLabels = [
                                        'very_high' => 'Very High',
                                        'high' => 'High',
                                        'medium' => 'Medium',
                                        'low' => 'Low',
                                        'very_low' => 'Very Low',
                                    ];
                                @endphp

                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $levelStyles[$risk->risk_level] ?? '' }}">
                                    {{ $levelLabels[$risk->risk_level] ?? $risk->risk_level }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <div class="flex justify-end gap-2">

                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $risk->id }})"
                                        class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="delete({{ $risk->id }})"
                                        wire:confirm="Are you sure you want to delete this risk?"
                                        class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 dark:border-red-900 dark:hover:bg-red-900/20"
                                    >
                                        Delete
                                    </button>

                                </div>
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center">
                                <p class="font-medium text-gray-600 dark:text-gray-300">
                                    No risks registered yet.
                                </p>

                                <p class="mt-1 text-sm text-gray-400">
                                    Register a risk to start building your Risk Register.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>
        </div>

        <div class="border-t border-gray-200 px-5 py-4 dark:border-gray-700">
            {{ $risks->links() }}
        </div>

    </div>

    {{-- Create Risk Modal --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">

            <div class="w-full max-w-2xl rounded-xl bg-white shadow-xl dark:bg-gray-800">

                <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <div>
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                            Register New Risk
                        </h2>

                        <p class="mt-1 text-sm text-gray-500">
                            Add a risk to the selected project.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeCreateModal"
                        class="text-2xl text-gray-400 hover:text-gray-700"
                    >
                        &times;
                    </button>
                </div>

                <form wire:submit="save" class="space-y-5 p-6">

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Project <span class="text-red-500">*</span>
                        </label>

                        <select
                            wire:model="project_id"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        >
                            <option value="">Select Project</option>

                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">
                                    {{ $project->project_code }} - {{ $project->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('project_id')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Risk ID <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            wire:model="risk_id"
                            placeholder="Example: R-01"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm uppercase dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        >

                        @error('risk_id')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror

                        <p class="mt-1 text-xs text-gray-400">
                            Enter a unique Risk ID for this project.
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Risk Description <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            wire:model="description"
                            rows="4"
                            placeholder="Describe the identified risk..."
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        ></textarea>

                        @error('description')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Risk Level <span class="text-red-500">*</span>
                        </label>

                        <select
                            wire:model="risk_level"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        >
                            <option value="very_high">Very High</option>
                            <option value="high">High</option>
                            <option value="medium">Medium</option>
                            <option value="low">Low</option>
                            <option value="very_low">Very Low</option>
                        </select>

                        @error('risk_level')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-700">

                        <button
                            type="button"
                            wire:click="closeCreateModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="rounded-lg bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="save">Register Risk</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>

                    </div>

                </form>

            </div>
        </div>
    @endif

    {{-- Edit Risk Modal --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">

            <div class="w-full max-w-2xl rounded-xl bg-white shadow-xl dark:bg-gray-800">

                <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <div>
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                            Edit Risk
                        </h2>

                        <p class="mt-1 text-sm text-gray-500">
                            Update the registered risk information.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeEditModal"
                        class="text-2xl text-gray-400 hover:text-gray-700"
                    >
                        &times;
                    </button>
                </div>

                <form wire:submit="update" class="space-y-5 p-6">

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Project <span class="text-red-500">*</span>
                        </label>

                        <select
                            wire:model="project_id"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        >
                            <option value="">Select Project</option>

                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">
                                    {{ $project->project_code }} - {{ $project->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('project_id')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Risk ID <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            wire:model="risk_id"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm uppercase dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        >

                        @error('risk_id')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Risk Description <span class="text-red-500">*</span>
                        </label>

                        <textarea
                            wire:model="description"
                            rows="4"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        ></textarea>

                        @error('description')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Risk Level <span class="text-red-500">*</span>
                        </label>

                        <select
                            wire:model="risk_level"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                        >
                            <option value="very_high">Very High</option>
                            <option value="high">High</option>
                            <option value="medium">Medium</option>
                            <option value="low">Low</option>
                            <option value="very_low">Very Low</option>
                        </select>

                        @error('risk_level')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-700">

                        <button
                            type="button"
                            wire:click="closeEditModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="rounded-lg bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="update">Save Changes</span>
                            <span wire:loading wire:target="update">Updating...</span>
                        </button>

                    </div>

                </form>

            </div>
        </div>
    @endif

</div>
