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
    public bool $showDeleteModal = false;
    public ?int $deletingUserId = null;
    public string $deletingUserName = '';
    public string $deleteConfirmationEmail = '';
    public string $deleteConfirmationPhrase = '';
    public bool $confirmDeleteImpact = false;
    public bool $confirmDeleteIrreversible = false;
    public string $staffName = '';
    public string $staffEmail = '';
    public string $password = '';
    public string $password_confirmation = '';

    public array $roleSelections = [];

    public function mount(): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            return;
        }

        foreach ($this->manageableUsers()->get() as $staff) {
            if (! $staff->isSuperAdmin() && $staff->id !== auth()->id()) {
                $this->roleSelections[$staff->id] = $staff->isAdmin()
                    ? 'admin'
                    : 'staff';
            }
        }
    }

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

    public function updateStaffRole(int $id): void
    {
        $this->authorizeStaffManagement();

        // Only the Superadmin can change user roles across companies.
        abort_unless(auth()->user()->isSuperAdmin(), 403);

        $staff = $this->manageableUsers()->findOrFail($id);

        // Protect Superadmin accounts and prevent changing your own role.
        abort_if($staff->isSuperAdmin() || $staff->id === auth()->id(), 403);

        $role = $this->roleSelections[$id] ?? null;

        if (! in_array($role, ['admin', 'staff'], true)) {
            $this->addError("roleSelections.{$id}", 'Please select a valid role.');
            return;
        }

        $staff->forceFill([
            'is_admin' => $role === 'admin',
            'is_super_admin' => false,
        ])->save();

        unset($this->staff);

        session()->flash('success', "{$staff->name}'s role updated successfully.");
    }

    public function openDeleteModal(int $id): void
    {
        $this->authorizeStaffManagement();
        $staff = $this->manageableUsers()->findOrFail($id);
        // Never allow anyone to delete their own account.
        abort_if($staff->id === auth()->id(), 403);
        // Only a Superadmin can delete another Superadmin account.
        abort_if(
            $staff->isSuperAdmin() && ! auth()->user()->isSuperAdmin(),
            403
        );
        $this->resetValidation();
        $this->deletingUserId = $staff->id;
        $this->deletingUserName = $staff->name;
        $this->deleteConfirmationEmail = '';
        $this->deleteConfirmationPhrase = '';
        $this->confirmDeleteImpact = false;
        $this->confirmDeleteIrreversible = false;
        $this->showDeleteModal = true;
    }
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingUserId = null;
        $this->deletingUserName = '';
        $this->deleteConfirmationEmail = '';
        $this->deleteConfirmationPhrase = '';
        $this->confirmDeleteImpact = false;
        $this->confirmDeleteIrreversible = false;
        $this->resetValidation();
    }
    public function deleteStaff(): void
    {
        $this->authorizeStaffManagement();
        $staff = $this->manageableUsers()
            ->findOrFail($this->deletingUserId);
        // Never allow self-deletion.
        abort_if($staff->id === auth()->id(), 403);
        // Only a Superadmin can delete another Superadmin.
        abort_if(
            $staff->isSuperAdmin() && ! auth()->user()->isSuperAdmin(),
            403
        );
        if (! $this->confirmDeleteImpact) {
            $this->addError(
                'confirmDeleteImpact',
                'Please confirm that you understand the impact.'
            );
            return;
        }
        if (! $this->confirmDeleteIrreversible) {
            $this->addError(
                'confirmDeleteIrreversible',
                'Please confirm that you understand this action is irreversible.'
            );
            return;
        }
        $this->validate([
            'deleteConfirmationEmail' => ['required', 'string'],
            'deleteConfirmationPhrase' => ['required', 'string'],
        ]);
        if (
            Str::lower(trim($this->deleteConfirmationEmail))
            !== Str::lower($staff->email)
        ) {
            $this->addError(
                'deleteConfirmationEmail',
                'The email address does not match.'
            );
            return;
        }
        if ($this->deleteConfirmationPhrase !== 'DELETE') {
            $this->addError(
                'deleteConfirmationPhrase',
                'Please type DELETE exactly to confirm.'
            );
            return;
        }
        $staffName = $staff->name;
        $staff->delete();
        $this->closeDeleteModal();
        unset($this->staff, $this->companies);
        session()->flash(
            'success',
            "{$staffName}'s account has been permanently deleted."
        );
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
    @php
        $roleMeta = [
            'super' => [
                'label' => 'Super Admin',
                'desc'  => 'Full access',
                'icon'  => 'star',
                'color' => 'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300',
            ],
            'admin' => [
                'label' => 'Company Admin',
                'desc'  => 'Manages company staff',
                'icon'  => 'shield-check',
                'color' => 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
            ],
            'staff' => [
                'label' => 'Employee',
                'desc'  => 'Standard access',
                'icon'  => 'user',
                'color' => 'bg-gray-100 text-gray-600 dark:bg-zinc-800 dark:text-gray-300',
            ],
        ];
    @endphp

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
                <thead class="bg-[#DCEAE2] text-xs uppercase tracking-wide text-[#294B3A] dark:bg-zinc-800 dark:text-gray-300">
                    <tr>
                        <th class="px-4 py-3.5 text-center font-semibold">Staff Name</th>
                        <th class="px-4 py-3.5 text-center font-semibold">Email Address</th>
                        @if (auth()->user()->isSuperAdmin())
                            <th class="px-4 py-3.5 text-center font-semibold">Company</th>
                        @endif
                        <th class="px-4 py-3.5 text-center font-semibold whitespace-nowrap">Role</th>
                        <th class="px-4 py-3.5 text-center font-semibold whitespace-nowrap">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-[#E8EFEB] dark:divide-zinc-800">

                    @forelse ($this->staff as $staff)
                        @php
                            $currentRole = $staff->isSuperAdmin()
                                ? 'super'
                                : ($staff->isAdmin() ? 'admin' : 'staff');
                            $meta = $roleMeta[$currentRole];
                            $canChangeRole = auth()->user()->isSuperAdmin()
                                && ! $staff->isSuperAdmin()
                                && $staff->id !== auth()->id();
                        @endphp

                        <tr wire:key="staff-{{ $staff->id }}" class="hover:bg-[#F8FAF9] dark:hover:bg-zinc-800/50">

                            <td class="px-4 py-3 align-middle font-medium text-[#263B33] dark:text-white text-center">
                                {{ $staff->name }}
                            </td>

                            <td class="px-4 py-3 align-middle text-gray-600 dark:text-gray-300 text-center">
                                {{ $staff->email }}
                            </td>

                            @if (auth()->user()->isSuperAdmin())
                                <td class="px-4 py-3 text-center align-middle text-gray-600 dark:text-gray-300">
                                    {{ $staff->company?->name ?? '—' }}
                                </td>
                            @endif

                            {{-- Role --}}
                            <td class="px-4 py-3 align-middle">
                                <div
                                    wire:key="role-{{ $staff->id }}-{{ $currentRole }}"
                                    x-data="{ editing: false }"
                                    class="mx-auto w-[250px] text-left"
                                >
                                {{-- Idle view --}}
                                <div x-show="!editing" class="flex items-center justify-center gap-2.5">
                                    <span class="flex size-7 shrink-0 items-center justify-center rounded-lg {{ $meta['color'] }}">
                                        <flux:icon :name="$meta['icon']" class="size-4" />
                                    </span>

                                    <span class="flex flex-col leading-snug">
                                        <span class="whitespace-nowrap text-sm font-medium text-[#263B33] dark:text-white">
                                            {{ $meta['label'] }}
                                        </span>
                                        <span class="whitespace-nowrap text-[11px] text-gray-400 dark:text-gray-500">
                                            {{ $meta['desc'] }}
                                        </span>
                                    </span>

                                    @if ($canChangeRole)
                                        <button
                                            type="button"
                                            x-on:click="editing = true"
                                            title="Change role"
                                            aria-label="Change role"
                                            class="shrink-0 rounded-md p-1.5 text-gray-500 transition hover:bg-black/5 hover:text-[#286B57] dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-[#B7ED4B]"
                                        >
                                            <flux:icon name="pencil" class="size-3.5" />
                                        </button>
                                    @endif
                                </div>

                                    {{-- Editor view --}}
                                    @if ($canChangeRole)
                                        <div
                                            x-show="editing"
                                            style="display: none;"
                                            class="flex flex-col gap-2 rounded-[10px] border border-gray-300 bg-gray-50 p-2.5 dark:border-zinc-600 dark:bg-zinc-800"
                                        >
                                            <div class="flex items-center justify-between">
                                                <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                                    Current role
                                                </span>

                                                <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium {{ $meta['color'] }}">
                                                    <span class="size-1.5 rounded-full bg-current"></span>
                                                    {{ $meta['label'] }}
                                                </span>
                                            </div>

                                            <div class="flex items-center gap-1.5">
                                                <select
                                                    wire:model="roleSelections.{{ $staff->id }}"
                                                    x-bind:class="$wire.$get('roleSelections.{{ $staff->id }}') !== '{{ $currentRole }}'
                                                        ? 'border-amber-400 ring-1 ring-amber-400'
                                                        : 'border-[#DCE5DF] dark:border-zinc-700'"
                                                    class="min-w-0 flex-1 rounded-md border bg-white px-2 py-1 text-xs text-gray-700 outline-none dark:bg-zinc-900 dark:text-white"
                                                >
                                                    <option value="staff">Employee</option>
                                                    <option value="admin">Company Admin</option>
                                                </select>

                                                <button
                                                    type="button"
                                                    wire:click="updateStaffRole({{ $staff->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="updateStaffRole({{ $staff->id }})"
                                                    x-bind:disabled="$wire.$get('roleSelections.{{ $staff->id }}') === '{{ $currentRole }}'"
                                                    class="rounded-md bg-[#286B57] px-3 py-1 text-xs font-semibold text-white transition hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-40"
                                                >
                                                    Save
                                                </button>

                                                <button
                                                    type="button"
                                                    x-on:click="editing = false; $wire.set('roleSelections.{{ $staff->id }}', '{{ $currentRole }}', false)"
                                                    title="Cancel"
                                                    aria-label="Cancel"
                                                    class="rounded-md p-1.5 text-gray-500 transition hover:bg-black/5 dark:text-gray-400 dark:hover:bg-white/10"
                                                >
                                                    <flux:icon name="x-mark" class="size-3.5" />
                                                </button>
                                            </div>

                                            @error("roleSelections.{$staff->id}")
                                                <p class="text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    @endif
                                </div>
                            </td>

                            {{-- Actions --}}
                            <td class="px-4 py-3 align-middle">
                                <div class="flex items-center justify-center gap-0.5">
                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $staff->id }})"
                                        title="Edit"
                                        aria-label="Edit"
                                        class="rounded-md p-1.5 text-[#286B57] transition hover:bg-[#286B57]/10 dark:text-[#B7ED4B] dark:hover:bg-[#B7ED4B]/10"
                                    >
                                        <flux:icon name="pencil-square" class="size-4" />
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="openPasswordModal({{ $staff->id }})"
                                        title="Reset password"
                                        aria-label="Reset password"
                                        class="rounded-md p-1.5 text-gray-500 transition hover:bg-black/5 dark:text-gray-400 dark:hover:bg-white/10"
                                    >
                                        <flux:icon name="key" class="size-4" />
                                    </button>

                                    @if ($staff->id !== auth()->id() && (auth()->user()->isSuperAdmin() || ! $staff->isSuperAdmin()))
                                        <button
                                            type="button"
                                            wire:click="openDeleteModal({{ $staff->id }})"
                                            title="Delete"
                                            aria-label="Delete"
                                            class="rounded-md p-1.5 text-red-600 transition hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/50"
                                        >
                                            <flux:icon name="trash" class="size-4" />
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
                        <input
                            type="password"
                            wire:model.live.debounce.300ms="password"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >

                        @php
                            $checks = $this->passwordChecks();
                        @endphp

                        <div class="mt-2 rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                            <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                                Password Requirements
                            </p>

                            <div class="grid grid-cols-2 gap-x-2 gap-y-1">
                                @foreach ([
                                    'length' => '12 characters minimum',
                                    'uppercase' => 'Uppercase letter (A–Z)',
                                    'lowercase' => 'Lowercase letter (a–z)',
                                    'number' => 'Number (0–9)',
                                    'symbol' => 'Special character (!@#$%^&*)',
                                ] as $key => $label)
                                    <p class="{{ $key === 'symbol' ? 'col-span-2' : '' }} flex items-center gap-1.5 text-xs {{ $checks[$key] ? 'text-[#286B57] dark:text-green-400' : 'text-gray-500 dark:text-gray-400' }}">
                                        @if ($checks[$key])
                                            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="m3 8 3 3 7-7" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                        @else
                                            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
                                                <circle cx="8" cy="8" r="5.5"/>
                                            </svg>
                                        @endif
                                        {{ $label }}
                                    </p>
                                @endforeach
                            </div>
                        </div>

                        @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Confirm Password</label>
                        <input
                            type="password"
                            wire:model.live.debounce.300ms="password_confirmation"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >

                        @if ($password_confirmation !== '')
                            <p class="mt-1 flex items-center gap-1.5 text-xs {{ $this->passwordMatches() ? 'text-[#286B57] dark:text-green-400' : 'text-red-600' }}">
                                @if ($this->passwordMatches())
                                    Passwords match.
                                @else
                                    Passwords do not match.
                                @endif
                            </p>
                        @endif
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
                        <input
                            type="password"
                            wire:model.live.debounce.300ms="password"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >

                        @php
                            $checks = $this->passwordChecks();
                        @endphp

                        <div class="mt-2 rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                            <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                                Password Requirements
                            </p>

                            <div class="grid grid-cols-2 gap-x-2 gap-y-1">
                                @foreach ([
                                    'length' => '12 characters minimum',
                                    'uppercase' => 'Uppercase letter (A–Z)',
                                    'lowercase' => 'Lowercase letter (a–z)',
                                    'number' => 'Number (0–9)',
                                    'symbol' => 'Special character (!@#$%^&*)',
                                ] as $key => $label)
                                    <p class="{{ $key === 'symbol' ? 'col-span-2' : '' }} flex items-center gap-1.5 text-xs {{ $checks[$key] ? 'text-[#286B57] dark:text-green-400' : 'text-gray-500 dark:text-gray-400' }}">
                                        @if ($checks[$key])
                                            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="m3 8 3 3 7-7" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                        @else
                                            <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
                                                <circle cx="8" cy="8" r="5.5"/>
                                            </svg>
                                        @endif
                                        {{ $label }}
                                    </p>
                                @endforeach
                            </div>
                        </div>

                        @error('password')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Confirm New Password</label>
                        <input
                            type="password"
                            wire:model.live.debounce.300ms="password_confirmation"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >

                        @if ($password_confirmation !== '')
                            <p class="mt-1 text-xs {{ $this->passwordMatches() ? 'text-[#286B57] dark:text-green-400' : 'text-red-600' }}">
                                {{ $this->passwordMatches() ? 'Passwords match.' : 'Passwords do not match.' }}
                            </p>
                        @endif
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
    {{-- Delete Staff Confirmation Modal --}}
    @if ($showDeleteModal)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            wire:click.self="closeDeleteModal"
        >
            <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-xl bg-white p-6 shadow-xl dark:bg-zinc-900">
                <div class="flex items-start gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-950 dark:text-red-400">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="size-5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="1.8"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 9v3m0 4h.01M10.3 3.86 2.6 17.14A1.5 1.5 0 0 0 3.9 19.4h16.2a1.5 1.5 0 0 0 1.3-2.26L13.3 3.86a1.5 1.5 0 0 0-3 0Z"
                            />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold text-red-600 dark:text-red-400">
                            Delete Staff Account
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            You are about to permanently delete:
                        </p>
                        <p class="mt-1 font-semibold text-[#263B33] dark:text-white">
                            {{ $deletingUserName }}
                        </p>
                    </div>
                </div>
                <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                    <p class="font-semibold">Warning: This action cannot be undone.</p>
                    <p class="mt-1">
                        The staff account will be deleted and the user will no longer be able to log in.
                    </p>
                </div>
                <div class="mt-5 space-y-4">
                    {{-- Confirmation 1 --}}
                    <div>
                        <label class="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                            <input
                                type="checkbox"
                                wire:model.live="confirmDeleteImpact"
                                class="mt-1 rounded border-gray-300 text-red-600 focus:ring-red-500"
                            >
                            <span>
                                I understand that this staff account will be permanently removed.
                            </span>
                        </label>
                        @error('confirmDeleteImpact')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    {{-- Confirmation 2 --}}
                    <div>
                        <label class="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                            <input
                                type="checkbox"
                                wire:model.live="confirmDeleteIrreversible"
                                class="mt-1 rounded border-gray-300 text-red-600 focus:ring-red-500"
                            >
                            <span>
                                I understand that this deletion is irreversible.
                            </span>
                        </label>
                        @error('confirmDeleteIrreversible')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    {{-- Confirmation 3 --}}
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Enter the staff member's exact email address.
                        </label>
                        <input
                            type="email"
                            wire:model.live="deleteConfirmationEmail"
                            placeholder="Enter staff email"
                            class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm focus:border-red-500 focus:ring-red-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                        >
                        @error('deleteConfirmationEmail')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    {{-- Confirmation 4 --}}
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Type DELETE to confirm.
                            </label>
                            <input
                                type="text"
                                wire:model.live="deleteConfirmationPhrase"
                                placeholder="Type DELETE"
                                autocomplete="off"
                                class="w-full rounded-lg border border-[#DCE5DF] px-3 py-2 text-sm focus:border-red-500 focus:ring-red-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                            >
                            @error('deleteConfirmationPhrase')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-3">
                        <button
                            type="button"
                            wire:click="closeDeleteModal"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-zinc-700 dark:text-gray-300 dark:hover:bg-zinc-800"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            wire:click="deleteStaff"
                            wire:loading.attr="disabled"
                            wire:target="deleteStaff"
                            @disabled(
                                !$confirmDeleteImpact ||
                                !$confirmDeleteIrreversible ||
                                trim($deleteConfirmationEmail) === '' ||
                                $deleteConfirmationPhrase !== 'DELETE'
                            )
                            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            <span wire:loading.remove wire:target="deleteStaff">
                                Permanently Delete
                            </span>
                            <span wire:loading wire:target="deleteStaff">
                                Deleting...
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        @endif
</div>
