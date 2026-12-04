<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AiChatRequest extends FormRequest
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
            'messages' => ['required', 'array', 'min:1', 'max:40'],
            'messages.*.role' => ['required', 'in:system,user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:8000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $total = collect($this->input('messages', []))
                    ->sum(fn ($message): int => strlen((string) ($message['content'] ?? '')));

                if ($total > 32000) {
                    $validator->errors()->add(
                        'messages',
                        'The combined conversation may not exceed 32000 characters.',
                    );
                }
            },
        ];
    }
}
