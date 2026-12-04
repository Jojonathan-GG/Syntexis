<?php

namespace App\Http\Requests;

use App\Models\Connection;
use App\Rules\WorkspaceOwnedPath;
use App\Services\ConnectorCatalog;
use Illuminate\Foundation\Http\FormRequest;

class StoreConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:'.implode(',', ConnectorCatalog::types())],
            'status' => ['required', 'in:active,paused'],
            'config' => ['nullable', 'array'],
            'config.endpoint' => ['nullable', 'url'],
            'config.path' => ['nullable', 'string', 'max:1000', new WorkspaceOwnedPath($this->existingPath())],
            'config.original_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * A connection's already-saved path stays acceptable on edit.
     */
    private function existingPath(): ?string
    {
        $connection = $this->route('connection');

        if (! $connection instanceof Connection) {
            return null;
        }

        return data_get($connection->config, 'path');
    }
}
