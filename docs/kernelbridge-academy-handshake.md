# KernelBridge Academy Handshake

## Authority

AlignEx remains authoritative for candidate CBT login, paper delivery,
server timing, answer storage, submission and result scoring.

KernelBridge Academy remains authoritative for student/course enrolment,
result publication workflow and certificate/academic policy.

## Candidate package workflow

KernelBridge Academy creates a fixed candidate package, computes a SHA-256
content hash, and sends it with a signed request through
`POST /api/integrations/kernelbridge/packages`. AlignEx rejects a reused
package ID if its content hash differs, and imports question/option external
IDs idempotently.

AlignEx acknowledges the package, imports the candidate/exam/questions/options,
creates or reuses the candidate attempt and fixed paper, then returns:

- package ID
- AlignEx exam ID
- AlignEx attempt ID
- candidate launch URL

AlignEx also exposes `POST /api/integrations/kernelbridge/packages/{package}`
to confirm when Academy redirects the candidate. Confirmation returns a
five-minute, single-use launch token in the URL fragment. AlignEx stores only
the token hash, consumes the token at login, and gates package-backed attempts
on confirmation. The candidate login, server timer, answer saving and
fixed-paper display remain in AlignEx. Imported attempt creation enforces the
exam's attempt limit.

After submission/auto-submit, AlignEx persists a signed result callback in a
database outbox before responding, attempts immediate delivery, and retries
failed deliveries on the scheduled `kernelbridge:publish-results` command.
The signed Academy browser return URL contains only package/attempt identity;
Academy validates it for navigation and never uses it to write a result.

## Candidate synchronization

`POST /api/integrations/kernelbridge/candidates`

Payload:

- organization_id
- candidate.external_id
- candidate.candidate_number
- candidate.first_name
- candidate.last_name
- candidate.email
- candidate.phone
- candidate.status

The candidate is upserted inside the configured organization and stores the
Academy external ID in metadata.

## Exam synchronization

`POST /api/integrations/kernelbridge/exams`

Payload:

- organization_id
- exam.external_id
- exam.code
- exam.title
- exam.exam_category
- exam.exam_mode
- exam.delivery_mode
- exam.starts_at
- exam.ends_at
- exam.duration_minutes
- exam.attempt_limit
- exam.candidate_alignex_ids

The exam is upserted as a traditional assessment and assigned the supplied
AlignEx candidate IDs.

## Result callback

AlignEx posts a signed result event to the Academy route
`/webhooks/alignex/results`.

The callback stores score, total marks, percentage, grade, external attempt,
exam and candidate identifiers by the Academy package ID. A unique event ID
and payload hash make identical retries idempotent and reject reused IDs with
changed data. It does not publish an Academy course result without the Academy
approval workflow.

## Security

Use `X-KernelBridge-Signature` in the format
`t=<unix timestamp>,v1=<HMAC-SHA256 hex>`. The secret is shared through
`KERNELBRIDGE_ACADEMY_INTEGRATION_SECRET` and must never be committed.
Run Laravel's scheduler every minute so the durable result outbox can retry
transient failures.
