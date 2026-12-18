<?php

namespace App\Http\Controllers;

use App\Enums\ValidationStatus;
use App\Models\TreeMeasurement;
use App\Models\TrustLevel;
use App\Services\Winnow\WinnowRoleMapper;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserDashboardController extends Controller
{
    public function index(Request $request, WinnowRoleMapper $roleMapper): Response
    {
        $user = $request->user();
        $trustLevel = max(0, (int) $user->trust_level);
        $mappedRole = $roleMapper->map($user);

        $statusCounts = TreeMeasurement::query()
            ->where('user_id', $user->id)
            ->selectRaw('validation_status, COUNT(*) as aggregate')
            ->groupBy('validation_status')
            ->pluck('aggregate', 'validation_status');

        $recentMeasurements = TreeMeasurement::query()
            ->with(['tree.treeSpecies'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        return Inertia::render('user/dashboard', [
            'trust' => [
                'score' => $trustLevel,
                'tier' => TrustLevel::nameForScore($trustLevel),
                'peer_review_min' => TrustLevel::PARTIALLY_TRUSTED_MIN_SCORE,
                'trusted_min' => TrustLevel::TRUSTED_MIN_SCORE,
                'winnow_role' => $mappedRole->value,
                'is_admin_override_only' => $mappedRole->value === 'guest' && $user->hasAnyRole(['Admin', 'Super Admin']),
            ],
            'stats' => [
                'trees_created' => $user->trees()->count(),
                'measurements_total' => (int) $statusCounts->sum(),
                'approved' => (int) ($statusCounts[ValidationStatus::Approved->value] ?? 0),
                'pending_review' => (int) ($statusCounts[ValidationStatus::PendingReview->value] ?? 0),
                'rejected' => (int) ($statusCounts[ValidationStatus::Rejected->value] ?? 0),
                'unsubmitted' => (int) ($statusCounts[ValidationStatus::Unsubmitted->value] ?? 0),
            ],
            'recentMeasurements' => $recentMeasurements,
        ]);
    }
}
