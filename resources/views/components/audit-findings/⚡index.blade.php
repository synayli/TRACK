<?php

use App\Exports\AuditFindingExport;
use App\Imports\AuditFindingImport;
use App\Models\AuditFinding;
use App\Models\AuditFindingActivity;
use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithPagination, WithFileUploads;

    public string $search = '';
    public string $categoryFilter = 'all';
    public string $auditTypeFilter = 'all';
    public string $statusFilter = 'all';

    public ?int $selectedCompanyId = null;

    public $companies = [];

    public function mount(): void
    {
        $this->selectedCompanyId = auth()->user()->company_id;

        $this->companies = auth()->user()->isSuperAdmin()
            ? Company::where('is_active', true)->orderBy('name')->get()
            : collect();
    }

    public function updatedSelectedCompanyId(): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            $this->selectedCompanyId = auth()->user()->company_id;
            return;
        }

        $companyExists = Company::where('is_active', true)
            ->whereKey($this->selectedCompanyId)
            ->exists();

        if (! $companyExists) {
            $this->selectedCompanyId = auth()->user()->company_id;
        }

        $this->resetPage();

        $this->selectedAuditType = null;
        $this->auditTypeFilter = 'all';
        $this->categoryFilter = 'all';
        $this->statusFilter = 'all';
        $this->search = '';

        $this->resetFormFields();
        $this->showForm = false;
        $this->viewingFindingId = null;

        $this->cancelImport();
    }

    private function companyId(): int
    {
        $user = auth()->user();

        if ($user->isSuperAdmin()) {
            return Company::where('is_active', true)
                ->whereKey($this->selectedCompanyId)
                ->value('id') ?? (int) $user->company_id;
        }

        return (int) $user->company_id;
    }

    public $selectedAuditType = null;

    public bool $showForm = false;
    public $viewingFindingId = null;
    public $editingFindingId = null;

    // Excel Import
    public bool $showImport = false;
    public $importFile = null;
    public array $importPreview = [];
    public array $importErrors = [];
    public bool $importPreviewReady = false;

    public $audit_type = 'internal';
    public $auditor = '';
    public $finding_category = 'ofi';
    public $clause = '';
    public $description = '';
    public $root_cause_analysis = '';

    public array $correctives = [
        ['corrective' => ''],
    ];

    public array $actions = [
        [
            'id' => null,
            'action_plan' => '',
            'completion_date' => '',
        ],
    ];

    public array $assignees = [
        ['person_in_charge' => ''],
    ];

    // Action Plan Tracking
    public $trackingActionId = null;
    public $trackingProgress = 0;
    public $trackingStatus = 'not_started';
    public $trackingRevisedCompletionDate = '';
    public $trackingEvidenceReference = '';
    public $trackingRemarks = '';

    public bool $showActionTrackingForm = false;
    public bool $showAllActivities = false;

    // Add the method to open the import window
    public function openImport(): void
    {
        $this->resetValidation();

        $this->importFile = null;
        $this->importPreview = [];
        $this->importErrors = [];
        $this->importPreviewReady = false;
        $this->showImport = true;
    }

    public function cancelImport(): void
    {
        $this->resetValidation();

        $this->reset([
            'importFile',
            'importPreview',
            'importErrors',
            'importPreviewReady',
            'showImport',
        ]);
    }

    public function previewImport(): void
    {
        $this->resetValidation();

        $this->importPreview = [];
        $this->importErrors = [];
        $this->importPreviewReady = false;

       // Check that an audit type is selected.
        if (!in_array($this->selectedAuditType, ['internal', 'external'], true)) {
            $this->addError(
                'importFile',
                'Please select Internal Audit or External Audit first.'
            );

            return;
        }

        // Validate the uploaded Excel file.
        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        try {
            $rows = AuditFindingImport::readRows(
                $this->importFile->getRealPath(),
                $this->selectedAuditType
            );
        } catch (\Throwable $exception) {
            $this->addError('importFile', $exception->getMessage());
            return;
        }

        if (empty($rows)) {
            $this->importErrors[] = 'No finding records were found in the Excel file.';
            $this->importPreviewReady = true;
            return;
        }

        foreach ($rows as $row) {
            $errors = [];
            $warnings = [];

            $category = $row['category'] ?? '';
            $description = trim((string) ($row['description'] ?? ''));

            // Validate and inspect completion dates.
            $originalDates = $row['completion_dates'] ?? [];
            $normalizedDates = $row['normalized_completion_dates'] ?? [];

            if (
                count($originalDates) !== count($normalizedDates) ||
                in_array(null, $normalizedDates, true)
            ) {
                $errors[] = 'One or more completion dates could not be recognised.';
            }

            $validDates = array_values(array_filter(
                $normalizedDates,
                fn ($date) => $date !== null
            ));

            $distinctDates = array_values(array_unique($validDates));

            if (count($distinctDates) > 1) {
                $warnings[] = 'Multiple different completion dates found. No date will be assigned automatically.';
            } elseif (
                count($originalDates) > 1 &&
                count($distinctDates) === 1
            ) {
                $warnings[] = 'Repeated identical completion dates detected.';
            }

            // Attach validation results to this finding.
            $row['validation_errors'] = $errors;
            $row['warnings'] = $warnings;

            $this->importPreview[] = $row;
        }

        $this->importPreviewReady = true;
    }

    // Save the findings from the import preview into the database.
    public function confirmImport(): void
    {
        // Re-read and validate the workbook before saving.
        $this->previewImport();

        if (
            !$this->importPreviewReady ||
            $this->getErrorBag()->has('importFile') ||
            !empty($this->importErrors)
        ) {
            return;
        }

        // Do not import if any finding contains validation errors.
        foreach ($this->importPreview as $row) {
            if (!empty($row['validation_errors'])) {
                $this->importErrors[] =
                    'Import cancelled. Please fix all validation errors before importing.';

                return;
            }
        }

        $importedCount = 0;

        try {
            DB::transaction(function () use (&$importedCount) {

                foreach ($this->importPreview as $row) {

                    // Create the finding.
                    $finding = AuditFinding::create([
                        'company_id' => $this->companyId(),
                        'audit_type' => $this->selectedAuditType,
                        'auditor' => $row['auditor'] ?: null,
                        'finding_category' => $row['category'],
                        'clause' => $row['clause'] ?: null,
                        'description' => $row['description'],
                        'root_cause_analysis' => $row['category'] === 'nc'
                            ? ($row['root_cause_analysis'] ?: null)
                            : null,
                        'corrective' => null,
                    ]);

                    // Save corrective actions.
                    foreach ($row['correctives'] as $corrective) {
                        $finding->correctives()->create([
                            'corrective' => $corrective,
                        ]);
                    }

                    // Save persons in charge.
                    foreach ($row['assignees'] as $assignee) {
                        $finding->assignees()->create([
                            'person_in_charge' => $assignee,
                        ]);
                    }

                    // Only assign a date when there is exactly one
                    // distinct valid completion date.
                    $validDates = array_values(array_unique(
                        array_filter(
                            $row['normalized_completion_dates'] ?? [],
                            fn ($date) => $date !== null
                        )
                    ));

                    $completionDate = count($validDates) === 1
                        ? $validDates[0]
                        : null;

                    // Preserve external remarks in the action plan.
                    $remarks = implode(
                        "\n",
                        $row['remarks'] ?? []
                    );

                    // Save action plans and their activity records.
                    foreach ($row['action_plans'] as $index => $actionPlan) {

                        $action = $finding->actions()->create([
                            'action_plan' => $actionPlan,
                            'completion_date' => $completionDate,
                            'remarks' => $remarks ?: null,
                        ]);

                        $finding->activities()->create([
                            'audit_finding_action_id' => $action->id,
                            'user_id' => Auth::id(),
                            'activity_type' => 'action_plan_created',
                            'description' => 'Created Action Plan ' . ($index + 1),
                            'changes' => [
                                'action_plan' => [
                                    'label' => 'Action Plan',
                                    'old' => '—',
                                    'new' => $action->action_plan,
                                ],
                                'completion_date' => [
                                    'label' => 'Completion Date',
                                    'old' => '—',
                                    'new' => $action->completion_date ?? '—',
                                ],
                            ],
                        ]);
                    }

                    // Record the creation of the finding.
                    $finding->activities()->create([
                        'user_id' => Auth::id(),
                        'activity_type' => 'finding_created',
                        'description' => 'Imported audit finding from Excel.',
                    ]);

                    $importedCount++;
                }
            });

        } catch (\Throwable $exception) {
            $this->importErrors[] =
                'Import failed. No findings were saved. Please check the workbook and try again.';

            report($exception);

            return;
        }

        // Close the import modal and refresh the register.
        $this->cancelImport();

        session()->flash(
            'success',
            $importedCount . ' audit finding(s) imported successfully.'
        );
    }

    public function getFindingsProperty()
    {
        return AuditFinding::with([
            'actions',
            'correctives',
            'assignees',
        ])
            ->where('company_id', $this->companyId())
            ->when($this->categoryFilter !== 'all', function ($query) {
                $query->where('finding_category', $this->categoryFilter);
            })
            ->when($this->auditTypeFilter !== 'all', function ($query) {
                $query->where('audit_type', $this->auditTypeFilter);
            })
            ->when($this->statusFilter !== 'all', function ($query) {
                $query->whereHas('actions', function ($actionQuery) {
                    $actionQuery->where('status', $this->statusFilter);
                });
            })
            ->when(trim($this->search) !== '', function ($query) {
                $search = trim($this->search);

                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('clause', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('auditor', 'like', "%{$search}%")
                        ->orWhereHas('assignees', function ($assigneeQuery) use ($search) {
                            $assigneeQuery->where('person_in_charge', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->get();
    }

    public function exportExcel()
    {
        $findings = $this->findings;

        $companyName = Company::find($this->companyId())?->name ?? 'Company';

        if ($this->auditTypeFilter === 'all') {
            $path = AuditFindingExport::generateZip($findings, $companyName);

            return response()
                ->download($path, "Audit Findings Reports - {$companyName}.zip")
                ->deleteFileAfterSend(true);
        }

        $path = AuditFindingExport::generateExcel(
            $this->auditTypeFilter,
            $findings
        );

        $auditName = $this->auditTypeFilter === 'internal'
            ? 'Internal Audit Findings'
            : 'External Audit Findings';

        $filename = "{$auditName} - {$companyName}.xlsx";

        return response()
            ->download($path, $filename)
            ->deleteFileAfterSend(true);
    }

    public function overallProgress(AuditFinding $finding): int
    {
        if ($finding->actions->isEmpty()) {
            return 0;
        }

        return (int) round($finding->actions->avg('progress'));
    }

    public function overallStatus(AuditFinding $finding): string
    {
        $actions = $finding->actions;

        if ($actions->isEmpty()) {
            return 'not_started';
        }

        if ($actions->every(fn ($action) => $action->status === 'closed')) {
            return 'closed';
        }

        if ($actions->contains('status', 'on_hold')) {
            return 'on_hold';
        }

        if ($actions->contains('status', 'pending_verification')) {
            return 'pending_verification';
        }

        if ($actions->contains('status', 'in_progress')) {
            return 'in_progress';
        }

        return 'not_started';
    }

    public function selectAuditType(string $auditType): void
    {
        if (!in_array($auditType, ['internal', 'external'], true)) {
            return;
        }

        $this->selectedAuditType = $auditType;

        $this->auditTypeFilter = $auditType;
        $this->categoryFilter = 'all';
        $this->statusFilter = 'all';
        $this->search = '';

        $this->showForm = false;
        $this->viewingFindingId = null;
    }

    // Returns to the audit type selection screen.
    public function backToAuditTypes(): void
    {
        $this->selectedAuditType = null;

        $this->auditTypeFilter = 'all';
        $this->categoryFilter = 'all';
        $this->statusFilter = 'all';
        $this->search = '';

        $this->showForm = false;
        $this->viewingFindingId = null;
    }

    // counts for Internal Audit and External Audit
    public function getAuditTypeCountsProperty(): array
    {
        $query = AuditFinding::query()
            ->where('company_id', $this->companyId());

        return [
            'internal' => (clone $query)
                ->where('audit_type', 'internal')
                ->count(),

            'external' => (clone $query)
                ->where('audit_type', 'external')
                ->count(),
        ];
    }

    public function getSummaryProperty(): array
    {
        $findings = AuditFinding::with('actions')
            ->where('company_id', $this->companyId())
            ->when($this->selectedAuditType, function ($query) {
                $query->where('audit_type', $this->selectedAuditType);
            })
            ->get();

        $getCategorySummary = function (string $category) use ($findings): array {
            $actions = $findings
                ->where('finding_category', $category)
                ->flatMap(fn ($finding) => $finding->actions);

            $isOverdue = function ($action) {
                $dueDate = $action->revised_completion_date
                    ?? $action->completion_date;

                return $action->status !== 'closed'
                    && $dueDate
                    && $dueDate->lt(today());
            };

            return [
                'total' => $findings->where('finding_category', $category)->count(),

                'in_progress' => $actions->filter(
                    fn ($action) => $action->status === 'in_progress'
                        && !$isOverdue($action)
                )->count(),

                'complete' => $actions->where('status', 'closed')->count(),

                'overdue' => $actions->filter($isOverdue)->count(),

                'progress' => $actions->isEmpty()
                    ? 0
                    : (int) round($actions->avg('progress')),
            ];
        };

        return [
            'nc' => $getCategorySummary('nc'),
            'ofi' => $getCategorySummary('ofi'),
        ];
    }

    public function getViewingFindingProperty()
    {
        if (!$this->viewingFindingId) {
            return null;
        }

        return AuditFinding::with([
            'actions',
            'correctives',
            'assignees',
            'activities' => fn ($query) => $query
                ->with(['user', 'action'])
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        ])
            ->where('company_id', $this->companyId())
            ->findOrFail($this->viewingFindingId);
    }

    public function getEditingFindingActivitiesProperty()
    {
        if (!$this->editingFindingId) {
            return collect();
        }

        return \App\Models\AuditFindingActivity::with(['user', 'action'])
            ->where('audit_finding_id', $this->editingFindingId)
            ->whereHas('finding', function ($query) {
                $query->where('company_id', $this->companyId());
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    private function resetFormFields(): void
    {
        $this->reset([
            'auditor',
            'clause',
            'description',
            'root_cause_analysis',
        ]);

        $this->audit_type = 'internal';
        $this->finding_category = 'ofi';
        $this->editingFindingId = null;

        $this->correctives = [
            ['corrective' => ''],
        ];

        $this->actions = [
            [
                'id' => null,
                'action_plan' => '',
                'completion_date' => '',
            ],
        ];

        $this->assignees = [
            ['person_in_charge' => ''],
        ];

        $this->resetValidation();
    }

    // Creating a new finding use the selected audit type directly
    public function createNew(): void
    {
        $this->resetFormFields();

        $this->audit_type = $this->selectedAuditType ?? 'internal';

        $this->viewingFindingId = null;
        $this->showForm = true;
    }

    public function editFinding(int $id): void
    {
        $finding = AuditFinding::with([
            'actions',
            'correctives',
            'assignees',
            'activities' => fn ($query) => $query
                ->with(['user', 'action'])
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        ])
            ->where('company_id', $this->companyId())
    ->findOrFail($id);

        $this->editingFindingId = $finding->id;
        $this->audit_type = $finding->audit_type;
        $this->auditor = $finding->auditor ?? '';
        $this->finding_category = $finding->finding_category;
        $this->clause = $finding->clause ?? '';
        $this->description = $finding->description;
        $this->root_cause_analysis = $finding->root_cause_analysis ?? '';

        $this->correctives = $finding->correctives
            ->map(fn ($item) => [
                'corrective' => $item->corrective,
            ])
            ->values()
            ->all();

        if (empty($this->correctives)) {
            $this->correctives = [['corrective' => '']];
        }

        $this->actions = $finding->actions
            ->when($finding->audit_type === 'internal', fn ($actions) => $actions->take(1))
            ->map(fn ($action) => [
                'id' => $action->id,
                'action_plan' => $action->action_plan,
                'completion_date' => $action->completion_date?->format('Y-m-d') ?? '',
            ])
            ->values()
            ->all();

        if (empty($this->actions)) {
            $this->actions = [[
                'id' => null,
                'action_plan' => '',
                'completion_date' => '',
            ]];
        }

        $this->assignees = $finding->assignees
            ->map(fn ($item) => [
                'person_in_charge' => $item->person_in_charge,
            ])
            ->values()
            ->all();

        if (empty($this->assignees)) {
            $this->assignees = [['person_in_charge' => '']];
        }

        $this->viewingFindingId = null;
        $this->showAllActivities = false;
        $this->showForm = true;

        $this->resetValidation();
    }

    public function cancelForm(): void
    {
        $this->resetFormFields();
        $this->showForm = false;
    }

    public function viewFinding(int $id): void
    {
        $this->showForm = false;
        $this->viewingFindingId = $id;
        $this->cancelActionTracking();
    }

    public function backToList(): void
    {
        $this->viewingFindingId = null;
        $this->showForm = false;
        $this->cancelActionTracking();
    }

    public function toggleActivityHistory(): void
    {
        $this->showAllActivities = ! $this->showAllActivities;
    }

    public function updatedActions($value, $key): void
    {
        if (str_ends_with($key, '.completion_date') && $value) {
            $date = \Carbon\Carbon::parse($value);

            if ($date->isSaturday()) {
                $date->addDays(2);
            } elseif ($date->isSunday()) {
                $date->addDay();
            }

            $index = (int) explode('.', $key)[0];
            $this->actions[$index]['completion_date'] = $date->format('Y-m-d');
        }
    }

    public function updatedTrackingRevisedCompletionDate($value): void
    {
        if ($value) {
            $date = \Carbon\Carbon::parse($value);

            if ($date->isSaturday()) {
                $date->addDays(2);
            } elseif ($date->isSunday()) {
                $date->addDay();
            }

            $this->trackingRevisedCompletionDate = $date->format('Y-m-d');
        }
    }

    public function addCorrective(): void
    {
        $this->correctives[] = ['corrective' => ''];
    }

    public function removeCorrective(int $index): void
    {
        if (count($this->correctives) > 1 && isset($this->correctives[$index])) {
            unset($this->correctives[$index]);
            $this->correctives = array_values($this->correctives);
        }
    }

    public function addAction(): void
    {
        $this->actions[] = [
            'id' => null,
            'action_plan' => '',
            'completion_date' => '',
        ];
    }

    public function removeAction(int $index): void
    {
        if (count($this->actions) > 1 && isset($this->actions[$index])) {
            unset($this->actions[$index]);
            $this->actions = array_values($this->actions);
        }
    }

    public function addAssignee(): void
    {
        $this->assignees[] = ['person_in_charge' => ''];
    }

    public function removeAssignee(int $index): void
    {
        if (count($this->assignees) > 1 && isset($this->assignees[$index])) {
            unset($this->assignees[$index]);
            $this->assignees = array_values($this->assignees);
        }
    }

    // Open the tracking form for one Action Plan.
    public function editActionTracking(int $actionId): void
    {
        $finding = AuditFinding::where('company_id', $this->companyId())
            ->findOrFail($this->viewingFindingId);
        $action = $finding->actions()->findOrFail($actionId);

        $this->trackingActionId = $action->id;
        $this->trackingProgress = $action->progress;
        $this->trackingStatus = $action->status;
        $this->trackingRevisedCompletionDate = $action->revised_completion_date?->format('Y-m-d') ?? '';
        $this->trackingEvidenceReference = $action->evidence_reference ?? '';
        $this->trackingRemarks = $action->remarks ?? '';

        $this->showActionTrackingForm = true;

        $this->resetValidation();
    }

    public function cancelActionTracking(): void
    {
        $this->reset([
            'trackingActionId',
            'trackingProgress',
            'trackingRevisedCompletionDate',
            'trackingEvidenceReference',
            'trackingRemarks',
        ]);

        $this->trackingStatus = 'not_started';
        $this->showActionTrackingForm = false;

        $this->resetValidation();
    }

    // Save progress for the selected Action Plan.
    public function saveActionTracking(): void
    {
        $validated = $this->validate([
            'trackingProgress' => ['required', 'integer', 'min:0', 'max:100'],
            'trackingStatus' => [
                'required',
                Rule::in([
                    'not_started',
                    'in_progress',
                    'pending_verification',
                    'closed',
                    'on_hold',
                ]),
            ],
            'trackingRevisedCompletionDate' => ['nullable', 'date'],
            'trackingEvidenceReference' => ['nullable', 'string'],
            'trackingRemarks' => ['nullable', 'string'],
        ]);

        $finding = AuditFinding::where('company_id', $this->companyId())
            ->findOrFail($this->viewingFindingId);
        $action = $finding->actions()->findOrFail($this->trackingActionId);

        $changes = [];

        $fields = [
            'progress' => 'Progress',
            'status' => 'Implementation Status',
            'revised_completion_date' => 'Revised Completion Date',
            'evidence_reference' => 'Evidence / Reference',
            'remarks' => 'Remarks',
        ];

        $progress = (int) $validated['trackingProgress'];

        $status = ($progress === 100 || $validated['trackingStatus'] === 'closed')
            ? 'closed'
            : $validated['trackingStatus'];

        if ($status === 'closed') {
            $progress = 100;
        }

        $newValues = [
            'progress' => $progress,
            'status' => $status,
            'revised_completion_date' => $validated['trackingRevisedCompletionDate'] ?: null,
            'evidence_reference' => $validated['trackingEvidenceReference'] ?: null,
            'remarks' => $validated['trackingRemarks'] ?: null,
        ];

        foreach ($newValues as $field => $newValue) {
            $oldValue = $action->{$field};

            if ($oldValue instanceof \Carbon\CarbonInterface) {
                $oldValue = $oldValue->format('Y-m-d');
            }

            if ((string) ($oldValue ?? '') !== (string) ($newValue ?? '')) {
                $changes[$field] = [
                    'label' => $fields[$field],
                    'old' => $oldValue,
                    'new' => $newValue,
                ];
            }
        }

        $action->update($newValues);

        if (!empty($changes)) {
            $actionNumber = $finding->actions()
                ->orderBy('id')
                ->pluck('id')
                ->search($action->id) + 1;

            AuditFindingActivity::create([
                'audit_finding_id' => $finding->id,
                'audit_finding_action_id' => $action->id,
                'user_id' => Auth::id(),
                'activity_type' => 'action_plan_updated',
                'description' => 'Updated Action Plan ' . $actionNumber,
                'changes' => $changes,
            ]);
        }

        session()->flash('success', 'Action Plan tracking has been updated successfully.');

        $this->cancelActionTracking();
    }


    // Update an Action Plan's progress directly from the table.
    public function updateInlineProgress(int $findingId, int $id, $value): void
    {
        if (
            !is_numeric($value) ||
            (string) (int) $value !== (string) $value ||
            (int) $value < 0 ||
            (int) $value > 100
        ) {
            abort(422, 'Progress must be a whole number between 0 and 100.');
        }

        $finding = AuditFinding::where('company_id', $this->companyId())
            ->findOrFail($findingId);

        $action = $finding->actions()->findOrFail($id);

        $oldProgress = (int) $action->progress;
        $newProgress = (int) $value;
        $oldStatus = $action->status;

        $newStatus = $newProgress === 100
            ? 'closed'
            : ($oldStatus === 'closed' ? 'in_progress' : $oldStatus);

        if ($oldProgress === $newProgress && $oldStatus === $newStatus) {
            return;
        }

        $changes = [];

        if ($oldProgress !== $newProgress) {
            $changes['progress'] = [
                'label' => 'Progress',
                'old' => $oldProgress,
                'new' => $newProgress,
            ];
        }

        if ($oldStatus !== $newStatus) {
            $changes['status'] = [
                'label' => 'Implementation Status',
                'old' => $oldStatus,
                'new' => $newStatus,
            ];
        }

        DB::transaction(function () use ($finding, $action, $newProgress, $newStatus, $changes) {
            $action->update([
                'progress' => $newProgress,
                'status' => $newStatus,
            ]);

            AuditFindingActivity::create([
                'audit_finding_id' => $finding->id,
                'audit_finding_action_id' => $action->id,
                'user_id' => Auth::id(),
                'activity_type' => 'action_plan_updated',
                'description' => 'Action Plan progress and status updated.',
                'changes' => $changes,
            ]);
        });

        session()->flash('success', 'Progress and implementation status updated.');
    }

    // Update an Action Plan's implementation status directly from the table.
    public function updateInlineStatus(int $findingId, int $id, string $value): void
    {
        $allowedStatuses = [
            'not_started',
            'in_progress',
            'pending_verification',
            'closed',
            'on_hold',
        ];

        if (!in_array($value, $allowedStatuses, true)) {
            abort(422, 'Invalid implementation status.');
        }

        $finding = AuditFinding::where('company_id', $this->companyId())
            ->findOrFail($findingId);

        $action = $finding->actions()->findOrFail($id);

        $oldStatus = $action->status;
        $oldProgress = (int) $action->progress;

        $newStatus = ($oldProgress === 100 || $value === 'closed')
            ? 'closed'
            : $value;

        $newProgress = $newStatus === 'closed' ? 100 : $oldProgress;

        if ($oldStatus === $newStatus && $oldProgress === $newProgress) {
            return;
        }

        $changes = [];

        if ($oldStatus !== $newStatus) {
            $changes['status'] = [
                'label' => 'Implementation Status',
                'old' => $oldStatus,
                'new' => $newStatus,
            ];
        }

        if ($oldProgress !== $newProgress) {
            $changes['progress'] = [
                'label' => 'Progress',
                'old' => $oldProgress,
                'new' => $newProgress,
            ];
        }

        DB::transaction(function () use ($finding, $action, $newStatus, $newProgress, $changes) {
            $action->update([
                'status' => $newStatus,
                'progress' => $newProgress,
            ]);

            AuditFindingActivity::create([
                'audit_finding_id' => $finding->id,
                'audit_finding_action_id' => $action->id,
                'user_id' => Auth::id(),
                'activity_type' => 'action_plan_updated',
                'description' => 'Action Plan implementation status and progress updated.',
                'changes' => $changes,
            ]);
        });

        session()->flash('success', 'Implementation status updated.');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'audit_type' => ['required', Rule::in(['internal', 'external'])],
            'finding_category' => ['required', Rule::in(['nc', 'ofi'])],

            'auditor' => $this->audit_type === 'external' && $this->finding_category === 'nc'
                ? ['required', 'string', 'max:255']
                : ['nullable', 'string', 'max:255'],

            'clause' => ['nullable', 'string'],
            'description' => ['required', 'string'],
            'root_cause_analysis' => ['nullable', 'string'],

            'correctives' => [
                Rule::requiredIf($this->finding_category === 'nc'),
                'array',
                'min:1',
            ],
            'correctives.*.corrective' => [
                Rule::requiredIf($this->finding_category === 'nc'),
                'string',
            ],

            'actions' => [
                'required',
                'array',
                'min:1',
                $this->audit_type === 'internal' ? 'max:1' : 'max:100',
            ],
            'actions.*.id' => ['nullable', 'integer'],
            'actions.*.action_plan' => ['required', 'string'],
            'actions.*.completion_date' => ['nullable', 'date'],

            'assignees' => ['required', 'array', 'min:1'],
            'assignees.*.person_in_charge' => ['required', 'string', 'max:255'],
        ], [
            'actions.*.action_plan.required' => 'Please enter the Action Plan.',
        ]);

        DB::transaction(function () use ($validated) {

            $originalValues = null;
            $originalCorrectives = [];
            $originalAssignees = [];
            $originalActions = collect();

            if ($this->editingFindingId) {
                $finding = AuditFinding::with('actions')
                    ->where('company_id', $this->companyId())
                    ->findOrFail($this->editingFindingId);

                // Store the original finding details.
                $originalValues = $finding->only([
                    'audit_type',
                    'auditor',
                    'finding_category',
                    'clause',
                    'description',
                    'root_cause_analysis',
                ]);

                // Store the original Corrective Actions.
                $originalCorrectives = $finding->correctives()
                    ->pluck('corrective')
                    ->all();

                // Store the original Persons in Charge.
                $originalAssignees = $finding->assignees()
                    ->pluck('person_in_charge')
                    ->all();

                // Store existing Action Plans before updating or deleting.
                $originalActions = $finding->actions()
                    ->orderBy('id')
                    ->get()
                    ->keyBy('id');

                // Check that submitted Action Plan IDs belong to this finding.
                $submittedActionIds = collect($validated['actions'])
                    ->pluck('id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                $matchingActionCount = $finding->actions()
                    ->whereIn('id', $submittedActionIds)
                    ->count();

                if ($matchingActionCount !== $submittedActionIds->count()) {
                    throw ValidationException::withMessages([
                        'actions' => 'An invalid Action Plan was submitted. Please refresh and try again.',
                    ]);
                }

                // Update the main finding details.
                $finding->update([
                    'audit_type' => $validated['audit_type'],
                    'finding_category' => $validated['finding_category'],
                    'audit_type' => $validated['audit_type'],
                    'auditor' => $validated['finding_category'] === 'nc'
                        ? $validated['auditor']
                        : null,
                    'finding_category' => $validated['finding_category'],
                    'clause' => $validated['clause'] ?? null,
                    'description' => $validated['description'],
                    'root_cause_analysis' => $validated['finding_category'] === 'nc'
                        ? ($validated['root_cause_analysis'] ?? null)
                        : null,
                    'corrective' => null,
                ]);

                // Identify deleted Action Plans.
                $deletedActions = $originalActions->filter(
                    fn ($action) => ! $submittedActionIds->contains((int) $action->id)
                );

                // Record deleted Action Plans before deleting them.
                foreach ($deletedActions as $action) {
                    $actionNumber = $originalActions->keys()->search($action->id) + 1;

                    $finding->activities()->create([
                        'audit_finding_action_id' => $action->id,
                        'user_id' => Auth::id(),
                        'activity_type' => 'action_plan_deleted',
                        'description' => 'Deleted Action Plan ' . $actionNumber,
                        'changes' => [
                            'action_plan' => [
                                'label' => 'Deleted Action Plan',
                                'old' => $action->action_plan,
                                'new' => 'Deleted',
                            ],
                            'completion_date' => [
                                'label' => 'Completion Date',
                                'old' => $action->completion_date ?? '—',
                                'new' => '—',
                            ],
                        ],
                    ]);
                }

                // Delete Action Plans that were removed from the form.
                if ($deletedActions->isNotEmpty()) {
                    $finding->actions()
                        ->whereIn('id', $deletedActions->keys())
                        ->delete();
                }

                // Update existing Action Plans or create new ones.
                foreach ($validated['actions'] as $index => $action) {
                    $actionNumber = $index + 1;

                    if (! empty($action['id'])) {

                        // Find the existing Action Plan.
                        $savedAction = $finding->actions()
                            ->where('id', $action['id'])
                            ->firstOrFail();

                        $changes = [];

                        $newActionPlan = $action['action_plan'];
                        $newCompletionDate = $action['completion_date'] ?: null;

                        // Check whether the Action Plan description changed.
                        if ($savedAction->action_plan !== $newActionPlan) {
                            $changes['action_plan'] = [
                                'label' => 'Action Plan',
                                'old' => $savedAction->action_plan,
                                'new' => $newActionPlan,
                            ];
                        }

                        // Check whether the completion date changed.
                        if ((string) ($savedAction->completion_date ?? '') !== (string) ($newCompletionDate ?? '')) {
                            $changes['completion_date'] = [
                                'label' => 'Completion Date',
                                'old' => $savedAction->completion_date ?? '—',
                                'new' => $newCompletionDate ?? '—',
                            ];
                        }

                        // Save the updated Action Plan.
                        $savedAction->update([
                            'action_plan' => $newActionPlan,
                            'completion_date' => $newCompletionDate,
                        ]);

                        // Record the changes only when something changed.
                        if (! empty($changes)) {
                            $finding->activities()->create([
                                'audit_finding_action_id' => $savedAction->id,
                                'user_id' => Auth::id(),
                                'activity_type' => 'action_plan_updated',
                                'description' => 'Updated Action Plan ' . $actionNumber,
                                'changes' => $changes,
                            ]);
                        }

                    } else {

                        // Create a new Action Plan.
                        $newAction = $finding->actions()->create([
                            'action_plan' => $action['action_plan'],
                            'completion_date' => $action['completion_date'] ?: null,
                        ]);

                        // Record the newly created Action Plan.
                        $finding->activities()->create([
                            'audit_finding_action_id' => $newAction->id,
                            'user_id' => Auth::id(),
                            'activity_type' => 'action_plan_created',
                            'description' => 'Created Action Plan ' . $actionNumber,
                            'changes' => [
                                'action_plan' => [
                                    'label' => 'Action Plan',
                                    'old' => '—',
                                    'new' => $newAction->action_plan,
                                ],
                                'completion_date' => [
                                    'label' => 'Completion Date',
                                    'old' => '—',
                                    'new' => $newAction->completion_date ?? '—',
                                ],
                            ],
                        ]);
                    }
                }

            } else {

                // Create a new audit finding.
                $finding = AuditFinding::create([
                    'company_id' => $this->companyId(),
                    'audit_type' => $this->selectedAuditType,
                    'finding_category' => $validated['finding_category'],
                    'clause' => $validated['clause'] ?? null,
                    'description' => $validated['description'],
                    'root_cause_analysis' => $validated['finding_category'] === 'nc'
                        ? ($validated['root_cause_analysis'] ?? null)
                        : null,
                    'corrective' => null,
                ]);

                // Create the initial Action Plans.
                foreach ($validated['actions'] as $action) {
                    $finding->actions()->create([
                        'action_plan' => $action['action_plan'],
                        'completion_date' => $action['completion_date'] ?: null,
                    ]);
                }
            }

            // Update Corrective Actions.
            $finding->correctives()->delete();

            if ($validated['finding_category'] === 'nc') {
                foreach ($validated['correctives'] as $corrective) {
                    $finding->correctives()->create([
                        'corrective' => $corrective['corrective'],
                    ]);
                }
            }

            // Update Persons in Charge.
            $finding->assignees()->delete();

            foreach ($validated['assignees'] as $assignee) {
                $finding->assignees()->create([
                    'person_in_charge' => $assignee['person_in_charge'],
                ]);
            }

            if ($originalValues !== null) {

                // Record changes to Corrective Actions separately.
                $newCorrectives = $finding->correctives()
                    ->pluck('corrective')
                    ->all();

                if ($originalCorrectives !== $newCorrectives) {
                    $finding->activities()->create([
                        'user_id' => Auth::id(),
                        'activity_type' => 'correctives_updated',
                        'description' => 'Updated Corrective Actions',
                        'changes' => [
                            'correctives' => [
                                'label' => 'Corrective Actions',
                                'old' => implode('; ', $originalCorrectives) ?: '—',
                                'new' => implode('; ', $newCorrectives) ?: '—',
                            ],
                        ],
                    ]);
                }

                // Record changes to Persons in Charge separately.
                $newAssignees = $finding->assignees()
                    ->pluck('person_in_charge')
                    ->all();

                if ($originalAssignees !== $newAssignees) {
                    $finding->activities()->create([
                        'user_id' => Auth::id(),
                        'activity_type' => 'assignees_updated',
                        'description' => 'Updated Persons in Charge',
                        'changes' => [
                            'assignees' => [
                                'label' => 'Persons in Charge',
                                'old' => implode(', ', $originalAssignees) ?: '—',
                                'new' => implode(', ', $newAssignees) ?: '—',
                            ],
                        ],
                    ]);
                }

                // Record actual changes to the main finding details.
                $finding->refresh();

                $changes = [];

                $sectionLabels = [
                    'audit_type' => 'Audit Type',
                    'auditor' => 'Auditor',
                    'finding_category' => 'Category',
                    'clause' => 'Clause',
                    'description' => 'Description',
                    'root_cause_analysis' => 'Root Cause Analysis',
                ];

                foreach ($originalValues as $field => $oldValue) {
                    $newValue = $finding->{$field};

                    if ((string) ($oldValue ?? '') !== (string) ($newValue ?? '')) {
                        $changes[$field] = [
                            'label' => $sectionLabels[$field],
                            'old' => $oldValue,
                            'new' => $newValue,
                        ];
                    }
                }

                // Create a history entry only when finding details changed.
                if (! empty($changes)) {
                    $changedSections = collect($changes)
                        ->pluck('label')
                        ->implode(', ');

                    $finding->activities()->create([
                        'user_id' => Auth::id(),
                        'activity_type' => 'finding_updated',
                        'description' => 'Updated audit finding: ' . $changedSections,
                        'changes' => $changes,
                    ]);
                }

            } else {

                // Record the creation of the audit finding.
                $finding->activities()->create([
                    'user_id' => Auth::id(),
                    'activity_type' => 'finding_created',
                    'description' => 'Created the audit finding.',
                ]);
            }
        });

        // Display the appropriate success message.
        session()->flash(
            'success',
            $this->editingFindingId
                ? 'Audit Finding has been updated successfully.'
                : 'Audit Finding has been saved successfully.'
        );

        // Reset the form after saving.
        $this->resetFormFields();

        $this->showForm = false;
        $this->viewingFindingId = null;
    }

    public function deleteFinding(int $id): void
    {
        // Only allow deletion within the user's company and selected audit type.
        $finding = AuditFinding::where('company_id', $this->companyId())
            ->where('audit_type', $this->selectedAuditType)
            ->findOrFail($id);

        DB::transaction(function () use ($finding) {

            // Delete activity history first.
            $finding->activities()->delete();

            // Delete related records.
            $finding->actions()->delete();
            $finding->correctives()->delete();
            $finding->assignees()->delete();

            // Finally, delete the finding.
            $finding->delete();
        });

        // Refresh the findings list.
        $this->resetPage();

        session()->flash(
            'success',
            'Audit Finding has been deleted successfully.'
        );
    }
};
?>

<div class="min-h-screen bg-[#F3F7F5] p-6 dark:bg-[#111B16]">

@if ($showImport)
    <div wire:key="audit-findings-import-modal">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="w-full max-w-5xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white p-6 shadow-xl dark:bg-[#17231D]">

                <div class="flex items-center justify-between gap-4 mb-6">
                    <div>
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white">
                            Import Audit Findings
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Upload an Excel workbook to preview its findings before importing.
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="cancelImport"
                        class="text-2xl text-gray-500 hover:text-gray-800 dark:hover:text-white"
                    >
                        &times;
                    </button>
                </div>

                <div class="mb-5 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                    <div class="grid gap-4 sm:grid-cols-2 mb-4">

                        <div>
                            <p class="text-xs font-semibold uppercase text-gray-500">Audit Type</p>
                            <p class="mt-1 font-semibold text-gray-900 dark:text-white">
                                {{ $selectedAuditType ? ucwords($selectedAuditType) . ' Audit' : 'Not selected' }}
                            </p>
                        </div>
                    </div>

                    <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">
                        Excel Workbook (.xlsx or .xls)
                    </label>

                    <input
                        type="file"
                        wire:model="importFile"
                        accept=".xlsx,.xls"
                        class="block w-full rounded-lg border border-gray-300 p-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                    />

                    @error('importFile')
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror

                    <div wire:loading wire:target="importFile" class="mt-2 text-sm text-gray-500">
                        Uploading file...
                    </div>

                    @if ($importFile)
                        <p class="mt-2 text-sm text-green-700 dark:text-green-400">
                            File selected: {{ $importFile->getClientOriginalName() }}
                        </p>
                    @endif

                    <button
                        type="button"
                        wire:click="previewImport"
                        wire:loading.attr="disabled"
                        wire:target="previewImport"
                        class="mt-4 rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="previewImport">
                            Preview Excel
                        </span>
                        <span wire:loading wire:target="previewImport">
                            Checking workbook...
                        </span>
                    </button>
                </div>

                @if ($importErrors)
                    <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
                        <p class="font-semibold text-red-700 dark:text-red-400">
                            Import Preview Errors
                        </p>

                        @foreach ($importErrors as $error)
                            <p class="mt-1 text-sm text-red-600 dark:text-red-300">
                                <svg class="inline-block h-4 w-4 shrink-0 text-red-500" xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24" fill="none" stroke="currentColor"
    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
    <circle cx="12" cy="12" r="9" />
    <path d="m9 9 6 6m0-6-6 6" />
</svg>
{{ $error }}
                            </p>
                        @endforeach
                    </div>
                @endif

                @if ($importPreviewReady)
                    <div class="mb-4">
                        <h3 class="font-bold text-gray-900 dark:text-white">
                            Preview Results ({{ count($importPreview) }} findings)
                        </h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Review every finding below. Records have not been saved.
                        </p>
                    </div>

                    <div class="space-y-4">
                        @foreach ($importPreview as $index => $finding)
                            <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">

                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h4 class="font-bold text-gray-900 dark:text-white">
                                        {{ strtoupper($finding['category']) }}
                                    </h4>

                                    <span class="text-xs text-gray-500">
                                        Worksheet: {{ $finding['sheet'] }},
                                        Row: {{ $finding['excel_row'] }}
                                    </span>
                                </div>

                                <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">
                                    <strong>Clause:</strong>
                                    {{ $finding['clause'] ?: '—' }}
                                </p>

                                <p class="mt-2 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">
                                    <strong>Description:</strong>
                                    {{ $finding['description'] ?: '—' }}
                                </p>

                                <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                    <strong>Auditor:</strong>
                                    {{ $finding['auditor'] ?: '—' }}
                                </p>

                                <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                    <strong>Action plans:</strong>
                                    {{ count($finding['action_plans']) }}
                                </p>

                                <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">
                                    <strong>Persons in charge:</strong>
                                    {{ implode(', ', $finding['assignees']) ?: '—' }}
                                </p>

                                @if (!empty($finding['validation_errors']))
                                    <div class="mt-3 rounded-lg bg-red-50 p-3 dark:bg-red-950/30">
                                        <p class="text-sm font-semibold text-red-700 dark:text-red-400">
                                            Errors
                                        </p>

                                        @foreach ($finding['validation_errors'] as $error)
                                            <p class="mt-1 text-sm text-red-600 dark:text-red-300">
                                                <svg class="inline-block h-4 w-4 shrink-0 text-red-500" xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24" fill="none" stroke="currentColor"
    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
    <circle cx="12" cy="12" r="9" />
    <path d="m9 9 6 6m0-6-6 6" />
</svg>
{{ $error }}
                                            </p>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="mt-3 text-sm font-semibold text-green-700 dark:text-green-400">
                                        No validation errors detected
                                    </p>
                                @endif

                                @if (!empty($finding['warnings']))
                                    <div class="mt-3 rounded-lg bg-amber-50 p-3 dark:bg-amber-950/30">
                                        <p class="text-sm font-semibold text-amber-700 dark:text-amber-400">
                                            Warnings
                                        </p>

                                        @foreach ($finding['warnings'] as $warning)
                                            <p class="mt-1 text-sm text-amber-700 dark:text-amber-300">
                                                <svg class="inline-block h-4 w-4 shrink-0 text-amber-500" xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24" fill="none" stroke="currentColor"
    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
    <path d="M12 9v4" />
    <path d="M12 17h.01" />
    <path d="M10.3 3.9 2.4 17.5A2 2 0 0 0 4.1 20.5h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
</svg>
{{ $warning }}
                                            </p>
                                        @endforeach
                                    </div>
                                @endif

                            </div>
                        @endforeach
                    </div>
                @endif

                <!-- Action Buttons -->
                <div class="mt-6 flex justify-end gap-3">

                    <button
                        type="button"
                        wire:click="cancelImport"
                        class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-[#26382D]"
                    >
                        Close
                    </button>

                    @if (
                        $importPreviewReady &&
                        empty($importErrors) &&
                        !collect($importPreview)->contains(
                            fn ($finding) => !empty($finding['validation_errors'])
                        )
                    )
                        <button
                            type="button"
                            wire:click="confirmImport"
                            wire:loading.attr="disabled"
                            wire:target="confirmImport"
                            wire:confirm="Are you sure you want to import these audit findings?"
                            class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="confirmImport">
                                Confirm Import
                            </span>

                            <span wire:loading wire:target="confirmImport">
                                Importing...
                            </span>
                        </button>
                    @endif

                </div>

            </div>
        </div>
    </div>
    @endif

    <div class="mx-auto max-w-7xl space-y-6">

        <!-- Page Heading -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[#20352B] dark:text-white">
                    {{ $selectedAuditType ? ucfirst($selectedAuditType) . ' Audit Findings' : 'Audit Findings' }}
                </h1>

                <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                    Monitor audit findings, corrective actions and closure.
                </p>
            </div>

            <!-- Audit Finding Actions -->
            @if (!$showForm && !$viewingFindingId && $selectedAuditType)
                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        wire:click="openImport"
                        class="rounded-lg border border-[#286B57] bg-white px-5 py-2.5 text-sm font-semibold text-[#286B57] hover:bg-[#F0F7F3] dark:border-[#6FAF91] dark:bg-[#192820] dark:text-[#A8D5BA] dark:hover:bg-[#243B2E]"
                    >
                        <span class="inline-flex items-center gap-1">
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="size-4 shrink-0"
                            >
                                <path d="M12 16V4" />
                                <path d="m7 9 5-5 5 5" />
                                <path d="M4 20h16" />
                            </svg>
                            Import Excel
                        </span>
                    </button>

                    <button
                        type="button"
                        wire:click="createNew"
                        class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#205744]"
                    >
                        + Add Audit Finding
                    </button>
                </div>
            @endif
        </div>

        <!-- Success Message -->
        @if (session()->has('success'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-300">
                {{ session('success') }}
            </div>
        @endif

        @if ($showForm)

            <!-- Add / Edit Audit Finding Form -->
            <form wire:submit="save"
                class="rounded-xl border border-[#DCE8E0] bg-white p-6 dark:border-[#35483D] dark:bg-[#192820]">

                <h2 class="text-lg font-semibold text-[#20352B] dark:text-white">
                    {{ $editingFindingId ? 'Edit Audit Finding' : 'Add Audit Finding' }}
                </h2>

                <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                    Record a new internal or external audit finding.
                </p>

                <div class="mt-6 grid gap-5 md:grid-cols-2">

                    <!-- Finding Category -->
                    <div>
                        <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                            Finding Category
                        </label>

                        <select
                            wire:model.live="finding_category"
                            required
                            class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                        >
                            <option value="nc">Non-Conformity (NC)</option>
                            <option value="ofi">Opportunity for Improvement (OFI)</option>
                        </select>
                    </div>

                    <!-- Clause -->
                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                            Clause
                        </label>

                        <textarea
                            wire:model="clause"
                            rows="2"
                            placeholder="Enter the audit clause..."
                            class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                        ></textarea>
                    </div>

                    <!-- Description -->
                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                            Description
                        </label>

                        <textarea
                            wire:model="description"
                            rows="4"
                            required
                            placeholder="Describe the audit finding..."
                            class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                        ></textarea>

                        @error('description')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- NC Only -->
                    @if ($finding_category === 'nc')

                        @if ($audit_type === 'external')
                            <!-- Auditor -->
                            <div class="md:col-span-2">
                                <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                    Auditor
                                </label>

                                <input
                                    type="text"
                                    wire:model="auditor"
                                    @if ($finding_category === 'nc') required @endif
                                    placeholder="Enter auditor's name..."
                                    class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                >

                                @error('auditor')
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif

                        <!-- Root Cause Analysis -->
                        <div class="md:col-span-2">
                            <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                Root Cause Analysis
                            </label>

                            <textarea
                                wire:model="root_cause_analysis"
                                rows="3"
                                placeholder="Enter root cause analysis..."
                                class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                            ></textarea>
                        </div>

                        <!-- Corrective Entries -->
                        <div class="md:col-span-2 space-y-4">
                            <h3 class="font-semibold text-[#20352B] dark:text-white">
                                Corrective
                            </h3>

                            @foreach ($correctives as $index => $corrective)
                                <div
                                    wire:key="corrective-{{ $index }}"
                                    class="rounded-lg border border-[#DCE8E0] p-5 dark:border-[#45594E]"
                                >
                                    <div class="mb-3 flex items-center justify-between">
                                        <h4 class="text-sm font-semibold text-[#40564A] dark:text-[#C5D3CA]">
                                            Corrective {{ $index + 1 }}
                                        </h4>

                                        @if (count($correctives) > 1)
                                            <button
                                                type="button"
                                                wire:click="removeCorrective({{ $index }})"
                                                class="text-sm font-medium text-red-600"
                                            >
                                                Remove
                                            </button>
                                        @endif
                                    </div>

                                    <textarea
                                        wire:model="correctives.{{ $index }}.corrective"
                                        rows="3"
                                        required
                                        placeholder="Enter corrective information..."
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                    ></textarea>

                                    @error("correctives.$index.corrective")
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach

                            <button
                                type="button"
                                wire:click="addCorrective"
                                class="rounded-lg border border-[#286B57] px-4 py-2.5 text-sm font-medium text-[#286B57] hover:bg-[#F3F7F5] dark:border-[#8BC5A9] dark:text-[#8BC5A9]"
                            >
                                + Add Another Corrective
                            </button>
                        </div>

                    @endif

                    <!-- Action Plans -->
                    <div class="md:col-span-2 space-y-4">
                        <h3 class="font-semibold text-[#20352B] dark:text-white">
                            Action Plan
                        </h3>

                        @foreach ($actions as $index => $action)
                            <div
                                wire:key="action-plan-{{ $index }}"
                                class="rounded-lg border border-[#DCE8E0] p-5 dark:border-[#45594E]"
                            >
                                @if ($audit_type === 'external' && count($actions) > 1)
                                    <div class="mb-4 flex justify-end">
                                        <button
                                            type="button"
                                            wire:click="removeAction({{ $index }})"
                                            class="text-sm font-medium text-red-600"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                @endif

                                <div class="grid gap-5 md:grid-cols-2">
                                    <div class="md:col-span-2">

                                        <textarea
                                            wire:model="actions.{{ $index }}.action_plan"
                                            rows="3"
                                            required
                                            placeholder="Enter action plan..."
                                            class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                        ></textarea>

                                        @error("actions.$index.action_plan")
                                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                            {{ $finding_category === 'nc' ? 'Target Completion Date' : 'Completion Date' }}
                                        </label>

                                        <input
                                            type="date"
                                            wire:model="actions.{{ $index }}.completion_date"
                                            class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                        >
                                    </div>
                                </div>
                            </div>
                        @endforeach

                        @if ($audit_type === 'external')
                            <button
                                type="button"
                                wire:click="addAction"
                                class="rounded-lg border border-[#286B57] px-4 py-2.5 text-sm font-medium text-[#286B57] hover:bg-[#F3F7F5] dark:border-[#8BC5A9] dark:text-[#8BC5A9]"
                            >
                                + Add Another Action Plan
                            </button>
                        @endif
                    </div>

                    <!-- Persons in Charge -->
                    <div class="md:col-span-2 space-y-4">
                        <h3 class="font-semibold text-[#20352B] dark:text-white">
                            {{ $finding_category === 'nc' ? 'Auditee / Person in Charge' : 'Person in Charge' }}
                        </h3>

                        <p class="text-sm text-[#718078] dark:text-[#A4B5AB]">
                            Enter the names or departments responsible for this finding.
                        </p>

                        @foreach ($assignees as $index => $assignee)
                            <div
                                wire:key="assignee-{{ $index }}"
                                class="flex items-start gap-3"
                            >
                                <div class="flex-1">
                                    <input
                                        type="text"
                                        wire:model="assignees.{{ $index }}.person_in_charge"
                                        required
                                        placeholder="Enter person or department..."
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                    >

                                    @error("assignees.$index.person_in_charge")
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                @if (count($assignees) > 1)
                                    <button
                                        type="button"
                                        wire:click="removeAssignee({{ $index }})"
                                        class="rounded-lg px-3 py-2.5 text-sm font-medium text-red-600 hover:bg-red-50 dark:hover:bg-red-950"
                                    >
                                        Remove
                                    </button>
                                @endif
                            </div>
                        @endforeach

                        <button
                            type="button"
                            wire:click="addAssignee"
                            class="rounded-lg border border-[#286B57] px-4 py-2.5 text-sm font-medium text-[#286B57] hover:bg-[#F3F7F5] dark:border-[#8BC5A9] dark:text-[#8BC5A9]"
                        >
                            + Add Person in Charge
                        </button>
                    </div>

                </div>

                <!-- Change Activity Log -->
                @if ($editingFindingId)
                    <div
                        class="mt-6 border-t border-[#E8EFEB] pt-6 dark:border-[#35483E]"
                        x-data="{ showAllHistory: false }"
                    >
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="text-sm font-bold uppercase tracking-wider text-[#527565]">
                                Change Activity Log
                            </h3>

                            @if ($this->editingFindingActivities->count() > 1)
                                <button
                                    type="button"
                                    @click="showAllHistory = !showAllHistory"
                                    class="text-xs font-semibold text-[#386B59] hover:underline dark:text-[#B9E4C9]"
                                >
                                    <span x-show="!showAllHistory">View History</span>
                                    <span x-show="showAllHistory">Show Latest Only</span>
                                </button>
                            @endif
                        </div>

                        <div class="space-y-3">
                            @forelse ($this->editingFindingActivities->sortByDesc('created_at')->values() as $index => $activity)
                                <div
                                    x-show="showAllHistory || {{ $index }} === 0"
                                    class="rounded-xl border border-[#E1EBE5] bg-[#F8FAF9] p-4 dark:border-[#45594E] dark:bg-[#192820]"
                                >
                                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                        <p class="text-sm font-semibold">
                                            {{ match (true) {
                                                str_ends_with($activity->activity_type, '_created') => 'Created',
                                                str_ends_with($activity->activity_type, '_updated') => 'Updated',
                                                str_ends_with($activity->activity_type, '_deleted') => 'Deleted',
                                                default => ucwords(str_replace('_', ' ', $activity->activity_type)),
                                            } }}
                                        </p>

                                        <p class="text-xs text-[#829188]">
                                            {{ $activity->created_at?->format('d M Y, h:i A') }}
                                        </p>
                                    </div>

                                    <p class="mt-1 text-sm text-[#52665A] dark:text-[#C3D2C8]">
                                        {{ $activity->description ?? 'Record updated.' }}
                                    </p>

                                    @if (!empty($activity->changes))
                                        <div class="mt-3 space-y-2">
                                            @foreach ($activity->changes as $field => $change)
                                                <div class="rounded-lg bg-white px-3 py-2 text-xs dark:bg-[#22332B]">
                                                    <p class="font-semibold text-[#52665A] dark:text-[#C3D2C8]">
                                                        {{ $change['label'] ?? ucwords(str_replace('_', ' ', $field)) }}
                                                    </p>

                                                    <p class="mt-1 text-[#829188]">
                                                        {{ str_contains($field, 'date') && !empty($change['old']) && $change['old'] !== '—' ? \Illuminate\Support\Carbon::parse($change['old'])->format('d-m-Y') : ($change['old'] ?? 'Empty') }}
                                                        <svg
                                                            xmlns="http://www.w3.org/2000/svg"
                                                            viewBox="0 0 24 24"
                                                            fill="none"
                                                            stroke="currentColor"
                                                            stroke-width="1.8"
                                                            stroke-linecap="round"
                                                            stroke-linejoin="round"
                                                            class="mx-1 inline-block size-3 shrink-0"
                                                        >
                                                            <path d="M5 12h14" />
                                                            <path d="m12 5 7 7-7 7" />
                                                        </svg>
                                                        <span class="font-semibold text-[#386B59] dark:text-[#B9E4C9]">
                                                            {{ str_contains($field, 'date') && !empty($change['new']) && $change['new'] !== '—' ? \Illuminate\Support\Carbon::parse($change['new'])->format('d-m-Y') : ($change['new'] ?? 'Empty') }}
                                                        </span>
                                                    </p>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if ($activity->action)
                                        <div class="mt-3 rounded-lg bg-white px-3 py-2 text-xs dark:bg-[#22332B]">
                                            <p class="font-semibold text-[#52665A] dark:text-[#C3D2C8]">
                                                Related Action Plan
                                            </p>
                                            <p class="mt-1 text-[#829188]">
                                                {{ $activity->action->action_plan }}
                                            </p>
                                        </div>
                                    @endif

                                    <p class="mt-3 text-xs text-[#829188]">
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
                @endif

                <!-- Submit -->
                <div class="mt-8 flex flex-wrap justify-end gap-3 border-t border-[#DCE8E0] pt-6 dark:border-[#45594E]">
                    <button
                        type="button"
                        wire:click="cancelForm"
                        class="rounded-lg border border-[#DCE8E0] px-5 py-3 text-sm font-semibold text-[#40564A] hover:bg-[#F3F7F5] dark:border-[#45594E] dark:text-[#C5D3CA]"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="save"
                        class="rounded-lg bg-[#286B57] px-6 py-3 text-sm font-semibold text-white hover:bg-[#205744] disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <span wire:loading.remove wire:target="save">
                            {{ $editingFindingId ? 'Save Changes' : 'Submit Audit Finding' }}
                        </span>

                        <span wire:loading wire:target="save">
                            Saving...
                        </span>
                    </button>
                </div>

            </form>

        @elseif ($viewingFindingId)

           @php
                $finding = $this->viewingFinding;
            @endphp

            <!-- View Audit Finding -->
            <div class="rounded-xl border border-[#DCE8E0] bg-white p-6 dark:border-[#35483D] dark:bg-[#192820]">

                <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold text-[#20352B] dark:text-white">
                            Audit Finding Details
                        </h2>

                        <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                            {{ $finding->audit_type === 'internal' ? 'Internal Audit' : 'External Audit' }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            wire:click="editFinding({{ $finding->id }})"
                            class="rounded-lg bg-[#286B57] px-4 py-2 text-sm font-semibold text-white hover:bg-[#205744]"
                        >
                            Edit
                        </button>

                        <button
                            type="button"
                            wire:click="backToList"
                            class="inline-flex items-center gap-2 whitespace-nowrap rounded-lg border border-[#DCE8E0] px-4 py-2 text-sm font-semibold text-[#40564A] hover:bg-[#F3F7F5] dark:border-[#45594E] dark:text-[#C5D3CA]"
                        >
                            <flux:icon.arrow-left class="size-4 shrink-0" />
                            <span>Back to Audit Findings</span>
                        </button>
                    </div>
                </div>

                <div class="grid gap-5 md:grid-cols-2">

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">Category</p>
                        <p class="mt-1 text-sm text-[#20352B] dark:text-white">
                            {{ $finding->finding_category === 'nc' ? 'Non-Conformity (NC)' : 'Opportunity for Improvement (OFI)' }}
                        </p>
                    </div>

                    <div class="md:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">Clause</p>
                        <p class="mt-1 whitespace-pre-line text-sm text-[#20352B] dark:text-white">
                            @if ($finding->clause)
                                {{ $finding->clause }}
                            @else
                                <div class="text-center">&mdash;</div>
                            @endif
                        </p>
                    </div>

                    <div class="md:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">Description</p>
                        <p class="mt-1 whitespace-pre-line text-sm text-[#20352B] dark:text-white">{{ $finding->description }}</p>
                    </div>

                    @if ($finding->finding_category === 'nc')

                        <div class="md:col-span-2">
                            <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">Root Cause Analysis</p>
                            <p class="mt-1 whitespace-pre-line text-sm text-[#20352B] dark:text-white">{{ $finding->root_cause_analysis ?: '—' }}</p>
                        </div>

                        <div class="md:col-span-2">
                            <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">Corrective</p>

                            @forelse ($finding->correctives as $index => $corrective)
                                <div class="mt-2 rounded-lg bg-[#F3F7F5] p-3 text-sm text-[#20352B] dark:bg-[#111B16] dark:text-white">
                                    <span class="font-semibold">Corrective {{ $index + 1 }}:</span>
                                    <p class="mt-1 whitespace-pre-line">{{ $corrective->corrective }}</p>
                                </div>
                            @empty
                                <p class="mt-1 text-sm text-[#718078]">No corrective entries recorded.</p>
                            @endforelse
                        </div>

                    @endif

                    <!-- Action Plans with Progress Tracking -->
                    <div class="md:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">
                            Action Plans
                        </p>

                        @forelse ($finding->actions as $index => $action)

                            <div class="mt-3 rounded-lg border border-[#DCE8E0] p-4 dark:border-[#45594E]">

                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-sm font-semibold text-[#20352B] dark:text-white">
                                        Action Plan {{ $index + 1 }}
                                    </p>

                                    <button
                                        type="button"
                                        wire:click="editActionTracking({{ $action->id }})"
                                        class="rounded-lg bg-[#286B57] px-3 py-2 text-xs font-semibold text-white hover:bg-[#205744]"
                                    >
                                        Update Progress
                                    </button>
                                </div>

                                <p class="mt-2 whitespace-pre-line text-sm text-[#40564A] dark:text-[#C5D3CA]">
                                    {{ $action->action_plan }}
                                </p>

                                <div class="mt-4 grid gap-3 sm:grid-cols-2">

                                    <div>
                                        <p class="text-xs text-[#718078]">
                                            {{ $finding->finding_category === 'nc' ? 'Target Completion Date' : 'Completion Date' }}
                                        </p>

                                        <p class="mt-1 text-sm text-[#20352B] dark:text-white">
                                            {{ $action->completion_date?->format('d M Y') ?? 'Not set' }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078]">Progress</p>
                                        <p class="mt-1 text-sm font-semibold text-[#20352B] dark:text-white">
                                            {{ $action->progress }}%
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078]">Implementation Status</p>
                                        <p class="mt-1 text-sm text-[#20352B] dark:text-white">
                                            {{ ucwords(str_replace('_', ' ', $action->status)) }}
                                        </p>
                                    </div>

                                    <div class="sm:col-span-2">
                                        <p class="text-xs text-[#718078]">Remarks</p>
                                        <p class="mt-1 whitespace-pre-line text-sm text-[#20352B] dark:text-white">
                                            {{ $action->remarks ?: '—' }}
                                        </p>
                                    </div>

                                </div>

                            </div>

                        @empty
                            <p class="mt-2 text-sm text-[#718078]">No action plans recorded.</p>
                        @endforelse
                    </div>

                    <!-- Action Plan Tracking Form -->
                    @if ($showActionTrackingForm)

                        <div class="md:col-span-2 rounded-xl border border-[#DCE8E0] bg-[#F3F7F5] p-5 dark:border-[#45594E] dark:bg-[#111B16]">

                            <h3 class="text-base font-semibold text-[#20352B] dark:text-white">
                                Update Action Plan Tracking
                            </h3>

                            <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                                Update the progress and implementation details for the selected Action Plan.
                            </p>

                            <div class="mt-5 grid gap-5 md:grid-cols-2">

                                <!-- Progress -->
                                <div>
                                    <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                        Progress (%)
                                    </label>

                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        wire:model="trackingProgress"
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#192820] dark:text-white"
                                    >

                                    @error('trackingProgress')
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <!-- Status -->
                                <div>
                                    <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                        Implementation Status
                                    </label>

                                    <select
                                        wire:model="trackingStatus"
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#192820] dark:text-white"
                                    >
                                        <option value="not_started">Not Started</option>
                                        <option value="in_progress">In Progress</option>
                                        <option value="pending_verification">Pending Verification</option>
                                        <option value="closed">Complete</option>
                                        <option value="on_hold">On Hold</option>
                                    </select>

                                    @error('trackingStatus')
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <!-- Remarks -->
                                <div class="md:col-span-2">
                                    <label class="mb-2 block text-sm font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                        Remarks
                                    </label>

                                    <textarea
                                        wire:model="trackingRemarks"
                                        rows="3"
                                        placeholder="Enter progress updates or explanations..."
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-3 py-2.5 text-sm dark:border-[#45594E] dark:bg-[#192820] dark:text-white"
                                    ></textarea>

                                    @error('trackingRemarks')
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                            </div>

                            <div class="mt-5 flex justify-end gap-3">
                                <button
                                    type="button"
                                    wire:click="cancelActionTracking"
                                    class="rounded-lg border border-[#DCE8E0] px-4 py-2 text-sm font-semibold text-[#40564A] dark:border-[#45594E] dark:text-[#C5D3CA]"
                                >
                                    Cancel
                                </button>

                                <button
                                    type="button"
                                    wire:click="saveActionTracking"
                                    wire:loading.attr="disabled"
                                    wire:target="saveActionTracking"
                                    class="rounded-lg bg-[#286B57] px-5 py-2 text-sm font-semibold text-white hover:bg-[#205744] disabled:opacity-60"
                                >
                                    <span wire:loading.remove wire:target="saveActionTracking">
                                        Save Progress
                                    </span>

                                    <span wire:loading wire:target="saveActionTracking">
                                        Saving...
                                    </span>
                                </button>
                            </div>

                        </div>

                    @endif

                    <!-- Persons in Charge -->
                    <div class="md:col-span-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#718078]">
                            {{ $finding->finding_category === 'nc' ? 'Auditee / Person in Charge' : 'Person in Charge' }}
                        </p>

                        <div class="mt-2 flex flex-wrap gap-2">
                            @forelse ($finding->assignees as $assignee)
                                <span class="rounded-full bg-[#E8F1EC] px-3 py-1.5 text-sm text-[#286B57] dark:bg-[#263D31] dark:text-[#B8DCC8]">
                                    {{ $assignee->person_in_charge }}
                                </span>
                            @empty
                                <span class="text-sm text-[#718078]">No person in charge recorded.</span>
                            @endforelse
                        </div>
                    </div>

                    <!-- Activity History -->
                    <div class="md:col-span-2">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="text-base font-semibold text-[#20352B] dark:text-white">
                                Change Activity Log
                            </h3>

                            @if ($this->editingFindingActivities->count() > 1)
                                <button
                                    type="button"
                                    wire:click="toggleActivityHistory"
                                    class="shrink-0 text-sm font-semibold text-[#286B57] hover:underline dark:text-[#8BC5A9]"
                                >
                                    {{ $showAllActivities ? 'Show Less' : 'Show All Activity' }}
                                </button>
                            @endif
                        </div>
                                                <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                            A record of changes and updates made to this finding.
                        </p>

                        <div class="mt-4 space-y-3">
                            @forelse ($finding->activities->when(
                                ! $showAllActivities,
                                fn ($activities) => $activities->take(1)
                            ) as $activity)

                                <details
                                    wire:key="audit-activity-{{ $activity->id }}"
                                    class="rounded-lg border border-[#DCE8E0] bg-[#F3F7F5] dark:border-[#45594E] dark:bg-[#111B16]"
                                >
                                    <summary class="cursor-pointer list-none p-4">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <p class="text-sm font-semibold text-[#20352B] dark:text-white">
                                                {{ $activity->description }}
                                            </p>

                                            <span class="text-xs text-[#718078] dark:text-[#A4B5AB]">
                                                {{ $activity->created_at?->format('d M Y, h:i A') }}
                                            </span>
                                        </div>

                                        <p class="mt-1 text-xs text-[#718078] dark:text-[#A4B5AB]">
                                            By {{ $activity->user?->name ?? 'Unknown user' }}
                                        </p>

                                        <p class="mt-2 text-xs font-medium text-[#286B57] dark:text-[#8BC5A9]">
                                            Click to view details
                                        </p>
                                    </summary>

                                    <div class="border-t border-[#DCE8E0] px-4 py-3 dark:border-[#45594E]">

                                        @if ($activity->action)
                                            <div class="mb-3">
                                                <p class="text-xs font-semibold text-[#40564A] dark:text-[#C5D3CA]">
                                                    Related Action Plan
                                                </p>

                                                <p class="mt-1 text-sm text-[#40564A] dark:text-[#C5D3CA] break-words">
                                                    {{ $activity->action->action_plan }}
                                                </p>
                                            </div>
                                        @endif

                                        @if (!empty($activity->changes))
                                            <div class="space-y-3 border-t border-[#DCE8E0] pt-3 dark:border-[#45594E]">
                                                @foreach ($activity->changes as $field => $change)
                                                    <div class="text-xs text-[#40564A] dark:text-[#C5D3CA]">
                                                        <p class="font-semibold">
                                                            {{ $change['label'] ?? ucwords(str_replace('_', ' ', $field)) }}
                                                        </p>

                                                        <p class="mt-1 break-words">
                                                            <span class="font-medium">Previous:</span>
                                                            {{ $change['old'] ?? '—' }}
                                                        </p>

                                                        <p class="mt-1 break-words">
                                                            <span class="font-medium">Updated:</span>
                                                            {{ $change['new'] ?? '—' }}
                                                        </p>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if (empty($activity->changes) && !$activity->action)
                                            <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">
                                                No additional details available.
                                            </p>
                                        @endif

                                    </div>
                                </details>

                            @empty
                                <div class="rounded-lg border border-dashed border-[#DCE8E0] p-5 text-center dark:border-[#45594E]">
                                    <p class="text-sm text-[#718078]">
                                        No activity history recorded yet.
                                    </p>
                                </div>
                            @endforelse
                        </div>

                        @if ($finding->activities->count() > 1)
                            <div class="mt-4 text-center">
                                <button
                                    type="button"
                                    wire:click="toggleActivityHistory"
                                    class="text-sm font-semibold text-[#286B57] hover:underline dark:text-[#8BC5A9]"
                                >
                                    {{ $showAllActivities ? 'Show Less' : 'Show All Activity' }}
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            @else

               @if (!$selectedAuditType)

                    <!-- Select Audit Type -->
                    <div wire:key="audit-type-selection" class="space-y-5">

                        <div>

                            <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                                Select an audit type to view the company's findings.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                            <!-- Internal Audit -->
                            <button
                                type="button"
                                wire:click="selectAuditType('internal')"
                                class="rounded-xl border border-[#DCE8E0] bg-white p-6 text-left transition hover:border-[#286B57] hover:shadow-md dark:border-[#35483D] dark:bg-[#192820] dark:hover:border-[#8BC5A9]"
                            >
                                <h3 class="text-lg font-bold text-[#20352B] dark:text-white">
                                    Internal Audit
                                </h3>

                                <p class="mt-2 text-sm text-[#718078] dark:text-[#A4B5AB]">
                                    View {{ \App\Models\Company::find($this->companyId())?->name ?? 'your company' }}'s internal audit findings.
                                </p>

                                <p class="mt-5 text-3xl font-bold text-[#286B57] dark:text-[#8BC5A9]">
                                    {{ $this->auditTypeCounts['internal'] }}
                                </p>

                                <p class="mt-1 text-xs text-[#718078] dark:text-[#A4B5AB]">
                                    Total Findings
                                </p>
                            </button>

                            <!-- External Audit -->
                            <button
                                type="button"
                                wire:click="selectAuditType('external')"
                                class="rounded-xl border border-[#DCE8E0] bg-white p-6 text-left transition hover:border-[#286B57] hover:shadow-md dark:border-[#35483D] dark:bg-[#192820] dark:hover:border-[#8BC5A9]"
                            >
                                <h3 class="text-lg font-bold text-[#20352B] dark:text-white">
                                    External Audit
                                </h3>

                                <p class="mt-2 text-sm text-[#718078] dark:text-[#A4B5AB]">
                                    View {{ \App\Models\Company::find($this->companyId())?->name ?? 'your company' }}'s external audit findings.
                                </p>

                                <p class="mt-5 text-3xl font-bold text-[#286B57] dark:text-[#8BC5A9]">
                                    {{ $this->auditTypeCounts['external'] }}
                                </p>

                                <p class="mt-1 text-xs text-[#718078] dark:text-[#A4B5AB]">
                                    Total Findings
                                </p>
                            </button>

                        </div>
                    </div>

               @else

                    <!-- Existing findings list -->
                    <div wire:key="selected-audit-content-{{ $selectedAuditType }}">
                        <button
                            type="button"
                            wire:click="backToAuditTypes"
                            class="mb-3 inline-flex items-center gap-2 text-sm font-semibold text-[#286B57] hover:underline dark:text-[#8BC5A9]"
                        >
                            <span>&larr;</span>
                            Back to Audit Types
                        </button>

                        <div class="text-sm font-semibold text-[#718078] dark:text-[#A4B5AB]">
                            {{ $selectedAuditType === 'internal' ? 'Internal Audit Findings' : 'External Audit Findings' }}
                        </div>

                        <!-- Summary Cards -->
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">

                            <!-- Non-Conformity -->
                            <div class="rounded-xl border border-amber-200 bg-white p-4 shadow-sm dark:border-amber-900/50 dark:bg-[#192820]">
                                <div class="mb-4 flex items-center justify-between">
                                    <h3 class="text-sm font-bold text-[#20352B] dark:text-white">
                                        Non-Conformity (NC)
                                    </h3>
                                    <span class="rounded-md bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-700 dark:bg-amber-950 dark:text-amber-300">
                                        NC
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-x-4 gap-y-3">
                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Total NC Findings</p>
                                        <p class="mt-1 text-xl font-bold text-[#20352B] dark:text-white">
                                            {{ $this->summary['nc']['total'] }}
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">In Progress</p>
                                        <p class="mt-1 text-xl font-bold text-blue-600 dark:text-blue-400">
                                            {{ $this->summary['nc']['in_progress'] }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Complete</p>
                                        <p class="mt-1 text-xl font-bold text-emerald-600 dark:text-emerald-400">
                                            {{ $this->summary['nc']['complete'] }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Overdue</p>
                                        <p class="mt-1 text-xl font-bold text-red-600 dark:text-red-400">
                                            {{ $this->summary['nc']['overdue'] }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Average Progress</p>
                                        <p class="mt-1 text-xl font-bold text-[#286B57] dark:text-[#8BC5A9]">
                                            {{ $this->summary['nc']['progress'] }}%
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-[#E8EFEA] dark:bg-[#35483D]">
                                    <div class="h-full rounded-full bg-[#39805B]"
                                        style="width: {{ $this->summary['nc']['progress'] }}%"></div>
                                </div>
                            </div>

                            <!-- Opportunity for Improvement -->
                            <div class="rounded-xl border border-emerald-200 bg-white p-4 shadow-sm dark:border-emerald-900/50 dark:bg-[#192820]">
                                <div class="mb-4 flex items-center justify-between">
                                    <h3 class="text-sm font-bold text-[#20352B] dark:text-white">
                                        Opportunity for Improvement (OFI)
                                    </h3>
                                    <span class="rounded-md bg-emerald-100 px-2 py-1 text-[10px] font-bold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                        OFI
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-x-4 gap-y-3">
                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Total OFI Findings</p>
                                        <p class="mt-1 text-xl font-bold text-[#20352B] dark:text-white">
                                            {{ $this->summary['ofi']['total'] }}
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">In Progress</p>
                                        <p class="mt-1 text-xl font-bold text-blue-600 dark:text-blue-400">
                                            {{ $this->summary['ofi']['in_progress'] }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Complete</p>
                                        <p class="mt-1 text-xl font-bold text-emerald-600 dark:text-emerald-400">
                                            {{ $this->summary['ofi']['complete'] }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Overdue</p>
                                        <p class="mt-1 text-xl font-bold text-red-600 dark:text-red-400">
                                            {{ $this->summary['ofi']['overdue'] }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-[#718078] dark:text-[#A4B5AB]">Average Progress</p>
                                        <p class="mt-1 text-xl font-bold text-[#286B57] dark:text-[#8BC5A9]">
                                            {{ $this->summary['ofi']['progress'] }}%
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-[#E8EFEA] dark:bg-[#35483D]">
                                    <div class="h-full rounded-full bg-[#39805B]"
                                        style="width: {{ $this->summary['ofi']['progress'] }}%"></div>
                                </div>
                            </div>

                        </div>

                        <!-- Findings Table -->
                        <div class="mt-6 rounded-xl border border-[#DCE8E0] bg-white p-6 dark:border-[#35483D] dark:bg-[#192820]">

                            <div class="mb-5">
                                <h2 class="text-lg font-semibold text-[#20352B] dark:text-white">
                                    Audit Findings
                                </h2>

                                <p class="mt-1 text-sm text-[#718078] dark:text-[#A4B5AB]">
                                    View and manage all recorded audit findings.
                                </p>

                                @if (auth()->user()->isSuperAdmin())
                                    <div class="mt-4 max-w-xs">
                                        <label for="selectedCompanyId"
                                            class="mb-2 block text-sm font-semibold text-[#263B33] dark:text-[#E4EEE8]">
                                            Viewing Company
                                        </label>

                                        <select id="selectedCompanyId"
                                            wire:model.live="selectedCompanyId"
                                            class="w-full rounded-xl border border-[#DCE9E1] bg-white px-4 py-3 text-sm text-[#263B33] shadow-sm focus:border-[#286B57] focus:ring-[#286B57] dark:border-[#35483E] dark:bg-[#22332B] dark:text-white">
                                            @foreach ($companies as $company)
                                                <option value="{{ $company->id }}">
                                                    {{ $company->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                            </div>

                        <!-- Filters and Search -->
                        <div class="mb-5">

                            <!-- Category Tabs -->
                            <div class="mb-4 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    wire:click="$set('categoryFilter', 'all')"
                                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $categoryFilter === 'all' ? 'bg-[#286B57] text-white' : 'bg-[#F3F7F5] text-[#40564A] hover:bg-[#DCE8E0] dark:hover:bg-[#355443] dark:bg-[#263D31] dark:text-[#C5D3CA]' }}"
                                >
                                    All Findings
                                </button>

                                <button
                                    type="button"
                                    wire:click="$set('categoryFilter', 'nc')"
                                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $categoryFilter === 'nc' ? 'bg-amber-600 text-white' : 'bg-[#F3F7F5] text-[#40564A] hover:bg-[#DCE8E0] dark:hover:bg-[#355443] dark:bg-[#263D31] dark:text-[#C5D3CA]' }}"
                                >
                                    Non-Conformity (NC)
                                </button>

                                <button
                                    type="button"
                                    wire:click="$set('categoryFilter', 'ofi')"
                                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $categoryFilter === 'ofi' ? 'bg-green-700 text-white' : 'bg-[#F3F7F5] text-[#40564A] hover:bg-[#DCE8E0] dark:hover:bg-[#355443] dark:bg-[#263D31] dark:text-[#C5D3CA]' }}"
                                >
                                    Opportunity for Improvement (OFI)
                                </button>
                            </div>

                            <!-- Implementation Status and Search -->
                            <div class="mb-5 flex flex-col gap-3 sm:flex-row">

                                <!-- Implementation Status Filter -->
                                <div class="sm:w-64 sm:shrink-0">
                                    <select
                                        wire:model.live="statusFilter"
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-4 py-2.5 text-sm text-[#20352B] focus:border-[#286B57] focus:outline-none focus:ring-1 focus:ring-[#286B57] dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                    >
                                        <option value="all">All Implementation Statuses</option>
                                        <option value="not_started">Not Started</option>
                                        <option value="in_progress">In Progress</option>
                                        <option value="pending_verification">Pending Verification</option>
                                        <option value="closed">Complete</option>
                                        <option value="on_hold">On Hold</option>
                                    </select>
                                </div>

                                <!-- Search -->
                                <div class="flex-1">
                                    <input
                                        type="text"
                                        wire:model.live.debounce.300ms="search"
                                        placeholder="Search clause, description, auditor or PIC..."
                                        class="w-full rounded-lg border border-[#DCE8E0] bg-white px-4 py-2.5 text-sm text-[#20352B] placeholder:text-[#9AA9A0] focus:border-[#286B57] focus:outline-none focus:ring-1 focus:ring-[#286B57] dark:border-[#45594E] dark:bg-[#111B16] dark:text-white"
                                    >
                                </div>

                            </div>

                        </div>

                        <!-- Export Excel Button -->
                        <div class="mb-5 flex justify-end">
                            <button
                                type="button"
                                wire:click="exportExcel"
                                wire:loading.attr="disabled"
                                wire:target="exportExcel"
                                class="inline-flex items-center gap-2 rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <span wire:loading.remove wire:target="exportExcel">
                                    Export Excel
                                </span>

                                <span wire:loading wire:target="exportExcel">
                                    Preparing Excel...
                                </span>
                            </button>
                        </div>

                        <!-- Findings Table -->
                        @if ($this->findings->isEmpty())

                            <div class="rounded-lg border border-dashed border-[#DCE8E0] px-6 py-12 text-center dark:border-[#45594E]">
                                <p class="font-medium text-[#40564A] dark:text-[#C5D3CA]">
                                    No audit findings found.
                                </p>
                                <p class="mt-1 text-sm text-[#718078]">
                                    Try changing your search or filters, or add a new finding.
                                </p>
                            </div>

                        @else

                            @php
                                $firstFinding = $this->findings->first();
                                $isInternalNc = $firstFinding->audit_type === 'internal'
                                    && $firstFinding->finding_category === 'nc';
                                $isInternalOfi = $firstFinding->audit_type === 'internal'
                                    && $firstFinding->finding_category === 'ofi';
                                $isExternalOfi = $firstFinding->audit_type === 'external'
                                    && $firstFinding->finding_category === 'ofi';
                            @endphp

                        <div
                            wire:key="audit-findings-table-{{ $selectedAuditType }}-{{ $categoryFilter }}-{{ $isInternalNc ? 'nc' : ($isInternalOfi ? 'internal-ofi' : 'external') }}"
                            class="overflow-x-auto"
                        >
                            <table class="w-full {{ ($isInternalNc || $isInternalOfi) ? 'min-w-[1000px]' : 'min-w-[1800px]' }} text-left text-sm">

                                <thead class="bg-[#286B57] text-center text-xs font-semibold uppercase text-white dark:bg-[#204D3D] dark:text-white">
                                    <tr>
                                        <th class="px-4 py-4 text-center">No.</th>
                                        <th class="px-4 py-4 text-center">Clause</th>
                                        <th class="px-4 py-4 text-center">Description</th>

                                        @if ($isInternalNc)
                                            <th class="px-4 py-3">Root Cause Analysis</th>
                                            <th class="px-4 py-3">Corrective</th>
                                        @endif

                                        <th class="px-4 py-3">Action Plan</th>

                                        <th class="px-4 py-3">
                                            {{ $isInternalNc ? 'Auditee / Person in Charge' : 'Person In Charge' }}
                                        </th>

                                        <th class="px-4 py-3 text-center">
                                            {{ $isInternalNc ? 'Target Completion Date' : 'Completion Date' }}
                                        </th>

                                            <th class="px-4 py-3">Progress (%)</th>
                                            <th class="px-4 py-3">Implementation Status</th>

                                            <th class="px-4 py-3 text-center">Schedule Status</th>

                                            @if ($firstFinding->audit_type === 'external')
                                                <th class="px-4 py-3">Remarks</th>
                                            @endif

                                        <th class="px-4 py-3 text-center">Action</th>
                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-[#E7EEE9] dark:divide-[#35483D]">

                                    @foreach ($this->findings as $finding)

                                    <tr wire:key="audit-finding-row-{{ $finding->id }}"
                                        class="align-top text-[#40564A] dark:text-[#C5D3CA]">

                                        <td class="px-4 py-4 text-center font-semibold">
                                            {{ $loop->iteration }}
                                        </td>

                                        <td class="min-w-[150px] px-4 py-4 whitespace-normal break-words">
                                            @if ($finding->clause)
                                                {{ $finding->clause }}
                                            @else
                                                <div class="text-center">&mdash;</div>
                                            @endif
                                        </td>

                                        <td class="min-w-[250px] px-4 py-4 whitespace-normal break-words">
                                            @if ($finding->description)
                                                <span class="whitespace-pre-line">{{ trim($finding->description) }}</span>
                                            @else
                                                <div class="text-center">&mdash;</div>
                                            @endif
                                        </td>

                                       @if ($isInternalNc)

                                            <td class="min-w-[220px] px-4 py-4 whitespace-normal break-words">
                                               @if ($finding->root_cause_analysis)
                                                    {{ $finding->root_cause_analysis }}
                                                @else
                                                    <div class="text-center">&mdash;</div>
                                                @endif
                                            </td>

                                            <td class="min-w-[220px] px-4 py-4 whitespace-normal break-words">
                                                @forelse ($finding->correctives as $corrective)
                                                    <div class="mb-2 last:mb-0">
                                                        {{ $corrective->corrective }}
                                                    </div>
                                                @empty
                                                    @if ($finding->corrective)
                                                        {{ $finding->corrective }}
                                                    @else
                                                        <div class="text-center">&mdash;</div>
                                                    @endif
                                                @endforelse
                                            </td>

                                        @endif

                                        <td class="min-w-[250px] px-4 py-4 whitespace-normal break-words">
                                            @forelse ($finding->actions as $action)
                                                <div class="mb-3 last:mb-0">
                                                    @if ($action->action_plan)
                                                        <span class="whitespace-pre-line">{{ trim($action->action_plan) }}</span>
                                                    @else
                                                        <span class="block text-center">&mdash;</span>
                                                    @endif
                                                </div>
                                            @empty
                                                <div class="text-center">&mdash;</div>
                                            @endforelse
                                        </td>

                                        <td class="min-w-[180px] px-4 py-4 whitespace-normal break-words">
                                            @forelse ($finding->assignees as $assignee)
                                                <div class="mb-2 last:mb-0">
                                                    {{ $assignee->person_in_charge }}
                                                </div>
                                            @empty
                                                <div class="text-center">&mdash;</div>
                                            @endforelse
                                        </td>

                                        <td class="min-w-[140px] px-4 py-4 whitespace-normal text-center">
                                            @forelse ($finding->actions as $action)
                                                <div class="mb-3 last:mb-0">
                                                    @if ($action->completion_date)
                                                        {{ $action->completion_date->format('d/m/Y') }}
                                                    @else
                                                        <div class="text-center">&mdash;</div>
                                                    @endif
                                                </div>
                                            @empty
                                                <div class="text-center">&mdash;</div>
                                            @endforelse
                                        </td>

                                        <td class="min-w-[120px] px-4 py-4 whitespace-normal">
                                            @forelse ($finding->actions as $action)
                                                <div class="mb-3 flex flex-col items-center gap-2 last:mb-0">
                                                    <div class="relative h-12 w-12">
                                                        <svg class="h-12 w-12 -rotate-90" viewBox="0 0 100 100">
                                                            <circle
                                                                cx="50"
                                                                cy="50"
                                                                r="42"
                                                                fill="none"
                                                                stroke="#DCE7E0"
                                                                stroke-width="9"
                                                            />
                                                            <circle
                                                                cx="50"
                                                                cy="50"
                                                                r="42"
                                                                fill="none"
                                                                stroke="#75A892"
                                                                stroke-width="9"
                                                                stroke-linecap="round"
                                                                stroke-dasharray="263.89"
                                                                stroke-dashoffset="{{ 263.89 - (263.89 * ($action->progress ?? 0) / 100) }}"
                                                            />
                                                        </svg>

                                                        <div class="absolute inset-0 flex items-center justify-center">
                                                            <span class="text-xs font-bold text-[#386B59] dark:text-[#B9E4C9]">
                                                                {{ $action->progress ?? 0 }}%
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="100"
                                                        step="1"
                                                        value="{{ $action->progress ?? 0 }}"
                                                        wire:change="updateInlineProgress({{ $finding->id }}, {{ $action->id }}, $event.target.value)"
                                                        class="w-16 rounded-lg border border-[#DCE7E0] bg-white px-2 py-1.5 text-center text-xs font-semibold text-[#386B59] outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#B9E4C9]"
                                                    >
                                                </div>
                                            @empty
                                                <div class="text-center">&mdash;</div>
                                            @endforelse
                                        </td>

                                        <td class="min-w-[190px] px-4 py-4 whitespace-normal text-center">
                                            @forelse ($finding->actions as $action)
                                                @php
                                                    $effectiveDate = $action->revised_completion_date ?? $action->completion_date;
                                                    $isComplete = $action->status === 'closed' || (int) $action->progress === 100;
                                                    $isOverdue = !$isComplete && $effectiveDate && $effectiveDate->lt(today());
                                                @endphp

                                                <div class="mb-3 last:mb-0">
                                                    @if ($isComplete)
                                                        <span class="inline-flex rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                                            Complete
                                                        </span>
                                                    @elseif ($isOverdue)
                                                        <span class="inline-flex rounded-full bg-red-100 px-3 py-1.5 text-xs font-semibold text-red-700 dark:bg-red-950 dark:text-red-300">
                                                            Overdue
                                                        </span>
                                                    @else
                                                        <select
                                                            wire:change="updateInlineStatus({{ $finding->id }}, {{ $action->id }}, $event.target.value)"
                                                            class="w-44 rounded-lg border border-[#DCE7E0] bg-white px-3 py-2 text-xs font-semibold text-[#386B59] outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#B9E4C9]"
                                                        >
                                                            <option value="not_started" @selected($action->status === 'not_started')>Not Started</option>
                                                            <option value="in_progress" @selected($action->status === 'in_progress')>In Progress</option>
                                                            <option value="pending_verification" @selected($action->status === 'pending_verification')>Pending Verification</option>
                                                            <option value="closed">Complete</option>
                                                            <option value="on_hold" @selected($action->status === 'on_hold')>On Hold</option>
                                                        </select>
                                                    @endif
                                                </div>
                                            @empty
                                                <div class="text-center">&mdash;</div>
                                            @endforelse
                                        </td>

                                        <td class="min-w-[150px] px-4 py-4 whitespace-normal text-center">
                                            @forelse ($finding->actions as $action)
                                                @php
                                                    $effectiveDate = $action->revised_completion_date ?? $action->completion_date;

                                                    $scheduleStatus = 'No Due Date';
                                                    $scheduleStatusClass = 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300';

                                                    if ($action->status === 'closed' || (int) $action->progress === 100) {
                                                        $scheduleStatus = 'Complete';
                                                        $scheduleStatusClass = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300';
                                                    } elseif ($effectiveDate) {
                                                        if ($effectiveDate->lt(today())) {
                                                            $scheduleStatus = 'Overdue';
                                                            $scheduleStatusClass = 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300';
                                                        } elseif ($effectiveDate->lte(today()->addDays(7))) {
                                                            $scheduleStatus = 'Due Soon';
                                                            $scheduleStatusClass = 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300';
                                                        } else {
                                                            $scheduleStatus = 'On Track';
                                                            $scheduleStatusClass = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300';
                                                        }
                                                    }
                                                @endphp

                                                <div class="mb-3 last:mb-0">
                                                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $scheduleStatusClass }}">
                                                        {{ $scheduleStatus }}
                                                    </span>
                                                </div>
                                            @empty
                                                <div class="text-center">&mdash;</div>
                                            @endforelse
                                        </td>

                                        @if ($firstFinding->audit_type === 'external')
                                            <td class="min-w-[220px] px-4 py-4 whitespace-normal break-words">
                                                @forelse ($finding->actions as $action)
                                                    <div class="mb-3 last:mb-0">
                                                        @if ($action->remarks)
                                                            {{ $action->remarks }}
                                                        @else
                                                            <div class="text-center">&mdash;</div>
                                                        @endif
                                                    </div>
                                                @empty
                                                    <div class="text-center">&mdash;</div>
                                                @endforelse
                                            </td>
                                        @endif

                                        <td class="px-4 py-4 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <button
                                                    type="button"
                                                    wire:click="editFinding({{ $finding->id }})"
                                                    class="font-semibold text-amber-700 hover:underline dark:text-amber-400"
                                                >
                                                    Edit
                                                </button>

                                                <button
                                                    type="button"
                                                    wire:click="deleteFinding({{ $finding->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="deleteFinding"
                                                    wire:confirm="Are you sure you want to permanently delete this audit finding and all its related records?"
                                                    class="font-semibold text-red-600 hover:underline dark:text-red-400"
                                                >
                                                    Delete
                                                </button>
                                            </div>
                                        </td>

                                    </tr>

                                    @endforeach

                                </tbody>
                            </table>
                        </div>

                    @endif

                    </div>
                </div>

                    </div>

            @endif

        @endif

    </div>


</div>
