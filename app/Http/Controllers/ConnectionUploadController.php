<?php

namespace App\Http\Controllers;

use App\Models\ConnectionFile;
use App\Models\Organization;
use App\Services\Ingestion\CsvInspector;
use App\Services\Ingestion\IngestionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ConnectionUploadController extends Controller
{
    /**
     * Directory (relative to the workspace's upload namespace) that owns
     * a workspace's uploads.
     */
    public static function directoryFor(?int $organizationId): string
    {
        return ConnectionFile::directoryFor($organizationId);
    }

    public function store(Request $request, CsvInspector $inspector): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $organizationId = Organization::currentId();
        $file = $request->file('file');
        $path = self::directoryFor($organizationId).'/'.$file->hashName();

        try {
            // Inspect the uploaded temp file directly; nothing touches the
            // (ephemeral) local disk.
            $metadata = $inspector->inspect($file->getRealPath());
        } catch (IngestionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        // Persist the contents in the database so uploads survive redeploys.
        ConnectionFile::updateOrCreate(
            ['path' => $path],
            [
                'organization_id' => $organizationId,
                'original_name' => $file->getClientOriginalName(),
                'size' => (int) $file->getSize(),
                'contents' => (string) file_get_contents($file->getRealPath()),
            ],
        );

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

        if (str_starts_with($path, $prefix)) {
            ConnectionFile::where('path', $path)->delete();
        }

        return response()->noContent();
    }
}
