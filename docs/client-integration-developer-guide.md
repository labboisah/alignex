# AlignEx Client Website Integration Guide

This guide is for developers integrating a client-owned exam website with AlignEx. It walks through integration setup, publishing an exam package, launching candidates, checking delivery, and receiving signed results.

The API is language-neutral HTTPS + JSON. Examples use `curl` for HTTP and PHP 8 for package hashing and webhook verification; the same contract works with Java, Python, Go, Rust, or another server-side stack.

> **Current scope:** This guide covers online delivery using a package pushed from the client website to AlignEx. Offline Center Server fetching and synchronization are not implemented yet.

## 1. Understand the integration flow

1. The client continues to own its organizations, candidate records, question authoring, paper generation, and exam administration.
2. A client backend publishes an immutable exam revision to AlignEx.
3. AlignEx creates the delivery exam and candidate attempts.
4. The client backend requests a short-lived launch link when a candidate is ready.
5. The candidate completes the exam on AlignEx.
6. AlignEx sends a signed result callback to the client's server. The client stores the event and updates its own records.

The client does not need to install an AlignEx package or copy AlignEx's database schema. Do not send API credentials or answer keys to browser code.

## 2. Register an integration and configure secrets

An AlignEx organization administrator opens the organization's **Integrations** page, creates a client app, and enters the HTTPS result callback URL. The callback URL must use the default HTTPS port and cannot contain user information, a query string, or a fragment.

AlignEx shows these values once when the app is created or its credentials are rotated:

- **Bearer token:** `<client_id>.<secret>`, used by the client backend for AlignEx API calls.
- **Webhook secret:** used by the client backend to verify result callbacks.

Store both values in the client server's secret manager or environment configuration. They are separate secrets and must never be embedded in JavaScript, mobile apps, candidate URLs, source control, or logs.

Example server-side environment configuration:

```dotenv
ALIGNEX_BASE_URL=https://alignex.example.com
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>
```

Changing the webhook URL or rotating credentials in the AlignEx console may affect pending callbacks. After rotation, update both client-side secrets together and deploy them promptly. Credential rotation invalidates the previous bearer token and webhook secret.

## 3. Verify the connection

Make a server-to-server request before publishing any exam:

```bash
curl --fail-with-body \
  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \
  -H "Accept: application/json" \
  "${ALIGNEX_BASE_URL}/api/integrations/v1/me"
```

A successful response contains the registered app identity, organization, available scopes, status, and supported contract version:

```json
{
  "integration": {
    "client_id": "00000000-0000-4000-8000-000000000000",
    "name": "Client Exams",
    "organization": {"id": 12, "name": "Example Organization"},
    "scopes": [
      "exam-packages:publish",
      "delivery-status:read",
      "candidate-launch:issue",
      "results:receive"
    ],
    "status": "active"
  },
  "contract_version": "alignex.exam-package.v1"
}
```

Treat `401` as an invalid, revoked, or incorrectly configured bearer token. Do not retry an authentication error indefinitely; check the configured token and the integration status.

## 4. Prepare an exam package

Publish a complete exam revision once it is ready for delivery. The initial contract supports:

- Online delivery only.
- Single-choice, multiple-choice, and true/false questions.
- Fixed candidate papers with a client-selected question and option order.
- One attempt per candidate per package revision.
- Up to 1,000 candidates and 500 questions per package.
- A request body limit of 10 MiB.

Essay marking, media, negative marking, adaptive exams, and client-controlled attempt policies other than one attempt are not supported in this version. Unsupported fields are rejected; do not include extra properties.

Each package must include:

- `contract_version`, `package_id`, `revision`, and `package_hash`.
- Exam metadata: `external_id`, `title`, `category`, `delivery_mode`, `starts_at`, `ends_at`, `duration_minutes`, `attempt_limit`, `pass_mark`, and optional `timezone`.
- Candidate identity and contact fields, plus each candidate's fixed `paper`.
- All referenced questions and options, including `is_correct` values needed for AlignEx scoring.

Allowed exam categories are `terminal`, `recruitment`, `assessment`, `certification`, `professional`, `practice`, and `general`. Use ISO 8601 timestamps with an explicit timezone (UTC `Z` is recommended). Send marks and pass marks as decimal strings, such as `"10.00"`, to avoid floating-point differences during package hashing.

### Package example

The example omits `package_hash` initially; calculate it as described in the next section, then add it to the request.

```json
{
  "contract_version": "alignex.exam-package.v1",
  "package_id": "recruitment-2026-001",
  "revision": 1,
  "exam": {
    "external_id": "exam-001",
    "title": "Recruitment Assessment",
    "category": "recruitment",
    "delivery_mode": "online",
    "starts_at": "2026-12-24T09:00:00Z",
    "ends_at": "2026-12-24T12:00:00Z",
    "duration_minutes": 60,
    "attempt_limit": 1,
    "pass_mark": "10.00",
    "timezone": "UTC"
  },
  "candidates": [{
    "external_id": "candidate-001",
    "candidate_number": "C-001",
    "first_name": "Ada",
    "last_name": "Lovelace",
    "email": "ada@example.test",
    "paper": [{
      "question_external_id": "question-001",
      "question_order": 1,
      "option_order": ["option-b", "option-a"]
    }]
  }],
  "questions": [{
    "external_id": "question-001",
    "question_type": "single_choice",
    "prompt": "Choose the correct answer.",
    "marks": "10.00",
    "options": [
      {"external_id": "option-a", "text": "Correct", "is_correct": true},
      {"external_id": "option-b", "text": "Other", "is_correct": false}
    ]
  }]
}
```

Important validation rules:

- Candidate and question external IDs must be unique within the package.
- Each candidate paper must reference package questions and use unique question IDs and order numbers.
- If a question has options, each candidate's `option_order` must include every option exactly once.
- Single-choice and true/false questions require at least two options and exactly one correct option. Multiple-choice requires at least two options and at least one correct option.
- The exam `pass_mark` cannot exceed any candidate paper's total marks.

Correctness data is required in the server-to-server publish request so AlignEx can score the attempt. AlignEx must not expose it through candidate-facing exam APIs.

## 5. Calculate the canonical package hash

The `package_hash` is SHA-256 over the UTF-8 JSON package **without** its `package_hash` property. Before encoding:

1. Sort every object's keys lexicographically, recursively.
2. Preserve array order exactly; array order is meaningful for candidates, questions, papers, and options.
3. Encode compact JSON without insignificant whitespace, using unescaped Unicode and slashes.
4. Hash the resulting UTF-8 bytes and represent the digest as 64 lowercase hexadecimal characters.

PHP 8 example:

```php
function canonicalizePackageValue(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    if (array_is_list($value)) {
        return array_map('canonicalizePackageValue', $value);
    }

    ksort($value, SORT_STRING);
    foreach ($value as $key => $child) {
        $value[$key] = canonicalizePackageValue($child);
    }

    return $value;
}

function packageHash(array $package): string
{
    unset($package['package_hash']);

    $canonicalJson = json_encode(
        canonicalizePackageValue($package),
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );

    return hash('sha256', $canonicalJson);
}

$package['package_hash'] = packageHash($package);
```

Keep the exact package object used to calculate the hash and send it unchanged. Do not reformat decimal strings, reorder arrays, normalize text, or modify fields between hashing and publishing.

## 6. Publish the package

Publish from the client backend, never from a browser:

```bash
curl --fail-with-body \
  -X POST "${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages" \
  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  --data-binary @exam-package.json
```

Success response:

```json
{
  "status": "accepted",
  "package_id": "recruitment-2026-001",
  "revision": 1,
  "package_hash": "<sha256>",
  "exam_id": "<alignex-exam-id>",
  "candidate_count": 1,
  "launch_endpoint": "https://alignex.example.com/api/integrations/v1/candidate-launches"
}
```

The first successful publish returns `201 Created`. Repeating the exact same package identity and content is idempotent and returns `200 OK`. Reusing the same `(package_id, revision)` with different content returns `409 Conflict`. To change a published exam, publish a higher revision with a new hash; a revision with a started attempt cannot be replaced.

Laravel backend example:

```php
use Illuminate\Support\Facades\Http;

$response = Http::acceptJson()
    ->withToken(config('services.alignex.token'))
    ->post(
        rtrim(config('services.alignex.base_url'), '/').'/api/integrations/v1/exam-packages',
        $package,
    );

if ($response->failed()) {
    // Persist the response status and validation details for operator review.
    throw new RuntimeException('AlignEx package publish failed: '.$response->body());
}

$acknowledgement = $response->json();
```

Persist the package ID, revision, hash, and AlignEx exam ID from the acknowledgement in the client's own system. For transient network errors, retry the same exact request; do not generate a different revision unless the exam content changed.

## 7. Issue a candidate launch link

When a candidate is ready, call the launch endpoint from the client backend:

```bash
curl --fail-with-body \
  -X POST "${ALIGNEX_BASE_URL}/api/integrations/v1/candidate-launches" \
  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  --data '{
    "package_id": "recruitment-2026-001",
    "revision": 1,
    "external_candidate_id": "candidate-001"
  }'
```

Response:

```json
{
  "package_id": "recruitment-2026-001",
  "revision": 1,
  "external_candidate_id": "candidate-001",
  "launch_url": "https://alignex.example.com/exam/login#launch_token=<one-time-token>",
  "expires_at": "2026-12-24T09:05:00Z"
}
```

Redirect the candidate's browser to the returned `launch_url`. The link expires after five minutes or at the exam end time, whichever comes first, and can be used once. If it expires or the candidate needs to resume an in-progress attempt, request a fresh link. A replacement invalidates the earlier link. Do not log, analytics-track, or persist the token from the URL fragment.

AlignEx owns the candidate's session, timer, answer receipt, and submission. The client should use the result callback and delivery-status endpoint—not browser state—to determine whether an attempt is complete.

## 8. Check package and candidate delivery status

The client backend can poll status using its own package identity:

```bash
curl --fail-with-body \
  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \
  -H "Accept: application/json" \
  "${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages/recruitment-2026-001/1"
```

The response contains the package status, candidate attempt state, and result callback delivery state. Attempt statuses include `not_started`, `in_progress`, `submitted`, `auto_submitted`, and `disqualified`; callback status is `not_queued`, `pending`, or `delivered`.

```json
{
  "package_id": "recruitment-2026-001",
  "revision": 1,
  "package_hash": "<sha256>",
  "status": "in_progress",
  "candidate_count": 1,
  "completed_count": 0,
  "candidates": [{
    "external_candidate_id": "candidate-001",
    "status": "in_progress",
    "result_status": null,
    "submitted_at": null,
    "result_delivery_status": "not_queued",
    "result_delivery_attempts": 0
  }]
}
```

Use the status endpoint to reconcile missed callbacks or display delivery state to client administrators. Callback delivery failures are retried by AlignEx and can also be inspected or manually retried by an AlignEx organization administrator.

## 9. Receive and verify result callbacks

Implement the result endpoint on the client server before publishing exams. AlignEx sends:

- `X-AlignEx-Event-Id`: stable identifier for deduplication.
- `X-AlignEx-Signature`: `t=<unix timestamp>,v1=<hex HMAC-SHA256>`.
- A JSON body with package identity, external candidate ID, delivery status, and result fields.

The signature is calculated over the exact raw request body:

```text
HMAC-SHA256(webhook_secret, timestamp + "." + raw_request_body)
```

PHP verification example:

```php
$rawBody = file_get_contents('php://input');
$header = $_SERVER['HTTP_X_ALIGNEX_SIGNATURE'] ?? '';

if (! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $matches)) {
    http_response_code(401);
    exit;
}

$timestamp = $matches[1];
$providedSignature = $matches[2];

// Reject old or future-dated requests; adjust the tolerance to your security policy.
if (abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit;
}

$expectedSignature = hash_hmac(
    'sha256',
    $timestamp.'.'.$rawBody,
    getenv('ALIGNEX_WEBHOOK_SECRET'),
);

if (! hash_equals($expectedSignature, $providedSignature)) {
    http_response_code(401);
    exit;
}

$eventId = $_SERVER['HTTP_X_ALIGNEX_EVENT_ID'] ?? '';
$event = json_decode($rawBody, true, flags: JSON_THROW_ON_ERROR);
if ($eventId === '' || ! hash_equals($eventId, (string) ($event['event_id'] ?? ''))) {
    http_response_code(400);
    exit;
}

// In one database transaction:
// 1. Insert the event into a durable inbox with a unique constraint on event_id.
// 2. If event_id already exists with the same body, treat it as an acknowledged retry.
// 3. If the ID exists with different content, reject and alert.
// 4. Update the client's attempt/result records.

http_response_code(200); // Acknowledge only after durable storage succeeds.
```

The event inbox should have a unique constraint on `event_id`. AlignEx delivers callbacks at least once, so duplicate deliveries are expected. Return a `2xx` response only after the event and its effects are durably recorded; return a non-`2xx` response for temporary failures so AlignEx can retry. Never trust an unsigned body or update a result before signature verification.

Completed attempt example:

```json
{
  "event_id": "alignex-result-<attempt-id>",
  "event_type": "exam.attempt.completed",
  "contract_version": "alignex.result.v1",
  "integration_id": "<client-id>",
  "package": {
    "package_id": "recruitment-2026-001",
    "revision": 1,
    "package_hash": "<sha256>",
    "external_exam_id": "exam-001"
  },
  "candidate": {"external_id": "candidate-001"},
  "delivery": {
    "attempt_id": "<alignex-attempt-id>",
    "exam_id": "<alignex-exam-id>",
    "status": "submitted",
    "submitted_at": "2026-12-24T09:42:00+00:00"
  },
  "result": {
    "status": "passed",
    "score": "10.00",
    "total_marks": "10.00",
    "percentage": "100.00",
    "grade": "A",
    "result_hash": "<result-hash>"
  }
}
```

Disqualified attempts use `event_type: "exam.attempt.disqualified"` and include `delivery.disqualified_at` and `delivery.disqualification_reason`. Their result status is `disqualified`, and score fields are `null`. Neither callback type includes candidate answers or per-question correctness.

## 10. Handle errors and retries

| HTTP status | Meaning | Client action |
| --- | --- | --- |
| `401` | Missing, invalid, or revoked bearer token | Check the server secret and integration status; do not retry unchanged credentials. |
| `403` | Integration lacks the required scope or its organization is inactive | Ask an AlignEx administrator to check integration setup. |
| `409` | Package revision conflict or unavailable candidate/package state | Reconcile the package identity and attempt status before retrying. |
| `413` | Package body exceeds the 10 MiB limit | Reduce the package size; do not retry unchanged content. |
| `422` | Invalid package fields, unsupported values, or incorrect hash | Show field errors to an operator and correct the source exam/package. |
| `429` | Per-integration request limit reached | Respect `Retry-After` when present and retry with backoff. |
| `5xx` or network timeout | Temporary service or network failure | Retry the same publish request with exponential backoff; use the same package ID, revision, and content. |

General integration routes are limited to 120 requests per minute per app; package publishing is limited to 10 requests per minute per app. Do not poll status continuously; use a reasonable interval and prefer the result callback for completion.

## 11. Production checklist

- [ ] Keep the bearer token and webhook secret in server-only secret storage.
- [ ] Use HTTPS and redact authorization headers, launch tokens, and signatures from logs.
- [ ] Hash the exact package object that will be sent; preserve array order and decimal strings.
- [ ] Store AlignEx package acknowledgements and reconcile them with the client's exam revision.
- [ ] Request launch links just before candidate start; do not reuse or cache them.
- [ ] Verify webhook signatures against the raw body using constant-time comparison.
- [ ] Deduplicate callbacks by event ID and persist before acknowledging.
- [ ] Reconcile pending callbacks through the status endpoint and AlignEx admin delivery history.
- [ ] Rotate credentials through the AlignEx console and deploy both new secrets together.

## 12. API reference

| Method | Endpoint | Purpose |
| --- | --- | --- |
| `GET` | `/api/integrations/v1/me` | Verify credentials and inspect integration scopes. |
| `POST` | `/api/integrations/v1/exam-packages` | Publish an immutable exam package revision. |
| `GET` | `/api/integrations/v1/exam-packages/{package_id}/{revision}` | Read package, attempt, and callback delivery status. |
| `POST` | `/api/integrations/v1/candidate-launches` | Issue a one-time candidate launch link. |

For the architectural boundary, exact package contract, and future offline-center direction, see [External Client Exam Delivery Integration](external-client-exam-delivery-integration.md).
