<?php

namespace App\Http\Controllers;

use App\Enums\ValidationStatus;
use App\Http\Requests\OverrideTreeMeasurementRequest;
use App\Http\Requests\StoreTreeMeasurementRequest;
use App\Http\Requests\UpdateTreeMeasurementRequest;
use App\Models\Tree;
use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use App\Models\User;
use App\Services\Winnow\DTOs\ActiveVote;
use App\Services\Winnow\DTOs\RequiredValidation;
use App\Services\Winnow\DTOs\RuleBreakdown;
use App\Services\Winnow\Enums\OverrideDecision;
use App\Services\Winnow\Exceptions\WinnowConflictException;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\Exceptions\WinnowNotFoundException;
use App\Services\Winnow\Exceptions\WinnowUnavailableException;
use App\Services\Winnow\Exceptions\WinnowValidationException;
use App\Services\Winnow\MeasurementSubmissionService;
use App\Services\Winnow\WinnowClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

class TreeMeasurementController extends Controller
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
    public function create(Tree $tree)
    {
        return Inertia::render('trees/measurements/create', [
            'tree' => $tree->load('treeSpecies'),
            'maxPhotoSizeMb' => config('treescope.uploads.max_photo_size_mb', 20),
            'maxPhotos' => config('treescope.uploads.max_photos_per_measurement', 10),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(
        StoreTreeMeasurementRequest $request,
        Tree $tree,
        MeasurementSubmissionService $submissionService,
    ) {
        $validatedData = $request->validated();
        $storedPhotoPaths = [];

        try {
            $measurement = DB::transaction(function () use ($validatedData, &$storedPhotoPaths): TreeMeasurement {
                $measurement = TreeMeasurement::create([
                    'tree_id' => $validatedData['tree_id'],
                    'user_id' => $validatedData['user_id'],
                    'height' => $validatedData['height'],
                    'inclination' => $validatedData['inclination'],
                    'trunk_diameter' => $validatedData['trunk_diameter'],
                    'step_length_measured' => (bool) $validatedData['step_length_measured'],
                    'note' => $validatedData['note'] ?? null,
                    'winnow_submission_id' => (string) Str::uuid(),
                    'validation_status' => ValidationStatus::Unsubmitted,
                ]);

                if (isset($validatedData['photos']) && is_array($validatedData['photos'])) {
                    foreach ($validatedData['photos'] as $photoData) {
                        if (! isset($photoData['file']) || ! $photoData['file']->isValid()) {
                            continue;
                        }

                        $file = $photoData['file'];
                        $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
                        $path = $file->storeAs('tree-photos', $filename, 'public');
                        $storedPhotoPaths[] = $path;

                        TreePhoto::create([
                            'tree_measurement_id' => $measurement->id,
                            'user_id' => $validatedData['user_id'],
                            'path' => $path,
                            'note' => $photoData['note'] ?? null,
                        ]);
                    }
                }

                return $measurement;
            });
        } catch (Throwable $exception) {
            if ($storedPhotoPaths !== []) {
                Storage::disk('public')->delete($storedPhotoPaths);
            }

            throw $exception;
        }

        try {
            $result = $submissionService->submit($measurement);
            $score = number_format($result->confidenceScore, 1);

            return match ($result->status) {
                ValidationStatus::Approved => redirect()->route('trees.show', $tree->id)
                    ->with('success', "Measurement saved and automatically approved (Confidence Score: {$score}%)."),
                ValidationStatus::Rejected => redirect()->route('trees.show', $tree->id)
                    ->with('warning', "Measurement saved, but automatically rejected by quality checks (Confidence Score: {$score}%)."),
                ValidationStatus::PendingReview => redirect()->route('trees.show', $tree->id)
                    ->with('success', "Measurement saved and queued for review (Confidence Score: {$score}%)."),
                default => redirect()->route('trees.show', $tree->id)
                    ->with('success', 'Tree measurement added successfully.'),
            };
        } catch (WinnowUnavailableException $exception) {
            Log::warning('Winnow service unavailable during measurement submission.', [
                'measurement_id' => $measurement->id,
                'submission_id' => $measurement->winnow_submission_id,
                'status_code' => $exception->statusCode,
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('warning', 'Measurement saved locally, but the validation service is temporarily unavailable. It will be submitted once the service recovers.');
        } catch (WinnowValidationException $exception) {
            Log::warning('Winnow rejected measurement payload during submission.', [
                'measurement_id' => $measurement->id,
                'submission_id' => $measurement->winnow_submission_id,
                'problem_type' => $exception->problemTypeSlug(),
                'errors' => array_map(static fn ($e) => $e->toArray(), $exception->fieldErrors()),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('error', $submissionService->formatValidationSummary($exception))
                ->withErrors($submissionService->mapValidationErrors($exception));
        } catch (WinnowException $exception) {
            Log::error('Unexpected Winnow error during measurement submission.', [
                'measurement_id' => $measurement->id,
                'submission_id' => $measurement->winnow_submission_id,
                'status_code' => $exception->statusCode,
                'problem_type' => $exception->problemTypeSlug(),
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('error', 'Measurement saved locally, but automatic validation could not be completed at this time.');
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(TreeMeasurement $treeMeasurement)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(TreeMeasurement $treeMeasurement)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTreeMeasurementRequest $request, TreeMeasurement $treeMeasurement)
    {
        //
    }

    /**
     * Withdraw the submitter's own pending measurement from Winnow.
     */
    public function withdraw(
        Tree $tree,
        TreeMeasurement $treeMeasurement,
        WinnowClient $winnowClient,
    ): RedirectResponse {
        Gate::authorize('withdraw', $treeMeasurement);

        try {
            $result = $winnowClient->withdrawSubmission((string) $treeMeasurement->winnow_submission_id);
        } catch (WinnowConflictException $exception) {
            return redirect()->route('trees.show', $tree->id)
                ->with('warning', 'This measurement has already been finalized and can no longer be withdrawn.');
        } catch (WinnowNotFoundException $exception) {
            return redirect()->route('trees.show', $tree->id)
                ->with('warning', 'This submission was not found in the validation service.');
        } catch (WinnowUnavailableException $exception) {
            Log::warning('Winnow service unavailable during measurement withdrawal.', [
                'measurement_id' => $treeMeasurement->id,
                'submission_id' => $treeMeasurement->winnow_submission_id,
                'status_code' => $exception->statusCode,
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('warning', 'The validation service is temporarily unavailable. Please try withdrawing again later.');
        } catch (WinnowException $exception) {
            Log::error('Unexpected Winnow error during measurement withdrawal.', [
                'measurement_id' => $treeMeasurement->id,
                'submission_id' => $treeMeasurement->winnow_submission_id,
                'status_code' => $exception->statusCode,
                'problem_type' => $exception->problemTypeSlug(),
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('error', 'Unable to withdraw this measurement right now.');
        }

        // Leave winnow_status_updated_at untouched so the asynchronous submission.withdrawn webhook applies cleanly.
        $treeMeasurement->forceFill([
            'validation_status' => $result->status,
        ])->save();

        return redirect()->route('trees.show', $tree->id)
            ->with('success', 'Measurement withdrawn successfully.');
    }

    /**
     * Force a measurement into a terminal state via Winnow admin override.
     */
    public function override(
        OverrideTreeMeasurementRequest $request,
        Tree $tree,
        TreeMeasurement $treeMeasurement,
        WinnowClient $winnowClient,
    ): RedirectResponse {
        $user = $request->user();
        $validated = $request->validated();
        $decision = OverrideDecision::from($validated['vote']);
        $auditRole = match (true) {
            $user->hasRole('Super Admin') => 'super_admin',
            $user->hasRole('Admin') => 'admin',
            default => strtolower((string) ($user->getRoleNames()->first() ?? 'override_moderator')),
        };

        try {
            $result = $winnowClient->overrideSubmission(
                submissionId: (string) $treeMeasurement->winnow_submission_id,
                userId: $user->id,
                vote: $decision,
                userTrustLevel: max(0, (int) $user->trust_level),
                userRole: $auditRole,
                note: $validated['note'] ?? null,
            );
        } catch (WinnowNotFoundException $exception) {
            return redirect()->route('trees.show', $tree->id)
                ->with('warning', 'This submission was not found in the validation service.');
        } catch (WinnowValidationException $exception) {
            return redirect()->route('trees.show', $tree->id)
                ->with('error', 'Validation error during admin override: '.$exception->getMessage());
        } catch (WinnowUnavailableException $exception) {
            Log::warning('Winnow service unavailable during admin override.', [
                'measurement_id' => $treeMeasurement->id,
                'submission_id' => $treeMeasurement->winnow_submission_id,
                'admin_id' => $user->id,
                'status_code' => $exception->statusCode,
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('warning', 'The validation service is temporarily unavailable. Please try the override again later.');
        } catch (WinnowException $exception) {
            Log::error('Unexpected Winnow error during admin override.', [
                'measurement_id' => $treeMeasurement->id,
                'submission_id' => $treeMeasurement->winnow_submission_id,
                'admin_id' => $user->id,
                'status_code' => $exception->statusCode,
                'problem_type' => $exception->problemTypeSlug(),
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('trees.show', $tree->id)
                ->with('error', 'Unable to complete the admin override right now.');
        }

        // Leave winnow_status_updated_at untouched so the asynchronous submission.admin_overridden webhook
        // (carrying lineage trust_delta reversals) is applied cleanly.
        $treeMeasurement->forceFill([
            'validation_status' => $result->status,
        ])->save();

        $referer = (string) $request->headers->get('referer', '');
        $routeParams = str_contains($referer, 'view=qa')
            ? ['tree' => $tree->id, 'view' => 'qa']
            : ['tree' => $tree->id];

        return redirect()->route('trees.show', $routeParams)
            ->with('success', "Admin override applied: measurement status set to {$result->status->value}.");
    }

    /**
     * Fetch on-demand Winnow scoring breakdown and vote/override audit history for a measurement.
     */
    public function audit(
        Request $request,
        Tree $tree,
        TreeMeasurement $treeMeasurement,
        WinnowClient $winnowClient,
    ): JsonResponse {
        $user = $request->user();
        $canAccessQaView = $user !== null && $user->canAny(['access expert panel', 'access admin panel', 'override measurement']);
        $canViewAudit = $user !== null
            && ($canAccessQaView || $treeMeasurement->user_id === $user->id);

        if (! $canViewAudit) {
            abort(403, 'You are not authorized to inspect this measurement audit trail.');
        }

        if ($treeMeasurement->winnow_submission_id === null || $treeMeasurement->validation_status === ValidationStatus::Unsubmitted) {
            return response()->json([
                'message' => 'This measurement has not been submitted to the validation service yet.',
            ], 404);
        }

        try {
            $result = $winnowClient->getResult((string) $treeMeasurement->winnow_submission_id);
        } catch (WinnowNotFoundException) {
            return response()->json([
                'message' => 'Validation record could not be found in Winnow.',
            ], 404);
        } catch (WinnowUnavailableException $exception) {
            Log::warning('Winnow unavailable while loading measurement audit details.', [
                'measurement_id' => $treeMeasurement->id,
                'submission_id' => $treeMeasurement->winnow_submission_id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'The validation service is temporarily unavailable. Please try again later.',
            ], 503);
        } catch (WinnowException $exception) {
            Log::error('Unexpected Winnow error while loading measurement audit details.', [
                'measurement_id' => $treeMeasurement->id,
                'submission_id' => $treeMeasurement->winnow_submission_id,
                'status_code' => $exception->statusCode,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to load validation audit details right now.',
            ], 502);
        }

        $voterIds = array_values(array_unique(array_map(
            static fn (ActiveVote $vote): string => $vote->userId,
            $result->votes,
        )));

        $usernamesById = $voterIds === []
            ? []
            : User::query()->whereIn('id', $voterIds)->pluck('username', 'id')->all();

        return response()->json([
            'submission_id' => $result->submissionId,
            'status' => $result->status->value,
            'confidence_score' => $result->confidenceScore,
            'trust_delta' => $result->trustDelta,
            'supersede_reason' => $result->supersedeReason,
            'created_at' => $result->createdAt,
            'thresholds' => [
                'auto_approve_min' => $result->thresholds->autoApproveMin,
                'manual_review_min' => $result->thresholds->manualReviewMin,
            ],
            'breakdown' => array_map(
                static fn (RuleBreakdown $rule): array => [
                    'rule' => $rule->rule,
                    'weight' => $rule->weight,
                    'score' => $rule->score,
                    'weighted_score' => $rule->weightedScore,
                    'details' => $rule->details,
                ],
                $result->breakdown,
            ),
            'required_validations' => array_map(
                static fn (RequiredValidation $tier): array => [
                    'review_tier' => $tier->reviewTier,
                    'threshold_score' => $tier->thresholdScore,
                    'blocked_roles' => $tier->blockedRoles,
                ],
                $result->requiredValidations,
            ),
            'votes' => array_map(
                static fn (ActiveVote $vote): array => [
                    'user_id' => $vote->userId,
                    'username' => $usernamesById[$vote->userId] ?? null,
                    'user_role' => $vote->userRole,
                    'vote' => $vote->vote,
                    'is_override' => $vote->isOverride,
                    'note' => $vote->note,
                    'created_at' => $vote->createdAt,
                ],
                $result->votes,
            ),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(TreeMeasurement $treeMeasurement)
    {
        //
    }
}
