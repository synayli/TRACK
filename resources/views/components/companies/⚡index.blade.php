<?php

use App\Concerns\PasswordValidationRules;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination, PasswordValidationRules;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $sortField = 'created_at';

    public string $sortDirection = 'desc';

    public bool $showCreateModal = false;

    public bool $showEditModal = false;

    public ?int $editingCompanyId = null;

    public string $edit_company_name = '';
    public string $edit_company_code = '';
    public string $edit_email_domain = '';
    public bool $edit_is_active = true;

    public string $company_name = '';
    public string $company_code = '';
    public string $email_domain = '';

    public string $user_name = '';
    public string $user_email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function passwordChecks(): array
    {
        return [
            'length' => strlen($this->password) >= 12,
            'uppercase' => preg_match('/[A-Z]/', $this->password) === 1,
            'lowercase' => preg_match('/[a-z]/', $this->password) === 1,
            'number' => preg_match('/[0-9]/', $this->password) === 1,
            'symbol' => preg_match('/[^A-Za-z0-9]/', $this->password) === 1,
        ];
    }

    public function passwordMatches(): bool
    {
        return $this->password !== ''
            && $this->password_confirmation !== ''
            && $this->password === $this->password_confirmation;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        $allowedFields = ['name', 'code', 'users_count', 'created_at', 'is_active'];

        if (! in_array($field, $allowedFields, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    public function openEditModal(int $id): void
    {
        $company = Company::findOrFail($id);

        $this->resetValidation();

        $this->editingCompanyId = $company->id;
        $this->edit_company_name = $company->name;
        $this->edit_company_code = $company->code;
        $this->edit_email_domain = $company->email_domain;
        $this->edit_is_active = $company->is_active;

        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingCompanyId = null;

        $this->edit_company_name = '';
        $this->edit_company_code = '';
        $this->edit_email_domain = '';
        $this->edit_is_active = true;

        $this->resetValidation();
    }

    public function updateCompany(): void
    {
        $company = Company::findOrFail($this->editingCompanyId);

        $this->edit_company_code = Str::upper(trim($this->edit_company_code));
        $this->edit_email_domain = Str::lower(trim(ltrim($this->edit_email_domain, '@')));

        $validated = $this->validate([
            'edit_company_name' => ['required', 'string', 'max:255'],
            'edit_company_code' => [
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('companies', 'code')->ignore($company->id),
            ],
            'edit_email_domain' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/',
                Rule::unique('companies', 'email_domain')->ignore($company->id),
            ],
            'edit_is_active' => ['required', 'boolean'],
        ]);

        $company->update([
            'name' => $validated['edit_company_name'],
            'code' => $validated['edit_company_code'],
            'email_domain' => $validated['edit_email_domain'],
            'is_active' => $validated['edit_is_active'],
        ]);

        $this->closeEditModal();

        session()->flash('success', 'Company updated successfully.');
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
        $this->company_name = '';
        $this->company_code = '';
        $this->email_domain = '';

        $this->user_name = '';
        $this->user_email = '';
        $this->password = '';
        $this->password_confirmation = '';
    }

    public function save(): void
    {
        $this->company_code = Str::upper(trim($this->company_code));
        $this->user_email = Str::lower(trim($this->user_email));
        $this->email_domain = Str::lower(trim(ltrim($this->email_domain, '@')));

        $validated = $this->validate([
            'company_name' => ['required', 'string', 'max:255'],

            'email_domain' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/',
                Rule::unique('companies', 'email_domain'),
            ],

            'company_code' => [
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('companies', 'code'),
            ],

            'user_name' => ['required', 'string', 'max:255'],

            'user_email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                function ($attribute, $value, $fail) {
                    $userDomain = Str::lower(Str::afterLast($value, '@'));

                    if ($userDomain !== $this->email_domain) {
                        $fail('The first user email must belong to the company email domain.');
                    }
                },
            ],

            'password' => $this->passwordRules(),
        ]);

        DB::transaction(function () use ($validated) {
            $company = Company::create([
                'name' => $validated['company_name'],
                'code' => $validated['company_code'],
                'email_domain' => $validated['email_domain'],
            ]);

            User::create([
                'company_id' => $company->id,
                'name' => $validated['user_name'],
                'email' => $validated['user_email'],
                'password' => $validated['password'],
            ])->forceFill([
                'is_admin' => true,
                'must_change_password' => true,
            ])->save();
        });

        $this->closeCreateModal();

        session()->flash(
            'success',
            'Company and first user account created successfully.'
        );
    }

    public function with(): array
    {
        return [
            'companies' => Company::query()
                ->whereNotIn('id', [2, 3])
                ->withCount('users')
                ->when($this->search, function ($query) {
                    $query->where(function ($q) {
                        $q->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('code', 'like', '%' . $this->search . '%');
                    });
                })
                ->when($this->statusFilter !== 'all', function ($query) {
                    $query->where('is_active', $this->statusFilter === 'active');
                })
                ->orderBy($this->sortField, $this->sortDirection)
                ->paginate(10),
        ];
    }
};
?>

<div class="mx-auto w-full max-w-7xl space-y-6 p-6">

    {{-- Page Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-[#263B33] dark:text-white">
                Company Management
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Manage companies and their first user accounts.
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreateModal"
            class="inline-flex items-center justify-center rounded-lg bg-[#286B57] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#205642]"
        >
            + Add Company
        </button>
    </div>

    {{-- Success Message --}}
    @if (session()->has('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-300">
            {{ session('success') }}
        </div>
    @endif

    {{-- Companies Table --}}
    <div class="overflow-hidden rounded-xl border border-[#E5ECE8] bg-white dark:border-zinc-800 dark:bg-zinc-900">

        <div class="flex flex-col gap-3 border-b border-[#E5ECE8] p-4 dark:border-zinc-800 sm:flex-row">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Search company name or code..."
                class="w-full flex-1 rounded-lg border border-[#DCE5DF] bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-[#286B57] focus:ring-1 focus:ring-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
            >

            <select
                wire:model.live="statusFilter"
                class="w-full flex-1 rounded-lg border border-[#DCE5DF] bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-[#286B57] focus:ring-1 focus:ring-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
            >
                <option value="all">All Statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-[#DCEAE2] text-xs uppercase text-[#294B3A] dark:bg-zinc-800 dark:text-gray-300">
                    <tr>
                        <th class="px-5 py-4 font-semibold">
                            <button type="button" wire:click="sortBy('name')" class="inline-flex items-center gap-1">
                                Company Name
                                @if ($sortField === 'name')
                                    <svg class="h-3 w-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M10 4l6 8H4l6-8z"/>
                                    </svg>
                                @endif
                            </button>
                        </th>

                        <th class="px-5 py-4 font-semibold">
                            <button type="button" wire:click="sortBy('code')" class="inline-flex items-center gap-1">
                                Company Code
                                @if ($sortField === 'code')
                                    <svg class="h-3 w-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M10 4l6 8H4l6-8z"/>
                                    </svg>
                                @endif
                            </button>
                        </th>

                        <th class="px-5 py-4 text-center font-semibold">
                            <button type="button" wire:click="sortBy('users_count')" class="inline-flex items-center gap-1">
                                Users
                                @if ($sortField === 'users_count')
                                    <svg class="h-3 w-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M10 4l6 8H4l6-8z"/>
                                    </svg>
                                @endif
                            </button>
                        </th>

                        <th class="px-5 py-4 text-center font-semibold">
                            <button type="button" wire:click="sortBy('created_at')" class="inline-flex items-center gap-1">
                                Created
                                @if ($sortField === 'created_at')
                                    <svg class="h-3 w-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M10 4l6 8H4l6-8z"/>
                                    </svg>
                                @endif
                            </button>
                        </th>

                        <th class="px-5 py-4 font-semibold">
                            <button type="button" wire:click="sortBy('is_active')" class="inline-flex items-center gap-1">
                                Status
                                @if ($sortField === 'is_active')
                                    <svg class="h-3 w-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M10 4l6 8H4l6-8z"/>
                                    </svg>
                                @endif
                            </button>
                        </th>

                        <th class="px-5 py-4 text-center font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-[#E8EFEB] dark:divide-zinc-800">
                    @forelse ($companies as $company)
                        <tr class="hover:bg-[#F8FAF9] dark:hover:bg-zinc-800/50">
                            <td class="px-5 py-4 font-medium text-[#263B33] dark:text-white">
                                {{ $company->name }}
                            </td>

                            <td class="px-5 py-4 text-gray-600 dark:text-gray-300">
                                {{ $company->code }}
                            </td>

                            <td class="px-5 py-4 text-center text-gray-600 dark:text-gray-300">
                                {{ $company->users_count }}
                            </td>

                            <td class="px-5 py-4 text-center text-gray-600 dark:text-gray-300">
                                {{ $company->created_at?->format('d-m-Y') }}
                            </td>

                            <td class="px-5 py-4">
                                @if ($company->is_active)
                                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400">
                                        Active
                                    </span>
                                @else
                                    <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-medium text-red-700 dark:bg-red-900/30 dark:text-red-400">
                                        Inactive
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-center">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $company->id }})"
                                    class="text-sm font-medium text-[#286B57] hover:underline dark:text-green-400"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-gray-500 dark:text-gray-400">
                                No companies found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-[#E8EFEB] px-5 py-4 dark:border-zinc-800">
            {{ $companies->links() }}
        </div>
    </div>

    {{-- Create Company Modal --}}
    @if ($showCreateModal)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4"
            wire:key="create-company-modal"
        >
            <div class="my-auto w-full max-w-2xl rounded-xl bg-white shadow-xl dark:bg-zinc-900">

                <div class="flex items-center justify-between border-b border-[#E5ECE8] px-6 py-5 dark:border-zinc-800">
                    <div>
                        <h2 class="text-lg font-semibold text-[#263B33] dark:text-white">
                            Add New Company
                        </h2>

                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Create a company and its first user account.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeCreateModal"
                        class="text-2xl leading-none text-gray-400 hover:text-gray-700 dark:hover:text-white"
                    >
                        &times;
                    </button>
                </div>

                <form wire:submit="save" class="space-y-6 px-6 py-5">

                    {{-- Company Details --}}
                    <div>
                        <h3 class="mb-4 text-sm font-semibold text-[#286B57]">
                            Company Details
                        </h3>

                        <div class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Company Name <span class="text-red-500">*</span>
                                </label>

                                <input
                                    type="text"
                                    wire:model="company_name"
                                    placeholder="Enter company name"
                                    class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                >

                                @error('company_name')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Company Code <span class="text-red-500">*</span>
                                </label>

                                <input
                                    type="text"
                                    wire:model="company_code"
                                    placeholder="e.g. ABC-SDN-BHD"
                                    class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm uppercase outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                >

                                @error('company_code')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Company Email Domain <span class="text-red-500">*</span>
                                </label>

                                <input
                                    type="text"
                                    wire:model="email_domain"
                                    placeholder="e.g. abc.com"
                                    class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                >

                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Enter the domain used by this company's employees, without @.
                                </p>

                                @error('email_domain')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-[#E8EFEB] dark:border-zinc-800"></div>

                    {{-- First User Details --}}
                    <div>
                        <h3 class="mb-4 text-sm font-semibold text-[#286B57]">
                            First User Account
                        </h3>

                        <div class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Full Name <span class="text-red-500">*</span>
                                </label>

                                <input
                                    type="text"
                                    wire:model="user_name"
                                    placeholder="Enter user's name"
                                    class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                >

                                @error('user_name')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Email Address <span class="text-red-500">*</span>
                                </label>

                                <input
                                    type="email"
                                    wire:model="user_email"
                                    placeholder="Enter user's email"
                                    class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                >

                                @error('user_email')
                                    <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Password <span class="text-red-500">*</span>
                                    </label>

                                    <input
                                        type="password"
                                        wire:model.live.debounce.300ms="password"
                                        autocomplete="new-password"
                                        class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                    >

                                    @error('password')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Confirm Password <span class="text-red-500">*</span>
                                    </label>

                                    <input
                                        type="password"
                                        wire:model.live.debounce.300ms="password_confirmation"
                                        autocomplete="new-password"
                                        class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                                    >
                                    @if ($password_confirmation !== '')
                                        @if ($this->passwordMatches())
                                            <p class="mt-1 text-xs font-medium text-green-600 dark:text-green-400">
                                                <svg class="inline-block h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6" /></svg> Passwords match
                                            </p>
                                        @else
                                            <p class="mt-1 text-xs font-medium text-red-500">
                                                <svg class="inline-block h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9" /><path d="m9 9 6 6m0-6-6 6" /></svg> Passwords do not match
                                            </p>
                                        @endif
                                    @endif
                                </div>

                                {{-- Password Requirements --}}
                                <div class="mt-2 rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-3 sm:col-span-2 dark:border-zinc-700 dark:bg-zinc-800">
                                    <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                                        Password Requirements
                                    </p>

                                    @php $checks = $this->passwordChecks(); @endphp

                                    <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        @foreach ([
                                            'length' => '12 characters minimum',
                                            'uppercase' => 'Uppercase letter (A-Z)',
                                            'lowercase' => 'Lowercase letter (a-z)',
                                            'number' => 'Number (0-9)',
                                            'symbol' => 'Special character (!@#$%^&*)',
                                        ] as $key => $label)
                                            <p class="text-xs {{ $checks[$key] ? 'text-green-600 dark:text-green-400' : 'text-gray-500 dark:text-gray-400' }} {{ $key === 'symbol' ? 'col-span-2' : '' }}">
                                                <span>@if ($checks[$key])<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6" /></svg>@else<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9" /></svg>@endif</span>
                                                {{ $label }}
                                            </p>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Modal Actions --}}
                    <div class="flex flex-col-reverse justify-end gap-3 border-t border-[#E8EFEB] pt-5 dark:border-zinc-800 sm:flex-row">
                        <button
                            type="button"
                            wire:click="closeCreateModal"
                            class="rounded-lg border border-[#DCE5DF] px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-zinc-700 dark:text-gray-300 dark:hover:bg-zinc-800"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save"
                            class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="save">
                                Create Company
                            </span>

                            <span wire:loading wire:target="save">
                                Creating...
                            </span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    @endif

    {{-- Edit Company Modal --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">
            <div class="my-auto w-full max-w-lg rounded-xl bg-white shadow-xl dark:bg-zinc-900">

                <div class="flex items-center justify-between border-b border-[#E5ECE8] px-6 py-5 dark:border-zinc-800">
                    <div>
                        <h2 class="text-lg font-semibold text-[#263B33] dark:text-white">
                            Edit Company
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Update company details and status.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeEditModal"
                        class="text-2xl leading-none text-gray-400 hover:text-gray-700 dark:hover:text-white"
                    >
                        &times;
                    </button>
                </div>

                <form wire:submit="updateCompany" class="space-y-5 px-6 py-5">

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Company Name
                        </label>
                        <input
                            type="text"
                            wire:model="edit_company_name"
                            class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >
                        @error('edit_company_name')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Company Code
                        </label>
                        <input
                            type="text"
                            wire:model="edit_company_code"
                            class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm uppercase dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >
                        @error('edit_company_code')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Company Email Domain
                        </label>
                        <input
                            type="text"
                            wire:model="edit_email_domain"
                            class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >
                        @error('edit_email_domain')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Company Status
                        </label>
                        <select
                            wire:model="edit_is_active"
                            class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                        @error('edit_is_active')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse justify-end gap-3 border-t border-[#E8EFEB] pt-5 dark:border-zinc-800 sm:flex-row">
                        <button
                            type="button"
                            wire:click="closeEditModal"
                            class="rounded-lg border border-[#DCE5DF] px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-zinc-700 dark:text-gray-300 dark:hover:bg-zinc-800"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="updateCompany"
                            class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="updateCompany">
                                Save Changes
                            </span>
                            <span wire:loading wire:target="updateCompany">
                                Saving...
                            </span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    @endif
</div>
