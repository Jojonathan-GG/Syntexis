<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\Ingestion\CsvInspector;
use App\Services\Ingestion\IngestionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class ConnectionUploadController extends Controller
{
    /**
     * Directory (relative to the private disk) that owns a workspace's uploads.
     */
    public static function directoryFor(?int $organizationId): string
    {
        return "organizations/{$organizationId}/uploads";
    }

    public function store(Request $request, CsvInspector $inspector): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $organizationId = Organization::currentId();
        $file = $request->file('file');
        $directory = self::directoryFor($organizationId);
        $path = $file->store($directory, 'local');

        try {
            $metadata = $inspector->inspect(Storage::disk('local')->path($path));
        } catch (IngestionException $exception) {
            Storage::disk('local')->delete($path);

            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'rows' => $metadata['rows'],
            'columns' => $metadata['columns'],
            'size' => $file->getSize(),
        ]);
    }

    public function destroy(Request $request): Response
    {
        $request->validate([
            'path' => ['required', 'string'],
        ]);

        $path = (string) $request->input('path');
        $prefix = self::directoryFor(Organization::currentId()).'/';

        if (str_starts_with($path, $prefix) && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        return response()->noContent();
    }
}
