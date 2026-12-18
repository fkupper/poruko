<?php

namespace App\Http\Requests;

use App\Modules\Mcp\Services\McpTokenService;
use Illuminate\Foundation\Http\FormRequest;

class StoreMcpTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'expires_in_days' => [
                'nullable',
                'integer',
                'min:1',
                'max:' . McpTokenService::MAX_EXPIRES_IN_DAYS,
            ],
        ];
    }
}
