<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportUploadRequest;
use App\Jobs\ProcessMalImport;
use App\Services\MalImportService;
use App\Support\RunningImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ImportController extends Controller
{
    public function show(Request $request): Response
    {
        $userId = $request->user()->id;
        $running = RunningImport::get($userId);

        // The result is shown once more on coming back; after that the page starts empty.
        if ($running !== null && RunningImport::isOver($running)) {
            RunningImport::forget($userId);
        }

        return Inertia::render('ImportPage', [
            'running' => $running,
        ]);
    }

    public function upload(ImportUploadRequest $request, MalImportService $importService): JsonResponse
    {
        $file = $request->file('file');

        try {
            $result = $importService->parse($file->getRealPath(), $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function confirm(Request $request, MalImportService $importService): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'overwrite_existing' => ['boolean'],
        ]);

        $user = $request->user();
        $token = $request->input('token');
        $overwrite = $request->boolean('overwrite_existing', false);
        $entries = $importService->getPreview($user->id, $token);

        if ($entries === null) {
            return response()->json(['error' => 'Import session expired. Please upload again.'], 422);
        }

        // Small imports run in the request, but only when every title is
        // already in the catalogue: fetching missing ones from AniList can
        // sleep on its rate limit, so those go to the queue (card 5707).
        if (count($entries) <= 200 && $importService->missingMalIds($entries) === []) {
            try {
                $result = $importService->processEntries($user, $token, $overwrite);
            } catch (\RuntimeException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return response()->json([
                'status' => 'done',
                'result' => $result,
            ]);
        }

        // Two at once would write the same titles, and only one can be shown.
        $running = RunningImport::get($user->id);
        if ($running !== null && ! RunningImport::isOver($running)) {
            return response()->json(['error' => 'Another import is still running. Wait until it is done, then try again.'], 409);
        }

        $importService->keepPreview($user->id, $token, $entries);
        RunningImport::put($user->id, $token, 'pending', 0, count($entries));

        ProcessMalImport::dispatch($user->id, $token, $overwrite);

        return response()->json([
            'status' => 'pending',
            'token' => $token,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $progress = RunningImport::get($request->user()->id);

        if ($progress === null) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($progress);
    }
}
