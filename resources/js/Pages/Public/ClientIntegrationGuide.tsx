import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CheckCircle2, Code2, KeyRound, Send, ShieldCheck, Webhook } from 'lucide-react';
import { ReactNode } from 'react';
import { Button } from '@/Components/ui/button';

const packageExample = `{
  "contract_version": "alignex.exam-package.v1",
  "package_id": "recruitment-2026-001",
  "revision": 1,
  "package_hash": "<sha256>",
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
}`;

const hashExample = `function canonicalize(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    if (array_is_list($value)) {
        return array_map('canonicalize', $value);
    }

    ksort($value, SORT_STRING);
    foreach ($value as $key => $child) {
        $value[$key] = canonicalize($child);
    }

    return $value;
}

unset($package['package_hash']);
$json = json_encode(
    canonicalize($package),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
);
$package['package_hash'] = hash('sha256', $json);`;

const webhookExample = `$rawBody = file_get_contents('php://input');
$header = $_SERVER['HTTP_X_ALIGNEX_SIGNATURE'] ?? '';

if (! preg_match('/^t=(\\d+),v1=([a-f0-9]{64})$/', $header, $parts)) {
    http_response_code(401);
    exit;
}

$timestamp = $parts[1];
if (abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit;
}

$expected = hash_hmac(
    'sha256',
    $timestamp.'.'.$rawBody,
    getenv('ALIGNEX_WEBHOOK_SECRET'),
);
if (! hash_equals($expected, $parts[2])) {
    http_response_code(401);
    exit;
}

$eventId = $_SERVER['HTTP_X_ALIGNEX_EVENT_ID'] ?? '';
$event = json_decode($rawBody, true, flags: JSON_THROW_ON_ERROR);
if ($eventId === '' || ! hash_equals($eventId, (string) ($event['event_id'] ?? ''))) {
    http_response_code(400);
    exit;
}

// Persist the event transactionally with a unique event_id before returning 2xx.
// Then acknowledge eventId from this server using ALIGNEX_CLIENT_TOKEN.
http_response_code(200);`;

function CodeBlock({ children, language = 'bash' }: { children: string; language?: string }) {
    return (
        <pre className="overflow-x-auto rounded-md bg-slate-950 p-4 text-sm leading-6 text-slate-100">
            <code data-language={language}>{children}</code>
        </pre>
    );
}

function StepCard({ number, title, children }: { number: number; title: string; children: ReactNode }) {
    return (
        <article className="rounded-md border border-border bg-white p-5 shadow-sm">
            <div className="flex items-start gap-3">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white">{number}</span>
                <div className="min-w-0 flex-1">
                    <h3 className="text-lg font-semibold text-slateDark">{title}</h3>
                    <div className="mt-3 space-y-3 text-sm leading-6 text-slate-600">{children}</div>
                </div>
            </div>
        </article>
    );
}

export default function ClientIntegrationGuide() {
    return (
        <>
            <Head title="Client Website Integration Guide | AlignEx" />
            <main className="min-h-screen bg-surface text-slateDark">
                <header className="sticky top-0 z-30 border-b border-border bg-white/95 backdrop-blur">
                    <nav className="mx-auto flex h-16 max-w-7xl items-center justify-between px-6 lg:px-8">
                        <Link href="/" className="flex items-center gap-3">
                            <img src="/images/brand-logo.png" alt="AlignEx" className="h-12 w-auto max-w-[190px] object-contain" />
                        </Link>
                        <div className="flex items-center gap-3">
                            <Link href="/documentation" className="hidden text-sm font-semibold text-slate-600 hover:text-primary sm:inline">Public documentation</Link>
                            <Button asChild variant="secondary"><Link href="/register-admin">Get started</Link></Button>
                        </div>
                    </nav>
                </header>

                <section className="border-b border-border bg-white">
                    <div className="mx-auto max-w-5xl px-6 py-12 lg:px-8">
                        <Link href="/documentation" className="inline-flex items-center gap-2 text-sm font-semibold text-primary hover:underline">
                            <ArrowLeft className="h-4 w-4" /> Documentation
                        </Link>
                        <div className="mt-6 inline-flex items-center gap-2 rounded-md border border-green-200 bg-green-50 px-3 py-1 text-sm font-semibold text-primary">
                            <Code2 className="h-4 w-4" /> Developer guide
                        </div>
                        <h1 className="mt-4 text-4xl font-bold leading-tight text-primaryDark lg:text-5xl">Connect your exam website to AlignEx</h1>
                        <p className="mt-5 max-w-3xl text-base leading-7 text-slate-600">
                            Keep your candidates, questions, and exam authoring in your own application. Publish a ready exam to AlignEx for secure online delivery, then receive signed results back on your server.
                        </p>
                        <div className="mt-6 flex flex-wrap gap-3">
                            <a href="#laravel-sdk" className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-primaryDark">Laravel package setup <ArrowRight className="h-4 w-4" /></a>
                            <a href="#direct-api" className="inline-flex items-center gap-2 rounded-md border border-border bg-white px-4 py-2 text-sm font-semibold text-slateDark hover:bg-slate-50">Other server stacks</a>
                            <a href="#api" className="inline-flex items-center gap-2 rounded-md border border-border bg-white px-4 py-2 text-sm font-semibold text-slateDark hover:bg-slate-50">API endpoints</a>
                        </div>
                    </div>
                </section>

                <section className="mx-auto max-w-5xl space-y-5 px-6 py-10 lg:px-8">
                    <div className="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
                        <strong>Integration model:</strong> Your website remains the system of record. Laravel 12/13 sites can use the AlignEx Laravel package, which adds its own <code>alignex_*</code> tables without rewriting your existing schema. Other server stacks can integrate directly with the live API using the procedure below; maintained Node.js and Python SDKs are not available yet. Offline Center Server fetching and synchronization are outside this integration.
                    </div>

                    <section id="laravel-sdk" className="scroll-mt-24 space-y-5">
                        <div>
                            <h2 className="text-2xl font-bold text-primaryDark">Laravel package implementation procedure</h2>
                            <p className="mt-2 text-sm leading-6 text-slate-600">
                                The package provides Laravel-side schema, assessment administration, publishing, candidate launch, and signed result handling. It is currently distributed from GitHub as a development release and is not production-certified. It supports PHP 8.2+ with Laravel 12 or 13; automated database tests currently cover SQLite only.
                            </p>
                        </div>

                        <StepCard number={1} title="Install the package">
                            <p>Add the package repository to your host application's <code>composer.json</code>, then install the current development branch. A stable Packagist release is not available yet.</p>
                            <CodeBlock language="json">{`{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/labboisah/alignex-package"
    }
  ]
}`}</CodeBlock>
                            <CodeBlock>{`composer require alignex/laravel:dev-main`}</CodeBlock>
                            <p><a className="font-semibold text-primary hover:underline" href="https://github.com/labboisah/alignex-package/tree/main/packages/laravel" target="_blank" rel="noreferrer">View the Laravel package README and source.</a></p>
                        </StepCard>

                        <StepCard number={2} title="Register credentials and the result callback">
                            <p>In the AlignEx entity's Website Integrations page, create a client app, select PHP, and enter the public HTTPS callback URL <code>https://your-site.example/api/alignex/webhooks/results</code>. The Laravel package registers this endpoint by default. Copy the generated environment block immediately; the bearer token and signing secret are shown only once.</p>
                            <p>An active license with the API integration entitlement is required. AlignEx enforces this entitlement server-side. If you change the package's webhook path, update the registered callback URL to match.</p>
                        </StepCard>

                        <StepCard number={3} title="Configure secrets and install the package schema">
                            <p>Place the credentials in the host application's server-side environment, then publish and review the package config and migrations before running them.</p>
                            <CodeBlock language="dotenv">{`ALIGNEX_BASE_URL=https://your-alignex-host
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>`}</CodeBlock>
                            <CodeBlock>{`php artisan vendor:publish --tag=alignex-config
php artisan vendor:publish --tag=alignex-migrations
php artisan migrate`}</CodeBlock>
                            <p>The migrations create package-owned <code>alignex_*</code> tables; they do not alter or replace your application's existing tables. Use a fixed tenant key for a single-tenant site, or configure a server-side tenant resolver for a multi-tenant site. Never accept tenant identity from candidate or form input.</p>
                            <p>After configuring the environment, verify the credentials against the live integration identity endpoint:</p>
                            <CodeBlock>{`curl --fail-with-body \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Accept: application/json" \\
  "\${ALIGNEX_BASE_URL}/api/integrations/v1/me"`}</CodeBlock>
                        </StepCard>

                        <StepCard number={4} title="Secure and use the assessment administration UI">
                            <p>The optional package UI is available at <code>/alignex</code> and uses AlignEx branding by default. It supports brand name, logo, and color overrides. Restrict it to authorized assessment administrators in the published <code>config/alignex.php</code>; the default middleware only requires an authenticated user. You may instead keep your host's own assessment UI and call the package's server-side services.</p>
                            <CodeBlock language="php">{`'admin' => [
    'enabled' => true,
    'prefix' => 'alignex',
    'middleware' => ['web', 'auth', 'can:manage-assessments'],
],`}</CodeBlock>
                            <p>Use the UI to manage subjects, question banks, candidates, questions/options, exams, and fixed papers; then publish, refresh status, and launch eligible candidates. An accepted package is an immutable snapshot: content changes require a new revision, and AlignEx may reject it based on the exam's current state.</p>
                        </StepCard>

                        <StepCard number={5} title="Process results and verify delivery">
                            <p>Run a Laravel queue worker with <code>php artisan queue:work</code>. Register a listener for <code>AlignEx\Laravel\Events\AlignExResultReceived</code> to apply each result to your own records, using <code>$event-&gt;eventId</code> as an idempotency key. The package verifies the signature, stores the event in its durable inbox, queues processing, and acknowledges it with AlignEx; your listener should handle retries without duplicating business-side effects.</p>
                            <CodeBlock language="php">{`use Illuminate\\Support\\Facades\\Schedule;

Schedule::command('alignex:results:retry-pending')
    ->everyMinute()
    ->withoutOverlapping();`}</CodeBlock>
                            <p>Keep the Laravel scheduler running. In staging, verify credentials, publish a test package, launch a test candidate, and confirm the result appears in your host records and is acknowledged in AlignEx's delivery history. Configure host-native listener registration and queue handling for your application's Laravel version.</p>
                        </StepCard>

                        <div className="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
                            <strong>Current package limits:</strong> MySQL and other database drivers are not release-certified. Post-publication rescheduling, per-candidate extra time/time adjustment, and integrated supervision are not supported by the current AlignEx API/package.
                        </div>
                    </section>

                    <div id="direct-api" className="scroll-mt-24 space-y-5">
                        <div>
                            <h2 className="text-2xl font-bold text-primaryDark">Direct API integration for other server stacks</h2>
                            <p className="mt-2 text-sm leading-6 text-slate-600">
                                For non-Laravel websites, implement these server-side procedures using the live API. Your application must provide its own schema, authorization, validation, durable result inbox, idempotency, retries, and administration UI. Never call AlignEx with integration credentials from browser code.
                            </p>
                        </div>
                        <StepCard number={1} title="Register a client app">
                            <p>An AlignEx organization, institution, school, or center administrator creates a website integration from the Website Integrations page for that entity and registers your HTTPS result-webhook URL. Credentials are isolated per entity. Copy the ready-to-use server environment block containing the AlignEx base URL, bearer token, and webhook secret; the token and secret will not be shown again.</p>
                            <p>Store secrets only on your backend. Do not place them in browser JavaScript, candidate links, logs, or source control. Credential rotation replaces both secrets.</p>
                            <CodeBlock>{`ALIGNEX_BASE_URL=https://alignex.example.com
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>`}</CodeBlock>
                        </StepCard>

                        <StepCard number={2} title="Verify your server connection">
                            <p>Use your server-side bearer token to confirm the app is active and read its scopes and contract version.</p>
                            <CodeBlock>{`curl --fail-with-body \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Accept: application/json" \\
  "\${ALIGNEX_BASE_URL}/api/integrations/v1/me"`}</CodeBlock>
                        </StepCard>

                        <StepCard number={3} title="Prepare and hash the exam package">
                            <p>Send exam metadata, candidates, fixed papers, and questions. AlignEx supports online single-choice, multiple-choice, and true/false exams in this contract. Marks should be decimal strings, such as <code>"10.00"</code>.</p>
                            <CodeBlock language="json">{packageExample}</CodeBlock>
                            <p>Calculate <code>package_hash</code> as SHA-256 of compact UTF-8 JSON with the hash field omitted, object keys recursively sorted, and array order preserved. Example PHP:</p>
                            <CodeBlock language="php">{hashExample}</CodeBlock>
                            <p>Keep this exact package content for retries. Reusing the same package ID and revision with changed content returns a conflict; publish changes as a higher revision.</p>
                        </StepCard>

                        <StepCard number={4} title="Publish from your backend">
                            <p>Post the complete package as JSON. The first accepted publish returns <code>201</code>; an identical retry returns <code>200</code>.</p>
                            <CodeBlock>{`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Content-Type: application/json" \\
  --data-binary @exam-package.json`}</CodeBlock>
                            <p>Save the acknowledgement's package ID, revision, hash, and AlignEx exam ID in your own system.</p>
                        </StepCard>

                        <StepCard number={5} title="Launch the candidate">
                            <p>When the candidate is ready, your backend requests a launch link for their external candidate ID. Redirect the candidate's browser to the returned URL.</p>
                            <CodeBlock>{`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/candidate-launches" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Content-Type: application/json" \\
  --data '{"package_id":"recruitment-2026-001","revision":1,"external_candidate_id":"candidate-001"}'`}</CodeBlock>
                            <p>The launch link is single-use and expires after five minutes or at the exam end time. Request a fresh link if it expires or the candidate needs to resume an in-progress attempt. Do not log or track the launch token.</p>
                        </StepCard>

                        <StepCard number={6} title="Reconcile delivery status">
                            <p>Poll the package status endpoint at a reasonable interval for candidate attempt state and callback delivery state. Prefer result webhooks for completion rather than rapid polling.</p>
                            <CodeBlock>{`curl --fail-with-body \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  "\${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages/recruitment-2026-001/1"`}</CodeBlock>
                            <p>Attempt states include <code>not_started</code>, <code>in_progress</code>, <code>submitted</code>, <code>auto_submitted</code>, and <code>disqualified</code>. Result delivery states are <code>not_queued</code>, <code>pending</code>, <code>awaiting_acknowledgement</code>, and <code>acknowledged</code>.</p>
                        </StepCard>

                        <StepCard number={7} title="Verify and store result callbacks">
                            <p>AlignEx signs the exact raw request body with HMAC-SHA256. Validate the signature and timestamp before parsing or trusting the event; compare signatures in constant time.</p>
                            <CodeBlock language="php">{webhookExample}</CodeBlock>
                            <p>Persist each event in a durable inbox with a unique constraint on event ID before returning <code>2xx</code>. Callbacks may be retried, so process duplicates idempotently.</p>
                            <p>After the inbox transaction commits, acknowledge the event from your backend. AlignEx keeps the result in its outbox and retries until it receives this explicit receipt; a callback <code>2xx</code> by itself is not final confirmation.</p>
                            <CodeBlock>{`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/result-deliveries/\${EVENT_ID}/acknowledge" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Accept: application/json"`}</CodeBlock>
                            <p>Submitted attempts use <code>exam.attempt.completed</code>. Disqualified attempts use <code>exam.attempt.disqualified</code> and do not contain scores.</p>
                        </StepCard>
                    </div>

                    <section className="rounded-md border border-border bg-white p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 text-xl font-bold text-primaryDark"><ShieldCheck className="h-5 w-5" /> Security and operational notes</h2>
                        <ul className="mt-4 grid gap-3 text-sm leading-6 text-slate-600 sm:grid-cols-2">
                            <li className="flex gap-2"><KeyRound className="mt-1 h-4 w-4 shrink-0 text-primary" /> Keep the bearer token and webhook secret server-side and rotate them together.</li>
                            <li className="flex gap-2"><Send className="mt-1 h-4 w-4 shrink-0 text-primary" /> Package bodies are limited to 10 MiB; publish is limited to 10 requests/minute per integration.</li>
                            <li className="flex gap-2"><Webhook className="mt-1 h-4 w-4 shrink-0 text-primary" /> Callback delivery is retried. Return non-2xx only when the event was not durably stored.</li>
                            <li className="flex gap-2"><CheckCircle2 className="mt-1 h-4 w-4 shrink-0 text-primary" /> Keep the package hash and array order unchanged when retrying a publish.</li>
                        </ul>
                    </section>

                    <section id="api" className="scroll-mt-24 rounded-md border border-border bg-white p-5 shadow-sm">
                        <h2 className="text-xl font-bold text-primaryDark">API endpoints</h2>
                        <div className="mt-4 divide-y divide-border text-sm">
                            {[
                                ['GET', '/api/integrations/v1/me', 'Verify credentials and inspect integration scopes.'],
                                ['POST', '/api/integrations/v1/exam-packages', 'Publish an immutable exam package revision.'],
                                ['GET', '/api/integrations/v1/exam-packages/{package_id}/{revision}', 'Read package, attempt, and callback delivery status.'],
                                ['POST', '/api/integrations/v1/candidate-launches', 'Issue a one-time candidate launch link.'],
                                ['POST', '/api/integrations/v1/result-deliveries/{event_id}/acknowledge', 'Confirm the client durably stored a result callback.'],
                            ].map(([method, path, purpose]) => (
                                <div key={path} className="grid gap-1 py-3 sm:grid-cols-[4rem_1fr_1.2fr] sm:gap-4">
                                    <span className="font-bold text-primary">{method}</span>
                                    <code className="break-all text-slateDark">{path}</code>
                                    <span className="text-slate-600">{purpose}</span>
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="rounded-md border border-green-200 bg-green-50 p-5">
                        <h2 className="text-lg font-bold text-primaryDark">Ready to connect?</h2>
                        <p className="mt-2 text-sm leading-6 text-slate-700">Register your AlignEx organization, create an integration, and follow the steps above from your server application.</p>
                        <div className="mt-4 flex flex-wrap gap-3">
                            <Button asChild><Link href="/register-admin">Create an organization <ArrowRight className="h-4 w-4" /></Link></Button>
                            <Button asChild variant="secondary"><Link href="/documentation">Browse public documentation</Link></Button>
                        </div>
                    </section>
                </section>

                <footer className="border-t border-border bg-white">
                    <div className="mx-auto max-w-7xl px-6 py-8 text-sm text-slate-500 lg:px-8">AlignEx developer documentation for client-owned exam applications.</div>
                </footer>
            </main>
        </>
    );
}
