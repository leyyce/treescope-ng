<?php

namespace App\Http\Controllers;

use App\Enums\ValidationStatus;
use App\Http\Requests\StoreTreeRequest;
use App\Http\Requests\UpdateTreeRequest;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Services\Winnow\DTOs\ActiveVote;
use App\Services\Winnow\DTOs\RequiredValidation;
use App\Services\Winnow\DTOs\TaskItem;
use App\Services\Winnow\Enums\WinnowRole;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\WinnowClient;
use App\Services\Winnow\WinnowRoleMapper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class TreeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('trees/create', [
            'treeSpecies' => TreeSpecies::all(),
            'treeConditions' => TreeCondition::all(),
            'treeLocationConfidences' => TreeLocationConfidence::all(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTreeRequest $request)
    {
        $validatedData = $request->validated();
        $validatedData['user_id'] = auth()->id();
        $tree = Tree::create($validatedData);

        return to_route('trees.show', $tree->id);
    }

    /**
     * Display the Citizen tree map (or QA mode when requested by Experts/Admins via `?mode=qa`).
     */
    public function map(Request $request): Response
    {
        $user = $request->user();
        $canAccessQaView = $user !== null && $user->canAny(['access expert panel', 'access admin panel', 'override measurement']);
        $isQaMode = $canAccessQaView && $request->query('mode') === 'qa';

        return $this->renderMap($request, isQaMode: $isQaMode);
    }

    /**
     * Display the dedicated Expert QA Tree Map (`/expert/tree-map`), defaulting to unverified trees.
     */
    public function expertMap(Request $request): Response
    {
        return $this->renderMap($request, isQaMode: true);
    }

    /**
     * Shared map query & Inertia renderer for Citizen and QA map modes.
     */
    private function renderMap(Request $request, bool $isQaMode): Response
    {
        $user = $request->user();

        $trees = Tree::query()
            ->with(['treeSpecies', 'treeCondition', 'user:id,username'])
            ->withCount([
                'treeMeasurements as total_measurements_count',
                'treeMeasurements as approved_measurements_count' => fn (Builder $q) => $q->where('validation_status', ValidationStatus::Approved->value),
                'treeMeasurements as pending_measurements_count' => fn (Builder $q) => $q->where('validation_status', ValidationStatus::PendingReview->value),
                'treeMeasurements as rejected_measurements_count' => fn (Builder $q) => $q->where('validation_status', ValidationStatus::Rejected->value),
                'treeMeasurements as own_pending_measurements_count' => fn (Builder $q) => $q
                    ->where('user_id', $user?->id)
                    ->whereIn('validation_status', [ValidationStatus::PendingReview->value, ValidationStatus::Unsubmitted->value]),
            ])
            ->get();

        return Inertia::render('user/map-view', [
            'trees' => $trees,
            'isQaMode' => $isQaMode,
            'defaultFilter' => $isQaMode ? 'unverified' : 'all',
        ]);
    }

    /**
     * Display the specified resource with Citizen or QA measurement visibility and Pure-Task-Client inline review lookup.
     */
    public function show(
        Request $request,
        Tree $tree,
        WinnowClient $winnowClient,
        WinnowRoleMapper $roleMapper,
    ): Response {
        // Load tree with basic relationships (excluding measurements)
        $tree->load([
            'treeSpecies',
            'treeCondition',
            'treeLocationConfidence',
            'user:id,username',
        ]);

        $perPage = min(100, max(1, (int) $request->query('per_page', 12)));
        $currentUser = $request->user();
        $canAccessQaView = $currentUser !== null
            && $currentUser->canAny(['access expert panel', 'access admin panel', 'override measurement']);
        $allowedStatuses = array_map(static fn (ValidationStatus $s): string => $s->value, ValidationStatus::cases());
        $requestedStatus = (string) $request->query('status', 'all');
        $statusFilter = in_array($requestedStatus, $allowedStatuses, true) ? $requestedStatus : 'all';

        $allowedCitizenFilters = ['all', 'approved', 'pending_review', 'mine'];
        $requestedCitizenFilter = (string) $request->query('filter', 'all');
        $citizenFilter = in_array($requestedCitizenFilter, $allowedCitizenFilters, true) ? $requestedCitizenFilter : 'all';

        // QA view is enabled explicitly via `?view=qa` (or when filtering by a specific status) for authorized QA users.
        // Without `?view=qa`, even Experts browsing from the User Panel see the clean Citizen perspective (with a 1-click toggle).
        $isQaView = $canAccessQaView && ($request->query('view') === 'qa' || $statusFilter !== 'all');

        $mappedRole = $currentUser !== null ? $roleMapper->map($currentUser) : WinnowRole::Guest;
        $canQueryWinnowTasks = $currentUser !== null
            && $mappedRole !== WinnowRole::Guest
            && $currentUser->can('validate measurement');

        /** @var array<string, TaskItem> $eligibleTasksByMeasurementId */
        $eligibleTasksByMeasurementId = [];

        // In Citizen mode, query Winnow by `entity_id` first (only if this tree has foreign pending measurements)
        // so experienced Citizens opening a tree from the Review Queue can see and vote on eligible pending items.
        if (! $isQaView && $canQueryWinnowTasks) {
            $hasForeignPending = $tree->treeMeasurements()
                ->where('validation_status', ValidationStatus::PendingReview->value)
                ->where('user_id', '!=', $currentUser->id)
                ->whereNotNull('winnow_submission_id')
                ->exists();

            if ($hasForeignPending) {
                $eligibleTasksByMeasurementId = $this->fetchEligibleTasksForTree(
                    winnowClient: $winnowClient,
                    userTrust: max(0, (int) $currentUser->trust_level),
                    userRole: $mappedRole,
                    userId: $currentUser->id,
                    entityId: $tree->id,
                );
            }
        }

        $measurementsQuery = $tree->treeMeasurements()
            ->with(['user:id,username,trust_level', 'treePhotos'])
            ->orderBy('created_at', 'desc');

        if ($isQaView) {
            if ($statusFilter !== 'all') {
                $measurementsQuery->where('validation_status', $statusFilter);
            }
        } else {
            $eligibleMeasurementIds = array_keys($eligibleTasksByMeasurementId);

            // Always enforce Citizen visibility boundary first so URL filters cannot leak unauthorized records
            $measurementsQuery->where(function (Builder $query) use ($currentUser, $eligibleMeasurementIds): void {
                $query->where('validation_status', ValidationStatus::Approved->value);

                if ($currentUser !== null) {
                    $query->orWhere('user_id', $currentUser->id);
                }

                if ($eligibleMeasurementIds !== []) {
                    $query->orWhereIn('id', $eligibleMeasurementIds);
                }
            });

            if ($citizenFilter === 'approved') {
                $measurementsQuery->where('validation_status', ValidationStatus::Approved->value);
            } elseif ($citizenFilter === 'pending_review') {
                $measurementsQuery->where('validation_status', ValidationStatus::PendingReview->value);
            } elseif ($citizenFilter === 'mine' && $currentUser !== null) {
                $measurementsQuery->where('user_id', $currentUser->id);
            }
        }

        $measurements = $measurementsQuery
            ->paginate($perPage)
            ->withQueryString();

        // In QA mode, query Winnow by exact `measurement_id[]` of the current paginator page so inline voting
        // matches 1:1 with the visible page regardless of how many pending submissions exist globally.
        if ($isQaView && $canQueryWinnowTasks) {
            $pendingPageMeasurementIds = $measurements->getCollection()
                ->filter(fn (TreeMeasurement $m): bool => $m->validation_status === ValidationStatus::PendingReview
                    && $m->winnow_submission_id !== null
                    && $m->user_id !== $currentUser->id)
                ->pluck('id')
                ->values()
                ->all();

            if ($pendingPageMeasurementIds !== []) {
                $eligibleTasksByMeasurementId = $this->fetchEligibleTasksForMeasurements(
                    winnowClient: $winnowClient,
                    userTrust: max(0, (int) $currentUser->trust_level),
                    userRole: $mappedRole,
                    userId: $currentUser->id,
                    measurementIds: $pendingPageMeasurementIds,
                );
            }
        }

        $measurements->through(function (TreeMeasurement $measurement) use ($currentUser, $canAccessQaView, $eligibleTasksByMeasurementId): array {
            $task = $eligibleTasksByMeasurementId[$measurement->id] ?? null;

            return [
                ...$measurement->toArray(),
                'can_withdraw' => $currentUser?->can('withdraw', $measurement) ?? false,
                'can_override' => $currentUser?->can('override', $measurement) ?? false,
                'can_view_audit' => $measurement->winnow_submission_id !== null
                    && $measurement->validation_status !== ValidationStatus::Unsubmitted
                    && ($canAccessQaView || ($currentUser !== null && $measurement->user_id === $currentUser->id)),
                'review_task' => $task !== null && $currentUser !== null
                    ? $this->serializeInlineReviewTask($task, $currentUser->id)
                    : null,
            ];
        });

        return Inertia::render('trees/show', [
            'tree' => $tree,
            'measurements' => $measurements,
            'isQaView' => $isQaView,
            'canAccessQaView' => $canAccessQaView,
            'statusFilter' => $statusFilter,
            'citizenFilter' => $citizenFilter,
        ]);
    }

    /**
     * @return array<string, TaskItem>
     */
    private function fetchEligibleTasksForTree(
        WinnowClient $winnowClient,
        int $userTrust,
        WinnowRole $userRole,
        string $userId,
        string $entityId,
    ): array {
        try {
            $taskList = $winnowClient->getAvailableTasks(
                userTrust: $userTrust,
                userRole: $userRole,
                userId: $userId,
                entityType: 'tree',
                page: 1,
                perPage: 100,
                entityId: $entityId,
            );
        } catch (WinnowException $exception) {
            Log::warning('Winnow unavailable while loading eligible tasks for tree detail view.', [
                'entity_id' => $entityId,
                'user_id' => $userId,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }

        return $this->indexTasksByMeasurementId($taskList->tasks);
    }

    /**
     * @param  list<string>  $measurementIds
     * @return array<string, TaskItem>
     */
    private function fetchEligibleTasksForMeasurements(
        WinnowClient $winnowClient,
        int $userTrust,
        WinnowRole $userRole,
        string $userId,
        array $measurementIds,
    ): array {
        try {
            $taskList = $winnowClient->getAvailableTasks(
                userTrust: $userTrust,
                userRole: $userRole,
                userId: $userId,
                entityType: 'tree',
                page: 1,
                perPage: min(100, max(20, count($measurementIds))),
                measurementIds: $measurementIds,
            );
        } catch (WinnowException $exception) {
            Log::warning('Winnow unavailable while loading eligible tasks for QA measurement page.', [
                'measurement_count' => count($measurementIds),
                'user_id' => $userId,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }

        return $this->indexTasksByMeasurementId($taskList->tasks);
    }

    /**
     * @param  list<TaskItem>  $tasks
     * @return array<string, TaskItem>
     */
    private function indexTasksByMeasurementId(array $tasks): array
    {
        $indexed = [];
        foreach ($tasks as $task) {
            $indexed[$task->measurementId] = $task;
        }

        return $indexed;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeInlineReviewTask(TaskItem $task, string $currentUserId): array
    {
        $currentUserVote = null;
        $votes = [];

        foreach ($task->votes as $vote) {
            $serialized = $this->serializeVote($vote);
            $votes[] = $serialized;
            if ($vote->userId === $currentUserId) {
                $currentUserVote = $serialized;
            }
        }

        return [
            'submission_id' => $task->submissionId,
            'review_tiers' => array_map(
                static fn (RequiredValidation $tier): array => [
                    'review_tier' => $tier->reviewTier,
                    'threshold_score' => $tier->thresholdScore,
                    'blocked_roles' => $tier->blockedRoles,
                ],
                $task->reviewTiers,
            ),
            'votes' => $votes,
            'current_user_vote' => $currentUserVote,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVote(ActiveVote $vote): array
    {
        return [
            'user_id' => $vote->userId,
            'user_role' => $vote->userRole,
            'vote' => $vote->vote,
            'is_override' => $vote->isOverride,
            'note' => $vote->note,
            'created_at' => $vote->createdAt,
        ];
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tree $tree)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTreeRequest $request, Tree $tree)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tree $tree)
    {
        //
    }
}
