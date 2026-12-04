<?php

namespace App\Http\Requests;

use App\Models\Pipeline;
use App\Rules\WorkspaceOwnedPath;
use Illuminate\Foundation\Http\FormRequest;

class StorePipelineRequest extends FormRequest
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
            'connection_id' => ['required', 'exists:connections,id'],
            'dataset_id' => ['nullable', 'exists:datasets,id'],
            'schedule' => ['required', 'in:manual,hourly,daily'],
            'status' => ['required', 'in:active,paused'],
            'rows' => ['required', 'integer', 'min:1', 'max:2000'],
            'mapping_mode' => ['required', 'in:auto,custom'],
            'source' => ['nullable', 'array'],
            'source.table' => ['nullable', 'string', 'max:120'],
            'source.query' => ['nullable', 'string', 'max:4000'],
            'source.json_path' => ['nullable', 'string', 'max:255'],
            'source.endpoint' => ['nullable', 'url', 'max:1000'],
            'source.path' => ['nullable', 'string', 'max:1000', new WorkspaceOwnedPath($this->existingSourcePath())],
            'source.delimiter' => ['nullable', 'string', 'size:1'],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * A pipeline's already-saved source path stays acceptable on edit.
     */
    private function existingSourcePath(): ?string
    {
        $pipeline = $this->route('pipeline');

        if (! $pipeline instanceof Pipeline) {
            return null;
        }

        return data_get($pipeline->config, 'source.path');
    }
}
