<?php

namespace App\Http\Requests;

use App\Rules\SafeAiBaseUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAiSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider' => ['nullable', 'string', 'max:60'],
            'base_url' => ['nullable', 'url', 'max:255', new SafeAiBaseUrl],
            'model' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:200'],
            'is_enabled' => ['boolean'],
            'managed_disabled' => ['boolean'],
        ];
    }
}
