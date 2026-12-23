<?php

use App\Models\RiskTreatment;
use App\Models\RiskTreatmentActivity;
use App\Models\User;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use App\Exports\RiskTreatmentExport;
use App\Imports\RiskTreatmentImport;

new class extends Component
{
    use WithPagination, WithFileUploads;

    public string $search = '';
    public string $levelFilter = '';
    public string $statusFilter = '';

    public ?int $selectedCompanyId = null;

    public ?int $selectedYearId = null;

    public function mount(): void
    {
        $user = auth()->user();

        $this->selectedCompanyId = (int) session(
            'implementation_company_id',
            $user->company_id
        );

        $this->selectedYearId = session('implementation_year_id');
    }

    #[\Livewire\Attributes\On('implementation-context-changed')]
    public function refreshImplementationContext(): void
    {
        $this->selectedCompanyId = (int) session('implementation_company_id');
        $this->selectedYearId = session('implementation_year_id');

        $this->resetPage();
    }

    private function companyId(): int
    {
        $user = auth()->user();

        if (! $user->isSuperAdmin()) {
            return (int) $user->company_id;
        }

        return (int) (
            Company::where('is_active', true)
                ->whereKey(session('implementation_company_id'))
                ->value('id') ?? $user->company_id
        );
    }

    private function implementationYearId(): int
    {
        return (int) \App\Models\ImplementationYear::where(
            'company_id',
            $this->companyId()
        )->findOrFail($this->selectedYearId)->id;
    }

    public bool $showCreateModal = false;
    public bool $showEditModal = false;

    public ?int $editingRiskId = null;

    public string $risk_id = '';
    public string $description = '';
    public string $risk_level = '';
    public string $residual_risk = '';
    public string $treatment_action = '';
    public string $risk_owner_name = '';
    public string $target_date = '';
    public string $revised_target_date = '';
    public string $status = '';
    public int $progress = 0;
    public string $progress_remarks = '';
    public string $issue_status = '';
    public string $issue_blocker = '';
    public string $action_resolution = '';
    public string $evidence_reference = '';
    public string $remarks = '';

    public array $evidenceFiles = [];

    public bool $showImport = false;

    public $importFile = null;

    public array $importPreview = [];

    public array $importErrors = [];

    public bool $importPreviewReady = false;

    public function updatedSearch(): void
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

    public function updatedTargetDate($value): void
    {
        if ($value) {
            $date = \Carbon\Carbon::parse($value);

            if ($date->isSaturday()) {
                $date->addDays(2);
            } elseif ($date->isSunday()) {
                $date->addDay();
            }

            $this->target_date = $date->format('Y-m-d');
        }
    }

    public function updatedRevisedTargetDate($value): void
    {
        if ($value) {
            $date = \Carbon\Carbon::parse($value);

            if ($date->isSaturday()) {
                $date->addDays(2);
            } elseif ($date->isSunday()) {
                $date->addDay();
            }

            $this->revised_target_date = $date->format('Y-m-d');
        }
    }

    private function resetForm(): void
    {
        $this->risk_id = '';
        $this->description = '';
        $this->risk_level = '';
        $this->residual_risk = '';
        $this->treatment_action = '';
        $this->risk_owner_name = '';
        $this->target_date = '';
        $this->revised_target_date = '';
        $this->status = '';
        $this->progress = 0;
        $this->progress_remarks = '';
        $this->issue_status = '';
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
            'risk_id' => ['required', 'string', 'max:255'],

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

            'residual_risk' => [
                'nullable',
                Rule::in([
                    'very_high',
                    'high',
                    'medium',
                    'low',
                    'very_low',
                ]),
            ],

            'treatment_action' => ['nullable', 'string'],
            'risk_owner_name' => ['required', 'string', 'max:255'],
            'target_date' => ['required', 'date'],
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
        ];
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
        $validated['revised_target_date'] = $validated['revised_target_date'] ?: null;

        $validated['company_id'] = $this->companyId();
        $validated['implementation_year_id'] = $this->implementationYearId();

        DB::transaction(function () use ($validated) {
            $risk = RiskTreatment::create($validated);

            $risk->activities()->create([
                'user_id' => auth()->id(),
                'action' => 'created',
                'description' => 'Created risk treatment activity.',
                'new_values' => $validated,
            ]);
        });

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
        ])
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($id);

        $this->editingRiskId = $risk->id;

        $this->risk_id = $risk->risk_id;
        $this->description = $risk->description;
        $this->risk_level = $risk->risk_level;
        $this->residual_risk = $risk->residual_risk ?? '';
        $this->treatment_action = $risk->treatment_action ?? '';
        $this->risk_owner_name = $risk->risk_owner_name
            ?? $risk->assignee?->name
            ?? '';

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
        $validated['revised_target_date'] = $validated['revised_target_date'] ?: null;
        $validated['assigned_to'] = null;

        $risk = RiskTreatment::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($this->editingRiskId);

        $oldValues = $risk->only(array_keys($validated));

        DB::transaction(function () use ($validated, $risk, $oldValues) {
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
                    'old_values' => collect($changes)->map(fn ($change) => $change['old'])->all(),
                    'new_values' => collect($changes)->map(fn ($change) => $change['new'])->all(),
                ]);
            }
        });

        $this->closeEditModal();

        session()->flash(
            'success',
            'Risk treatment activity updated successfully.'
        );
    }

    public function updateInlineStatus(int $id, string $value): void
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

        $risk = RiskTreatment::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($id);

        $oldValues = [
            'status' => $risk->status,
            'progress' => (int) $risk->progress,
        ];

        $newProgress = match (true) {
            $value === 'closed' => 100,
            $value === 'not_started' => 0,
            $risk->status === 'closed' && $value === 'in_progress' => 1,
            default => (int) $risk->progress,
        };

        if (
            $oldValues['status'] === $value &&
            $oldValues['progress'] === $newProgress
        ) {
            return;
        }

        DB::transaction(function () use ($risk, $oldValues, $value, $newProgress) {
            $risk->update([
                'status' => $value,
                'progress' => $newProgress,
            ]);

            $risk->activities()->create([
                'user_id' => auth()->id(),
                'action' => 'updated',
                'description' => 'Implementation status and progress updated.',
                'old_values' => $oldValues,
                'new_values' => [
                    'status' => $value,
                    'progress' => $newProgress,
                ],
            ]);
        });

        session()->flash('success', 'Implementation status updated.');
    }

    public function updateInlineProgress(int $id, $value): void
    {
        if (
            !is_numeric($value) ||
            (string) (int) $value !== (string) $value ||
            (int) $value < 0 ||
            (int) $value > 100
        ) {
            abort(422, 'Progress must be a whole number between 0 and 100.');
        }

        $risk = RiskTreatment::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($id);

        $oldValues = [
            'progress' => (int) $risk->progress,
            'status' => $risk->status,
        ];

        $newProgress = (int) $value;

        $newStatus = $newProgress === 100
            ? 'closed'
            : ($risk->status === 'closed' ? 'in_progress' : $risk->status);

        if (
            $oldValues['progress'] === $newProgress &&
            $oldValues['status'] === $newStatus
        ) {
            return;
        }

        DB::transaction(function () use ($risk, $oldValues, $newProgress, $newStatus) {
            $risk->update([
                'progress' => $newProgress,
                'status' => $newStatus,
            ]);

            $risk->activities()->create([
                'user_id' => auth()->id(),
                'action' => 'updated',
                'description' => 'Progress and implementation status updated.',
                'old_values' => $oldValues,
                'new_values' => [
                    'progress' => $newProgress,
                    'status' => $newStatus,
                ],
            ]);
        });

        session()->flash('success', 'Progress updated.');
    }

    public function updateInlineResidualRisk(int $id, string $value): void
    {
        $allowedValues = [
            'very_high',
            'high',
            'medium',
            'low',
            'very_low',
        ];

        if (!in_array($value, $allowedValues, true)) {
            abort(422, 'Invalid residual risk level.');
        }

        $risk = RiskTreatment::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($id);

        $oldValue = $risk->residual_risk;

        if ($oldValue === $value) {
            return;
        }

        DB::transaction(function () use ($risk, $oldValue, $value) {
            $risk->update([
                'residual_risk' => $value,
            ]);

            $risk->activities()->create([
                'user_id' => auth()->id(),
                'action' => 'updated',
                'description' => 'Residual risk level updated.',
                'old_values' => [
                    'residual_risk' => $oldValue,
                ],
                'new_values' => [
                    'residual_risk' => $value,
                ],
            ]);
        });
    }

    public function deleteRisk(int $id): void
    {
        $risk = RiskTreatment::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
                    ->with('evidence')
                    ->findOrFail($id);

        $filePaths = $risk->evidence
            ->pluck('file_path')
            ->filter()
            ->all();

        DB::transaction(function () use ($risk) {
            $risk->delete();
        });

        foreach ($filePaths as $filePath) {
            Storage::disk('local')->delete($filePath);
        }

        session()->flash('success', 'Risk treatment activity deleted.');
    }

    public function deleteEvidence(int $evidenceId): void
    {
        $risk = RiskTreatment::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($this->editingRiskId);

        $evidence = \App\Models\RiskTreatmentEvidence::query()
            ->where('risk_treatment_id', $risk->id)
            ->findOrFail($evidenceId);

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

    public function updatedImportFile(): void
    {
        $this->importPreview = [];
        $this->importErrors = [];
        $this->importPreviewReady = false;

        $this->resetValidation();
    }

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
        $this->showImport = false;

        $this->importFile = null;
        $this->importPreview = [];
        $this->importErrors = [];
        $this->importPreviewReady = false;

        $this->resetValidation();
    }

    public function previewImport(): void
    {
        $this->resetValidation();

        $this->importPreview = [];
        $this->importErrors = [];
        $this->importPreviewReady = false;

        $this->validate([
            'importFile' => [
                'required',
                'file',
                'extensions:xlsx,xls',
                'max:10240',
            ],
        ]);

        try {
            $importer = new RiskTreatmentImport();

            $importer->validateWorksheets($this->importFile->getRealPath());

            $rows = $importer->readRows($this->importFile->getRealPath());

            if (empty($rows)) {
                $this->importErrors[] = 'The Excel file does not contain any data rows.';
                return;
            }

            $companyId = $this->companyId();

            $companyUsers = User::query()
                ->where('company_id', $companyId)
                ->get(['id', 'name']);

            $usersByName = $companyUsers->groupBy(
                fn ($user) => mb_strtolower(trim($user->name))
            );

            // Normalize values before comparing Excel rows with saved records.
            $normalizeDuplicateValue = static function ($value): string {
                if ($value instanceof \DateTimeInterface) {
                    return $value->format('Y-m-d');
                }

                $value = trim((string) ($value ?? ''));

                $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

                return mb_strtolower($value);
            };

            // Create a comparison key using all 13 importable columns.
            $makeDuplicateKey = static function (array $values) use ($normalizeDuplicateValue): string {
                return json_encode(
                    array_map($normalizeDuplicateValue, $values),
                    JSON_UNESCAPED_UNICODE
                );
            };

            // Load existing records belonging to this company only.
            $existingTreatments = RiskTreatment::query()
                ->where('company_id', $companyId)
                ->where('implementation_year_id', $this->implementationYearId())
                ->with('assignee')
                ->get();

            $existingEntries = [];

            foreach ($existingTreatments as $existing) {
                $key = $makeDuplicateKey([
                    $existing->risk_id,
                    $existing->risk_level,
                    $existing->description,
                    $existing->assignee?->name ?? $existing->risk_owner_name,
                    $existing->target_date,
                    $existing->progress,
                    $existing->status,
                    $existing->issue_status,
                    $existing->action_resolution,
                    $existing->revised_target_date,
                    $existing->evidence_reference,
                    $existing->remarks,
                ]);

                $existingEntries[$key] = true;
            }

            $seenEntries = [];

            $seenEntries = [];

            foreach ($rows as $row) {
                $excelRow = $row['excel_row'];
                $errors = [];

                $riskLevel = str($row['risk_level'] ?? '')
                    ->lower()
                    ->replace(' ', '_')
                    ->toString();

                $residualRisk = str($row['residual_risk'] ?? '')
                    ->lower()
                    ->replace(' ', '_')
                    ->toString();

                $status = str($row['status'] ?? '')
                    ->lower()
                    ->replace(' ', '_')
                    ->toString();

                $issueStatus = str($row['issue_status'] ?? '')
                    ->lower()
                    ->replace(' ', '_')
                    ->toString();

                if ($issueStatus === '') {
                    $issueStatus = 'no_issue';
                }

                $progressValue = $row['progress_value'];

                $progress = 0;
                $progressText = null;

                if ($progressValue !== null && $progressValue !== '') {
                    if (is_numeric($progressValue)) {
                        $numericProgress = (float) $progressValue;

                        if (
                            floor($numericProgress) !== $numericProgress
                            || $numericProgress < 0
                            || $numericProgress > 100
                        ) {
                            $errors[] = 'Progress must be a whole number between 0 and 100.';
                        } else {
                            $progress = (int) $numericProgress;
                        }
                    } else {
                        $progressText = trim((string) $progressValue);
                    }
                }

                $remarks = trim((string) ($row['remarks'] ?? ''));

                if ($progressText !== null && $progressText !== '') {
                    $remarks = $remarks !== ''
                        ? $remarks . "\n" . $progressText
                        : $progressText;
                }

                $assignedTo = null;
                $ownerName = trim((string) ($row['risk_owner'] ?? ''));

                if ($ownerName !== '') {
                    $matches = $usersByName->get(mb_strtolower($ownerName), collect());

                    if ($matches->count() === 1) {
                        $assignedTo = $matches->first()->id;
                    }
                }

                $data = [
                    'risk_id' => trim((string) ($row['risk_id'] ?? '')),
                    'description' => trim((string) ($row['description'] ?? '')),
                    'risk_level' => $riskLevel,
                    'residual_risk' => $residualRisk !== '' ? $residualRisk : null,
                    'assigned_to' => $assignedTo,
                    'risk_owner_name' => $ownerName !== '' ? $ownerName : null,
                    'target_date' => $row['target_date'],
                    'revised_target_date' => $row['revised_target_date'],
                    'status' => $status,
                    'progress' => $progress,
                    'issue_status' => $issueStatus,
                    'action_resolution' => $row['action_resolution'],
                    'evidence_reference' => $row['evidence_reference'],
                    'remarks' => $remarks,
                    'treatment_action' => null,
                ];

                $validator = Validator::make($data, [
                    'risk_id' => ['required', 'string', 'max:255'],
                    'description' => ['required', 'string'],
                    'risk_level' => [
                        'required',
                        Rule::in(['very_high', 'high', 'medium', 'low', 'very_low']),
                    ],

                    'residual_risk' => [
                        'nullable',
                        Rule::in(['very_high', 'high', 'medium', 'low', 'very_low']),
                    ],

                    'assigned_to' => ['nullable', Rule::exists('users', 'id')
                        ->where('company_id', $companyId)],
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
                    'treatment_action' => ['nullable', 'string'],
                ]);

                if ($validator->fails()) {
                    foreach ($validator->errors()->all() as $message) {
                        $errors[] = $message;
                    }
                }

                $duplicateKey = $makeDuplicateKey([
                    $data['risk_id'],
                    $data['risk_level'],
                    $data['description'],
                    $ownerName,
                    $data['target_date'],
                    $data['progress'],
                    $data['status'],
                    $data['issue_status'],
                    $data['action_resolution'],
                    $data['revised_target_date'],
                    $data['evidence_reference'],
                    $data['remarks'],
                ]);

                $isDuplicate = false;

                if (isset($existingEntries[$duplicateKey])) {
                    $isDuplicate = true;
                } elseif (isset($seenEntries[$duplicateKey])) {
                    $isDuplicate = true;
                } else {
                    $seenEntries[$duplicateKey] = $excelRow;
                }

                $data['company_id'] = $companyId;

                $this->importPreview[] = [
                    'duplicate' => $isDuplicate,
                    'excel_row' => $excelRow,
                    'data' => $data,
                    'risk_id' => $data['risk_id'],
                    'description' => $data['description'],
                    'risk_level' => $data['risk_level'],
                    'owner_name' => $ownerName,
                    'errors' => array_values(array_unique($errors)),
                    'valid' => empty($errors),
                ];
            }

            $this->importErrors = collect($this->importPreview)
                ->filter(fn ($row) => ! $row['duplicate'])
                ->flatMap(fn ($row) => array_map(
                    fn ($error) => 'Row '.$row['excel_row'].': '.$error,
                    $row['errors']
                ))
                ->values()
                ->all();

            $this->importPreviewReady = true;

        } catch (\Throwable $e) {

            $this->importErrors = [
                'Unable to read the Excel file: '.$e->getMessage(),
            ];
        }
    }

    public function confirmImport(): void
    {
        // Recheck the file and all rows before saving.
        $this->previewImport();

        if (! $this->importPreviewReady || ! empty($this->importErrors)) {
            session()->flash('error', 'Import cancelled. Please fix all Excel errors before importing.');

            return;
        }

        $companyId = $this->companyId();
        $yearId = $this->implementationYearId();
        $importedCount = 0;
        $skippedCount = 0;

        try {
            DB::transaction(function () use ($companyId, $yearId, &$importedCount, &$skippedCount) {
                foreach ($this->importPreview as $row) {
                    // Skip records that already exist or duplicate another uploaded row.
                    if ($row['duplicate']) {
                        $skippedCount++;
                        continue;
                    }

                    if (! $row['valid']) {
                        throw new \RuntimeException('An invalid row was found. Import cancelled.');
                    }

                    $data = $row['data'];

                    // Always assign the logged-in user's company.
                    $data['company_id'] = $companyId;
                    $data['implementation_year_id'] = $yearId;

                    $risk = RiskTreatment::create($data);

                    $risk->activities()->create([
                        'user_id' => auth()->id(),
                        'action' => 'imported',
                        'description' => 'Imported risk treatment activity from Excel.',
                        'new_values' => $data,
                    ]);

                    $importedCount++;
                }
            });

            $this->cancelImport();
            $this->resetPage();

            session()->flash(
                'success',
                $importedCount.' risk treatment record(s) imported successfully.'
            );
        } catch (\Throwable $e) {
            report($e);

            session()->flash(
                'error',
                'Import failed. No records were imported. Please check the file and try again.'
            );
        }
    }

    public function exportExcel()
    {
        $risks = RiskTreatment::query()
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->exists();

        if (! $risks) {
            session()->flash('error', 'There are no risk treatments to export.');

            return null;
        }

        $companyId = $this->companyId();

        $companyName = Company::find($companyId)?->name ?? 'Company';

        $path = RiskTreatmentExport::generateExcel(
            $companyId,
            $this->implementationYearId()
        );

        $implementationYear = \App\Models\ImplementationYear::findOrFail(
            $this->implementationYearId()
        )->year;

        $safeCompanyName = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($companyName));

        $fileName = 'Risk Treatment Plan_' .
            $safeCompanyName .
            '(' . $implementationYear . ')_' .
            now()->format('d-m-Y') . '.xlsx';

        return response()
            ->download($path, $fileName)
            ->deleteFileAfterSend(true);
    }

    public function with(): array
    {
        $query = RiskTreatment::query()
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->with(['assignee'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('risk_id', 'like', '%'.$this->search.'%')
                        ->orWhere('description', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->levelFilter, fn ($query) =>
                $query->where('risk_level', $this->levelFilter)
            )
            ->when($this->statusFilter, function ($query) {
                if ($this->statusFilter === 'overdue') {
                    $query->whereNotNull('target_date')
                        ->whereRaw(
                            'COALESCE(revised_target_date, target_date) < ?',
                            [now()->toDateString()]
                        )
                        ->whereNotIn('status', ['closed']);
                } else {
                    $query->where('status', $this->statusFilter);

                    if ($this->statusFilter !== 'closed') {
                        $query->where(function ($q) {
                            $q->whereNull('target_date')
                                ->orWhereRaw(
                                    'COALESCE(revised_target_date, target_date) >= ?',
                                    [now()->toDateString()]
                                );
                        });
                    }
                }
            });

        $risks = $query->orderBy('id', 'asc')->paginate(10);

        $allRisks = RiskTreatment::query()
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId());
        // Define the four summary statistics for each risk level.
        $riskLevelSummary = function (string $level) use ($allRisks): array {
        $levelRisks = (clone $allRisks)->where('risk_level', $level);

        $overdueQuery = fn () => (clone $levelRisks)
            ->whereNotNull('target_date')
            ->whereRaw(
                'COALESCE(revised_target_date, target_date) < ?',
                [now()->toDateString()]
            )
            ->where('status', '!=', 'closed');

        return [
            'not_started' => (clone $levelRisks)->where('status', 'not_started')->whereNotIn('id', $overdueQuery()->select('id'))->count(),
            'in_progress' => (clone $levelRisks)->where('status', 'in_progress')->whereNotIn('id', $overdueQuery()->select('id'))->count(),
            'pending_verification' => (clone $levelRisks)->where('status', 'pending_verification')->whereNotIn('id', $overdueQuery()->select('id'))->count(),
            'complete' => (clone $levelRisks)->where('status', 'closed')->count(),
            'on_hold' => (clone $levelRisks)->where('status', 'on_hold')->whereNotIn('id', $overdueQuery()->select('id'))->count(),
            'overdue' => $overdueQuery()->count(),
            'average_progress' => round((clone $levelRisks)->avg('progress') ?? 0),
            'total' => (clone $levelRisks)->count(),
        ];
    };

        // Calculate the summary separately for each risk level.
        $veryHighSummary = $riskLevelSummary('very_high');
        $highSummary = $riskLevelSummary('high');
        $mediumSummary = $riskLevelSummary('medium');

        return [

            'risks' => $risks,

            'staff' => User::where('company_id', $this->companyId())
                ->orderBy('name')
                ->get(),

            'totalRisks' => (clone $allRisks)->count(),

            // Summary statistics grouped by risk level.
            'veryHighSummary' => $veryHighSummary,
            'highSummary' => $highSummary,
            'mediumSummary' => $mediumSummary,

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
                ])
                ->where(function ($query) {
                    $query->whereNull('target_date')
                        ->orWhereRaw(
                            'COALESCE(revised_target_date, target_date) >= ?',
                            [now()->toDateString()]
                        );
                })
                ->count(),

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
                    Identify, monitor and manage risks and their treatment actions.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" wire:click="exportExcel"
                    class="inline-flex items-center justify-center rounded-xl border border-[#286B57] px-5 py-3 text-sm font-semibold text-[#286B57] transition hover:bg-[#EAF5ED] dark:border-[#75A892] dark:text-[#A8D5BE] dark:hover:bg-[#263D32]">
                    Export Excel
                </button>

                <button type="button" wire:click="openImport"
                    class="inline-flex items-center justify-center rounded-xl border border-[#286B57] px-5 py-3 text-sm font-semibold text-[#286B57] transition hover:bg-[#EAF5ED] dark:border-[#75A892] dark:text-[#A8D5BE] dark:hover:bg-[#263D32]">
                    Import Excel
                </button>

                <button type="button" wire:click="openCreateModal"
                    class="inline-flex items-center justify-center rounded-xl bg-[#286B57] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[#205744]">
                    + Add Risk
                </button>
            </div>
        </div>

        {{-- Success Message --}}
        @if (session()->has('success'))
            <div class="rounded-xl border border-[#CDE5D5] bg-[#EAF5ED] px-5 py-3 text-sm font-medium text-[#386B4B] dark:border-[#365B47] dark:bg-[#203B2D] dark:text-[#B9E4C9]">
                {{ session('success') }}
            </div>
        @endif

        {{-- RTP Summary --}}
        <div class="space-y-5">

            {{-- Total Risk Treatment Plans --}}
            <div class="rounded-2xl border border-[#DCE9E1] bg-white p-5 shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-sm font-medium text-[#829188] dark:text-[#A4B5AB]">
                            Total Risk Treatment Plans
                        </p>
                        <p class="mt-2 text-3xl font-bold text-[#263B33] dark:text-white">
                            {{ $totalRisks }}
                        </p>
                        <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">
                            All recorded risk treatment plans
                        </p>
                    </div>

                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-[#EAF5ED] text-[#286B57] dark:bg-[#304B3D] dark:text-[#A8D5BE]">
                        <span class="text-2xl font-bold">R</span>
                    </div>
                </div>
            </div>

            {{-- Risk Level Summary Cards --}}
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">

                {{-- Very High Risk --}}
                <div class="overflow-hidden rounded-2xl border border-red-200 bg-white shadow-sm dark:border-red-900/50 dark:bg-[#22332B]">
                    <div class="border-b border-red-100 bg-red-50/70 px-5 py-4 dark:border-red-900/40 dark:bg-red-950/20">
                        <div class="flex items-center justify-between">
                            <h3 class="font-bold text-red-700 dark:text-red-400">Very High</h3>
                            <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700 dark:bg-red-900/40 dark:text-red-300">
                                Highest Risk
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-red-600/80 dark:text-red-300/70">
                            {{ $veryHighSummary['total'] }} risk treatment plans
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-4 p-5">
                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Open</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $veryHighSummary['not_started'] + $veryHighSummary['in_progress'] + $veryHighSummary['pending_verification'] + $veryHighSummary['on_hold'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Complete</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $veryHighSummary['complete'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Overdue</p>
                            <p class="mt-1 text-2xl font-bold text-red-600">
                                {{ $veryHighSummary['overdue'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Average Progress</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $veryHighSummary['average_progress'] }}%
                            </p>
                        </div>

                        <div class="col-span-2 border-t border-[#E5ECE7] pt-4 dark:border-[#35483E]">
                            <div class="h-2 overflow-hidden rounded-full bg-[#EDF2EF] dark:bg-[#35483E]">
                                <div class="h-full rounded-full bg-red-500 transition-all"
                                    style="width: {{ $veryHighSummary['average_progress'] }}%">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- High Risk --}}
                <div class="overflow-hidden rounded-2xl border border-orange-200 bg-white shadow-sm dark:border-orange-900/50 dark:bg-[#22332B]">
                    <div class="border-b border-orange-100 bg-orange-50/70 px-5 py-4 dark:border-orange-900/40 dark:bg-orange-950/20">
                        <div class="flex items-center justify-between">
                            <h3 class="font-bold text-orange-700 dark:text-orange-400">High</h3>
                            <span class="rounded-full bg-orange-100 px-3 py-1 text-xs font-semibold text-orange-700 dark:bg-orange-900/40 dark:text-orange-300">
                                High Risk
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-orange-600/80 dark:text-orange-300/70">
                            {{ $highSummary['total'] }} risk treatment plans
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-4 p-5">
                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Open</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $highSummary['not_started'] + $highSummary['in_progress'] + $highSummary['pending_verification'] + $highSummary['on_hold'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Complete</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $highSummary['complete'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Overdue</p>
                            <p class="mt-1 text-2xl font-bold text-red-600">
                                {{ $highSummary['overdue'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Average Progress</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $highSummary['average_progress'] }}%
                            </p>
                        </div>

                        <div class="col-span-2 border-t border-[#E5ECE7] pt-4 dark:border-[#35483E]">
                            <div class="h-2 overflow-hidden rounded-full bg-[#EDF2EF] dark:bg-[#35483E]">
                                <div class="h-full rounded-full bg-orange-500 transition-all"
                                    style="width: {{ $highSummary['average_progress'] }}%">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Medium Risk --}}
                <div class="overflow-hidden rounded-2xl border border-[#CDE5D5] bg-white shadow-sm dark:border-[#35483E] dark:bg-[#22332B]">
                    <div class="border-b border-[#DCE9E1] bg-[#F0F7F2] px-5 py-4 dark:border-[#35483E] dark:bg-[#263D32]">
                        <div class="flex items-center justify-between">
                            <h3 class="font-bold text-[#286B57] dark:text-[#A8D5BE]">Medium</h3>
                            <span class="rounded-full bg-[#DCEFE2] px-3 py-1 text-xs font-semibold text-[#286B57] dark:bg-[#365B47] dark:text-[#B9E4C9]">
                                Medium Risk
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#719080] dark:text-[#A4B5AB]">
                            {{ $mediumSummary['total'] }} risk treatment plans
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-4 p-5">
                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Open</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $mediumSummary['not_started'] + $mediumSummary['in_progress'] + $mediumSummary['pending_verification'] + $mediumSummary['on_hold'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Complete</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $mediumSummary['complete'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Overdue</p>
                            <p class="mt-1 text-2xl font-bold text-red-600">
                                {{ $mediumSummary['overdue'] }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-medium text-[#829188] dark:text-[#A4B5AB]">Average Progress</p>
                            <p class="mt-1 text-2xl font-bold text-[#286B57]">
                                {{ $mediumSummary['average_progress'] }}%
                            </p>
                        </div>

                        <div class="col-span-2 border-t border-[#E5ECE7] pt-4 dark:border-[#35483E]">
                            <div class="h-2 overflow-hidden rounded-full bg-[#EDF2EF] dark:bg-[#35483E]">
                                <div class="h-full rounded-full bg-[#39805B] transition-all"
                                    style="width: {{ $mediumSummary['average_progress'] }}%">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        {{-- Risk Register --}}
        <div class="overflow-hidden rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] shadow-sm dark:border-gray-700 dark:bg-[#17251D]">

            <div class="border-b border-[#C8DCCF] bg-[#F3F7F5] px-6 py-5 dark:border-gray-700 dark:bg-[#17251D]">
                <h2 class="text-lg font-bold">Risk Register</h2>
                <p class="mt-1 text-sm text-[#829188] dark:text-[#A4B5AB]">
                    View and manage all risk treatment activities.
                </p>
            </div>

            {{-- Search and Filters --}}
            <div class="grid grid-cols-1 gap-3 border-b border-[#E8EFEB] bg-[#F3F7F5] p-5 dark:border-[#35483E]
            dark:bg-[#17251D] md:grid-cols-2 xl:grid-cols-2">
                <input type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search risk ID or description..."
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm outline-none
                    focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] md:col-span-2" />

                <select wire:model.live="statusFilter"
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm dark:border-[#45594E] dark:bg-[#192820]">
                    <option value="">All Statuses</option>
                    <option value="not_started">Not Started</option>
                    <option value="in_progress">In Progress</option>
                    <option value="pending_verification">Pending Verification</option>
                    <option value="closed">Complete</option>
                    <option value="on_hold">On Hold</option>
                    <option value="overdue">Overdue</option>
                </select>

                <select wire:model.live="levelFilter"
                    class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm
                    dark:border-[#45594E] dark:bg-[#192820]">
                    <option value="">All Risk Levels</option>
                    <option value="very_high">Very High</option>
                    <option value="high">High</option>
                    <option value="medium">Medium</option>
                    <option value="low">Low</option>
                    <option value="very_low">Very Low</option>
                </select>
            </div>

            {{-- Table --}}
            <div class="overflow-x-auto">
                <table class="w-full min-w-[2600px] text-left text-sm">
                    <thead class="bg-[#286B57] text-center text-xs font-semibold uppercase text-white dark:bg-[#204D3D] dark:text-white">
                        <tr>
                            <th class="px-4 py-4 text-center">No.</th>
                            <th class="px-4 py-4 text-center">Risk ID</th>
                            <th class="px-4 py-4 text-center">Risk Level</th>
                            <th class="px-4 py-4 text-center">Treatment Activity</th>
                            <th class="px-4 py-4 text-center">Risk Owner (Person in Charge)</th>
                            <th class="px-4 py-4 text-center">Target Completion Date</th>
                            <th class="px-4 py-4 text-center">Progress (%)</th>
                            <th class="px-4 py-4 text-center">Implementation Status</th>
                            <th class="px-4 py-4 text-center">Issue Status</th>
                            <th class="px-4 py-4 text-center">Action / Resolution</th>
                            <th class="px-4 py-4 text-center">Revised Target Date</th>
                            <th class="px-4 py-4 text-center">Evidence / Reference</th>
                            <th class="px-4 py-4 text-center">Remarks / Follow-up</th>
                            <th class="px-4 py-4 text-center">Days Remaining</th>
                            <th class="px-4 py-4 text-center">Schedule Status</th>
                            <th class="px-4 py-4 text-center">Residual Risk</th>
                            <th class="px-4 py-4 text-center">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-[#E8EFEB] dark:divide-[#35483E]">
                        @forelse ($risks as $risk)
                            @php
                                $riskColors = [
                                    'very_low' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
                                    'low' => 'bg-lime-100 text-lime-700 dark:bg-lime-950 dark:text-lime-300',
                                    'medium' => 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
                                    'high' => 'bg-orange-100 text-orange-700 dark:bg-orange-950 dark:text-orange-300',
                                    'very_high' => 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
                                ];

                                $statusColors = [
                                    'not_started' => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                    'in_progress' => 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
                                    'pending_verification' => 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
                                    'closed' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
                                    'on_hold' => 'bg-orange-100 text-orange-700 dark:bg-orange-950 dark:text-orange-300',
                                ];

                                $effectiveDate = $risk->revised_target_date ?? $risk->target_date;

                                $daysRemaining = $effectiveDate
                                    ? (int) today()->diffInDays($effectiveDate, false)
                                    : null;

                                if ($risk->status === 'closed') {
                                    $scheduleStatus = 'Complete';
                                } elseif ($effectiveDate && $effectiveDate->lt(today())) {
                                    $scheduleStatus = 'Overdue';
                                } elseif ($effectiveDate) {
                                    $scheduleStatus = 'On Track';
                                } else {
                                    $scheduleStatus = '';
                                }

                                $progressDisplay = filled($risk->progress_remarks)
                                    ? $risk->progress_remarks
                                    : $risk->progress.'%';
                            @endphp

                            <tr class="bg-white transition hover:bg-[#F8FBF9] dark:bg-[#1D3025] dark:hover:bg-[#26382D]">

                                {{-- 1. No. --}}
                                <td class="px-4 py-4 text-center text-[#718178] dark:text-[#A4B5AB]">
                                    {{ $loop->iteration + ($risks->firstItem() - 1) }}
                                </td>

                                {{-- 2. Risk ID --}}
                                <td class="px-4 py-4 font-semibold text-center text-[#386B59] dark:text-[#B9E4C9]">
                                    {{ $risk->risk_id }}
                                </td>

                                {{-- 2. Risk Level --}}
                                <td class="px-4 py-4 text-center">
                                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $riskColors[$risk->risk_level] ?? '' }}">
                                        {{ ucwords(str_replace('_', ' ', $risk->risk_level)) }}
                                    </span>
                                </td>

                                {{-- 3. Treatment Activity --}}
                                <td class="max-w-sm px-4 py-4 whitespace-pre-line text-justify">
                                    {{ $risk->description }}
                                </td>

                                {{-- 4. Risk Owner --}}
                                <td class="px-4 py-4 text-center">
                                   {{ $risk->assignee?->name ?? $risk->risk_owner_name ?? '—' }}
                                </td>

                                {{-- 5. Target Completion Date --}}
                                <td class="px-4 py-4 whitespace-nowrap text-center text-[#718178] dark:text-[#A4B5AB]">
                                    {{ $risk->target_date?->format('d M Y') ?? '—' }}
                                </td>

                                {{-- 6. Progress (%) --}}
                                <td class="px-4 py-4 text-center">
                                    <div class="flex flex-col items-center gap-2">

                                        {{-- Circular Progress Indicator --}}
                                        <div class="relative h-12 w-12">
                                            <svg class="h-12 w-12 -rotate-90" viewBox="0 0 100 100">
                                                <circle
                                                    cx="50"
                                                    cy="50"
                                                    r="42"
                                                    fill="none"
                                                    stroke="#DCE7E0"
                                                    stroke-width="9"
                                                    class="dark:stroke-[#35483E]"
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
                                                    stroke-dashoffset="{{ 263.89 - (263.89 * $risk->progress / 100) }}"
                                                />
                                            </svg>

                                            <div class="absolute inset-0 flex items-center justify-center">
                                                <span class="text-xs font-bold text-[#386B59] dark:text-[#B9E4C9]">
                                                    {{ $risk->progress }}%
                                                </span>
                                            </div>
                                        </div>

                                        {{-- Editable Progress --}}
                                        <input
                                            type="number"
                                            wire:key="risk-progress-{{ $risk->id }}-{{ $risk->progress }}"
                                            min="0"
                                            max="100"
                                            step="1"
                                            value="{{ $risk->progress }}"
                                            wire:change="updateInlineProgress({{ $risk->id }}, $event.target.value)"
                                            class="w-16 rounded-lg border border-[#DCE7E0] bg-white px-2 py-1.5 text-center text-xs font-semibold text-[#386B59] outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#B9E4C9]"
                                        >

                                        <span class="text-[10px] text-[#829188]">Edit %</span>
                                    </div>
                                </td>

                                {{-- 7. Implementation Status --}}
                                <td class="px-4 py-4 text-center">
                                    @if (
                                        $risk->status !== 'closed' &&
                                        $effectiveDate &&
                                        $effectiveDate->lt(today())
                                    )
                                        <span class="inline-flex rounded-full bg-red-100 px-3 py-1.5 text-xs font-semibold text-red-700 dark:bg-red-950 dark:text-red-300">
                                            Overdue
                                        </span>
                                    @else
                                        <select
                                            wire:change="updateInlineStatus({{ $risk->id }}, $event.target.value)"
                                            class="w-44 rounded-lg border border-[#DCE7E0] bg-white px-3 py-2 text-xs font-semibold text-[#386B59] outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#B9E4C9]">
                                            <option value="not_started" @selected($risk->status === 'not_started')>Not Started</option>
                                            <option value="in_progress" @selected($risk->status === 'in_progress')>In Progress</option>
                                            <option value="pending_verification" @selected($risk->status === 'pending_verification')>Pending Verification</option>
                                            <option value="closed" @selected($risk->status === 'closed')>Complete</option>
                                            <option value="on_hold" @selected($risk->status === 'on_hold')>On Hold</option>
                                        </select>
                                    @endif
                                </td>

                                {{-- 8. Issue Status --}}
                                <td class="px-4 py-4 text-center">
                                    @if ($risk->issue_status)
                                        {{ ucwords(str_replace('_', ' ', $risk->issue_status)) }}
                                    @else
                                        —
                                    @endif
                                </td>

                                {{-- 9. Action / Resolution --}}
                                <td class="relative max-w-xs px-4 py-4 whitespace-pre-line text-center">
                                    @if ($risk->action_resolution)
                                        {{ $risk->action_resolution }}
                                    @else
                                        <span class="absolute inset-0 flex items-center justify-center">—</span>
                                    @endif
                                </td>

                                {{-- 10. Revised Target Date --}}
                                <td class="relative px-4 py-4 whitespace-nowrap text-center text-[#718178] dark:text-[#A4B5AB]">
                                    @if ($risk->revised_target_date)
                                        {{ $risk->revised_target_date->format('d M Y') }}
                                    @else
                                        <span class="absolute inset-0 flex items-center justify-center">—</span>
                                    @endif
                                </td>

                                {{-- 11. Evidence / Reference --}}
                                <td class="relative max-w-xs px-4 py-4 whitespace-pre-line text-center">
                                    @if ($risk->evidence_reference)
                                        {{ $risk->evidence_reference }}
                                    @else
                                        <span class="absolute inset-0 flex items-center justify-center">—</span>
                                    @endif
                                </td>

                                {{-- 12. Remarks / Follow-up --}}
                                <td class="relative max-w-xs px-4 py-4 whitespace-pre-line text-center">
                                    @if ($risk->remarks)
                                        {{ $risk->remarks }}
                                    @else
                                        <span class="absolute inset-0 flex items-center justify-center">—</span>
                                    @endif
                                </td>

                                {{-- 13. Days Remaining --}}
                                <td class="px-4 py-4 text-center">
                                    @if ($daysRemaining !== null)
                                        <span class="font-semibold {{ $daysRemaining < 0 ? 'text-red-600 dark:text-red-400' : ($daysRemaining === 0 ? 'text-amber-600 dark:text-amber-400' : 'text-[#386B59] dark:text-[#B9E4C9]') }}">
                                            {{ $daysRemaining }}
                                        </span>
                                    @else
                                        —
                                    @endif
                                </td>

                                {{-- 14. Schedule Status --}}
                                <td class="px-4 py-4 text-center">
                                    @if ($scheduleStatus)
                                        <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold
                                            {{ $scheduleStatus === 'Overdue'
                                                ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300'
                                                : ($scheduleStatus === 'On Track'
                                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                                                    : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300') }}">
                                            {{ $scheduleStatus }}
                                        </span>
                                    @else
                                        —
                                    @endif
                                </td>

                                {{-- 15. Residual Risk --}}
                                <td class="px-4 py-4 text-center">
                                    <select
                                        wire:key="residual-risk-{{ $risk->id }}-{{ $risk->residual_risk }}"
                                        wire:change="updateInlineResidualRisk({{ $risk->id }}, $event.target.value)"
                                        class="w-36 rounded-lg border border-[#DCE7E0] bg-white px-2 py-2 text-xs
                                        text-gray-700 focus:border-[#75A892] focus:outline-none
                                        dark:border-[#45594E] dark:bg-[#192820] dark:text-gray-200"
                                    >
                                        <option value="" disabled @selected(!$risk->residual_risk)>
                                            Select Risk
                                        </option>
                                        <option value="very_high" @selected($risk->residual_risk === 'very_high')>Very High</option>
                                        <option value="high" @selected($risk->residual_risk === 'high')>High</option>
                                        <option value="medium" @selected($risk->residual_risk === 'medium')>Medium</option>
                                        <option value="low" @selected($risk->residual_risk === 'low')>Low</option>
                                        <option value="very_low" @selected($risk->residual_risk === 'very_low')>Very Low</option>
                                    </select>
                                </td>

                                {{-- 16. Action --}}
                                <td class="px-4 py-4 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button"
                                            wire:click="openEditModal({{ $risk->id }})"
                                            class="rounded-lg border border-[#D5E3DC] bg-white px-3 py-2 text-xs font-semibold text-[#386B59] hover:bg-[#EDF5F0] dark:border-[#496353] dark:bg-[#24382D] dark:text-[#B9E4C9]">
                                            Edit
                                        </button>

                                        <button type="button"
                                            wire:click="deleteRisk({{ $risk->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="deleteRisk, deleteEvidence"
                                            wire:confirm="Are you sure you want to delete this risk treatment activity? Its evidence files and history will also be deleted."
                                            class="rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50 dark:border-red-900 dark:bg-[#2B2424] dark:text-red-300">
                                            Delete
                                        </button>
                                    </div>
                                </td>

                            </tr>
                        @empty
                            <tr>
                                <td colspan="17" class="px-6 py-16 text-center">
                                    <p class="text-sm font-semibold text-[#52665A] dark:text-[#C3D2C8]">
                                        No risk records found.
                                    </p>
                                    <p class="mt-1 text-xs text-[#829188] dark:text-[#A4B5AB]">
                                        Add a risk to start managing your risk treatment plan.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div> {{-- Close Risk Register container --}}

        {{-- Pagination --}}
        @if ($risks->hasPages())
            <div class="mt-5 flex items-center justify-between rounded-xl border border-[#DCE7E0] bg-white px-5 py-4 dark:border-[#45594E] dark:bg-[#22332B]">
                <p class="text-sm text-[#718178] dark:text-[#A4B5AB]">
                    Showing {{ $risks->firstItem() }} to {{ $risks->lastItem() }}
                    of {{ $risks->total() }} records
                </p>

                <div>
                    {{ $risks->links() }}
                </div>
            </div>
        @endif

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
                    <div id="create-rtp-form" class="max-h-[70vh] space-y-6 overflow-y-auto px-6 py-6">

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Risk Information</h3>

                            <div class="space-y-4">
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk ID *</label>
                                        <input
                                            type="text"
                                            wire:model="risk_id"
                                            placeholder="e.g. R-01"
                                            required
                                            class="{{ $fieldClass }}"
                                        />
                                        @error('risk_id')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk Level *</label>
                                        <select wire:model="risk_level" required class="{{ $fieldClass }}">
                                            <option value="">Select Risk Level</option>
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

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Residual Risk</label>
                                        <select wire:model="residual_risk" class="{{ $fieldClass }}">
                                            <option value="">Select Residual Risk</option>
                                            <option value="very_high">Very High</option>
                                            <option value="high">High</option>
                                            <option value="medium">Medium</option>
                                            <option value="low">Low</option>
                                            <option value="very_low">Very Low</option>
                                        </select>
                                        @error('residual_risk')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Treatment Activity *</label>
                                    <textarea wire:model="description" rows="4" required placeholder="Describe this specific treatment activity..." class="{{ $fieldClass }}"></textarea>
                                    @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="mb-2 block text-sm font-semibold">Risk Owner (Person in Charge) *</label>

                                    <input
                                        type="text"
                                        wire:model="risk_owner_name"
                                        list="risk-owner-options"
                                        required
                                        maxlength="255"
                                        placeholder="Search or enter a name"
                                        class="{{ $fieldClass }}"
                                    >

                                    <datalist id="risk-owner-options">
                                        @foreach ($staff as $person)
                                            <option value="{{ $person->name }}">
                                        @endforeach
                                    </datalist>

                                    @error('risk_owner_name')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                        <div>
                            <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Implementation Details</h3>

                            <div class="space-y-4">

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Target Completion Date *</label>
                                        <input type="date" wire:model="target_date" required class="{{ $fieldClass }}">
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
                                        <label class="mb-2 block text-sm font-semibold">Implementation Status *</label>
                                        <select wire:model="status" required class="{{ $fieldClass }}">
                                            <option value="">Select Implementation Status</option>
                                            <option value="not_started">Not Started</option>
                                            <option value="in_progress">In Progress</option>
                                            <option value="pending_verification">Pending Verification</option>
                                            <option value="closed">Closed</option>
                                            <option value="on_hold">On Hold</option>
                                        </select>
                                        @error('status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Progress (%) *</label>
                                        <input type="number" wire:model="progress" min="0" max="100" required class="{{ $fieldClass }}">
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
                                    <label class="mb-2 block text-sm font-semibold">Issue Status *</label>
                                    <select wire:model="issue_status" required class="{{ $fieldClass }}">
                                        <option value="">Select Issue Status</option>
                                        <option value="no_issue">No Issue</option>
                                        <option value="open">Open</option>
                                        <option value="resolved">Resolved</option>
                                    </select>
                                    @error('issue_status')
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @enderror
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
                                    <label class="mb-2 block text-sm font-semibold">Remarks / Follow-up</label>
                                    <textarea wire:model="remarks" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-[#E8EFEB] bg-[#FAFCFB] px-6 py-4 dark:border-[#35483E] dark:bg-[#1D2D24] sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeCreateModal"
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold transition-colors hover:bg-[#E8F1EC] hover:border-[#286B57] dark:hover:bg-[#30483B]">Cancel</button>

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
        ])
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->find($editingRiskId);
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
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk ID *</label>
                                        <input
                                            type="text"
                                            wire:model="risk_id"
                                            placeholder="e.g. R-01"
                                            required
                                            class="{{ $fieldClass }}"
                                        />
                                        @error('risk_id')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk Level *</label>
                                        <select wire:model="risk_level" required class="{{ $fieldClass }}">
                                            <option value="">Select Risk Level</option>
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

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Residual Risk</label>
                                        <select wire:model="residual_risk" class="{{ $fieldClass }}">
                                            <option value="">Select Residual Risk</option>
                                            <option value="very_high">Very High</option>
                                            <option value="high">High</option>
                                            <option value="medium">Medium</option>
                                            <option value="low">Low</option>
                                            <option value="very_low">Very Low</option>
                                        </select>
                                        @error('residual_risk')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Treatment Activity *</label>
                                        <textarea wire:model="description" rows="4" required class="{{ $fieldClass }}"></textarea>
                                        @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Risk Owner (Person in Charge) *</label>

                                        <input
                                            type="text"
                                            wire:model="risk_owner_name"
                                            list="edit-risk-owner-options"
                                            required
                                            maxlength="255"
                                            placeholder="Search or enter a name"
                                            class="{{ $fieldClass }}"
                                        >

                                        <datalist id="edit-risk-owner-options">
                                            @foreach ($staff as $person)
                                                <option value="{{ $person->name }}">
                                            @endforeach
                                        </datalist>

                                        @error('risk_owner_name')
                                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="border-t border-[#E8EFEB] dark:border-[#35483E]"></div>

                            <div>
                                <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-[#527565]">Implementation Details</h3>

                            <div class="space-y-4">

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Target Completion Date</label>
                                        <input type="date" wire:model="target_date" required class="{{ $fieldClass }}">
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
                                        <select wire:model="status" required class="{{ $fieldClass }}">
                                            <option value="">Select Implementation Status</option>
                                            <option value="not_started">Not Started</option>
                                            <option value="in_progress">In Progress</option>
                                            <option value="pending_verification">Pending Verification</option>
                                            <option value="closed">Complete</option>
                                            <option value="on_hold">On Hold</option>
                                        </select>
                                        @error('status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </div>

                                    <div>
                                        <label class="mb-2 block text-sm font-semibold">Progress (%)</label>
                                        <input type="number" wire:model="progress" min="0" max="100" required class="{{ $fieldClass }}">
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
                                    <select wire:model="issue_status" required class="{{ $fieldClass }}">
                                        <option value="">Select Issue Status</option>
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
                                                wire:loading.attr="disabled"
                                                wire:target="deleteRisk, deleteEvidence"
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
                                    <label class="mb-2 block text-sm font-semibold">Remarks / Follow-up</label>
                                    <textarea wire:model="remarks" rows="3" class="{{ $fieldClass }}"></textarea>
                                    @error('remarks') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>

                        {{-- Activity History --}}
                        <div
                            class="border-t border-[#E8EFEB] pt-6 dark:border-[#35483E]"
                            x-data="{ showAllHistory: false }">

                            <div class="mb-4 flex items-center justify-between">
                                <h3 class="text-sm font-bold uppercase tracking-wider text-[#527565]">
                                    Change Activity Log
                                </h3>

                                @if (($editingRisk?->activities?->count() ?? 0) > 1)
                                    <button
                                        type="button"
                                        @click="showAllHistory = !showAllHistory"
                                        class="text-xs font-semibold text-[#386B59] hover:underline dark:text-[#B9E4C9]">
                                        <span x-show="!showAllHistory">View History</span>
                                        <span x-show="showAllHistory">Show Latest Only</span>
                                    </button>
                                @endif
                            </div>

                            <div class="space-y-3">
                                @forelse (($editingRisk?->activities ?? collect())->sortByDesc('created_at')->values() as $index => $activity)

                                    <div
                                        x-show="showAllHistory || {{ $index }} === 0"
                                        class="rounded-xl border border-[#E1EBE5] bg-[#F8FAF9] p-4 dark:border-[#45594E] dark:bg-[#192820]">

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

                                        @if ($activity->old_values || $activity->new_values)
                                            <div class="mt-3 space-y-2">
                                                @foreach ($activity->new_values ?? [] as $field => $newValue)
                                                    @php
                                                        $oldValue = $activity->old_values[$field] ?? null;

                                                        $fieldLabel = ucwords(str_replace('_', ' ', $field));

                                                        $displayValue = function ($value) {
                                                            if (is_array($value)) {
                                                                return json_encode($value);
                                                            }

                                                            return match ($value) {
                                                                'not_started' => 'Not Started',
                                                                'in_progress' => 'In Progress',
                                                                'pending_verification' => 'Pending Verification',
                                                                'closed' => 'Complete',
                                                                'on_hold' => 'On Hold',
                                                                default => $value === null ? 'Empty' : (string) $value,
                                                            };
                                                        };
                                                    @endphp

                                                    @if ($oldValue != $newValue)
                                                        <div class="rounded-lg bg-white px-3 py-2 text-xs dark:bg-[#22332B]">
                                                            <p class="font-semibold text-[#52665A] dark:text-[#C3D2C8]">
                                                                {{ $fieldLabel }}
                                                            </p>

                                                            <p class="mt-1 text-[#829188]">
                                                                {{ $displayValue($oldValue) }}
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
                                                                    {{ $displayValue($newValue) }}
                                                                </span>
                                                            </p>
                                                        </div>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif

                                        <p class="mt-3 text-xs text-[#829188]">
                                            By: {{ $activity->user_name ?? $activity->user?->name ?? 'System' }}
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
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold transition-colors hover:bg-[#E8F1EC] hover:border-[#286B57] dark:hover:bg-[#30483B]">Cancel</button>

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

        {{-- Import Excel Modal --}}
        @if ($showImport)
            <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-[#17231E]/55 p-4 backdrop-blur-sm"
                wire:click.self="cancelImport"
                x-data
                @keydown.escape.window="$wire.cancelImport()">

                <div class="my-8 w-full max-w-5xl overflow-hidden rounded-2xl border border-[#E1EBE5] bg-white shadow-2xl dark:border-[#45594E] dark:bg-[#22332B]">

                    {{-- Header --}}
                    <div class="border-b border-[#C8DCCF] bg-[#F3F7F5] px-6 py-5 dark:border-gray-700 dark:bg-[#17251D]">
                        <h2 class="text-xl font-bold">Import Risk Treatment Plan</h2>
                        <p class="mt-1 text-sm text-[#789087]">
                            Upload an RTP Excel file, review the records, then confirm the import.
                        </p>
                    </div>

                    <div class="space-y-5 p-6">

                        {{-- File Upload --}}
                        <div>
                            <label class="mb-2 block text-sm font-semibold">
                                Select Excel File
                            </label>

                            <input type="file"
                                wire:model="importFile"
                                accept=".xlsx,.xls"
                                class="w-full rounded-xl border border-[#DCE7E0] bg-white px-4 py-3 text-sm dark:border-[#45594E] dark:bg-[#192820]">

                            <p class="mt-2 text-xs text-[#789087]">
                                Accepted formats: XLSX and XLS. Maximum file size: 10 MB.
                                Use the exported RTP Excel file as your template.
                            </p>

                            @error('importFile')
                                <p class="mt-2 text-xs text-red-600">{{ $message }}</p>
                            @enderror

                            <div wire:loading wire:target="importFile" class="mt-2 text-sm text-[#286B57]">
                                Uploading file...
                            </div>
                        </div>

                        {{-- Preview Button --}}
                        <div>
                            <button type="button"
                                wire:click="previewImport"
                                wire:loading.attr="disabled"
                                wire:target="previewImport"
                                @disabled(!$importFile)
                                class="rounded-xl bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#205744] disabled:cursor-not-allowed disabled:opacity-50">
                                <span wire:loading.remove wire:target="previewImport">Preview Excel</span>
                                <span wire:loading wire:target="previewImport">Checking Excel...</span>
                            </button>
                        </div>

                        {{-- Import Errors --}}
                        @if (!empty($importErrors))
                            <div class="max-h-48 overflow-y-auto rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
                                <h3 class="text-sm font-bold text-red-700 dark:text-red-300">
                                    Import Issues Found
                                </h3>

                                <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-red-600 dark:text-red-300">
                                    @foreach ($importErrors as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>

                                <p class="mt-3 text-xs font-semibold text-red-700 dark:text-red-300">
                                    Please fix all issues before importing. No records will be saved while errors remain.
                                </p>
                            </div>
                        @endif

                        {{-- Preview Results --}}
                        @if ($importPreviewReady)
                            <div class="space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="font-bold">Import Preview</h3>

                                    <p class="text-sm text-[#52665A] dark:text-[#C3D2C8]">
                                        {{ collect($importPreview)->where('valid', true)->where('duplicate', false)->count() }}
                                        valid /
                                        {{ collect($importPreview)->where('duplicate', true)->count() }}
                                        duplicates skipped /
                                        {{ count($importPreview) }} total rows
                                    </p>
                                </div>

                                <div class="max-h-80 overflow-auto rounded-xl border border-[#DCE7E0] dark:border-[#45594E]">
                                    <table class="w-full min-w-[750px] text-left text-sm">
                                        <thead class="sticky top-0 bg-[#F3F7F5] text-xs dark:bg-[#192820]">
                                            <tr>
                                                <th class="px-3 py-3">Excel Row</th>
                                                <th class="px-3 py-3">Risk ID</th>
                                                <th class="px-3 py-3">Treatment Activity</th>
                                                <th class="px-3 py-3">Risk Level</th>
                                                <th class="px-3 py-3">Risk Owner</th>
                                                <th class="px-3 py-3">Validation</th>
                                            </tr>
                                        </thead>

                                        <tbody class="divide-y divide-[#E8EFEB] dark:divide-[#35483E]">
                                            @foreach ($importPreview as $row)
                                                <tr>
                                                    <td class="px-3 py-3">{{ $row['excel_row'] }}</td>
                                                    <td class="px-3 py-3 font-semibold">{{ $row['risk_id'] }}</td>
                                                    <td class="px-3 py-3">{{ $row['description'] }}</td>
                                                    <td class="px-3 py-3">
                                                        {{ ucwords(str_replace('_', ' ', $row['risk_level'])) }}
                                                    </td>
                                                    <td class="px-3 py-3">
                                                        {{ $row['owner_name'] ?: 'Unassigned' }}
                                                    </td>
                                                    <td class="px-3 py-3">
                                                        @if ($row['duplicate'])
                                                            <span class="font-semibold text-amber-600">Duplicate – Skip</span>
                                                        @elseif ($row['valid'])
                                                            <span class="font-semibold text-[#286B57]">Valid</span>
                                                        @else
                                                            <span class="font-semibold text-red-600">Has Errors</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif

                        <div class="rounded-xl bg-[#F3F7F5] p-4 text-sm text-[#52665A] dark:bg-[#192820] dark:text-[#C3D2C8]">
                            <p class="font-semibold">Important</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                <li>Import creates new records only.</li>
                                <li>Existing records will not be updated.</li>
                                <li>All rows must pass validation before anything is saved.</li>
                                <li>Risk Owners must match users in your company.</li>
                            </ul>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div class="flex flex-col-reverse gap-3 border-t border-[#E8EFEB] bg-[#FAFCFB] px-6 py-4 dark:border-[#35483E] dark:bg-[#1D2D24] sm:flex-row sm:justify-end">
                        <button type="button"
                            wire:click="cancelImport"
                            class="rounded-xl border border-[#DCE7E0] px-5 py-2.5 text-sm font-semibold transition-colors hover:bg-[#E8F1EC] hover:border-[#286B57] dark:hover:bg-[#30483B]">
                            Cancel
                        </button>

                        <button type="button"
                            wire:click="confirmImport"
                            wire:loading.attr="disabled"
                            wire:target="confirmImport"
                            @disabled(!$importPreviewReady || count($importErrors) > 0)
                            class="rounded-xl bg-[#286B57] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#205744] disabled:cursor-not-allowed disabled:opacity-50">
                            <span wire:loading.remove wire:target="confirmImport">Confirm Import</span>
                            <span wire:loading wire:target="confirmImport">Importing...</span>
                        </button>
                    </div>
                </div>
            </div>
    @endif
    </div> {{-- Close mx-auto container --}}
</div> {{-- Close main page container --}}
