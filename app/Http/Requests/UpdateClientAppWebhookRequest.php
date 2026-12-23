<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateClientAppWebhookRequest extends FormRequest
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
            'result_webhook_url' => ['required', 'url', 'max:2048'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $url = $this->input('result_webhook_url');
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
                    $validator->errors()->add('result_webhook_url', 'Use an HTTPS webhook URL on the default port without credentials, query, or fragment.');
                }
            },
        ];
    }
}
