<?php

namespace App\Http\Controllers;

use App\Enums\ValidationStatus;
use App\Http\Requests\StoreTreeMeasurementRequest;
use App\Http\Requests\UpdateTreeMeasurementRequest;
use App\Models\Tree;
use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\Exceptions\WinnowUnavailableException;
use App\Services\Winnow\Exceptions\WinnowValidationException;
use App\Services\Winnow\MeasurementSubmissionService;
use Illuminate\Support\Facades\DB;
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
     * Remove the specified resource from storage.
     */
    public function destroy(TreeMeasurement $treeMeasurement)
    {
        //
    }
}
