<?php

namespace App\Http\Controllers;

use App\Http\Requests\CastVoteRequest;
use App\Models\TreeMeasurement;
use App\Services\Winnow\Enums\VoteDecision;
use App\Services\Winnow\Exceptions\WinnowConflictException;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\Exceptions\WinnowNotEligibleException;
use App\Services\Winnow\Exceptions\WinnowNotFoundException;
use App\Services\Winnow\Exceptions\WinnowUnavailableException;
use App\Services\Winnow\WinnowClient;
use App\Services\Winnow\WinnowRoleMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

class ReviewVoteController extends Controller
{
    public function store(
        CastVoteRequest $request,
        string $submissionId,
        WinnowClient $winnowClient,
        WinnowRoleMapper $roleMapper,
    ): RedirectResponse {
        $user = $request->user();
        $validated = $request->validated();
        $decision = VoteDecision::from($validated['vote']);
        $mappedRole = $roleMapper->map($user);

        try {
            $result = $winnowClient->castVote(
                submissionId: $submissionId,
                userId: $user->id,
                vote: $decision,
                userTrustLevel: max(0, (int) $user->trust_level),
                userRole: $mappedRole,
                note: $validated['note'] ?? null,
            );
        } catch (WinnowNotEligibleException $exception) {
            return redirect()->back()
                ->with('error', $exception->getMessage() !== '' ? $exception->getMessage() : 'You are not eligible to vote on this submission.');
        } catch (WinnowConflictException $exception) {
            return redirect()->back()
                ->with('warning', 'This submission has already been finalized and can no longer be voted on.');
        } catch (WinnowNotFoundException $exception) {
            return redirect()->back()
                ->with('warning', 'This submission could not be found in the review service.');
        } catch (WinnowUnavailableException $exception) {
            Log::warning('Winnow service unavailable while casting vote.', [
                'submission_id' => $submissionId,
                'user_id' => $user->id,
                'status_code' => $exception->statusCode,
                'error' => $exception->getMessage(),
            ]);

            return redirect()->back()
                ->with('warning', 'The review service is temporarily unavailable. Please try again later.');
        } catch (WinnowException $exception) {
            Log::error('Unexpected Winnow error while casting vote.', [
                'submission_id' => $submissionId,
                'user_id' => $user->id,
                'status_code' => $exception->statusCode,
                'problem_type' => $exception->problemTypeSlug(),
                'error' => $exception->getMessage(),
            ]);

            return redirect()->back()
                ->with('error', 'Unable to record your vote right now.');
        }

        // Update local status immediately for UI responsiveness when voting finalized the submission,
        // deliberately leaving winnow_status_updated_at untouched so the incoming webhook (with trust_delta) is not blocked.
        if ($result->thresholdMet && $result->finalStatus !== null) {
            TreeMeasurement::query()
                ->where('winnow_submission_id', $submissionId)
                ->update(['validation_status' => $result->finalStatus->value]);

            return redirect()->back()->with(
                'success',
                sprintf(
                    'Vote recorded — submission finalized as %s (Approve: %d, Reject: %d).',
                    $result->finalStatus->value,
                    $result->currentVotes->approve,
                    $result->currentVotes->reject,
                ),
            );
        }

        $tally = sprintf(
            'Vote recorded (Approve: %d, Reject: %d).',
            $result->currentVotes->approve,
            $result->currentVotes->reject,
        );

        return redirect()->back()->with(
            'success',
            $result->message !== '' ? "{$tally} {$result->message}" : $tally,
        );
    }
}
