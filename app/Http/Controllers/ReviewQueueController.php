<?php

namespace App\Http\Controllers;

use App\Models\TreeMeasurement;
use App\Models\TrustLevel;
use App\Services\Winnow\DTOs\ActiveVote;
use App\Services\Winnow\DTOs\RequiredValidation;
use App\Services\Winnow\DTOs\TaskItem;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\WinnowClient;
use App\Services\Winnow\WinnowRoleMapper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class ReviewQueueController extends Controller
{
    public function index(
        Request $request,
        WinnowClient $winnowClient,
        WinnowRoleMapper $roleMapper,
    ): Response {
        $user = $request->user();
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(1, (int) $request->query('per_page', 12)));

        $mappedRole = $roleMapper->map($user);
        $trustLevel = max(0, (int) $user->trust_level);

        $reviewerContext = [
            'trust_level' => $trustLevel,
            'trust_tier' => TrustLevel::nameForScore($trustLevel),
            'winnow_role' => $mappedRole->value,
        ];

        try {
            $taskList = $winnowClient->getAvailableTasks(
                userTrust: $trustLevel,
                userRole: $mappedRole,
                userId: $user->id,
                entityType: 'tree',
                page: $page,
                perPage: $perPage,
            );
        } catch (WinnowException $exception) {
            Log::warning('Winnow unavailable while loading review queue.', [
                'user_id' => $user->id,
                'status_code' => $exception->statusCode,
                'problem_type' => $exception->problemTypeSlug(),
                'error' => $exception->getMessage(),
            ]);

            return Inertia::render('reviews/index', [
                'tasks' => [],
                'pagination' => [
                    'total' => 0,
                    'page' => $page,
                    'per_page' => $perPage,
                    'last_page' => 1,
                ],
                'reviewerContext' => $reviewerContext,
                'serviceUnavailable' => true,
            ]);
        }

        $measurementIds = array_values(array_unique(array_map(
            static fn (TaskItem $task): string => $task->measurementId,
            $taskList->tasks,
        )));

        $measurementsById = $measurementIds === []
            ? collect()
            : TreeMeasurement::query()
                ->with(['tree.treeSpecies', 'treePhotos', 'user:id,username,trust_level'])
                ->whereIn('id', $measurementIds)
                ->get()
                ->keyBy('id');

        $hydratedTasks = [];

        foreach ($taskList->tasks as $task) {
            /** @var TreeMeasurement|null $measurement */
            $measurement = $measurementsById->get($task->measurementId);

            // Skip tasks whose local measurement was hard-deleted
            if ($measurement === null) {
                continue;
            }

            $currentUserVote = null;
            $serializedVotes = [];

            foreach ($task->votes as $vote) {
                $voteData = $this->serializeVote($vote);
                $serializedVotes[] = $voteData;

                if ($vote->userId === $user->id) {
                    $currentUserVote = $voteData;
                }
            }

            $hydratedTasks[] = [
                'submission_id' => $task->submissionId,
                'entity_id' => $task->entityId,
                'measurement_id' => $task->measurementId,
                'confidence_score' => $task->confidenceScore,
                'submitted_at' => $task->submittedAt,
                'review_tiers' => array_map(
                    fn (RequiredValidation $tier): array => $this->serializeTier($tier),
                    $task->reviewTiers,
                ),
                'votes' => $serializedVotes,
                'current_user_vote' => $currentUserVote,
                'measurement' => $measurement->toArray(),
            ];
        }

        $lastPage = max(1, (int) ceil($taskList->total / max(1, $taskList->perPage)));

        return Inertia::render('reviews/index', [
            'tasks' => $hydratedTasks,
            'pagination' => [
                'total' => $taskList->total,
                'page' => $taskList->page,
                'per_page' => $taskList->perPage,
                'last_page' => $lastPage,
            ],
            'reviewerContext' => $reviewerContext,
            'serviceUnavailable' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTier(RequiredValidation $tier): array
    {
        return [
            'review_tier' => $tier->reviewTier,
            'threshold_score' => $tier->thresholdScore,
            'blocked_roles' => $tier->blockedRoles,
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
}
