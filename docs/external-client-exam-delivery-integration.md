# External Client Exam Delivery Integration

**Status:** Online integration foundation implemented; offline Center Server integration remains the next implementation milestone.

For the step-by-step client-server setup, package publishing examples, launch flow, and webhook verification code, see the [Client Website Integration Developer Guide](client-integration-developer-guide.md).

## 1. Purpose

Allow a client to manage its organization, candidates, questions, paper generation, and exam configuration in its own application, then use AlignEx only for exam delivery and return of delivery results.

The client application may use PHP, Java, Python, Go, Rust, or another stack. The integration contract is language-neutral HTTP + JSON. Client-side SDKs and plugins are optional conveniences, not requirements.

## 2. Ownership and system boundaries

| Responsibility | Authority |
| --- | --- |
| Client organization, candidates, question bank, exam setup, paper generation, and candidate assignment | Client application |
| Published exam revision and source external IDs | Client application |
| Candidate session, delivery timing, answer receipt, submission, and delivery audit | AlignEx |
| Local delivery state while a center is disconnected | Activated AlignEx Center Server |
| Official result calculation from the published scoring data | AlignEx |
| Result publication to the client's candidates | Client application, unless separately agreed |
| AlignEx Center Server download, activation, release, and license | AlignEx platform |

AlignEx must never require direct access to the client's database. The client does not need to reproduce AlignEx's schema. AlignEx imports each published package into its own delivery records.

## 3. Delivery modes

### 3.1 Online

1. A client administrator publishes a ready exam revision to AlignEx using the integration API.
2. AlignEx validates the complete package, creates an immutable delivery revision, and returns its status and AlignEx identifiers.
3. Candidates launch the exam on AlignEx using the configured candidate-authentication flow.
4. AlignEx records and scores the attempt.
5. AlignEx durably queues a signed result event and delivers it to the registered client result endpoint. The client acknowledges and stores the result in its own system.

### 3.2 Offline center

1. The administrator downloads and activates an AlignEx Center Server through the AlignEx platform.
2. The activation binds the local server to the authorized organization and client integration. AlignEx activation credentials and client-app credentials are separate.
3. The administrator selects a published exam and center assignment in the client application.
4. The local server authenticates to the client's package API and fetches the published revision and assigned candidate papers. The client API must be reachable from the center server during this fetch, or the package must be provisioned before the center becomes disconnected.
5. The local server verifies the package, persists it locally, and delivers the exam to candidates over the center LAN.
6. Candidate answers and events are stored locally during the exam. The local server queues completed attempts durably.
7. Once connected, the local server synchronizes completed attempts to AlignEx. AlignEx validates and records them, then delivers result events to the client application using the same durable result-outbox flow as online delivery.

The center server must not need the client website during an active disconnected exam. Package and candidate assignment changes after import do not alter that local exam revision.

## 4. Integration configuration for multiple client apps

An AlignEx organization may register multiple client applications. Each registration is an independent integration with:

- Display name and client platform/stack metadata.
- Owning AlignEx organization and status (pending, active, suspended, revoked).
- Supported contract version and delivery modes.
- Separate credentials, scopes, endpoint allowlists, and webhook configuration.
- Center-server assignments allowed for that integration.
- Last successful authentication, package fetch, result delivery, and health status.

Credentials must not be shared between client apps, even when they belong to the same organization. Credentials are scoped to one integration and can be rotated or revoked without affecting other registrations.

The AlignEx Integration Console should support registration, credential rotation/revocation, endpoint configuration, connection testing, package history, delivery status, and result-delivery retry visibility. It does not create or alter tables in a client's application.

## 5. Client-side integration options

The API is the required integration surface. The client can implement it in any stack using ordinary HTTPS requests.

Optional client-side deliverables may include:

- OpenAPI specification and language-neutral examples.
- SDKs for selected languages.
- Framework-specific connectors that add routes, configuration, integration-only tables, and an admin UI.
- A separately deployed connector service for clients that do not want integration code inside their main application.

A framework connector may add only its own integration metadata, ID mapping, delivery status, webhook inbox, or retry/outbox tables. It must not assume it can safely transform an arbitrary pre-existing client schema. If the client has no exam-management data model, that client must either build one or use AlignEx's own management UI; a connector is not automatically a full exam-authoring system.

## 6. Package contract

Publish a versioned, language-neutral contract (for example, `alignex.exam-package.v1`) with a formal JSON Schema/OpenAPI definition.

The first online implementation uses these endpoints:

- `GET /api/integrations/v1/me` verifies an integration token and returns its identity and scopes.
- `POST /api/integrations/v1/exam-packages` publishes one immutable exam revision with its candidates, questions, and fixed candidate papers.
- `GET /api/integrations/v1/exam-packages/{package_id}/{revision}` returns package and candidate attempt status for that integration.
- `POST /api/integrations/v1/candidate-launches` issues a five-minute, single-use AlignEx launch link for one assigned candidate.

All integration API requests use `Authorization: Bearer <client_id>.<secret>`. Each registered app has a separate random secret; AlignEx stores only its SHA-256 hash. The webhook signing secret is separate and is shown only when the app is created or its credentials are rotated.

The client may request a fresh launch link for an assigned candidate whose attempt is not started or is already in progress. Every issued link is single-use; issuing a replacement invalidates the previous link and permits the candidate to resume using the current attempt state.

The initial contract supports traditional single-choice, multiple-choice, and true/false questions; online delivery; and one attempt per candidate per package revision. Essay marking, media, negative marking, and adaptive exams are not supported by this first slice. Unsupported modes and attempt policies are rejected rather than silently altered.

Every package must include:

- Client `package_id`, immutable `revision`, `package_hash`, and `contract_version`. The integration identity is derived from the authenticated credential; it is not trusted from the request body.
- Exam identity, title, timezone, start/end window, duration, attempt policy, and delivery mode.
- Candidate external IDs and required candidate attributes, eligibility, and assignment.
- Client-generated fixed candidate papers, including question/option external IDs, presentation order, marks, and supported media references.
- Scoring configuration and answer-key data needed by AlignEx, in the protected scoring portion of the package.
- The scheduled exam window. Package expiry is bounded by the exam end time for online delivery; offline package leases are a separate Center Server concern.

For the first implementation, each candidate entry includes a `paper` array of `{question_external_id, question_order, option_order}` records. `questions` contains the corresponding prompt, question type, marks, and options with correctness data. This lets AlignEx preserve the client's generated paper and option order while building its internal delivery records.

`package_hash` is SHA-256 over the UTF-8 JSON package excluding the `package_hash` field, after recursively sorting object keys lexicographically while preserving array order. This canonicalization rule must be identical across client languages.

The current request also requires `exam.pass_mark`. Candidate paper totals are calculated from each referenced question's marks, and the pass mark must not exceed any assigned paper's total.

Example request shape (the hash is computed after assembling the other fields):

```json
{
  "contract_version": "alignex.exam-package.v1",
  "package_id": "recruitment-2026-001",
  "revision": 1,
  "package_hash": "<64 lowercase hexadecimal characters>",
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

Send the package with `Authorization: Bearer <client_id>.<secret>` and `Content-Type: application/json`. The package endpoint currently rejects bodies larger than 10 MiB, supports at most 1,000 candidates and 500 questions, and is limited to 10 publish requests per integration per minute.

The client-generated candidate paper is authoritative for what the candidate sees. AlignEx must not silently regenerate or change the client's fixed paper. AlignEx may reject unsupported question types, settings, media, or scoring rules with field-specific validation errors.

Candidate-facing responses must contain only the fields needed to write the exam. Correct answers, correctness flags, scoring rubrics, and private scoring metadata must not be exposed through candidate APIs or offline client payloads. If a local server needs scoring data to calculate results while disconnected, keep it in a protected local scoring store, separate from candidate-delivery data.

### 6.1 Idempotency and immutability

- `(integration_id, package_id, revision)` identifies one immutable package.
- Repeating an identical publish/fetch operation returns the existing acknowledgement.
- Reusing that identity with a different hash returns a conflict; it must never overwrite an accepted package.
- Changes made by the client create a new revision.
- A revision with an active or completed attempt cannot be edited or replaced.
- Package import and delivery-attempt creation must be transactional and auditable.

## 7. API responsibilities

Exact routes and schemas are implementation work; the following is the required contract surface.

### 7.1 Client to AlignEx

- Register/validate integration credentials through the AlignEx Integration Console.
- Verify credentials and retrieve the registered integration identity through `GET /api/integrations/v1/me`.
- Publish an online package and retrieve its validation/import status.
- Query delivery status and retrieve AlignEx identifiers.
- Receive/reconcile result event IDs and report results stored by the client.

### 7.2 AlignEx Center Server to client application

The client connector/API must provide:

- A protected endpoint for the activated center server to fetch an authorized package revision and candidate assignments.
- A way to list or poll packages assigned to that server/center, or an equivalent explicit package reference configured by an administrator.
- A result acknowledgement endpoint if the chosen delivery architecture requires direct client receipt; in the recommended architecture the server uploads to AlignEx and AlignEx delivers results to the client.

The client app must not expose an unauthenticated package endpoint or database connection. Package fetch authorization must check integration, organization, revision, center assignment, and package status.

### 7.3 AlignEx to client result callback

Result callbacks must include a unique event ID, integration and package identity, revision/hash, client external IDs, AlignEx delivery/attempt IDs, terminal status, submission time, and the agreed result fields. Submitted and auto-submitted attempts use `exam.attempt.completed`; disqualified attempts use `exam.attempt.disqualified`, include the disqualification timestamp/reason, and do not include score fields. Detailed answers or per-question results are returned only when explicitly included in the integration's authorized result scope.

Callbacks are at-least-once. AlignEx sends `X-AlignEx-Event-Id` and `X-AlignEx-Signature: t=<unix timestamp>,v1=<HMAC-SHA256 hex>`, where the signature is calculated over `<timestamp>.<raw JSON body>` using the per-integration webhook secret. The client must reject stale timestamps, compare signatures in constant time, deduplicate by event ID, and acknowledge only after durable storage. AlignEx persists the event and callback destination in an outbox before attempting delivery and retries transient failures without changing the payload. A reused event ID with changed content is rejected and audited.

The initial `alignex.result.v1` callback includes package/revision/hash, external candidate ID, AlignEx attempt identity/status/timestamps, and score/total/percentage/grade/result hash. It does not include candidate answers or per-question correctness data. Callback delivery status and manual retry are available from the organization integration page.

## 8. Authentication and data protection

- Use TLS for every external request.
- Use a unique credential per integration, with least-privilege scopes (for example, `packages:publish`, `packages:read`, `results:receive`, `status:read`).
- The initial credential format is a random per-app bearer token: `Authorization: Bearer <client_id>.<secret>`. AlignEx stores only a SHA-256 hash of the high-entropy secret, displays it once, scopes it to one integration, and supports rotation and revocation.
- Require TLS, redact authorization headers from logs, rate-limit each integration, and use idempotency keys and package hashes for write requests. OAuth2 or request signing can be added later without changing the package contract.
- Keep secrets out of browser code, candidate URLs, logs, source control, and package manifests.
- Result callback URLs must be HTTPS on the default port, without user-info, query strings, or fragments. AlignEx rejects redirects and checks DNS results against private/reserved address ranges before delivery; production deployments should also enforce outbound network egress restrictions.
- Authenticate the Center Server to AlignEx activation separately from its package-fetch credential for the client application.
- Bind offline packages to organization, integration, server/center, package revision, and expiry; verify the signed manifest and content hash before import and before exam start.
- Keep candidate payloads and private scoring data separated at rest and in all APIs.
- Log credential changes, package publish/import/rejection, server activation, candidate delivery, answer/submission events, result callbacks, and administrative retries.
- Apply per-integration rate limits, payload-size limits, schema validation, and request timeouts.

## 9. Persistence design

AlignEx owns all delivery persistence. Additive migrations should introduce or extend records for:

- Integration registrations and scoped credential metadata.
- External package identity, immutable revisions, content hash, validation status, and import status.
- External-to-AlignEx entity mappings for exams, candidates, questions, papers, and attempts.
- Center-server-to-integration/package authorization.
- Durable result outbox and callback attempts, including last error and next retry.
- Audit events for external integration actions.

Use unique constraints for integration identity, package/revision identity, external IDs within an integration, and result event IDs. Store package revision snapshots or immutable references sufficient to reproduce what was delivered. Do not duplicate source authoring data into mutable AlignEx question banks unless a separate product requirement calls for that.

The client connector, if provided, owns only its optional integration state. It may keep the external/AlignEx ID mapping and result inbox, but no particular client-side schema is required by AlignEx.

## 10. Offline Center Server requirements

- Download and activate through the existing AlignEx server-release and activation lifecycle.
- Bind activation to the permitted organization, integration, and center assignment without making activation imply access to every client integration.
- Fetch packages from the client's HTTPS API using the integration-specific read credential.
- Verify contract version, signature/hash, package expiry, candidate assignments, and center authorization before import.
- Persist a complete local snapshot before marking a package ready; interrupted fetches must not expose a partial exam.
- Keep answers, events, and pending uploads durable across restart. Use stable upload/event IDs so retries are idempotent.
- Treat the local server as authoritative for timing and attempt state during the disconnected session.
- On reconnect, synchronize immutable attempt data to AlignEx; do not allow client-supplied scores or status fields to override server-verified evidence.
- Display pending, accepted, rejected, and retryable result-sync states to the center administrator.
- Do not delete accepted local evidence until the configured retention/backup policy permits it.

## 11. Failure and lifecycle behavior

Package lifecycle:

```text
draft (client) -> published -> validating -> accepted | rejected
accepted -> assigned -> imported (center) -> in_progress -> completed
completed -> results_pending -> results_delivered
```

Required behavior:

- Validation rejection returns machine-readable error codes and field paths; it must not create a partially usable exam.
- Network failure during publish, fetch, or result delivery is retryable with the same idempotency identity.
- Revocation blocks new package imports and launches, but does not erase submitted evidence or silently invalidate a running attempt.
- Cancellation and schedule changes are explicit state transitions; they cannot rewrite a package already in progress.
- A result callback failure does not roll back a completed attempt. It remains visible and retryable in the outbox.
- Unknown contract versions fail closed with a clear compatibility error.
- Client API unavailability prevents a new fetch, not the delivery of a package already safely imported to the center server.

## 12. Compatibility with existing AlignEx integrations

AlignEx already has a KernelBridge Academy package handshake and signed result publisher described in [KernelBridge Academy Handshake](kernelbridge-academy-handshake.md), and an activated Center Server package/result workflow described in [Offline result upload implementation](offline-result-upload-implementation-2026-09-13.md).

Implementation should reuse their proven behaviors—signed requests, idempotent package hashes, one-time launch tokens, durable result outbox, offline receipts, and audit records—where they fit. Do not silently change or break the existing KernelBridge-specific routes or package contract. A shared, versioned integration service may be extracted behind backward-compatible adapters.

## 13. Implementation phases

1. **Contract and threat model:** finalize the remaining result, expiry, center-assignment, and offline credential policies.
2. **Integration registry:** implemented: organization-scoped app registration, one-time bearer-token display, rotation/revocation, scopes, and `GET /api/integrations/v1/me`.
3. **Online publish and delivery:** implemented for the first supported contract: immutable package import, external candidate mapping, fixed candidate papers, one-time candidate launch, and package status read.
4. **Result callbacks:** implemented with a durable outbox, per-app signed callbacks, retry scheduling, and organization-admin delivery visibility/retry.
5. **Center Server integration:** next: add integration binding, client API configuration, secure package discovery/fetch, atomic local import, and synchronization status. Preserve existing AlignEx activation and release behavior.
6. **Optional connectors/SDKs:** implement only for selected platforms based on customer demand. Keep API compatibility independent of SDK release cadence.
7. **Operational readiness:** document onboarding, credential rotation, support diagnostics, retention, recovery, rate limits, and production monitoring.

## 14. Test and acceptance criteria

Tests must cover:

- Organization/integration isolation, scoped credentials, revoked credentials, replayed/expired signatures, and rate limits.
- Valid and invalid packages, unsupported fields, changed-content replays, duplicate publishes, and transactional rollback.
- Candidate-facing payloads never contain answer keys or scoring metadata.
- Candidate paper order and marks remain exactly as published.
- Online submission creates one durable result event; duplicate callback delivery is safe for the client.
- Callback failures retry the unchanged payload and are visible to administrators.
- Center Server can fetch only packages assigned to its integration/center and cannot start a partial, expired, or tampered package.
- Local offline attempts survive restart, synchronize idempotently after reconnect, and cannot overwrite a different package revision.
- An unavailable client website blocks new imports but does not interrupt an already imported offline exam.
- Existing KernelBridge integration tests and existing offline activation/package/result-upload tests remain passing.

Release acceptance requires an end-to-end test with at least two client integrations belonging to separate organizations, plus multiple integrations within one organization, proving credentials and data do not cross boundaries.

## 15. Decisions required before implementation

- Whether the first supported online flow is package push to AlignEx only, or also AlignEx pull from a client package API.
- Candidate online launch/authentication and offline local login policy.
- Supported question types, media constraints, and whether essay responses are returned unscored/pending review.
- Whether result payloads include only totals or also question-level responses/marks.
- Who releases results to candidates and whether AlignEx retains a full result copy or only delivery/audit records.
- How a center server is assigned to a client integration and how client API access works when the center network cannot reach the public site.
- Offline credential lease/expiry policy for disconnected Center Servers.
- Whether optional client connectors begin with Laravel only or another selected platform; API-only remains available for every stack.
