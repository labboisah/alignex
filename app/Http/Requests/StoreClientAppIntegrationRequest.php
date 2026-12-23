<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreClientAppIntegrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'in:php,java,python,go,rust,other'],
            'result_webhook_url' => ['required', 'url', 'max:2048'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateWebhookUrl($validator, 'result_webhook_url');
            },
        ];
    }

    private function validateWebhookUrl(Validator $validator, string $field): void
    {
        $url = $this->input($field);
        if (! is_string($url)) {
            return;
        }

        $parts = parse_url($url);
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            $validator->errors()->add($field, 'Use an HTTPS webhook URL on the default port without credentials, query, or fragment.');
        }
    }
}
