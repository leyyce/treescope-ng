<?php

namespace App\Http\Controllers\Expert;

use App\Enums\ValidationStatus;
use App\Http\Controllers\Controller;
use App\Models\Tree;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $statusCounts = TreeMeasurement::query()
            ->selectRaw('validation_status, COUNT(*) as aggregate')
            ->groupBy('validation_status')
            ->pluck('aggregate', 'validation_status');

        $pendingMeasurements = TreeMeasurement::query()
            ->with(['tree.treeSpecies', 'user:id,username,trust_level'])
            ->where('validation_status', ValidationStatus::PendingReview->value)
            ->orderBy('confidence_score', 'asc')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        return Inertia::render('expert/dashboard', [
            'stats' => [
                'total_trees' => Tree::count(),
                'total_species' => TreeSpecies::count(),
                'total_measurements' => (int) $statusCounts->sum(),
                'pending_review' => (int) ($statusCounts[ValidationStatus::PendingReview->value] ?? 0),
                'approved' => (int) ($statusCounts[ValidationStatus::Approved->value] ?? 0),
                'rejected' => (int) ($statusCounts[ValidationStatus::Rejected->value] ?? 0),
                'unsubmitted' => (int) ($statusCounts[ValidationStatus::Unsubmitted->value] ?? 0),
            ],
            'pendingMeasurements' => $pendingMeasurements,
        ]);
    }
}
