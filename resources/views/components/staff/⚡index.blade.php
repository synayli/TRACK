<?php

use App\Concerns\PasswordValidationRules;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination, PasswordValidationRules;

    public string $search = '';
    public string $companyFilter = '';
    public string $selectedCompanyId = '';

    public string $companySearch = '';
    public string $companySort = 'name_asc';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;
    public bool $showPasswordModal = false;

    public string $staffName = '';
    public string $staffEmail = '';
    public string $password = '';
    public string $password_confirmation = '';

    public ?int $editingUserId = null;
    public ?int $resetUserId = null;

    private function authorizeStaffManagement(): void
    {
        $user = auth()->user();

        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isAdmin()),
            403
        );
    }

    private function manageableUsers()
    {
        $this->authorizeStaffManagement();

        $query = User::query()->with('company');

        if (! auth()->user()->isSuperAdmin()) {
            $query->where('company_id', auth()->user()->company_id);
        }

        return $query;
    }

    #[Computed]
    public function staff()
    {
        return $this->manageableUsers()
            ->when($this->search, function ($query) {
                $search = trim($this->search);

                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('company', function ($companyQuery) use ($search) {
                            $companyQuery->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                auth()->user()->isSuperAdmin() && $this->companyFilter,
                fn ($query) => $query->where('company_id', $this->companyFilter)
            )
            ->orderBy('name')
            ->paginate(10);
    }

    #[Computed]
    public function companies()
    {
        $this->authorizeStaffManagement();

        $query = Company::query()
            ->whereNotIn('id', [2, 3])
            ->withCount('users');

        if (! auth()->user()->isSuperAdmin()) {
            return $query->whereKey(auth()->user()->company_id)->get();
        }

        $search = trim($this->companySearch);

        $query->when($search, function ($query) use ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('email_domain', 'like', "%{$search}%");
            });
        });

        $query = match ($this->companySort) {
            'name_desc' => $query->orderByDesc('name'),
            'staff_desc' => $query->orderByDesc('users_count')
                ->orderBy('name'),
            default => $query->orderBy('name'),
        };

        return $query->paginate(10, ['*'], 'companiesPage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCompanyFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCompanySearch(): void
    {
        $this->resetPage('companiesPage');
    }

    public function updatedCompanySort(): void
    {
        $this->resetPage('companiesPage');
    }

    public function selectCompany(int $companyId): void
    {
        $this->authorizeStaffManagement();

        abort_unless(auth()->user()->isSuperAdmin(), 403);

        Company::findOrFail($companyId);

        $this->companyFilter = (string) $companyId;
        $this->resetPage();
    }

    public function backToCompanies(): void
    {
        $this->authorizeStaffManagement();

        abort_unless(auth()->user()->isSuperAdmin(), 403);

        $this->companyFilter = '';
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorizeStaffManagement();

        $this->resetValidation();
        $this->resetForm();

        $this->selectedCompanyId = auth()->user()->isSuperAdmin()
            ? $this->companyFilter
            : (string) auth()->user()->company_id;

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
        $this->staffName = '';
        $this->staffEmail = '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->selectedCompanyId = '';
    }

    public function saveStaff(): void
    {
        $this->authorizeStaffManagement();

        $this->staffEmail = Str::lower(trim($this->staffEmail));

        $companyId = auth()->user()->isSuperAdmin()
            ? $this->selectedCompanyId
            : auth()->user()->company_id;

        $company = Company::findOrFail($companyId);

        $rules = [
            'staffName' => ['required', 'string', 'max:255'],
            'staffEmail' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                function ($attribute, $value, $fail) use ($company) {
                    $domain = Str::lower(Str::afterLast($value, '@'));

                    if ($domain !== Str::lower($company->email_domain)) {
                        $fail('The email address must belong to the selected company email domain.');
                    }
                },
            ],
            'password' => $this->passwordRules(),
        ];

        if (auth()->user()->isSuperAdmin()) {
            $rules['selectedCompanyId'] = [
                'required',
                'exists:companies,id',
            ];
        }

        $this->validate($rules);

        $staff = $company->users()->create([
            'name' => $this->staffName,
            'email' => $this->staffEmail,
            'password' => $this->password,
        ]);

        // DIASPORA staff automatically receive super admin access.
        // Staff in other companies remain regular employees.
        $staff->forceFill([
            'is_admin' => false,
            'is_super_admin' => ((int) $company->id === 1),
            'must_change_password' => true,
        ])->save();

        $this->closeCreateModal();
        unset($this->staff);

        session()->flash('success', 'Staff account created successfully.');
    }

    public function openEditModal(int $id): void
    {
        $staff = $this->manageableUsers()->findOrFail($id);

        $this->resetValidation();

        $this->editingUserId = $staff->id;
        $this->staffName = $staff->name;
        $this->staffEmail = $staff->email;

        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingUserId = null;
        $this->resetValidation();
        $this->resetForm();
    }

    public function updateStaff(): void
    {
        $staff = $this->manageableUsers()->findOrFail($this->editingUserId);

        $this->staffEmail = Str::lower(trim($this->staffEmail));

        $company = Company::findOrFail($staff->company_id);

        $this->validate([
            'staffName' => ['required', 'string', 'max:255'],
            'staffEmail' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($staff->id),
                function ($attribute, $value, $fail) use ($company) {
                    $domain = Str::lower(Str::afterLast($value, '@'));

                    if ($domain !== Str::lower($company->email_domain)) {
                        $fail('The email address must belong to the staff member\'s company email domain.');
                    }
                },
            ],
        ]);

        $staff->update([
            'name' => $this->staffName,
            'email' => $this->staffEmail,
        ]);

        $this->closeEditModal();
        unset($this->staff);

        session()->flash('success', 'Staff details updated successfully.');
    }

    public function openPasswordModal(int $id): void
    {
        $staff = $this->manageableUsers()->findOrFail($id);

        $this->resetValidation();

        $this->resetUserId = $staff->id;
        $this->password = '';
        $this->password_confirmation = '';

        $this->showPasswordModal = true;
    }

    public function closePasswordModal(): void
    {
        $this->showPasswordModal = false;
        $this->resetUserId = null;
        $this->password = '';
        $this->password_confirmation = '';
        $this->resetValidation();
    }

    public function resetStaffPassword(): void
    {
        $staff = $this->manageableUsers()->findOrFail($this->resetUserId);

        $this->validate([
            'password' => $this->passwordRules(),
        ]);

        $staff->update([
            'password' => $this->password,
        ]);

        $this->closePasswordModal();

        session()->flash('success', 'Staff password reset successfully.');
    }

    public function deleteStaff(int $id): void
    {
        $staff = $this->manageableUsers()->findOrFail($id);

        abort_unless($staff->id !== auth()->id(), 403);
        abort_unless(! $staff->isSuperAdmin(), 403);

        $staff->delete();

        unset($this->staff, $this->companies);

        session()->flash('success', 'Staff account deleted successfully.');
    }
};
?>

<div class="w-full max-w-none space-y-6 p-6">

    @if (auth()->user()->isSuperAdmin() && !$companyFilter)

        <div>
            <h1 class="text-2xl font-semibold text-[#263B33] dark:text-white">
                Staff Management
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Select a company to manage its staff accounts.
            </p>
        </div>

        {{-- Company Search and Sorting --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <div class="relative w-full sm:w-1/2">
                <input
                    type="text"
                    wire:model.live.debounce.300ms="companySearch"
                    placeholder="Search company name, code or email domain..."
                    class="w-full rounded-lg border border-[#DCE5DF] bg-white py-2.5 pl-10 pr-4 text-sm text-gray-700 placeholder:text-gray-400 focus:border-[#286B57] focus:ring-[#286B57] dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                >

                <svg class="absolute left-3 top-3 size-4 text-gray-400"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none" viewBox="0 0 24 24"
                    stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8" />
                    <path d="m21 21-4.35-4.35" />
                </svg>
            </div>

            <select
                wire:model.live="companySort"
                class="w-full rounded-lg border border-[#DCE5DF] bg-white px-3 py-2.5 text-sm text-gray-700 focus:border-[#286B57] focus:ring-[#286B57] dark:border-zinc-700 dark:bg-zinc-900 dark:text-white sm:w-1/2"
            >
                <option value="name_asc">Name: A–Z</option>
                <option value="name_desc">Name: Z–A</option>
                <option value="staff_desc">Most Staff</option>
            </select>
        </div>

        <div class="overflow-hidden rounded-xl border border-[#E5ECE8] bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#DCEAE2] text-xs uppercase tracking-wide text-[#294B3A] dark:bg-zinc-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-4 font-semibold">Company</th>
                            <th class="px-5 py-4 font-semibold">Code</th>
                            <th class="px-5 py-4 font-semibold">Email Domain</th>
                            <th class="px-5 py-4 text-center font-semibold">Staff</th>
                            <th class="px-5 py-4 text-center font-semibold">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-[#E8EFEB] dark:divide-zinc-800">
                        @forelse ($this->companies as $company)
                            <tr class="transition hover:bg-[#F8FAF9] dark:hover:bg-zinc-800/60">
                                <td class="px-5 py-4">
                                    <div class="font-semibold text-[#263B33] dark:text-white">
                                        {{ $company->name }}
                                    </div>
                                </td>

                                <td class="px-5 py-4 text-gray-600 dark:text-gray-300">
                                    {{ $company->code ?: '—' }}
                                </td>

                                <td class="px-5 py-4 text-gray-600 dark:text-gray-300">
                                    {{ $company->email_domain ?: '—' }}
                                </td>

                                <td class="px-5 py-4 text-center font-medium text-[#263B33] dark:text-white">
                                    {{ $company->users_count }}
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <button
                                        type="button"
                                        wire:click="selectCompany({{ $company->id }})"
                                        class="inline-flex items-center text-center gap-1.5 text-sm font-semibold text-[#286B57] transition hover:underline dark:text-[#B7ED4B]"
                                    >
                                        Manage Staff
                                        <flux:icon name="arrow-right" class="size-3.5" />
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-12 text-center">
                                    <p class="font-medium text-[#263B33] dark:text-white">
                                        No companies found
                                    </p>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                        Try another company name, code or email domain.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-[#E8EFEB] px-5 py-4 dark:border-zinc-800">
                {{ $this->companies->links() }}
            </div>

        </div>

    @else
    
    {{-- Page Header --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
        <div>
            <h1 class="text-2xl font-semibold text-[#263B33] dark:text-white">
                Staff Management
            </h1>

            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Manage staff accounts and access.
            </p>

            @if (auth()->user()->isSuperAdmin())
                <button
                    type="button"
                    wire:click="backToCompanies"
                    class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-[#286B57] transition hover:underline dark:text-[#B7ED4B]"
                >
                    <svg xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        class="size-4">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                    Back to Companies
                </button>
            @endif
        </div>

        <button
            type="button"
            wire:click="openCreateModal"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-[#286B57] px-3 py-2 text-sm font-medium text-white transition hover:bg-[#205642]"
        >
            <svg xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                class="size-4">
                <path d="M12 5v14M5 12h14" />
            </svg>
            Add Staff
        </button>
    </div>

    {{-- Success Message --}}
    @if (session()->has('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-300">
            {{ session('success') }}
        </div>
    @endif

    {{-- Staff Table --}}
    <div class="overflow-hidden rounded-xl border border-[#E5ECE8] bg-white dark:border-zinc-800 dark:bg-zinc-900">

        <div class="flex flex-col gap-3 border-b border-[#E5ECE8] p-4 dark:border-zinc-800 sm:flex-row">

            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Search staff name or email..."
                class="w-full rounded-lg border border-[#DCE5DF] bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-[#286B57] focus:ring-1 focus:ring-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white sm:max-w-md"
            >

            @if (auth()->user()->isSuperAdmin())
                <select
                    wire:model.live="companyFilter"
                    class="w-full rounded-lg border border-[#DCE5DF] bg-white px-4 py-2.5 text-sm text-gray-800 outline-none focus:border-[#286B57] dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                >
                    <option value="">All Companies</option>

                    @foreach ($this->companies as $company)
                        <option value="{{ $company->id }}">
                            {{ $company->name }}
                        </option>
                    @endforeach
                </select>
            @endif

        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">

                <thead class="bg-[#DCEAE2] text-xs uppercase text-[#294B3A] dark:bg-zinc-800 dark:text-gray-300">
                    <tr>
                        <th class="px-5 py-4 font-semibold">Staff Name</th>
                        <th class="px-5 py-4 font-semibold">Email Address</th>

                        @if (auth()->user()->isSuperAdmin())
                            <th class="px-5 py-4 font-semibold">Company</th>
                        @endif

                        <th class="px-5 py-4 font-semibold">Role</th>
                        <th class="px-5 py-4 text-center font-semibold">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-[#E8EFEB] dark:divide-zinc-800">

                    @forelse ($this->staff as $staff)
                        <tr class="hover:bg-[#F8FAF9] dark:hover:bg-zinc-800/50">

                            <td class="px-5 py-4 font-medium text-[#263B33] dark:text-white">
                                {{ $staff->name }}
                            </td>

                            <td class="px-5 py-4 text-gray-600 dark:text-gray-300">
                                {{ $staff->email }}
                            </td>

                            @if (auth()->user()->isSuperAdmin())
                                <td class="px-5 py-4 text-gray-600 dark:text-gray-300">
                                    {{ $staff->company?->name ?? '—' }}
                                </td>
                            @endif

                            <td class="px-5 py-4">
                                @if ($staff->isSuperAdmin())
                                    <span class="rounded-full bg-purple-100 px-2.5 py-1 text-xs font-medium text-purple-700 dark:bg-purple-950 dark:text-purple-300">
                                        Super Admin
                                    </span>
                                @elseif ($staff->isAdmin())
                                    <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-medium text-blue-700 dark:bg-blue-950 dark:text-blue-300">
                                        Company Admin
                                    </span>
                                @else
                                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-zinc-800 dark:text-gray-300">
                                        Employee
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                <div class="flex items-center justify-center gap-3">

                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $staff->id }})"
                                        class="text-sm font-medium text-[#286B57] hover:underline dark:text-[#B7ED4B]"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="openPasswordModal({{ $staff->id }})"
                                        class="text-sm font-medium text-gray-600 hover:underline dark:text-gray-300"
                                    >
                                        Reset Password
                                    </button>

                                    @if (!$staff->isSuperAdmin() && $staff->id !== auth()->id())
                                        <button
                                            type="button"
                                            wire:click="deleteStaff({{ $staff->id }})"
                                            wire:confirm="Are you sure you want to delete this staff account? This action cannot be undone."
                                            class="text-sm font-medium text-red-600 hover:underline dark:text-red-400"
                                        >
                                            Delete
                                        </button>
                                    @endif

                                </div>
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td
                                colspan="{{ auth()->user()->isSuperAdmin() ? 5 : 4 }}"
                                class="px-5 py-12 text-center text-gray-500 dark:text-gray-400"
                            >
                                No staff found.
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        <div class="border-t border-[#E8EFEB] px-5 py-4 dark:border-zinc-800">
            {{ $this->staff->links() }}
        </div>

    </div>

    @endif


    {{-- Create Staff Modal --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            wire:click.self="closeCreateModal">
            <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-xl bg-white p-6 shadow-xl dark:bg-zinc-900">
                <h2 class="text-lg font-semibold text-[#263B33] dark:text-white">
                    Add Staff
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Create a new staff account.
                </p>

                <form wire:submit="saveStaff" class="mt-6 space-y-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Staff Name</label>
                        <input type="text" wire:model="staffName"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @error('staffName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @if (auth()->user()->isSuperAdmin())
                        <div>
                            <label class="mb-1 block text-sm font-medium">Company</label>
                            <select wire:model="selectedCompanyId"
                                class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                <option value="">Select company</option>
                                @foreach (\App\Models\Company::whereNotIn('id', [2, 3])->orderBy('name')->get() as $company)
                                    <option value="{{ $company->id }}">{{ $company->name }}</option>
                                @endforeach
                            </select>
                            @error('selectedCompanyId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div>
                        <label class="mb-1 block text-sm font-medium">Email Address</label>
                        <input type="email" wire:model="staffEmail"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @error('staffEmail') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Password</label>
                        <input type="password" wire:model="password"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">

                        <div class="mt-2 rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                            <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                                Password Requirements
                            </p>
                            <div class="grid grid-cols-2 gap-x-2 gap-y-1">
                                <p class="text-xs text-gray-600 dark:text-gray-400">• 12 characters minimum</p>
                                <p class="text-xs text-gray-600 dark:text-gray-400">• Uppercase letter (A–Z)</p>
                                <p class="text-xs text-gray-600 dark:text-gray-400">• Lowercase letter (a–z)</p>
                                <p class="text-xs text-gray-600 dark:text-gray-400">• Number (0–9)</p>
                                <p class="col-span-2 text-xs text-gray-600 dark:text-gray-400">• Special character (!@#$%^&*)</p>
                            </div>
                        </div>

                        @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Confirm Password</label>
                        <input type="password" wire:model="password_confirmation"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    </div>

                    <div class="flex justify-end gap-3 pt-3">
                        <button type="button" wire:click="closeCreateModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm dark:border-zinc-700">
                            Cancel
                        </button>
                        <button type="submit"
                            class="rounded-lg bg-[#286B57] px-4 py-2 text-sm font-medium text-white hover:bg-[#205642]">
                            Create Staff
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Edit Staff Modal --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            wire:click.self="closeEditModal">
            <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-zinc-900">
                <h2 class="text-lg font-semibold text-[#263B33] dark:text-white">Edit Staff</h2>

                <form wire:submit="updateStaff" class="mt-6 space-y-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Staff Name</label>
                        <input type="text" wire:model="staffName"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @error('staffName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Email Address</label>
                        <input type="email" wire:model="staffEmail"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @error('staffEmail') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-3 pt-3">
                        <button type="button" wire:click="closeEditModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm dark:border-zinc-700">
                            Cancel
                        </button>
                        <button type="submit"
                            class="rounded-lg bg-[#286B57] px-4 py-2 text-sm font-medium text-white hover:bg-[#205642]">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Reset Password Modal --}}
    @if ($showPasswordModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            wire:click.self="closePasswordModal">
            <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-zinc-900">
                <h2 class="text-lg font-semibold text-[#263B33] dark:text-white">Reset Staff Password</h2>

                <form wire:submit="resetStaffPassword" class="mt-6 space-y-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium">New Password</label>
                        <input type="password" wire:model="password"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">

                        <div class="mt-2 rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                            <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                                Password Requirements
                            </p>
                            <div class="grid grid-cols-2 gap-x-2 gap-y-1">
                                <p class="text-xs text-gray-600 dark:text-gray-400">• 12 characters minimum</p>
                                <p class="text-xs text-gray-600 dark:text-gray-400">• Uppercase letter (A–Z)</p>
                                <p class="text-xs text-gray-600 dark:text-gray-400">• Lowercase letter (a–z)</p>
                                <p class="text-xs text-gray-600 dark:text-gray-400">• Number (0–9)</p>
                                <p class="col-span-2 text-xs text-gray-600 dark:text-gray-400">• Special character (!@#$%^&*)</p>
                            </div>
                        </div>

                        @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Confirm New Password</label>
                        <input type="password" wire:model="password_confirmation"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    </div>

                    <div class="flex justify-end gap-3 pt-3">
                        <button type="button" wire:click="closePasswordModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm dark:border-zinc-700">
                            Cancel
                        </button>
                        <button type="submit"
                            class="rounded-lg bg-[#286B57] px-4 py-2 text-sm font-medium text-white hover:bg-[#205642]">
                            Reset Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

</div>

