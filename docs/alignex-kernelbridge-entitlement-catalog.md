# AlignEx KernelBridge Entitlement Catalog

AlignEx publishes its module, feature-capability, and usage-limit definitions to KernelBridge so subscription plans can be configured against stable keys. The command sends `plans: []`; it does not create plans or assign quota values.

## Publish the catalog

Configure the KernelBridge API URL and an API token with the `licensing:entitlement-catalog:write` scope:

```dotenv
KERNELBRIDGE_API_URL=https://kernelbridge.example/api/v1
KERNELBRIDGE_API_TOKEN=<catalog-write-token>
KERNELBRIDGE_PRODUCT_CODE=ALIGNEX
ALIGNEX_ENTITLEMENT_CATALOG_REVISION=1
```

Validate locally, then publish:

```sh
php artisan kernelbridge:publish-entitlement-catalog --check-only
php artisan kernelbridge:publish-entitlement-catalog
```

The command builds the catalog from `config/entitlement_framework.php`, validates it with the installed KernelBridge Laravel client, and posts it to `/platform/entitlement-catalogs`. It uses HTTPS outside local/testing loopback environments, disables redirects, and applies the configured KernelBridge connection and request timeouts.

KernelBridge accepts an identical revision idempotently. If catalog definitions change after a revision has been published, increment `ALIGNEX_ENTITLEMENT_CATALOG_REVISION` and publish again. Do not edit a revision that KernelBridge has already accepted.

## Published modules and features

Each module grants `alignex.module.<module-key>`. Its feature grants use `alignex.feature.<module-key>.<feature-key>`.

| Module key | Included capabilities |
| --- | --- |
| `exam-delivery` | Online delivery, traditional CBT, adaptive exams, official live exams |
| `question-management` | Question import, offline question authoring |
| `candidate-management` | Candidate import |
| `center-operations` | Offline delivery, server activation, multiple centers, exam-package import, result-package export |
| `proctoring` | Webcam proctoring |
| `staff-management` | Teacher management, facilitator management |
| `results-and-reporting` | CSV/PDF export, certificates, result sync, custom reports, advanced analytics |
| `integrations` | API integrations |
| `notifications` | Email and SMS notifications |
| `branding-and-support` | Custom branding, priority/dedicated support, demo watermark |

The feature capability keys are mapped back to AlignEx's existing `PlanFeatures` flags by `OrganizationLicenseEntitlements`, preserving existing license behavior. Module grants are catalog definitions for KernelBridge plan design; routes are not gated by module grants in this change.

## Published limit definitions

Limits are published as stable capabilities. KernelBridge plan administrators set each plan's value to a finite integer or `unlimited` after publishing the catalog.

| Capability key | Scope | Unit | Meaning |
| --- | --- | --- | --- |
| `alignex.limit.max_server` | `subscription` | `server_installations` | Offline Center Server installations for the subscription |
| `alignex.limit.max_exams` | `organization` | `exams` | Exams created by the organization |
| `alignex.limit.max_exam_candidate` | `exam` | `candidates` | Candidates assigned to a single exam |
| `alignex.limit.max_banks` | `organization` | `question_banks` | Question banks created by the organization |
| `alignex.limit.max_bank_questions` | `question_bank` | `questions` | Questions assigned to a single question bank |
| `alignex.limit.max_subjects` | `organization` | `subjects` | Subjects created by the organization |
| `alignex.limit.max_courses` | `organization` | `courses` | Courses created by the organization |
| `alignex.limit.max_department` | `organization` | `departments` | Departments created by the organization |
| `alignex.limit.max_facilitator` | `organization` | `facilitators` | Facilitator accounts in the organization |
| `alignex.limit.max_teachers` | `organization` | `teachers` | Teacher accounts in the organization |

`alignex.limit.max_server` replaces `max_server_installations` as the published key for new plans. AlignEx continues to read the legacy `max_server_installations` key as a fallback for existing licenses.

## Enforcement behavior

AlignEx refreshes the account-linked subscription and entitlement grants from KernelBridge. Platform create, import, and assignment paths check the corresponding limits against records in the licensed owner scope, inside transactions that lock that scope. Exam, question-bank, subject, course, department, facilitator, teacher, and per-exam candidate limits are enforced on their supported write paths, including client-package and Academy integrations. Updates that do not increase usage do not consume additional quota.

For an active KernelBridge license, a missing quota grant is rejected with an explicit entitlement error; it is not treated as unlimited. A plan must grant a finite limit or the explicit value `unlimited`. Existing legacy `max_server_installations` grants remain supported; if both server-limit keys are absent, the existing activation flow retains its one-server default.

The Center Server uses its verified signed KernelBridge entitlement projection and its own SQLite data:

- `max_server` remains enforced by KernelBridge when a server installation is activated.
- `max_exams` limits the number of exam packages imported on that individual Center Server.
- `max_exam_candidate` limits the candidate count in each imported exam package.
- The other organization-managed entities (banks, subjects, courses, departments, facilitators, and teachers) are not represented in the Center Server database and are enforced by the AlignEx Platform instead. The offline package contains selected exam questions, not a complete question bank, so `max_bank_questions` is also enforced by the Platform.

The selected offline policy is **per server, not globally aggregated**. Each disconnected Center Server applies the account's `max_exams` value independently to its local imported-exam count. With multiple servers, this does not prevent the organization-wide total across them from exceeding that value; strict shared quotas would require preallocated server quota leases or online coordination.

## Revision and troubleshooting

- `KERNELBRIDGE_API_TOKEN` must be present and have the catalog-write scope.
- `KERNELBRIDGE_API_URL` must be a valid HTTPS base URL in production; local HTTP is permitted only for loopback in local/testing environments.
- A `403` response usually indicates a missing API scope or a token associated with a different product.
- A `409` response indicates a stale revision or that the current revision was previously published with different content. Increment the revision only when the catalog definitions intentionally change.
- A connection failure should be retried after checking the base URL and network reachability. The command does not log the token or catalog contents.

The current module definitions are in [entitlement_framework.php](../config/entitlement_framework.php), and the existing runtime entitlement projection is in [OrganizationLicenseEntitlements.php](../app/Services/Licensing/OrganizationLicenseEntitlements.php).
