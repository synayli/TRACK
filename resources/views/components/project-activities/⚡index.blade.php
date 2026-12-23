<?php
use App\Models\ProjectActivity;
use App\Models\ProjectActivityActivity;
use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use PhpOffice\PhpWord\IOFactory;

new class extends Component
{
    use WithFileUploads;

    // Search and filters
    public string $search = '';
    public string $statusFilter = 'all';

    // Word import
    public $wordImportFile;
    public array $wordImportPreview = [];
    public bool $showWordImportPreview = false;

    // Form visibility
    public bool $showForm = false;
    public $editingActivityId = null;

    // Phase editing
    public bool $showPhaseForm = false;
    public $editingPhaseId = null;
    public string $phaseName = '';
    public string $phaseScheduleNo = '';

    // Row details
    public string $rowType = 'activity';
    public $parentId = '';
    public $scheduleNo = '';
    public $name = '';

    // Activity details
    public $expectedParticipants = '';
    public $durationDays = '';
    public $actualStartDate = '';
    public $actualEndDate = '';
    public $progress = 0;
    public $status = '';

    // Phase and activity ordering
    public $sortOrder = 0;

    // Expanded Project Activity phases
    public array $expandedPhases = [];
    public ?int $selectedCompanyId = null;
    public ?int $selectedYearId = null;

    public function mount(): void
    {
        $user = Auth::user();

        $this->selectedCompanyId = (int) session(
            'implementation_company_id',
            $user->company_id
        );

        $this->selectedYearId = session('implementation_year_id');

        $this->refreshExpandedPhases();
    }

    #[\Livewire\Attributes\On('implementation-context-changed')]
    public function refreshImplementationContext(): void
    {
        $this->selectedCompanyId = (int) session('implementation_company_id');
        $this->selectedYearId = session('implementation_year_id');

        $this->refreshExpandedPhases();
    }

    private function companyId(): int
    {
        $user = Auth::user();

        if (! $user->isSuperAdmin()) {
            return (int) $user->company_id;
        }

        $companyId = Company::whereKey($this->selectedCompanyId)->value('id');

        return $companyId ? (int) $companyId : (int) $user->company_id;
    }

    private function implementationYearId(): int
    {
        $year = \App\Models\ImplementationYear::where('company_id', $this->companyId())
            ->findOrFail($this->selectedYearId);

        return (int) $year->id;
    }

    private function refreshExpandedPhases(): void
    {
        $this->expandedPhases = ProjectActivity::query()
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'phase')
            ->whereHas('children', function ($query) {
                $query->where('company_id', $this->companyId())
                    ->where('implementation_year_id', $this->implementationYearId());
            })
            ->pluck('id')
            ->toArray();
    }

    public function togglePhase(int $phaseId): void
    {
        if (in_array($phaseId, $this->expandedPhases)) {
            $this->expandedPhases = array_values(
                array_diff($this->expandedPhases, [$phaseId])
            );
        } else {
            $this->expandedPhases[] = $phaseId;
        }
    }

    // Reset pagination when filters change
    public function updatedSearch(): void
    {

    }

    public function updatedStatusFilter(): void
    {

    }

    public function updatedStatus(): void
    {
        if ($this->status === 'completed') {
            $this->progress = 100;
        }
    }

    public function updatedProgress($value): void
    {
        if ((float) $value >= 100) {
            $this->status = 'completed';
        }
    }

    public function checkProgress($value): void
    {
        $this->progress = (int) $value;

        if ((int) $value >= 100) {
            $this->status = 'completed';
        }
    }

    // Automatically calculate the end date when the start date changes.
    public function updatedActualStartDate(): void
    {
        $this->calculateActualEndDate();
    }

    // Automatically recalculate the end date when the duration changes.
    public function updatedDurationDays(): void
    {
        $this->calculateActualEndDate();
    }

    // Calculate the actual end date based on the start date and duration.
    // The start date counts as Day 1, so subtract 1 day from the duration.
    private function calculateActualEndDate(): void
    {
        if ($this->actualStartDate && $this->durationDays && $this->durationDays > 0) {
            $days = (int) ceil((float) $this->durationDays);

            $endDate = \Carbon\Carbon::parse($this->actualStartDate);

            // Count working days only (Monday to Friday).
            while ($days > 1) {
                $endDate->addDay();

                if ($endDate->isWeekday()) {
                    $days--;
                }
            }

            $this->actualEndDate = $endDate->format('Y-m-d');
        } else {
            $this->actualEndDate = '';
        }
    }

    // Close the form
    public function closeForm(): void
    {
        $this->resetValidation();

        $this->showForm = false;
        $this->editingActivityId = null;

        $this->reset([
            'rowType',
            'parentId',
            'scheduleNo',
            'name',
            'expectedParticipants',
            'durationDays',
            'actualStartDate',
            'actualEndDate',
            'sortOrder',
        ]);

        $this->progress = 0;
        $this->status = '';
    }

    // Open a fresh form
    public function openForm(string $rowType = 'activity', ?int $parentId = null): void
    {
        $this->resetValidation();

        $this->reset([
            'editingActivityId',
            'scheduleNo',
            'name',
            'expectedParticipants',
            'durationDays',
            'actualStartDate',
            'actualEndDate',
            'sortOrder',
        ]);

        $this->rowType = 'activity';
        $this->parentId = $parentId ?? '';
        $this->progress = 0;
        $this->status = '';

        $this->showForm = true;
    }

    public function updatedWordImportFile(): void
    {
        if ($this->wordImportFile) {
            $this->previewWordSchedule();
        }
    }
    // Preview activities from a Word document
    public function previewWordSchedule(): void
    {
        $this->resetValidation();

        $this->validate([
            'wordImportFile' => 'required|file|mimes:docx|max:10240',
        ]);
        $companyId = $this->companyId();
        $yearId = $this->implementationYearId();

        $phases = ProjectActivity::where('company_id', $companyId)
            ->where('implementation_year_id', $yearId)
            ->where('row_type', 'phase')
            ->get()
            ->keyBy(fn ($phase) => strtoupper(trim($phase->name)));

        $wordPath = $this->wordImportFile->getRealPath();
        $zip = new \ZipArchive();
        if ($zip->open($wordPath) === true) {
            $invalidXml = [];
            foreach (range(0, $zip->numFiles - 1) as $i) {
                $fileName = $zip->getNameIndex($i);
                if (!preg_match('/\.(xml|rels)$/i', $fileName)) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content === false) {
                    continue;
                }
                libxml_use_internal_errors(true);
                $xml = new \DOMDocument();
                if (!$xml->loadXML($content)) {
                    $errors = libxml_get_errors();
                    $invalidXml[] = $fileName . ': ' .
                        ($errors[0]->message ?? 'Invalid XML');
                }
                libxml_clear_errors();
            }
            $zip->close();
            libxml_use_internal_errors(false);
            if (!empty($invalidXml)) {
                throw new \RuntimeException(
                    'Invalid Word XML: ' . implode(' | ', $invalidXml)
                );
            }
        }
        $document = IOFactory::load($wordPath);
        $existingKeys = ProjectActivity::where('company_id', $companyId)
            ->where('implementation_year_id', $yearId)
            ->where('row_type', 'activity')
            ->get()
            ->mapWithKeys(fn ($activity) => [
                $activity->parent_id . '|' . mb_strtolower(
                    preg_replace('/\s+/', ' ', trim($activity->name))
                ) => true,
            ])
            ->all();

        $seenKeys = [];
        $preview = [];
        $currentPhase = null;

        $parseDate = function ($value) {
            if ($value === '') {
                return null;
            }

            foreach (['d/m/y', 'd/m/Y', 'Y-m-d'] as $format) {
                try {
                    $date = \Carbon\Carbon::createFromFormat('!' . $format, $value);
                    $errors = \DateTime::getLastErrors();

                    if ($date && (
                        $errors === false ||
                        ($errors['warning_count'] === 0 && $errors['error_count'] === 0)
                    )) {
                        return $date->format('Y-m-d');
                    }
                } catch (\Throwable $e) {
                    // Try the next date format.
                }
            }

            throw new \RuntimeException("Invalid date in Word document: {$value}");
        };

        foreach ($document->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if (!$element instanceof \PhpOffice\PhpWord\Element\Table) {
                    continue;
                }

                foreach ($element->getRows() as $row) {
                    $cells = [];

                    foreach ($row->getCells() as $cell) {
                        $text = '';

                        foreach ($cell->getElements() as $cellElement) {
                            if (method_exists($cellElement, 'getText')) {
                                $text .= $cellElement->getText();
                            }
                        }

                        $cells[] = trim(html_entity_decode(
                            strip_tags($text),
                            ENT_QUOTES | ENT_HTML5,
                            'UTF-8'
                        ));
                    }

                    if (empty(array_filter($cells))) {
                        continue;
                    }
                    $firstCell = trim($cells[0] ?? '');
                    $secondCell = trim($cells[1] ?? '');
                    // Identify phase heading.
                    $phaseName = $secondCell;
                    if ($phaseName === '' && $firstCell !== '') {
                        $firstCellUpper = strtoupper(trim($firstCell));
                        foreach ($phases as $phase) {
                            $name = strtoupper(trim($phase->name));
                            if (
                                $name !== '' &&
                                str_ends_with($firstCellUpper, $name)
                            ) {
                                $phaseName = $phase->name;
                                break;
                            }
                        }
                    }
                    if ($phaseName !== '') {
                        $matchedPhase = $phases->get(strtoupper(trim($phaseName)));
                        if ($matchedPhase) {
                            $currentPhase = $matchedPhase;
                            continue;
                        }
                    }
                    if (!$currentPhase || $secondCell === '') {
                        continue;
                    }

                    $durationText = trim($cells[3] ?? '');
                    preg_match('/\d+(?:\.\d+)?/', $durationText, $durationMatch);

                    $duration = isset($durationMatch[0])
                        ? (float) $durationMatch[0]
                        : null;
                    $statusText = strtolower(trim($cells[7] ?? ''));
                    $status = match ($statusText) {
                        'completed' => 'completed',
                        'plan', 'schedule', 'scheduled' => 'plan',
                        default => 'plan',
                    };

                    $nameKey = mb_strtolower(
                        preg_replace('/\s+/', ' ', trim($secondCell))
                    );

                    $duplicateKey = $currentPhase->id . '|' . $nameKey;

                    $isDuplicate = isset($existingKeys[$duplicateKey])
                        || isset($seenKeys[$duplicateKey]);

                    $seenKeys[$duplicateKey] = true;

                    $preview[] = [
                        'phase_id' => $currentPhase->id,
                        'phase_name' => $currentPhase->name,
                        'schedule_no' => $firstCell ?: null,
                        'name' => $secondCell,
                        'expected_participants' => trim($cells[2] ?? ''),
                        'duration_days' => $duration,
                        'actual_start_date' => $parseDate(trim($cells[4] ?? '')),
                        'actual_end_date' => $parseDate(trim($cells[5] ?? '')),
                        'status' => $status,
                        'progress' => $status === 'completed' ? 100 : 0,
                        'duplicate' => $isDuplicate,
                    ];
                }
            }
        }

        if (empty($preview)) {
            $this->addError('wordImportFile', 'No activities were found in this Word document.');
            return;
        }

        $this->wordImportPreview = $preview;
        $this->showWordImportPreview = true;
    }

    // Confirm and import new activities
    public function confirmWordImport(): void
    {
        if (empty($this->wordImportPreview)) {
            return;
        }
        $companyId = $this->companyId();
        $yearId = $this->implementationYearId();
        $userId = Auth::id();
        $imported = 0;
        $skipped = 0;
        DB::transaction(function () use (
            $companyId,
            $yearId,
            $userId,
            &$imported,
            &$skipped
        ) {
            $existingKeys = ProjectActivity::where('company_id', $companyId)
                ->where('row_type', 'activity')
                ->where('implementation_year_id', $yearId)
                ->get()
                ->mapWithKeys(fn ($activity) => [
                    $activity->parent_id . '|' . mb_strtolower(
                        preg_replace('/\s+/', ' ', trim($activity->name))
                    ) => true,
                ])
                ->all();

            $sortOrders = ProjectActivity::where('company_id', $companyId)
                ->where('row_type', 'activity')
                ->where('implementation_year_id', $yearId)
                ->selectRaw('parent_id, MAX(sort_order) as max_sort_order')
                ->groupBy('parent_id')
                ->pluck('max_sort_order', 'parent_id')
                ->all();

            foreach ($this->wordImportPreview as $item) {
                $nameKey = mb_strtolower(
                    preg_replace('/\s+/', ' ', trim($item['name']))
                );

                $duplicateKey = $item['phase_id'] . '|' . $nameKey;

                if (isset($existingKeys[$duplicateKey])) {
                    $skipped++;
                    continue;
                }

                $sortOrders[$item['phase_id']] =
                    ($sortOrders[$item['phase_id']] ?? -1) + 1;

                $activity = ProjectActivity::create([
                    'company_id' => $companyId,
                    'implementation_year_id' => $yearId,
                    'row_type' => 'activity',
                    'parent_id' => $item['phase_id'],
                    'schedule_no' => $item['schedule_no'],
                    'sort_order' => $sortOrders[$item['phase_id']],
                    'name' => $item['name'],
                    'expected_participants' => $item['expected_participants'] ?: null,
                    'duration_days' => $item['duration_days'],
                    'actual_start_date' => $item['actual_start_date'],
                    'actual_end_date' => $item['actual_end_date'],
                    'progress' => $item['progress'],
                    'status' => $item['status'],
                ]);

                ProjectActivityActivity::create([
                    'project_activity_id' => $activity->id,
                    'user_id' => $userId,
                    'activity_type' => 'created',
                    'description' => 'Activity imported from MTDC Word schedule.',
                ]);

                $existingKeys[$duplicateKey] = true;
                $imported++;
            }
        });

        $this->reset([
            'wordImportFile',
            'wordImportPreview',
            'showWordImportPreview',
        ]);

        session()->flash(
            'success',
            "{$imported} activities imported. {$skipped} duplicates skipped."
        );
    }

    // Save a new phase or activity
    public function saveActivity(): void
    {
        $this->resetValidation();

        $validated = $this->validate([
            'parentId' => 'required|integer',
            'scheduleNo' => 'nullable|string|max:50',
            'name' => 'required|string|max:255',
            'expectedParticipants' => 'required|string',
            'durationDays' => 'required|numeric|min:0.5|max:9999.9',
            'actualStartDate' => 'required|date',
            'actualEndDate' => 'nullable|date|after_or_equal:actualStartDate',
            'progress' => 'required|integer|min:0|max:100',
            'status' => 'required|in:plan,in_progress,completed',
        ]);
        $companyId = $this->companyId();
        $yearId = $this->implementationYearId();


        // Confirm the selected phase belongs to this company.
        $parent = ProjectActivity::where('company_id', $companyId)
            ->where('implementation_year_id', $yearId)
            ->where('row_type', 'phase')
            ->find($validated['parentId']);

        if (!$parent) {
            $this->addError('parentId', 'Please select a valid phase.');
            return;
        }

        DB::transaction(function () use ($validated, $companyId, $yearId) {
            $lastOrder = ProjectActivity::where('company_id', $companyId)
                ->where('implementation_year_id', $yearId)
                ->where('row_type', 'activity')
                ->where('parent_id', $validated['parentId'])
                ->max('sort_order');

            $activity = ProjectActivity::create([
                'company_id' => $companyId,
                'implementation_year_id' => $yearId,
                'row_type' => 'activity',
                'parent_id' => $validated['parentId'],
                'schedule_no' => $validated['scheduleNo'] ?: null,
                'sort_order' => ($lastOrder ?? -1) + 1,
                'name' => $validated['name'],
                'expected_participants' => $validated['expectedParticipants'] ?: null,
                'duration_days' => $validated['durationDays'] ?: null,
                'actual_start_date' => $validated['actualStartDate'] ?: null,
                'actual_end_date' => $validated['actualEndDate'] ?: null,
                'progress' => $validated['status'] === 'completed' ? 100 : $validated['progress'],
                'status' => $validated['status'],
            ]);

            ProjectActivityActivity::create([
                'project_activity_id' => $activity->id,
                'user_id' => Auth::id(),
                'activity_type' => 'created',
                'description' => 'Activity created.',
            ]);
        });

        $this->closeForm();

        session()->flash('success', 'Activity created successfully.');
    }

    // Update an existing phase or activity
    public function updateActivity(): void
    {
        $this->resetValidation();
        $activity = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($this->editingActivityId);

        if ($activity->row_type !== 'activity') {
            abort(403, 'Phases cannot be edited.');
        }

        $validated = $this->validate([
            'scheduleNo' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'expectedParticipants' => 'required|string',
            'durationDays' => 'required|numeric|min:0.5|max:9999.9',
            'actualStartDate' => 'required|date',
            'actualEndDate' => 'nullable|date|after_or_equal:actualStartDate',
            'progress' => 'required|integer|min:0|max:100',
            'status' => 'required|in:plan,in_progress,completed',
        ]);

        DB::transaction(function () use ($activity, $validated) {
            $oldValues = $activity->only([
                'parent_id',
                'schedule_no',
                'name',
                'expected_participants',
                'duration_days',
                'actual_start_date',
                'actual_end_date',
                'progress',
                'status',
            ]);

            $activity->update([
                'schedule_no' => $validated['scheduleNo'] ?: null,
                'name' => $validated['name'],
                'expected_participants' => $validated['expectedParticipants'] ?: null,
                'duration_days' => $validated['durationDays'] ?: null,
                'actual_start_date' => $validated['actualStartDate'] ?: null,
                'actual_end_date' => $validated['actualEndDate'] ?: null,
                'progress' => $validated['status'] === 'completed' ? 100 : $validated['progress'],
                'status' => $validated['status'],
            ]);

            ProjectActivityActivity::create([
                'project_activity_id' => $activity->id,
                'user_id' => Auth::id(),
                'activity_type' => 'updated',
                'description' => ucfirst($activity->row_type) . ' updated.',
                'changes' => [
                    'before' => $oldValues,
                    'after' => $activity->only(array_keys($oldValues)),
                ],
            ]);
        });
        $this->closeForm();
        session()->flash('success', 'Activity updated successfully.');
    }
    // Open the phase creation form
    public function addPhase(): void
    {
        $this->resetValidation();
        $this->editingPhaseId = null;
        $this->phaseName = '';
        $this->phaseScheduleNo = '';
        $this->showPhaseForm = true;
    }
    // Save a new phase
    public function savePhase(): void
    {
        $this->resetValidation();
        $validated = $this->validate([
            'phaseName' => 'required|string|max:255',
            'phaseScheduleNo' => 'nullable|string|max:50',
        ]);
        $companyId = $this->companyId();
        $yearId = $this->implementationYearId();

        DB::transaction(function () use ($validated, $companyId, $yearId) {
            $lastOrder = ProjectActivity::where('company_id', $companyId)
                ->where('implementation_year_id', $yearId)
                ->where('row_type', 'phase')
                ->max('sort_order');

            $phase = ProjectActivity::create([
                'company_id' => $companyId,
                'implementation_year_id' => $yearId,
                'row_type' => 'phase',
                'parent_id' => null,
                'schedule_no' => $validated['phaseScheduleNo'] ?: null,
                'sort_order' => ($lastOrder ?? -1) + 1,
                'name' => $validated['phaseName'],
            ]);
            ProjectActivityActivity::create([
                'project_activity_id' => $phase->id,
                'user_id' => Auth::id(),
                'activity_type' => 'created',
                'description' => 'Phase created.',
            ]);
        });
        $this->showPhaseForm = false;
        session()->flash('success', 'Phase created successfully.');
    }
    // Open the phase editing form
    public function editPhase(int $id): void
    {
        $phase = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'phase')
            ->findOrFail($id);
        $this->resetValidation();
        $this->editingPhaseId = $phase->id;
        $this->phaseName = $phase->name;
        $this->phaseScheduleNo = $phase->schedule_no ?? '';

        $this->showPhaseForm = true;
    }

    // Save phase changes
    public function updatePhase(): void
    {
        $this->resetValidation();
        $phase = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'phase')
            ->findOrFail($this->editingPhaseId);
        $validated = $this->validate([
            'phaseName' => 'required|string|max:255',
            'phaseScheduleNo' => 'nullable|string|max:50',
        ]);

        $oldValues = $phase->only(['name', 'schedule_no']);

        DB::transaction(function () use ($phase, $validated, $oldValues) {
            $phase->update([
                'name' => $validated['phaseName'],
                'schedule_no' => $validated['phaseScheduleNo'] ?: null,
            ]);

            ProjectActivityActivity::create([
                'project_activity_id' => $phase->id,
                'user_id' => Auth::id(),
                'activity_type' => 'updated',
                'description' => 'Phase updated.',
                'changes' => [
                    'before' => $oldValues,
                    'after' => $phase->only(['name', 'schedule_no']),
                ],
            ]);
        });

        $this->showPhaseForm = false;
        $this->editingPhaseId = null;

        session()->flash('success', 'Phase updated successfully.');
    }

    // Update progress directly from the table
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
        $activity = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'activity')
            ->findOrFail($id);
        $oldValues = [
            'progress' => (int) $activity->progress,
            'status' => $activity->status,
        ];

        $newValue = (int) $value;
        $newStatus = $newValue === 100 ? 'completed' : $activity->status;

        if (
            $oldValues['progress'] === $newValue &&
            $oldValues['status'] === $newStatus
        ) {
            return;
        }

        DB::transaction(function () use ($activity, $oldValues, $newValue, $newStatus) {
            $activity->update([
                'progress' => $newValue,
                'status' => $newStatus,
            ]);

            ProjectActivityActivity::create([
                'project_activity_id' => $activity->id,
                'user_id' => Auth::id(),
                'activity_type' => 'updated',
                'description' => 'Progress and status updated.',
                'changes' => [
                    'before' => $oldValues,
                    'after' => [
                        'progress' => $newValue,
                        'status' => $newStatus,
                    ],
                ],
            ]);
        });

        session()->flash('success', 'Progress updated.');
    }

    // Update status directly from the table
    public function updateInlineStatus(int $id, string $value): void
    {
        if (!in_array($value, ['plan', 'in_progress', 'completed'], true)) {
            abort(422, 'Invalid activity status.');
        }
        $activity = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'activity')
            ->findOrFail($id);

        $oldValues = [
            'status' => $activity->status,
            'progress' => (int) $activity->progress,
        ];

        $newProgress = match ($value) {
            'completed' => 100,
            'plan' => 0,
            'in_progress' => (int) $activity->progress === 100
                ? 1
                : (int) $activity->progress,
        };

        if (
            $activity->status === $value &&
            (int) $activity->progress === $newProgress
        ) {
            return;
        }

        DB::transaction(function () use ($activity, $value, $newProgress, $oldValues) {
            $activity->update([
                'status' => $value,
                'progress' => $newProgress,
            ]);

            ProjectActivityActivity::create([
                'project_activity_id' => $activity->id,
                'user_id' => Auth::id(),
                'activity_type' => 'updated',
                'description' => 'Status updated.',
                'changes' => [
                    'before' => $oldValues,
                    'after' => [
                        'status' => $value,
                        'progress' => $newProgress,
                    ],
                ],
            ]);
        });

        session()->flash('success', 'Status updated.');
    }

    // Load an existing phase or activity for editing
    public function editActivity(int $id): void
    {
        $activity = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->findOrFail($id);
        if ($activity->row_type !== 'activity') {
            abort(403, 'Phases cannot be edited.');
        }
        $this->resetValidation();
        $this->editingActivityId = $activity->id;
        $this->rowType = 'activity';
        $this->parentId = $activity->parent_id ?? '';
        $this->scheduleNo = $activity->schedule_no
            ?: (chr(97 + ProjectActivity::where('company_id', $this->companyId())
                ->where('implementation_year_id', $this->implementationYearId())
                ->where('parent_id', $activity->parent_id)
                ->where('row_type', 'activity')
                ->where(function ($query) use ($activity) {
                    $query->where('sort_order', '<', $activity->sort_order)
                        ->orWhere(function ($q) use ($activity) {
                            $q->where('sort_order', $activity->sort_order)
                                ->where('id', '<=', $activity->id);
                        });
                })
                ->count() - 1) . '.');
        $this->name = $activity->name;
        $this->expectedParticipants = $activity->expected_participants ?? '';
        $this->durationDays = $activity->duration_days ?? '';
        $this->actualStartDate = $activity->actual_start_date?->format('Y-m-d') ?? '';
        $this->actualEndDate = $activity->actual_end_date?->format('Y-m-d') ?? '';

        $this->progress = $activity->progress ?? 0;
        $this->status = $activity->status;

        $this->sortOrder = $activity->sort_order ?? 0;

        $this->showForm = true;
    }

    // Delete a phase and all its related records
    public function deletePhase(int $id): void
    {
        $phase = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'phase')
            ->with(['children' => function ($query) {
                $query->where('company_id', $this->companyId())
                    ->where('implementation_year_id', $this->implementationYearId());
            }])
            ->findOrFail($id);

        DB::transaction(function () use ($phase) {
            foreach ($phase->children as $activity) {
                $activity->activities()->delete();
                $activity->assignees()->delete();

                foreach ($activity->evidences as $evidence) {
                    Storage::disk('local')->delete($evidence->file_path);
                    $evidence->delete();
                }

                $activity->delete();
            }

            // Delete the phase history and the phase itself.
            $phase->activities()->delete();
            $phase->delete();
        });

        $this->expandedPhases = array_values(
            array_diff($this->expandedPhases, [$id])
        );

        if ($this->editingPhaseId === $id) {
            $this->showPhaseForm = false;
            $this->editingPhaseId = null;
        }

        session()->flash('success', 'Phase and its activities have been deleted successfully.');
    }

    // Delete an activity and its related records
    public function deleteActivity(int $id): void
    {
        $activity = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'activity')
            ->findOrFail($id);

        DB::transaction(function () use ($activity) {
            // Delete related history and legacy records first.
            $activity->activities()->delete();
            $activity->assignees()->delete();

            foreach ($activity->evidences as $evidence) {
                Storage::disk('local')->delete($evidence->file_path);
                $evidence->delete();
            }

            // Delete the activity.
            $activity->delete();
        });

        if ($this->editingActivityId === $id) {
            $this->editingActivityId = null;
            $this->showForm = false;
        }

        session()->flash('success', 'Project Activity has been deleted successfully.');
    }

    // Calculate activity summary
    public function getSummaryProperty(): array
    {
        $activities = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'activity');

        $overdue = (clone $activities)
            ->whereNotIn('status', ['completed'])
            ->whereNotNull('actual_start_date')
            ->whereNotNull('duration_days')
            ->get()
            ->filter(function ($activity) {
                $days = (int) ceil((float) $activity->duration_days);

                $targetDate = \Carbon\Carbon::parse($activity->actual_start_date);

                while ($targetDate->isWeekend()) {
                    $targetDate->addDay();
                }

                while ($days > 1) {
                    $targetDate->addDay();

                    if ($targetDate->isWeekday()) {
                        $days--;
                    }
                }

                return $targetDate->lt(today());
            });

        return [
            'total' => (clone $activities)->count(),
            'total_progress' => round((clone $activities)->avg('progress') ?? 0),

            'planned' => (clone $activities)
                ->where('status', 'plan')
                ->count(),
            'planned_progress' => round(
                (clone $activities)->where('status', 'plan')->avg('progress') ?? 0
            ),

            'in_progress' => (clone $activities)
                ->where('status', 'in_progress')
                ->count(),
            'in_progress_progress' => round(
                (clone $activities)->where('status', 'in_progress')->avg('progress') ?? 0
            ),

            'completed' => (clone $activities)
                ->where('status', 'completed')
                ->count(),
            'completed_progress' => round(
                (clone $activities)->where('status', 'completed')->avg('progress') ?? 0
            ),

            'overdue' => (clone $overdue)->count(),
            'overdue_progress' => round((clone $overdue)->avg('progress') ?? 0),
        ];
    }
    // Export activities to a Word document
    public function exportWordSchedule()
    {
        $company = Company::find($this->companyId());
        $companyName = strtoupper($company?->name ?? 'COMPANY NAME');
        $phpWord = new \PhpOffice\PhpWord\PhpWord();
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(9);
        $section = $phpWord->addSection([
            'orientation' => 'portrait',
            'pageSizeW' => 11906,
            'pageSizeH' => 16838,
            'marginTop' => 500,
            'marginBottom' => 500,
            'marginLeft' => 450,
            'marginRight' => 450,
        ]);

        // Document heading
        $section->addText(
            'IMPLEMENTATION SCHEDULE FOR',
            [
                'bold' => true,
                'size' => 16,
                'color' => '286B57',
            ],
            [
                'alignment' => 'center',
                'spaceAfter' => 6,
            ]
        );

        $section->addText(
            'ISO/IEC 27001:2022 INFORMATION SECURITY MANAGEMENT SYSTEM (ISMS)',
            [
                'bold' => true,
                'size' => 13,
                'color' => '1F513F',
            ],
            [
                'alignment' => 'center',
                'spaceAfter' => 6,
            ]
        );

        $section->addText(
            'FOR ' . $companyName,
            [
                'bold' => true,
                'size' => 15,
                'color' => '286B57',
            ],
            [
                'alignment' => 'center',
                'spaceAfter' => 8,
            ]
        );

    // Table
    $table = $section->addTable([
        'borderSize' => 4,
        'borderColor' => 'B7C9BE',
        'cellMarginTop' => 15,
        'cellMarginBottom' => 15,
        'cellMarginLeft' => 25,
        'cellMarginRight' => 25,
        'width' => 5000,
        'unit' => 'pct',
        'layout' => \PhpOffice\PhpWord\Style\Table::LAYOUT_FIXED,
    ]);

        $columnWidths = [
            450, 2200, 1450, 650,
            1050, 1050, 650, 850,
        ];

        $headers = [
            'No.',
            'Activities',
            'Expected Participants',
            'Duration',
            'Actual Start Date',
            'Actual End Date',
            'Progress',
            'Status',
        ];

        // Table header
        $table->addRow();

        foreach ($headers as $index => $header) {
            $table->addCell($columnWidths[$index], [
                'bgColor' => '286B57',
                'valign' => 'center',
            ])->addText(
                $header,
                [
                    'bold' => true,
                    'color' => 'FFFFFF',
                    'size' => 8,
                ],
                [
                    'alignment' => 'center',
                ]
            );
        }

        // Get company phases and activities for the selected implementation year
        $phases = ProjectActivity::where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'phase')
            ->with(['children' => function ($query) {
                $query->where('company_id', $this->companyId())
                    ->where('implementation_year_id', $this->implementationYearId())
                    ->orderBy('sort_order');
            }])
            ->orderBy('sort_order')
            ->get();

        // Convert activity number to alphabetical numbering: a, b, ... aa, ab
        $numberToLetters = function (int $number): string {
            $letters = '';

            while ($number >= 0) {
                $letters = chr(($number % 26) + 97) . $letters;
                $number = intdiv($number, 26) - 1;
            }

            return $letters;
        };

        foreach ($phases as $phase) {

            // Phase heading
            $table->addRow();

            $table->addCell(10000, [
                'gridSpan' => 8,
                'bgColor' => 'DDEFE5',
                'valign' => 'center',
            ])->addText(
                trim($phase->schedule_no . ' ' . $phase->name),
                [
                    'bold' => true,
                    'color' => '1F513F',
                    'size' => 10,
                ]
            );

            // Activities under this phase
            foreach ($phase->children as $index => $activity) {

                $table->addRow();

                $values = [
                    $numberToLetters($index) . '.',
                    $activity->name ?? '',
                    $activity->expected_participants ?? '',
                    $activity->duration_days !== null
                        ? $activity->duration_days . ' Days'
                        : '',
                    $activity->actual_start_date
                        ? $activity->actual_start_date->format('d/m/Y')
                        : '',
                    $activity->actual_end_date
                        ? $activity->actual_end_date->format('d/m/Y')
                        : '',
                    ($activity->progress ?? 0) . '%',
                    ucfirst(str_replace('_', ' ', $activity->status ?? 'plan')),
                ];

                foreach ($values as $columnIndex => $value) {
                    $table->addCell($columnWidths[$columnIndex], [
                        'valign' => 'center',
                    ])->addText(
                        (string) $value,
                        [
                            'size' => 9,
                        ],
                        [
                            'alignment' => in_array($columnIndex, [0, 3, 4, 5, 6, 7])
                                ? 'center'
                                : 'left',
                        ]
                    );
                }
            }
        }

       // Download Word document
        $implementationYear = \App\Models\ImplementationYear::findOrFail(
            $this->implementationYearId()
        )->year;

        $safeCompanyName = preg_replace('/[^A-Za-z0-9_-]/', '_', $companyName);

        $fileName = 'Implementation Schedule_' .
            $safeCompanyName .
            '(' . $implementationYear . ')_' .
            now()->format('d-m-Y') . '.docx';

        $filePath = tempnam(sys_get_temp_dir(), 'track_');
        $writer = \PhpOffice\PhpWord\IOFactory::createWriter(
            $phpWord,
            'Word2007'
        );

        $writer->save($filePath);

        return response()
            ->download($filePath, $fileName)
            ->deleteFileAfterSend(true);
    }

    // Retrieve all company phases and their activities based on the selected filters.
    public function getActivitiesProperty()
    {
        return ProjectActivity::query()
            ->where('company_id', $this->companyId())
            ->where('implementation_year_id', $this->implementationYearId())
            ->where('row_type', 'phase')
            ->with([
                'children' => function ($query) {
                    $query->where('company_id', $this->companyId())
                        ->where('implementation_year_id', $this->implementationYearId())
                        ->when(trim($this->search) !== '', function ($q) {
                            $search = trim($this->search);
                            $q->where(function ($childQuery) use ($search) {
                                $childQuery->where('schedule_no', 'like', "%{$search}%")
                                    ->orWhere('name', 'like', "%{$search}%");
                            });
                        })
                        ->when($this->statusFilter !== 'all', function ($q) {
                            $q->where('status', $this->statusFilter);
                        })
                        ->orderBy('sort_order');
                },
            ])
            ->orderBy('sort_order')
            ->get();
    }
};
?>
<div class="space-y-6">
    <!-- Page Heading -->
    <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
                Project Activity
            </h1>

            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Manage project implementation phases and activities.
            </p>
        </div>
        <div class="flex flex-col gap-3 sm:w-auto">
            <div class="flex items-center gap-2">
                <input
                    type="file"
                    id="wordImportFile"
                    wire:model="wordImportFile"
                    accept=".docx"
                    class="hidden"
                >
                <label
                    for="wordImportFile"
                    class="cursor-pointer rounded-lg border border-[#286B57] px-4 py-2.5 text-sm font-semibold text-[#286B57] transition hover:bg-green-50 dark:border-[#4B806B] dark:text-[#B9DCC9] dark:hover:bg-[#202E26]"
                >
                    Import Word
                </label>

                <button
                    type="button"
                    wire:click="exportWordSchedule"
                    class="rounded-lg border border-[#286B57] px-4 py-2.5 text-sm font-semibold text-[#286B57] transition hover:bg-green-50 dark:border-[#4B806B] dark:text-[#B9DCC9] dark:hover:bg-[#202E26]"
                >
                    Export Word
                </button>
                <button
                    type="button"
                    wire:click="addPhase"
                    class="rounded-lg bg-[#286B57] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#205744]"
                >
                    Add Phase
                </button>
            </div>
        </div>
    </div>
    <!-- Word Import Preview -->
    @if ($showWordImportPreview)
        @php
            $newCount = collect($wordImportPreview)->where('duplicate', false)->count();
            $duplicateCount = collect($wordImportPreview)->where('duplicate', true)->count();
        @endphp
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            wire:click.self="$set('showWordImportPreview', false)"
        >
           <div class="w-full max-w-5xl max-h-[90vh] overflow-y-auto overflow-x-hidden rounded-xl border border-gray-200 bg-white p-5 shadow-xl dark:border-gray-700 dark:bg-[#1B2A21]">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                        Word Import Preview
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Review the activities before importing them.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2 text-sm">
                    <span class="rounded-lg bg-green-100 px-3 py-1.5 font-medium text-green-800">
                        {{ $newCount }} New
                    </span>
                    <span class="rounded-lg bg-red-100 px-3 py-1.5 font-medium text-red-800">
                        {{ $duplicateCount }} Duplicates
                    </span>
                </div>
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="w-full min-w-[1100px] text-left text-sm">
                    <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                        <tr>
                            <th class="px-3 py-3">Phase</th>
                            <th class="px-3 py-3">Activity</th>
                            <th class="px-3 py-3">Expected Participants</th>
                            <th class="px-3 py-3">Duration</th>
                            <th class="px-3 py-3">Start Date</th>
                            <th class="px-3 py-3">End Date</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Import Status</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($wordImportPreview as $item)
                            <tr class="{{ $item['duplicate'] ? 'bg-red-50/60 dark:bg-red-900/10' : '' }}">
                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">
                                    {{ $item['phase_name'] }}
                                </td>

                                <td class="px-3 py-3 font-medium text-gray-900 dark:text-white">
                                    {{ $item['name'] }}
                                </td>

                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">
                                    {{ $item['expected_participants'] ?: '-' }}
                                </td>

                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">
                                    {{ $item['duration_days'] !== null ? $item['duration_days'] . ' days' : '-' }}
                                </td>

                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">
                                    {{ $item['actual_start_date'] ? \Carbon\Carbon::parse($item['actual_start_date'])->format('d/m/Y') : '-' }}
                                </td>

                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">
                                    {{ $item['actual_end_date'] ? \Carbon\Carbon::parse($item['actual_end_date'])->format('d/m/Y') : '-' }}
                                </td>

                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">
                                    {{ ucfirst($item['status']) }}
                                </td>

                                <td class="px-3 py-3 whitespace-nowrap">
                                    @if ($item['duplicate'])
                                        <span class="whitespace-nowrap rounded-md bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-700">
                                            Duplicate – Skip
                                        </span>
                                    @else
                                        <span class="whitespace-nowrap rounded-md bg-green-100 px-2.5 py-1 text-xs font-semibold text-green-700">
                                            New – Import
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-5 flex flex-wrap justify-end gap-3">
                <button
                    type="button"
                    wire:click="$set('showWordImportPreview', false)"
                    class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-800"
                >
                    Close Preview
                </button>

                <button
                    type="button"
                    wire:click="confirmWordImport"
                    wire:loading.attr="disabled"
                    wire:target="confirmWordImport"
                    @disabled($newCount === 0)
                    class="rounded-lg bg-[#286B57] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#205744] disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="confirmWordImport">
                        Confirm Import ({{ $newCount }})
                    </span>
                    <span wire:loading wire:target="confirmWordImport">
                        Importing...
                    </span>
                </button>
            </div>
        </div>
    </div>
    @endif
    <!-- Activity Summary -->
    <div class="space-y-4">
        <!-- Main Summary Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <!-- Total Activities -->
            <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    Total Activities
                </p>
                <p class="mt-2 text-3xl font-bold text-gray-900 dark:text-white">
                    {{ $this->summary['total'] }}
                </p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    All project activities
                </p>
            </div>

            <!-- Overall Progress -->
            <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    Overall Progress
                </p>
                <p class="mt-2 text-3xl font-bold text-[#286B57] dark:text-green-400">
                    {{ $this->summary['total_progress'] }}%
                </p>
                <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                    <div
                        class="h-2 rounded-full bg-[#286B57]"
                        style="width: {{ $this->summary['total_progress'] }}%"
                    ></div>
                </div>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    Average progress of all activities
                </p>
            </div>

            <!-- Overdue -->
            <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    Overdue Activities
                </p>
                <p class="mt-2 text-3xl font-bold text-red-600 dark:text-red-400">
                    {{ $this->summary['overdue'] }}
                </p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Activities past their target dates
                </p>
            </div>

        </div>

        <!-- Activity Breakdown -->
        <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">

            <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                Activity Breakdown
            </h3>

            <div class="mt-4 space-y-4">

                <!-- Planned -->
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            Planned
                        </span>
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            {{ $this->summary['planned'] }} activities
                                <svg class="inline-block h-1 w-1 mx-1 align-middle" viewBox="0 0 4 4" fill="currentColor"><circle cx="2" cy="2" r="2" /></svg>
                            {{ $this->summary['planned_progress'] }}% average
                        </span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                        <div
                            class="h-2 rounded-full bg-gray-400"
                            style="width: {{ $this->summary['planned_progress'] }}%"
                        ></div>
                    </div>
                </div>

                <!-- In Progress -->
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            In Progress
                        </span>
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            {{ $this->summary['in_progress'] }} activities
                                <svg class="inline-block h-1 w-1 mx-1 align-middle" viewBox="0 0 4 4" fill="currentColor"><circle cx="2" cy="2" r="2" /></svg>
                            {{ $this->summary['in_progress_progress'] }}% average
                        </span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                        <div
                            class="h-2 rounded-full bg-[#286B57]"
                            style="width: {{ $this->summary['in_progress_progress'] }}%"
                        ></div>
                    </div>
                </div>

                <!-- Completed -->
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            Completed
                        </span>
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            {{ $this->summary['completed'] }} activities
                                <svg class="inline-block h-1 w-1 mx-1 align-middle" viewBox="0 0 4 4" fill="currentColor"><circle cx="2" cy="2" r="2" /></svg>
                            {{ $this->summary['completed_progress'] }}% average
                        </span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                        <div
                            class="h-2 rounded-full bg-green-600"
                            style="width: {{ $this->summary['completed_progress'] }}%"
                        ></div>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- Search and Filters -->
    <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

            <!-- Search -->
            <div>
                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                    Search
                </label>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search phase or activity..."
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-[#286B57] focus:ring-[#286B57] dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                />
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
                    <option value="plan">Plan</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>
            </div>

        </div>

    </div>

    <!-- Implementation Schedule -->
    <div class="overflow-hidden rounded-xl border border-[#C8DCCF] bg-[#F3F7F5] dark:border-gray-700 dark:bg-[#17251D]">

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1500px] text-center text-sm">

                <thead class="bg-[#286B57] text-center text-xs font-semibold uppercase text-white dark:bg-[#204D3D] dark:text-white">
                    <tr>
                        <th class="px-4 py-4">No.</th>
                        <th class="px-4 py-4">Activities</th>
                        <th class="px-4 py-4">Expected Participants</th>
                        <th class="px-4 py-4">Duration (Days)</th>
                        <th class="px-4 py-4">Actual Start Date</th>
                        <th class="px-4 py-4">Actual End Date</th>
                        <th class="px-4 py-4">Progress (%)</th>
                        <th class="px-4 py-4">Status</th>
                        <th class="px-4 py-4">Days Remaining</th>
                        <th class="px-4 py-4">Schedule Status</th>
                        <th class="px-4 py-4 text-center">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">

                    @forelse ($this->activities as $phase)

                    <!-- Phase Heading -->
                        <tr class="h-12 bg-[#EAF2ED] dark:bg-[#26382D]">
                            {{-- No. --}}
                            <td class="whitespace-nowrap px-4 !py-2 text-left align-middle font-bold text-[#286B57] dark:text-green-400">
                                {{ $phase->schedule_no }}
                            </td>

                            {{-- Activities --}}
                            <td class="px-4 !py-2 text-left align-middle">
                                <button
                                    type="button"
                                    wire:click="togglePhase({{ $phase->id }})"
                                    class="inline-flex items-center gap-2 whitespace-nowrap text-left font-bold text-gray-900 hover:text-[#286B57] dark:text-white dark:hover:text-green-400"
                                >
                                <svg
                                    class="h-4 w-4 shrink-0 text-gray-500 transition-transform duration-200 dark:text-gray-400 {{ in_array($phase->id, $expandedPhases) ? 'rotate-90' : '' }}"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M9 5l7 7-7 7"
                                    />
                                </svg>
                                    {{ $phase->name }}
                                </button>
                            </td>

                            {{-- Space for Edit and Delete --}}
                            <td colspan="8" class="px-4 !py-2 text-right align-middle">
                                <div class="flex items-center justify-end gap-3">
                                    <button
                                        type="button"
                                        wire:click="editPhase({{ $phase->id }})"
                                        class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="deletePhase({{ $phase->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="deletePhase, deleteActivity"
                                        wire:confirm="Are you sure you want to permanently delete this phase, all its activities and their history?"
                                        class="text-sm font-medium text-red-600 hover:underline dark:text-red-400"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </td>

                            {{-- Action --}}
                            <td class="whitespace-nowrap px-4 !py-2 text-center align-middle">
                                <button
                                    type="button"
                                    wire:click="openForm('activity', {{ $phase->id }})"
                                    class="font-medium text-[#286B57] hover:underline dark:text-green-400"
                                >
                                    + Activity
                                </button>
                            </td>
                        </tr>

                        <!-- Activities Under This Phase -->
                        @if (in_array($phase->id, $expandedPhases))
                            @forelse ($phase->children as $index => $activity)

                            @php
                                $expectedEndDate = $activity->actual_start_date && $activity->duration_days
                                    ? $activity->actual_start_date->copy()->addDays((int) ceil((float) $activity->duration_days) - 1)
                                    : null;

                                $daysRemaining = $expectedEndDate
                                    ? (int) today()->diffInDays($expectedEndDate, false)
                                    : null;

                                if ($activity->status === 'completed') {
                                    $scheduleStatus = 'Completed';
                                } elseif (!$expectedEndDate) {
                                    $scheduleStatus = 'Not Set';
                                } elseif ($expectedEndDate->lt(today())) {
                                    $scheduleStatus = 'Overdue';
                                } elseif ($activity->status === 'plan' && !$activity->actual_start_date) {
                                    $scheduleStatus = 'Not Started';
                                } else {
                                    $scheduleStatus = 'On Track';
                                }

                                $scheduleStyles = [
                                    'Completed' => 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-300',
                                    'Not Started' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                                    'Not Set' => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
                                    'On Track' => 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
                                    'Overdue' => 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
                                ];

                                $statusStyles = [
                                    'plan' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                                    'in_progress' => 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
                                    'completed' => 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-300',
                                ];
                            @endphp
                            <tr class="hover:bg-gray-50 dark:hover:bg-[#26382D]">
                                <td class="px-4 py-4 pl-8 text-gray-700 dark:text-gray-300">
                                    {{ $activity->schedule_no ?: chr(97 + $index) . '.' }}
                                </td>
                                <td class="px-4 py-4 text-center font-medium text-gray-900 dark:text-white">
                                    <div class="mx-auto max-w-xs text-justify">
                                        {{ $activity->name }}
                                    </div>
                                </td>

                                <td class="px-4 py-4 text-gray-700 dark:text-gray-300">
                                    {{ $activity->expected_participants ?: '—' }}
                                </td>

                                <td class="px-4 py-4 text-gray-700 dark:text-gray-300">
                                    {{ $activity->duration_days ?? '—' }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-gray-700 dark:text-gray-300">
                                    {{ $activity->actual_start_date?->format('d M Y') ?? '—' }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-gray-700 dark:text-gray-300">
                                    {{ $activity->actual_end_date?->format('d M Y') ?? '—' }}
                                </td>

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
                                                    stroke-dashoffset="{{ 263.89 - (263.89 * $activity->progress / 100) }}"
                                                />
                                            </svg>

                                            <div class="absolute inset-0 flex items-center justify-center">
                                                <span class="text-xs font-bold text-[#386B59] dark:text-[#B9E4C9]">
                                                    {{ $activity->progress }}%
                                                </span>
                                            </div>
                                        </div>

                                        {{-- Editable Progress --}}
                                        <input
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="1"
                                            value="{{ $activity->progress }}"
                                            wire:change="updateInlineProgress({{ $activity->id }}, $event.target.value)"
                                            class="w-16 rounded-lg border border-[#DCE7E0] bg-white px-2 py-1.5 text-center text-xs font-semibold text-[#386B59] outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#B9E4C9]"
                                        >

                                        <span class="text-[10px] text-[#829188]">Edit %</span>
                                    </div>
                                </td>

                                <td class="px-4 py-4">
                                    <select
                                        wire:change="updateInlineStatus({{ $activity->id }}, $event.target.value)"
                                        class="rounded-lg border border-[#DCE7E0] bg-white px-3 py-2 text-xs font-semibold text-[#386B59] outline-none focus:border-[#75A892] dark:border-[#45594E] dark:bg-[#192820] dark:text-[#B9E4C9]"
                                    >
                                        <option value="plan" @selected($activity->status === 'plan')>
                                            Plan
                                        </option>
                                        <option value="in_progress" @selected($activity->status === 'in_progress')>
                                            In Progress
                                        </option>
                                        <option value="completed" @selected($activity->status === 'completed')>
                                            Completed
                                        </option>
                                    </select>
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-gray-700 dark:text-gray-300">
                                    @if ($activity->status === 'completed')
                                        Completed
                                    @elseif ($daysRemaining === null)
                                        —
                                    @else
                                        {{ $daysRemaining }}
                                    @endif
                                </td>

                                <td class="px-4 py-4">
                                    <span class="inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold {{ $scheduleStyles[$scheduleStatus] }}">
                                        {{ $scheduleStatus }}
                                    </span>
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    <div class="flex items-center justify-center gap-3">
                                        <button
                                            type="button"
                                            wire:click="editActivity({{ $activity->id }})"
                                            class="font-semibold text-amber-700 hover:underline dark:text-amber-400"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="deleteActivity({{ $activity->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="deletePhase, deleteActivity"
                                            wire:confirm="Are you sure you want to permanently delete this activity and its history?"
                                            class="font-semibold text-red-600 hover:underline dark:text-red-400"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>

                            </tr>

                        @empty
                            <tr>
                                <td colspan="11" class="px-4 py-6 text-center text-sm text-gray-400">
                                    No activities under this phase yet.
                                </td>
                            </tr>
                        @endforelse
                    @endif

                @empty
                        <tr>
                            <td colspan="11" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                                No phases created yet. Add a phase to start your implementation schedule.
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>
        </div>

    </div>

    <!-- Add / Edit Phase or Activity Form -->
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">

            <div class="my-8 max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-xl border border-gray-200 bg-white p-6 shadow-xl dark:border-gray-700 dark:bg-[#1B2A21]">
                @php
                    $editingActivity = $editingActivityId
                       ? \App\Models\ProjectActivity::where('company_id', $this->companyId())
                            ->where('implementation_year_id', $this->implementationYearId())
                            ->with('activities.user')
                            ->find($editingActivityId)
                        : null;
                @endphp
                <form wire:submit.prevent="{{ $editingActivityId ? 'updateActivity' : 'saveActivity' }}">
                    <h2 class="text-xl font-bold text-gray-900 dark:text-white">
                        {{ $editingActivityId ? 'Edit' : 'Add New' }} {{ ucfirst($rowType) }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Enter the {{ $rowType }} details below.
                    </p>
                    <div class="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2">
                        <!-- Schedule Number -->
                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                No.
                            </label>
                            <input
                                type="text"
                                wire:model="scheduleNo"
                                placeholder="e.g. 1. or a."
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                            />
                            @error('scheduleNo')
                                <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                        <!-- Activity Name -->
                        <div class="md:col-span-2">
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Activity Name *
                            </label>
                            <input
                                type="text"
                                wire:model="name"
                                placeholder="Enter activity name"
                                required
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                            />
                            @error('name')
                                <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                        <!-- Expected Participants -->
                        <div class="md:col-span-2">
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Expected Participants *
                            </label>
                            <textarea
                                wire:model="expectedParticipants"
                                rows="2"
                                placeholder="Enter expected participants"
                                required
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                            ></textarea>
                                @error('expectedParticipants')
                                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                            <!-- Duration -->
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Duration (Days) *
                                </label>
                                <input
                                    type="number"
                                    wire:model="durationDays"
                                    min="0.5"
                                    step="0.5"
                                    placeholder="e.g. 7"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                />
                                @error('durationDays')
                                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                            <!-- Progress -->
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Progress (%) *
                                </label>
                                <input
                                    type="number"
                                    wire:model.live="progress"
                                    wire:change="checkProgress($event.target.value)"
                                    min="0"
                                    max="100"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                />
                                @error('progress')
                                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                            <!-- Actual Start Date -->
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Actual Start Date *
                                </label>
                                <input
                                    type="date"
                                    wire:model="actualStartDate"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                />
                                @error('actualStartDate')
                                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                            <!-- Actual End Date -->
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Actual End Date
                                </label>
                                <input
                                    type="date"
                                    wire:model="actualEndDate"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                />
                                @error('actualEndDate')
                                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                            <!-- Status -->
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Status *
                                </label>
                                <select
                                    wire:model.live="status"
                                    required
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                >
                                    <option value="">Select Status</option>
                                    <option value="plan">Plan</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="completed">Completed</option>
                                </select>
                                @error('status')
                                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                    </div>
                    {{-- Activity History --}}
                    @if ($editingActivityId)
                        <div
                            class="mt-6 border-t border-[#E8EFEB] pt-6 dark:border-[#35483E]"
                            x-data="{ showAllHistory: false }"
                        >
                            <div class="mb-4 flex items-center justify-between">
                                <h3 class="text-sm font-bold uppercase tracking-wider text-[#527565]">
                                    Change Log Activity
                                </h3>
                                @if (($editingActivity?->activities?->count() ?? 0) > 1)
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
                                @forelse (($editingActivity?->activities ?? collect())->sortByDesc('created_at')->values() as $index => $history)
                                    <div
                                        x-show="showAllHistory || {{ $index }} === 0"
                                        class="rounded-xl border border-[#E1EBE5] bg-[#F8FAF9] p-4 dark:border-[#45594E] dark:bg-[#192820]"
                                    >
                                        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                            <p class="text-sm font-semibold">
                                                {{ ucwords(str_replace('_', ' ', $history->activity_type)) }}
                                            </p>
                                            <p class="text-xs text-[#829188]">
                                                {{ $history->created_at?->format('d M Y, h:i A') }}
                                            </p>
                                        </div>
                                        <p class="mt-1 text-sm text-[#52665A] dark:text-[#C3D2C8]">
                                            {{ $history->description ?? 'Record updated.' }}
                                        </p>
                                        @php
                                            $before = $history->changes['before'] ?? [];
                                            $after = $history->changes['after'] ?? [];
                                        @endphp
                                        @if ($after)
                                            <div class="mt-3 space-y-2">
                                                @foreach ($after as $field => $newValue)
                                                    @php
                                                        $oldValue = $before[$field] ?? null;
                                                        $fieldLabel = ucwords(str_replace('_', ' ', $field));
                                                        $displayValue = function ($value) use ($field) {
                                                            if (is_array($value)) {
                                                                return json_encode($value);
                                                            }
                                                            if (str_contains($field, 'date') && !empty($value) && $value !== '???' && $value !== '-') {
                                                                try {
                                                                    return \Carbon\Carbon::parse($value)->format('d-m-Y');
                                                                } catch (\Exception $e) {
                                                                    return (string) $value;
                                                                }
                                                            }
                                                            return match ($value) {
                                                                'plan' => 'Plan',
                                                                'in_progress' => 'In Progress',
                                                                'completed' => 'Completed',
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
                                                                <span class="mx-1">to</span>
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
                                            By: {{ $history->user_name ?? $history->user?->name ?? 'System' }}
                                        </p>
                                    </div>
                                @empty
                                    <p class="text-sm text-gray-400">
                                        No activity history recorded yet.
                                    </p>
                                @endforelse
                            </div>
                        </div>
                    @endif
                    {{-- Form Actions --}}
                    <div class="mt-6 flex items-center justify-end gap-2 border-t border-gray-200 pt-4 dark:border-gray-700">
                        <button
                            type="button"
                            wire:click="$set('showForm', false)"
                            class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-100 dark:border-gray-600 dark:bg-[#202E26] dark:text-gray-300 dark:hover:bg-[#304438]"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="saveActivity,updateActivity"
                            class="inline-flex h-10 items-center justify-center rounded-lg bg-[#286B57] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#205642] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span wire:loading.remove wire:target="saveActivity,updateActivity">
                                {{ $editingActivityId ? 'Update Activity' : 'Save Activity' }}
                            </span>
                            <span wire:loading wire:target="saveActivity,updateActivity">
                                Saving...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    {{-- PHASE FORM --}}
    @if ($showPhaseForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">
            <div class="w-full max-w-xl rounded-xl border border-gray-200 bg-white p-6 shadow-xl dark:border-gray-700 dark:bg-[#1B2A21]">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                    {{ $editingPhaseId ? 'Edit Phase' : 'Add Phase' }}
                </h2>
                <form wire:submit.prevent="{{ $editingPhaseId ? 'updatePhase' : 'savePhase' }}">
                    <div class="mt-5 flex flex-col gap-4">
                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                No.
                            </label>

                            <input
                                type="text"
                                wire:model="phaseScheduleNo"
                                class="w-full rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                placeholder="Enter phase number"
                            />
                            @error('phaseScheduleNo')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Phase Name *
                            </label>

                            <input
                                type="text"
                                wire:model="phaseName"
                                required
                                class="w-full rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm dark:border-gray-600 dark:bg-[#202E26] dark:text-white"
                                placeholder="Enter phase name"
                            />
                            @error('phaseName')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="mt-6 flex justify-end gap-3 border-t border-gray-200 pt-5 dark:border-gray-700">
                            <button
                                type="button"
                                wire:click="$set('showPhaseForm', false)"
                                class="rounded-lg border border-gray-300 bg-white px-6 py-3 text-sm font-semibold text-gray-700 transition hover:border-gray-400 hover:bg-gray-50 dark:border-gray-600 dark:bg-[#202E26] dark:text-gray-200 dark:hover:bg-[#304438]"
                            >
                                Cancel
                            </button>

                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="savePhase,updatePhase"
                                class="rounded-lg bg-[#286B57] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#205642] disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="savePhase,updatePhase">
                                    {{ $editingPhaseId ? 'Update Phase' : 'Save Phase' }}
                                </span>
                                <span wire:loading wire:target="savePhase,updatePhase">
                                    Saving...
                                </span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
