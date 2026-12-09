<?php

use App\Models\Client;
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

    public string $name = '';
    public string $contact_person = '';
    public string $email = '';
    public string $phone = '';
    public string $address = '';
    public string $status = 'active';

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
        $this->name = '';
        $this->contact_person = '';
        $this->email = '';
        $this->phone = '';
        $this->address = '';
        $this->status = 'active';
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        DB::transaction(function () use ($validated) {
            // Create the client first so its database ID is available.
            $client = Client::create([
                ...$validated,
                'client_code' => 'TMP-' . Str::uuid(),
            ]);

            // Generate a readable, unique client code.
            $number = $client->id;

            do {
                $clientCode = 'CL-' . str_pad(
                    (string) $number,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                $number++;
            } while (Client::where('client_code', $clientCode)->exists());

            $client->update([
                'client_code' => $clientCode,
            ]);
        });

        $this->closeCreateModal();

        session()->flash('success', 'Client created successfully.');
    }

    public function with(): array
    {
        $clients = Client::query()
            ->withCount('projects')
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('client_code', 'like', '%' . $this->search . '%')
                        ->orWhere('contact_person', 'like', '%' . $this->search . '%');
                });
            })
            ->latest()
            ->paginate(10);

        return [
            'clients' => $clients,
            'totalClients' => Client::count(),
            'activeClients' => Client::where('status', 'active')->count(),
            'inactiveClients' => Client::where('status', 'inactive')->count(),
        ];
    }
};
?>

<div class="min-h-screen bg-[#F4F7F5] p-4 text-[#263B33] dark:bg-zinc-950 dark:text-zinc-100 sm:p-6 lg:p-8">

    <div class="mx-auto max-w-7xl space-y-6">

        {{-- Page Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-[#263B33] dark:text-white">
                    Clients
                </h1>
                <p class="mt-1 text-sm text-[#718078] dark:text-zinc-400">
                    Manage your clients and their projects in one place.
                </p>
            </div>

            <button
                type="button"
                wire:click="openCreateModal"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#276B57] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition duration-200 hover:bg-[#1F5747] hover:shadow-md focus:outline-none focus:ring-2 focus:ring-[#276B57] focus:ring-offset-2 dark:bg-[#B7ED4B] dark:text-[#263B33] dark:hover:bg-[#A5DC3F]"
            >
                <span class="text-lg leading-none">+</span>
                Add Client
            </button>
        </div>

        {{-- Success Message --}}
        @if (session()->has('success'))
            <div class="flex items-center gap-3 rounded-xl border border-[#B9DDC9] bg-[#EAF5EE] px-4 py-3 text-sm text-[#276B57] dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                <span class="font-semibold">✓</span>
                {{ session('success') }}
            </div>
        @endif

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

            {{-- Total Clients --}}
            <div class="rounded-2xl border border-[#E5ECE8] bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-[#718078] dark:text-zinc-400">
                        Total Clients
                    </p>
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#EAF3EE] text-[#276B57] dark:bg-emerald-950 dark:text-emerald-300">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-3.87M14 3.13a4 4 0 0 1 0 7.75M14 11H8a4 4 0 1 1 0-8h4a4 4 0 0 1 2 8Z"/>
                        </svg>
                    </div>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-[#263B33] dark:text-white">
                    {{ $totalClients }}
                </p>
                <p class="mt-1 text-xs text-[#89958E] dark:text-zinc-500">
                    All registered clients
                </p>
            </div>

            {{-- Active Clients --}}
            <div class="rounded-2xl border border-[#E5ECE8] bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-[#718078] dark:text-zinc-400">
                        Active Clients
                    </p>
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#EAF5EE] text-[#39865E] dark:bg-emerald-950 dark:text-emerald-300">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
                        </svg>
                    </div>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-[#39865E] dark:text-emerald-300">
                    {{ $activeClients }}
                </p>
                <p class="mt-1 text-xs text-[#89958E] dark:text-zinc-500">
                    Currently active
                </p>
            </div>

            {{-- Inactive Clients --}}
            <div class="rounded-2xl border border-[#E5ECE8] bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-[#718078] dark:text-zinc-400">
                        Inactive Clients
                    </p>
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#F0F2EF] text-[#718078] dark:bg-zinc-800 dark:text-zinc-400">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="12" cy="12" r="9"/>
                            <path stroke-linecap="round" d="M8 12h8"/>
                        </svg>
                    </div>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-[#718078] dark:text-zinc-300">
                    {{ $inactiveClients }}
                </p>
                <p class="mt-1 text-xs text-[#89958E] dark:text-zinc-500">
                    Currently inactive
                </p>
            </div>

        </div>

        {{-- Client Directory --}}
        <div class="overflow-hidden rounded-2xl border border-[#E5ECE8] bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">

            {{-- Directory Header --}}
            <div class="flex flex-col gap-4 border-b border-[#EDF1EE] p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-[#263B33] dark:text-white">
                        Client Directory
                    </h2>
                    <p class="mt-1 text-xs text-[#89958E] dark:text-zinc-500">
                        View and manage your registered clients.
                    </p>
                </div>

                <div class="relative w-full sm:max-w-xs">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#89958E]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="7"/>
                        <path stroke-linecap="round" d="m16 16 4 4"/>
                    </svg>

                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search clients..."
                        class="w-full rounded-xl border border-[#DDE6E0] bg-[#FAFCFA] py-2.5 pl-9 pr-4 text-sm text-[#263B33] outline-none transition placeholder:text-[#A0AAA4] focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-[#B7ED4B]"
                    >
                </div>
            </div>

            {{-- Table --}}
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">

                    <thead class="bg-[#F8FAF8] text-xs uppercase tracking-wider text-[#829087] dark:bg-zinc-800/70 dark:text-zinc-400">
                        <tr>
                            <th class="px-6 py-4 font-semibold">Client</th>
                            <th class="px-6 py-4 font-semibold">Contact Person</th>
                            <th class="px-6 py-4 font-semibold">Email</th>
                            <th class="px-6 py-4 text-center font-semibold">Projects</th>
                            <th class="px-6 py-4 text-center font-semibold">Status</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-[#EDF1EE] dark:divide-zinc-800">

                        @forelse ($clients as $client)
                            <tr class="transition duration-150 hover:bg-[#F8FAF8] dark:hover:bg-zinc-800/50">

                                {{-- Client Details --}}
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#EAF3EE] text-sm font-bold text-[#276B57] dark:bg-emerald-950 dark:text-emerald-300">
                                            {{ strtoupper(substr($client->name, 0, 1)) }}
                                        </div>

                                        <div>
                                            <p class="font-semibold text-[#263B33] dark:text-zinc-100">
                                                {{ $client->name }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-[#89958E] dark:text-zinc-500">
                                                {{ $client->client_code }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                {{-- Contact Person --}}
                                <td class="px-6 py-4 text-[#52635A] dark:text-zinc-300">
                                    {{ $client->contact_person ?: '—' }}
                                </td>

                                {{-- Email --}}
                                <td class="px-6 py-4 text-[#52635A] dark:text-zinc-300">
                                    {{ $client->email ?: '—' }}
                                </td>

                                {{-- Projects --}}
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex min-w-8 items-center justify-center rounded-lg bg-[#F0F4F1] px-2.5 py-1 text-xs font-semibold text-[#52635A] dark:bg-zinc-800 dark:text-zinc-300">
                                        {{ $client->projects_count }}
                                    </span>
                                </td>

                                {{-- Status --}}
                                <td class="px-6 py-4 text-center">
                                    @if ($client->status === 'active')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#EAF5EE] px-3 py-1 text-xs font-semibold text-[#39865E] dark:bg-emerald-950 dark:text-emerald-300">
                                            <span class="h-1.5 w-1.5 rounded-full bg-[#39865E] dark:bg-emerald-400"></span>
                                            Active
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F0F2EF] px-3 py-1 text-xs font-semibold text-[#718078] dark:bg-zinc-800 dark:text-zinc-400">
                                            <span class="h-1.5 w-1.5 rounded-full bg-[#89958E]"></span>
                                            Inactive
                                        </span>
                                    @endif
                                </td>

                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-16 text-center">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F0F4F1] text-[#718078] dark:bg-zinc-800 dark:text-zinc-400">
                                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                            <circle cx="10" cy="10" r="6"/>
                                            <path stroke-linecap="round" d="m15 15 5 5"/>
                                        </svg>
                                    </div>

                                    <p class="mt-4 text-sm font-semibold text-[#52635A] dark:text-zinc-300">
                                        {{ $search ? 'No matching clients found' : 'No clients yet' }}
                                    </p>

                                    <p class="mt-1 text-xs text-[#89958E] dark:text-zinc-500">
                                        {{ $search ? 'Try another search term.' : 'Add your first client to get started.' }}
                                    </p>
                                </td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            @if ($clients->hasPages())
                <div class="border-t border-[#EDF1EE] px-5 py-4 dark:border-zinc-800">
                    {{ $clients->links() }}
                </div>
            @endif

            <div class="border-t border-[#EDF1EE] px-5 py-3 dark:border-zinc-800">
                <p class="text-xs text-[#89958E] dark:text-zinc-500">
                    Showing {{ $clients->firstItem() ?? 0 }}–{{ $clients->lastItem() ?? 0 }}
                    of {{ $clients->total() }} clients
                </p>
            </div>

        </div>
    </div>

    {{-- Add Client Modal --}}
    @if ($showCreateModal)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-[#17251E]/50 p-4 backdrop-blur-sm"
            wire:click.self="closeCreateModal"
            wire:keydown.escape.window="closeCreateModal"
        >
            <div class="my-auto flex max-h-[calc(100vh-2rem)] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-[#E5ECE8] bg-white shadow-2xl dark:border-zinc-700 dark:bg-zinc-900">

                {{-- Modal Header --}}
                <div class="flex shrink-0 items-start justify-between border-b border-[#EDF1EE] px-6 py-5 dark:border-zinc-800">
                    <div>
                        <h2 class="text-lg font-bold text-[#263B33] dark:text-white">
                            Add New Client
                        </h2>
                        <p class="mt-1 text-sm text-[#89958E] dark:text-zinc-400">
                            Enter the client's details below.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeCreateModal"
                        class="flex h-8 w-8 items-center justify-center rounded-lg text-xl text-[#89958E] transition hover:bg-[#F0F4F1] hover:text-[#263B33] dark:hover:bg-zinc-800 dark:hover:text-white"
                        aria-label="Close modal"
                    >
                        &times;
                    </button>
                </div>

                {{-- Modal Form --}}
                <form wire:submit="save" class="flex min-h-0 flex-1 flex-col">

                    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5">

                        {{-- Automatic Client Code Notice --}}
                        <div class="flex items-start gap-3 rounded-xl border border-[#DCEAE1] bg-[#F3F8F4] p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <div class="mt-0.5 text-[#39865E] dark:text-emerald-300">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path stroke-linecap="round" d="M12 11v5m0-8h.01"/>
                                </svg>
                            </div>
                            <div>
                                <p class="text-sm font-semibold text-[#276B57] dark:text-emerald-300">
                                    Automatic Client Code
                                </p>
                                <p class="mt-0.5 text-xs text-[#718078] dark:text-zinc-400">
                                    A unique client code will be generated automatically when you save.
                                </p>
                            </div>
                        </div>

                        {{-- Client Name --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-[#394B42] dark:text-zinc-200">
                                Client Name <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="text"
                                wire:model="name"
                                placeholder="Enter client or organisation name"
                                class="w-full rounded-xl border border-[#DDE6E0] bg-white px-4 py-2.5 text-sm text-[#263B33] outline-none transition placeholder:text-[#A0AAA4] focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-[#B7ED4B]"
                            >
                            @error('name')
                                <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Contact Person and Email --}}
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-sm font-semibold text-[#394B42] dark:text-zinc-200">
                                    Contact Person
                                </label>
                                <input
                                    type="text"
                                    wire:model="contact_person"
                                    placeholder="Enter contact person"
                                    class="w-full rounded-xl border border-[#DDE6E0] bg-white px-4 py-2.5 text-sm text-[#263B33] outline-none transition placeholder:text-[#A0AAA4] focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-[#B7ED4B]"
                                >
                                @error('contact_person')
                                    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-semibold text-[#394B42] dark:text-zinc-200">
                                    Email Address
                                </label>
                                <input
                                    type="email"
                                    wire:model="email"
                                    placeholder="example@company.com"
                                    class="w-full rounded-xl border border-[#DDE6E0] bg-white px-4 py-2.5 text-sm text-[#263B33] outline-none transition placeholder:text-[#A0AAA4] focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-[#B7ED4B]"
                                >
                                @error('email')
                                    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Phone and Status --}}
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-sm font-semibold text-[#394B42] dark:text-zinc-200">
                                    Phone Number
                                </label>
                                <input
                                    type="text"
                                    wire:model="phone"
                                    placeholder="Enter phone number"
                                    class="w-full rounded-xl border border-[#DDE6E0] bg-white px-4 py-2.5 text-sm text-[#263B33] outline-none transition placeholder:text-[#A0AAA4] focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-[#B7ED4B]"
                                >
                                @error('phone')
                                    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-semibold text-[#394B42] dark:text-zinc-200">
                                    Status <span class="text-red-500">*</span>
                                </label>
                                <select
                                    wire:model="status"
                                    class="w-full rounded-xl border border-[#DDE6E0] bg-white px-4 py-2.5 text-sm text-[#263B33] outline-none transition focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:focus:border-[#B7ED4B]"
                                >
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                                @error('status')
                                    <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Address --}}
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-[#394B42] dark:text-zinc-200">
                                Address
                            </label>
                            <textarea
                                wire:model="address"
                                rows="3"
                                placeholder="Enter client address"
                                class="w-full resize-y rounded-xl border border-[#DDE6E0] bg-white px-4 py-3 text-sm text-[#263B33] outline-none transition placeholder:text-[#A0AAA4] focus:border-[#6C9F86] focus:ring-2 focus:ring-[#6C9F86]/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-[#B7ED4B]"
                            ></textarea>
                            @error('address')
                                <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                    </div>

                    {{-- Modal Footer --}}
                    <div class="flex shrink-0 justify-end gap-3 border-t border-[#EDF1EE] bg-[#FAFCFA] px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">

                        <button
                            type="button"
                            wire:click="closeCreateModal"
                            class="rounded-xl border border-[#DDE6E0] bg-white px-4 py-2.5 text-sm font-semibold text-[#52635A] transition hover:bg-[#F0F4F1] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="rounded-xl bg-[#276B57] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#1F5747] disabled:cursor-not-allowed disabled:opacity-50 dark:bg-[#B7ED4B] dark:text-[#263B33] dark:hover:bg-[#A5DC3F]"
                        >
                            <span wire:loading.remove wire:target="save">
                                Save Client
                            </span>
                            <span wire:loading wire:target="save">
                                Saving...
                            </span>
                        </button>

                    </div>
                </form>
            </div>
        </div>
    @endif

</div>
