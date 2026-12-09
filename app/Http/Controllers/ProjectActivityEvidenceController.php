<?php

namespace App\Http\Controllers;

use App\Models\ProjectActivityEvidence;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ProjectActivityEvidenceController extends Controller
{
    public function download(int $id)
    {
        $evidence = ProjectActivityEvidence::whereHas(
            'projectActivity',
            function ($query) {
                $query->where(
                    'company_id',
                    Auth::user()->company_id
                );
            }
        )->findOrFail($id);

        $disk = Storage::disk('local');

        if (!$disk->exists($evidence->file_path)) {
            abort(404, 'Evidence file not found.');
        }

        return $disk->download(
            $evidence->file_path,
            $evidence->original_name
        );
    }
}