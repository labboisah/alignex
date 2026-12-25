import{j as e,H as c,L as n}from"./app-mMluQCmP.js";import{B as l}from"./button-jwOeTZTF.js";import{D as h}from"./DocumentationLayout-BWKHEwpy.js";import{c as d}from"./createLucideIcon--bkpFeSX.js";import{A as o}from"./arrow-right-D9LSshbd.js";import{S as p}from"./shield-check-C1KLR-Dm.js";import{K as m}from"./key-round-BrDKRviI.js";import{S as x}from"./send-CKAJMFrN.js";import{C as u}from"./circle-check-DXme0Hkd.js";import"./clsx-B-dksMZM.js";import"./x-D1Nx5RHg.js";import"./menu-8_qGUu7L.js";import"./search-BsmZil_U.js";const g=[["path",{d:"m18 16 4-4-4-4",key:"1inbqp"}],["path",{d:"m6 8-4 4 4 4",key:"15zrgr"}],["path",{d:"m14.5 4-5 16",key:"e7oirm"}]],b=d("code-xml",g);const v=[["path",{d:"M18 16.98h-5.99c-1.1 0-1.95.94-2.48 1.9A4 4 0 0 1 2 17c.01-.7.2-1.4.57-2",key:"q3hayz"}],["path",{d:"m6 17 3.13-5.78c.53-.97.1-2.18-.5-3.1a4 4 0 1 1 6.89-4.06",key:"1go1hn"}],["path",{d:"m12 6 3.13 5.73C15.66 12.7 16.9 13 18 13a4 4 0 0 1 0 8",key:"qlwsc0"}]],j=d("webhook",v),y=`{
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
}`,f=`function canonicalize(mixed $value): mixed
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
$package['package_hash'] = hash('sha256', $json);`,k=`$rawBody = file_get_contents('php://input');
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
http_response_code(200);`;function t({children:s,language:i="bash"}){return e.jsx("pre",{className:"overflow-x-auto rounded-md bg-slate-950 p-4 text-sm leading-6 text-slate-100",children:e.jsx("code",{"data-language":i,children:s})})}function a({number:s,title:i,children:r}){return e.jsx("article",{className:"rounded-md border border-border bg-white p-5 shadow-sm",children:e.jsxs("div",{className:"flex items-start gap-3",children:[e.jsx("span",{className:"flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white",children:s}),e.jsxs("div",{className:"min-w-0 flex-1",children:[e.jsx("h3",{className:"text-lg font-semibold text-slateDark",children:i}),e.jsx("div",{className:"mt-3 space-y-3 text-sm leading-6 text-slate-600",children:r})]})]})})}function O(){return e.jsxs(h,{title:"Client website integration",children:[e.jsx(c,{title:"Client Website Integration Guide | AlignEx"}),e.jsxs(e.Fragment,{children:[e.jsx("section",{className:"border-b border-border bg-white",children:e.jsxs("div",{className:"mx-auto max-w-5xl py-8",children:[e.jsxs("div",{className:"inline-flex items-center gap-2 rounded-md border border-green-200 bg-green-50 px-3 py-1 text-sm font-semibold text-primary",children:[e.jsx(b,{className:"h-4 w-4"})," Developer guide"]}),e.jsx("h1",{className:"mt-4 text-4xl font-bold leading-tight text-primaryDark lg:text-5xl",children:"Connect your exam website to AlignEx"}),e.jsx("p",{className:"mt-5 max-w-3xl text-base leading-7 text-slate-600",children:"Keep your candidates, questions, and exam authoring in your own application. Publish a ready exam to AlignEx for secure online delivery, then receive signed results back on your server."}),e.jsxs("div",{className:"mt-6 flex flex-wrap gap-3",children:[e.jsxs("a",{href:"#laravel-sdk",className:"inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-primaryDark",children:["Laravel package setup ",e.jsx(o,{className:"h-4 w-4"})]}),e.jsx("a",{href:"#direct-api",className:"inline-flex items-center gap-2 rounded-md border border-border bg-white px-4 py-2 text-sm font-semibold text-slateDark hover:bg-slate-50",children:"Other server stacks"}),e.jsx("a",{href:"#api",className:"inline-flex items-center gap-2 rounded-md border border-border bg-white px-4 py-2 text-sm font-semibold text-slateDark hover:bg-slate-50",children:"API endpoints"})]})]})}),e.jsxs("section",{className:"mx-auto max-w-5xl space-y-5 py-8",children:[e.jsxs("div",{className:"rounded-md border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950",children:[e.jsx("strong",{children:"Integration model:"})," Your website remains the system of record. Laravel 12/13 sites can use the AlignEx Laravel package, which adds its own ",e.jsx("code",{children:"alignex_*"})," tables without rewriting your existing schema. Other server stacks can integrate directly with the live API using the procedure below; maintained Node.js and Python SDKs are not available yet. Offline Center Server fetching and synchronization are outside this integration."]}),e.jsxs("section",{id:"laravel-sdk",className:"scroll-mt-24 space-y-5",children:[e.jsxs("div",{children:[e.jsx("h2",{className:"text-2xl font-bold text-primaryDark",children:"Laravel package implementation procedure"}),e.jsx("p",{className:"mt-2 text-sm leading-6 text-slate-600",children:"The package provides Laravel-side schema, assessment administration, publishing, candidate launch, and signed result handling. It is currently distributed from GitHub as a development release and is not production-certified. It supports PHP 8.2+ with Laravel 12 or 13; automated database tests currently cover SQLite only."})]}),e.jsxs(a,{number:1,title:"Install the package",children:[e.jsxs("p",{children:["Add the package repository to your host application's ",e.jsx("code",{children:"composer.json"}),", then install the current development branch. A stable Packagist release is not available yet."]}),e.jsx(t,{language:"json",children:`{
  "repositories": [
    {
      "type": "package",
      "package": {
        "name": "alignex/laravel",
        "version": "dev-main",
        "dist": {
          "type": "zip",
          "url": "https://codeload.github.com/labboisah/alignex-package/zip/refs/heads/main"
        },
        "require": {
          "php": "^8.2",
          "illuminate/contracts": "^12.0 || ^13.0",
          "illuminate/database": "^12.0 || ^13.0",
          "illuminate/http": "^12.0 || ^13.0",
          "illuminate/support": "^12.0 || ^13.0",
          "illuminate/validation": "^12.0 || ^13.0"
        },
        "autoload": {
          "psr-4": {
            "AlignEx\\\\Laravel\\\\": "packages/laravel/src/"
          }
        },
        "extra": {
          "laravel": {
            "providers": ["AlignEx\\\\Laravel\\\\AlignExServiceProvider"]
          }
        }
      }
    }
  ]
}`}),e.jsx(t,{children:"composer require alignex/laravel:dev-main"}),e.jsx("p",{children:e.jsx("a",{className:"font-semibold text-primary hover:underline",href:"https://github.com/labboisah/alignex-package/tree/main/packages/laravel",target:"_blank",rel:"noreferrer",children:"View the Laravel package README and source."})})]}),e.jsxs(a,{number:2,title:"Register credentials and the result callback",children:[e.jsxs("p",{children:["In the AlignEx entity's Website Integrations page, create a client app, select PHP, and enter the public HTTPS callback URL ",e.jsx("code",{children:"https://your-site.example/api/alignex/webhooks/results"}),". The Laravel package registers this endpoint by default. Copy the generated environment block immediately; the bearer token and signing secret are shown only once."]}),e.jsx("p",{children:"An active license with the API integration entitlement is required. AlignEx enforces this entitlement server-side. If you change the package's webhook path, update the registered callback URL to match."})]}),e.jsxs(a,{number:3,title:"Configure secrets and install the package schema",children:[e.jsx("p",{children:"Place the credentials in the host application's server-side environment, then publish and review the package config and migrations before running them."}),e.jsx(t,{language:"dotenv",children:`ALIGNEX_BASE_URL=https://your-alignex-host
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>`}),e.jsx(t,{children:`php artisan vendor:publish --tag=alignex-config
php artisan vendor:publish --tag=alignex-migrations
php artisan migrate`}),e.jsxs("p",{children:["The migrations create package-owned ",e.jsx("code",{children:"alignex_*"})," tables; they do not alter or replace your application's existing tables. Use a fixed tenant key for a single-tenant site, or configure a server-side tenant resolver for a multi-tenant site. Never accept tenant identity from candidate or form input."]}),e.jsx("p",{children:"After configuring the environment, verify the credentials against the live integration identity endpoint:"}),e.jsx(t,{children:`curl --fail-with-body \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Accept: application/json" \\
  "\${ALIGNEX_BASE_URL}/api/integrations/v1/me"`})]}),e.jsxs(a,{number:4,title:"Secure and use the assessment administration UI",children:[e.jsxs("p",{children:["The optional package UI is available at ",e.jsx("code",{children:"/alignex"})," and uses AlignEx branding by default. It supports brand name, logo, and color overrides. Restrict it to authorized assessment administrators in the published ",e.jsx("code",{children:"config/alignex.php"}),"; the default middleware only requires an authenticated user. You may instead keep your host's own assessment UI and call the package's server-side services."]}),e.jsx(t,{language:"php",children:`'admin' => [
    'enabled' => true,
    'prefix' => 'alignex',
    'middleware' => ['web', 'auth', 'can:manage-assessments'],
],`}),e.jsx("p",{children:"Use the UI to manage subjects, question banks, candidates, questions/options, exams, and fixed papers; then publish, refresh status, and launch eligible candidates. An accepted package is an immutable snapshot: content changes require a new revision, and AlignEx may reject it based on the exam's current state."})]}),e.jsxs(a,{number:5,title:"Process results and verify delivery",children:[e.jsxs("p",{children:["Run a Laravel queue worker with ",e.jsx("code",{children:"php artisan queue:work"}),". Register a listener for ",e.jsx("code",{children:"AlignEx\\Laravel\\Events\\AlignExResultReceived"})," to apply each result to your own records, using ",e.jsx("code",{children:"$event->eventId"})," as an idempotency key. The package verifies the signature, stores the event in its durable inbox, queues processing, and acknowledges it with AlignEx; your listener should handle retries without duplicating business-side effects."]}),e.jsx(t,{language:"php",children:`use Illuminate\\Support\\Facades\\Schedule;

Schedule::command('alignex:results:retry-pending')
    ->everyMinute()
    ->withoutOverlapping();`}),e.jsx("p",{children:"Keep the Laravel scheduler running. In staging, verify credentials, publish a test package, launch a test candidate, and confirm the result appears in your host records and is acknowledged in AlignEx's delivery history. Configure host-native listener registration and queue handling for your application's Laravel version."})]}),e.jsxs("div",{className:"rounded-md border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950",children:[e.jsx("strong",{children:"Current package limits:"})," MySQL and other database drivers are not release-certified. Post-publication rescheduling, per-candidate extra time/time adjustment, and integrated supervision are not supported by the current AlignEx API/package."]})]}),e.jsxs("div",{id:"direct-api",className:"scroll-mt-24 space-y-5",children:[e.jsxs("div",{children:[e.jsx("h2",{className:"text-2xl font-bold text-primaryDark",children:"Direct API integration for other server stacks"}),e.jsx("p",{className:"mt-2 text-sm leading-6 text-slate-600",children:"For non-Laravel websites, implement these server-side procedures using the live API. Your application must provide its own schema, authorization, validation, durable result inbox, idempotency, retries, and administration UI. Never call AlignEx with integration credentials from browser code."})]}),e.jsxs(a,{number:1,title:"Register a client app",children:[e.jsx("p",{children:"An AlignEx organization, institution, school, or center administrator creates a website integration from the Website Integrations page for that entity and registers your HTTPS result-webhook URL. Credentials are isolated per entity. Copy the ready-to-use server environment block containing the AlignEx base URL, bearer token, and webhook secret; the token and secret will not be shown again."}),e.jsx("p",{children:"Store secrets only on your backend. Do not place them in browser JavaScript, candidate links, logs, or source control. Credential rotation replaces both secrets."}),e.jsx(t,{children:`ALIGNEX_BASE_URL=https://alignex.example.com
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>`})]}),e.jsxs(a,{number:2,title:"Verify your server connection",children:[e.jsx("p",{children:"Use your server-side bearer token to confirm the app is active and read its scopes and contract version."}),e.jsx(t,{children:`curl --fail-with-body \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Accept: application/json" \\
  "\${ALIGNEX_BASE_URL}/api/integrations/v1/me"`})]}),e.jsxs(a,{number:3,title:"Prepare and hash the exam package",children:[e.jsxs("p",{children:["Send exam metadata, candidates, fixed papers, and questions. AlignEx supports online single-choice, multiple-choice, and true/false exams in this contract. Marks should be decimal strings, such as ",e.jsx("code",{children:'"10.00"'}),"."]}),e.jsx(t,{language:"json",children:y}),e.jsxs("p",{children:["Calculate ",e.jsx("code",{children:"package_hash"})," as SHA-256 of compact UTF-8 JSON with the hash field omitted, object keys recursively sorted, and array order preserved. Example PHP:"]}),e.jsx(t,{language:"php",children:f}),e.jsx("p",{children:"Keep this exact package content for retries. Reusing the same package ID and revision with changed content returns a conflict; publish changes as a higher revision."})]}),e.jsxs(a,{number:4,title:"Publish from your backend",children:[e.jsxs("p",{children:["Post the complete package as JSON. The first accepted publish returns ",e.jsx("code",{children:"201"}),"; an identical retry returns ",e.jsx("code",{children:"200"}),"."]}),e.jsx(t,{children:`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Content-Type: application/json" \\
  --data-binary @exam-package.json`}),e.jsx("p",{children:"Save the acknowledgement's package ID, revision, hash, and AlignEx exam ID in your own system."})]}),e.jsxs(a,{number:5,title:"Launch the candidate",children:[e.jsx("p",{children:"When the candidate is ready, your backend requests a launch link for their external candidate ID. Redirect the candidate's browser to the returned URL."}),e.jsx(t,{children:`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/candidate-launches" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Content-Type: application/json" \\
  --data '{"package_id":"recruitment-2026-001","revision":1,"external_candidate_id":"candidate-001"}'`}),e.jsx("p",{children:"The launch link is single-use and expires after five minutes or at the exam end time. Request a fresh link if it expires or the candidate needs to resume an in-progress attempt. Do not log or track the launch token."})]}),e.jsxs(a,{number:6,title:"Reconcile delivery status",children:[e.jsx("p",{children:"Poll the package status endpoint at a reasonable interval for candidate attempt state and callback delivery state. Prefer result webhooks for completion rather than rapid polling."}),e.jsx(t,{children:'curl --fail-with-body \\\n  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \\\n  "${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages/recruitment-2026-001/1"'}),e.jsxs("p",{children:["Attempt states include ",e.jsx("code",{children:"not_started"}),", ",e.jsx("code",{children:"in_progress"}),", ",e.jsx("code",{children:"submitted"}),", ",e.jsx("code",{children:"auto_submitted"}),", and ",e.jsx("code",{children:"disqualified"}),". Result delivery states are ",e.jsx("code",{children:"not_queued"}),", ",e.jsx("code",{children:"pending"}),", ",e.jsx("code",{children:"awaiting_acknowledgement"}),", and ",e.jsx("code",{children:"acknowledged"}),"."]})]}),e.jsxs(a,{number:7,title:"Verify and store result callbacks",children:[e.jsx("p",{children:"AlignEx signs the exact raw request body with HMAC-SHA256. Validate the signature and timestamp before parsing or trusting the event; compare signatures in constant time."}),e.jsx(t,{language:"php",children:k}),e.jsxs("p",{children:["Persist each event in a durable inbox with a unique constraint on event ID before returning ",e.jsx("code",{children:"2xx"}),". Callbacks may be retried, so process duplicates idempotently."]}),e.jsxs("p",{children:["After the inbox transaction commits, acknowledge the event from your backend. AlignEx keeps the result in its outbox and retries until it receives this explicit receipt; a callback ",e.jsx("code",{children:"2xx"})," by itself is not final confirmation."]}),e.jsx(t,{children:'curl --fail-with-body \\\n  -X POST "${ALIGNEX_BASE_URL}/api/integrations/v1/result-deliveries/${EVENT_ID}/acknowledge" \\\n  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \\\n  -H "Accept: application/json"'}),e.jsxs("p",{children:["Submitted attempts use ",e.jsx("code",{children:"exam.attempt.completed"}),". Disqualified attempts use ",e.jsx("code",{children:"exam.attempt.disqualified"})," and do not contain scores."]})]})]}),e.jsxs("section",{className:"rounded-md border border-border bg-white p-5 shadow-sm",children:[e.jsxs("h2",{className:"flex items-center gap-2 text-xl font-bold text-primaryDark",children:[e.jsx(p,{className:"h-5 w-5"})," Security and operational notes"]}),e.jsxs("ul",{className:"mt-4 grid gap-3 text-sm leading-6 text-slate-600 sm:grid-cols-2",children:[e.jsxs("li",{className:"flex gap-2",children:[e.jsx(m,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Keep the bearer token and webhook secret server-side and rotate them together."]}),e.jsxs("li",{className:"flex gap-2",children:[e.jsx(x,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Package bodies are limited to 10 MiB; publish is limited to 10 requests/minute per integration."]}),e.jsxs("li",{className:"flex gap-2",children:[e.jsx(j,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Callback delivery is retried. Return non-2xx only when the event was not durably stored."]}),e.jsxs("li",{className:"flex gap-2",children:[e.jsx(u,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Keep the package hash and array order unchanged when retrying a publish."]})]})]}),e.jsxs("section",{id:"api",className:"scroll-mt-24 rounded-md border border-border bg-white p-5 shadow-sm",children:[e.jsx("h2",{className:"text-xl font-bold text-primaryDark",children:"API endpoints"}),e.jsx("div",{className:"mt-4 divide-y divide-border text-sm",children:[["GET","/api/integrations/v1/me","Verify credentials and inspect integration scopes."],["POST","/api/integrations/v1/exam-packages","Publish an immutable exam package revision."],["GET","/api/integrations/v1/exam-packages/{package_id}/{revision}","Read package, attempt, and callback delivery status."],["POST","/api/integrations/v1/candidate-launches","Issue a one-time candidate launch link."],["POST","/api/integrations/v1/result-deliveries/{event_id}/acknowledge","Confirm the client durably stored a result callback."]].map(([s,i,r])=>e.jsxs("div",{className:"grid gap-1 py-3 sm:grid-cols-[4rem_1fr_1.2fr] sm:gap-4",children:[e.jsx("span",{className:"font-bold text-primary",children:s}),e.jsx("code",{className:"break-all text-slateDark",children:i}),e.jsx("span",{className:"text-slate-600",children:r})]},i))})]}),e.jsxs("section",{className:"rounded-md border border-green-200 bg-green-50 p-5",children:[e.jsx("h2",{className:"text-lg font-bold text-primaryDark",children:"Ready to connect?"}),e.jsx("p",{className:"mt-2 text-sm leading-6 text-slate-700",children:"Register your AlignEx organization, create an integration, and follow the steps above from your server application."}),e.jsxs("div",{className:"mt-4 flex flex-wrap gap-3",children:[e.jsx(l,{asChild:!0,children:e.jsxs(n,{href:"/register-admin",children:["Create an organization ",e.jsx(o,{className:"h-4 w-4"})]})}),e.jsx(l,{asChild:!0,variant:"secondary",children:e.jsx(n,{href:"/documentation",children:"Browse public documentation"})})]})]})]})]})]})}export{O as default};
