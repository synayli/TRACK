<?php

use App\Models\Company;
use App\Models\ImplementationYear;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public $selectedCompanyId = null;
    public $selectedYearId = null;

    public function mount(): void
    {
        $user = Auth::user();

        $companyId = $user->isSuperAdmin()
            ? session('implementation_company_id', $user->company_id)
            : $user->company_id;

        if ($user->isSuperAdmin()) {
            $companyId = Company::where('is_active', true)
                ->whereKey($companyId)
                ->value('id') ?? $user->company_id;
        }

        $this->selectedCompanyId = (int) $companyId;

        $year = ImplementationYear::where('company_id', $this->selectedCompanyId)
            ->whereKey(session('implementation_year_id'))
            ->first();

        $year ??= ImplementationYear::where('company_id', $this->selectedCompanyId)
            ->orderByDesc('year')
            ->first();

        $this->selectedYearId = $year?->id;

        session([
            'implementation_company_id' => $this->selectedCompanyId,
            'implementation_year_id' => $this->selectedYearId,
        ]);
    }

    public function updatedSelectedCompanyId(): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $company = Company::where('is_active', true)
            ->findOrFail($this->selectedCompanyId);

        $this->selectedCompanyId = $company->id;

        $year = ImplementationYear::where('company_id', $company->id)
            ->orderByDesc('year')
            ->first();

        $this->selectedYearId = $year?->id;

        session([
            'implementation_company_id' => $this->selectedCompanyId,
            'implementation_year_id' => $this->selectedYearId,
        ]);

        $this->dispatch('implementation-context-changed');
    }

    public function updatedSelectedYearId(): void
    {
        $user = Auth::user();

        $companyId = $user->isSuperAdmin()
            ? (int) $this->selectedCompanyId
            : (int) $user->company_id;

        if ($user->isSuperAdmin()) {
            Company::where('is_active', true)
                ->findOrFail($companyId);
        } else {
            $this->selectedCompanyId = $companyId;
        }

        $year = ImplementationYear::where('company_id', $companyId)
            ->findOrFail($this->selectedYearId);

        $this->selectedYearId = $year->id;

        session([
            'implementation_company_id' => $companyId,
            'implementation_year_id' => $year->id,
        ]);

        $this->dispatch('implementation-context-changed');
    }

    public function createNextYear(): void
    {
        $user = Auth::user();

        abort_unless(
            $user->isSuperAdmin() || $user->isAdmin(),
            403
        );

        $companyId = $user->isSuperAdmin()
            ? (int) $this->selectedCompanyId
            : (int) $user->company_id;

        $company = Company::where('is_active', true)
            ->findOrFail($companyId);

        DB::transaction(function () use ($company) {
            $latestYear = ImplementationYear::where('company_id', $company->id)
                ->max('year');

            $nextYear = ($latestYear ?? now()->year - 1) + 1;

            $year = ImplementationYear::create([
                'company_id' => $company->id,
                'year' => $nextYear,
            ]);

            $phases = [
                'ISMS MEETING AND TRAINING',
                'DOCUMENT REVIEW',
                'RISK ASSESSMENT',
                'IMPLEMENTATION MONITORING',
                'ISMS INTERNAL AUDIT',
                'DISASTER RECOVERY PLAN',
                'ISMS SURVEILLANCE AUDIT',
            ];

            foreach ($phases as $index => $phaseName) {
                $company->projectActivities()->create([
                    'implementation_year_id' => $year->id,
                    'row_type' => 'phase',
                    'schedule_no' => ($index + 1) . '.',
                    'sort_order' => $index,
                    'name' => $phaseName,
                    'progress' => 0,
                    'status' => 'plan',
                ]);
            }

            $this->selectedYearId = $year->id;

            session([
                'implementation_company_id' => $company->id,
                'implementation_year_id' => $year->id,
            ]);
        });

        $this->dispatch('implementation-context-changed');
    }

    public function getCompaniesProperty()
    {
        return Company::where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function getYearsProperty()
    {
        return ImplementationYear::where('company_id', $this->selectedCompanyId)
            ->orderByDesc('year')
            ->get();
    }
};
?>

<div>
    @php
        $selectedCompany = $this->companies->firstWhere('id', (int) $selectedCompanyId);
        $selectedYear = $this->years->firstWhere('id', (int) $selectedYearId);

        // Same rule as createNextYear(): latest year + 1
        $nextYear = ($this->years->max('year') ?? now()->year - 1) + 1;

        $companyInitial = mb_strtoupper(mb_substr($selectedCompany?->name ?? '?', 0, 1));
    @endphp

    <flux:sidebar.group :heading="__('WORKING CONTEXT')" class="grid">

        <div
            wire:loading.class="opacity-60"
            wire:target="selectedCompanyId,selectedYearId"
            class="rounded-xl border border-[#E5ECE8] bg-[#F8FAF9] transition dark:border-zinc-800 dark:bg-zinc-800/50"
        >

            {{-- Company (Super Admin only) --}}
            @if (Auth::user()->isSuperAdmin())
                <div class="relative flex items-center gap-3 rounded-xl px-3 py-2 transition focus-within:ring-1 focus-within:ring-[#286B57] hover:bg-black/5 dark:hover:bg-white/5">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-[#286B57] to-[#3E9C7C] text-sm font-bold text-white dark:from-[#B7ED4B] dark:to-[#8BC34A] dark:text-zinc-900">
                        {{ $companyInitial }}
                    </span>

                    <span class="flex min-w-0 flex-1 flex-col leading-tight">
                        <span class="text-[11px] text-zinc-500 dark:text-zinc-400">Company</span>
                        <span
                            title="{{ $selectedCompany?->name }}"
                            class="whitespace-normal break-words text-sm font-semibold text-[#263B33] dark:text-white"
                        >
                            {{ $selectedCompany?->name ?? 'Select company' }}
                        </span>
                    </span>

                    <flux:icon name="chevron-up-down" class="size-4 shrink-0 text-zinc-400" />

                    <select
                        wire:model.live="selectedCompanyId"
                        aria-label="Company"
                        class="absolute inset-0 h-full w-full cursor-pointer opacity-0 [color-scheme:light] dark:[color-scheme:dark]"
                    >
                        @foreach ($this->companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mx-3 h-px bg-[#E5ECE8] dark:bg-zinc-700"></div>
            @endif

            {{-- Implementation Year --}}
            <div class="relative flex items-center gap-3 rounded-xl px-3 py-2 transition focus-within:ring-1 focus-within:ring-[#286B57] hover:bg-black/5 dark:hover:bg-white/5">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[#286B57]/10 text-[#286B57] dark:bg-[#B7ED4B]/10 dark:text-[#B7ED4B]">
                    <flux:icon name="calendar" class="size-4" />
                </span>

                <span class="flex min-w-0 flex-1 flex-col leading-tight">
                    <span class="whitespace-normal text-[11px] text-zinc-500 dark:text-zinc-400">
                        Implementation year
                    </span>

                    <span class="text-[13px] font-semibold text-[#263B33] dark:text-white">
                        {{ $selectedYear?->year ?? 'No year yet' }}
                    </span>
                </span>

                <flux:icon name="chevron-up-down" class="size-4 shrink-0 text-zinc-400" />

                <select
                    wire:model.live="selectedYearId"
                    aria-label="Implementation year"
                    class="absolute inset-0 h-full w-full cursor-pointer opacity-0 [color-scheme:light] dark:[color-scheme:dark]"
                >
                    @foreach ($this->years as $year)
                        <option value="{{ $year->id }}">{{ $year->year }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Create Next Year --}}
        @if (Auth::user()->isSuperAdmin() || Auth::user()->isAdmin())
            <button
                type="button"
                wire:click="createNextYear"
                wire:confirm="Create implementation year {{ $nextYear }}{{ $selectedCompany ? ' for ' . $selectedCompany->name : '' }}? This adds the default project phases."
                wire:loading.attr="disabled"
                wire:target="createNextYear"
                class="mt-2 flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#286B57]/10 px-3 py-2 text-xs font-semibold text-[#286B57] transition hover:bg-[#286B57] hover:text-white disabled:cursor-not-allowed disabled:opacity-50 dark:bg-[#B7ED4B]/10 dark:text-[#B7ED4B] dark:hover:bg-[#B7ED4B] dark:hover:text-zinc-900"
            >
                <span wire:loading.remove wire:target="createNextYear" class="flex items-center gap-1.5">
                    <flux:icon name="plus" class="size-3.5" />
                    Create {{ $nextYear }}
                </span>
                <span wire:loading wire:target="createNextYear">
                    Creating...
                </span>
            </button>
        @endif

    </flux:sidebar.group>
</div>