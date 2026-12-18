<?php

namespace App\Http\Controllers;

use App\Models\RiskTreatmentEvidence;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class RiskTreatmentEvidenceController extends Controller
{
    public function download(int $id)
    {
        $user = Auth::user();

        $companyId = $user->isSuperAdmin()
            ? (int) (
                \App\Models\Company::where('is_active', true)
                    ->whereKey(session('implementation_company_id'))
                    ->value('id') ?? $user->company_id
            )
            : (int) $user->company_id;

        $yearId = (int) session('implementation_year_id');

        $evidence = RiskTreatmentEvidence::whereHas(
            'riskTreatment',
            function ($query) use ($companyId, $yearId) {
                $query->where('company_id', $companyId)
                    ->where('implementation_year_id', $yearId);
            }
        )->findOrFail($id);

        $disk = Storage::disk('local');

        if (! $disk->exists($evidence->file_path)) {
            abort(404, 'Evidence file not found.');
        }

        return $disk->download(
            $evidence->file_path,
            $evidence->original_name
        );
    }
}
