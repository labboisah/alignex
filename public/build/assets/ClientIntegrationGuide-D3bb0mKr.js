import{j as e,H as c,L as r}from"./app-BH9IqSUr.js";import{B as o}from"./button-B-MNmw2c.js";import{A as h}from"./arrow-left-CPQdnDfR.js";import{c as d}from"./createLucideIcon-DS-v8m2J.js";import{A as l}from"./arrow-right-DdWSn37D.js";import{S as m}from"./shield-check-DDwLuy4R.js";import{K as x}from"./key-round-DBN_X8eP.js";import{S as p}from"./send-C0ZUwTxy.js";import{C as u}from"./circle-check-BotRRCwn.js";import"./clsx-B-dksMZM.js";const g=[["path",{d:"m18 16 4-4-4-4",key:"1inbqp"}],["path",{d:"m6 8-4 4 4 4",key:"15zrgr"}],["path",{d:"m14.5 4-5 16",key:"e7oirm"}]],b=d("code-xml",g);const j=[["path",{d:"M18 16.98h-5.99c-1.1 0-1.95.94-2.48 1.9A4 4 0 0 1 2 17c.01-.7.2-1.4.57-2",key:"q3hayz"}],["path",{d:"m6 17 3.13-5.78c.53-.97.1-2.18-.5-3.1a4 4 0 1 1 6.89-4.06",key:"1go1hn"}],["path",{d:"m12 6 3.13 5.73C15.66 12.7 16.9 13 18 13a4 4 0 0 1 0 8",key:"qlwsc0"}]],f=d("webhook",j),_=`{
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
}`,y=`function canonicalize(mixed $value): mixed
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
$package['package_hash'] = hash('sha256', $json);`,N=`$rawBody = file_get_contents('php://input');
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
http_response_code(200);`;function t({children:i,language:s="bash"}){return e.jsx("pre",{className:"overflow-x-auto rounded-md bg-slate-950 p-4 text-sm leading-6 text-slate-100",children:e.jsx("code",{"data-language":s,children:i})})}function a({number:i,title:s,children:n}){return e.jsx("article",{className:"rounded-md border border-border bg-white p-5 shadow-sm",children:e.jsxs("div",{className:"flex items-start gap-3",children:[e.jsx("span",{className:"flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white",children:i}),e.jsxs("div",{className:"min-w-0 flex-1",children:[e.jsx("h3",{className:"text-lg font-semibold text-slateDark",children:s}),e.jsx("div",{className:"mt-3 space-y-3 text-sm leading-6 text-slate-600",children:n})]})]})})}function R(){return e.jsxs(e.Fragment,{children:[e.jsx(c,{title:"Client Website Integration Guide | AlignEx"}),e.jsxs("main",{className:"min-h-screen bg-surface text-slateDark",children:[e.jsx("header",{className:"sticky top-0 z-30 border-b border-border bg-white/95 backdrop-blur",children:e.jsxs("nav",{className:"mx-auto flex h-16 max-w-7xl items-center justify-between px-6 lg:px-8",children:[e.jsx(r,{href:"/",className:"flex items-center gap-3",children:e.jsx("img",{src:"/images/brand-logo.png",alt:"AlignEx",className:"h-12 w-auto max-w-[190px] object-contain"})}),e.jsxs("div",{className:"flex items-center gap-3",children:[e.jsx(r,{href:"/documentation",className:"hidden text-sm font-semibold text-slate-600 hover:text-primary sm:inline",children:"Public documentation"}),e.jsx(o,{asChild:!0,variant:"secondary",children:e.jsx(r,{href:"/register-admin",children:"Get started"})})]})]})}),e.jsx("section",{className:"border-b border-border bg-white",children:e.jsxs("div",{className:"mx-auto max-w-5xl px-6 py-12 lg:px-8",children:[e.jsxs(r,{href:"/documentation",className:"inline-flex items-center gap-2 text-sm font-semibold text-primary hover:underline",children:[e.jsx(h,{className:"h-4 w-4"})," Documentation"]}),e.jsxs("div",{className:"mt-6 inline-flex items-center gap-2 rounded-md border border-green-200 bg-green-50 px-3 py-1 text-sm font-semibold text-primary",children:[e.jsx(b,{className:"h-4 w-4"})," Developer guide"]}),e.jsx("h1",{className:"mt-4 text-4xl font-bold leading-tight text-primaryDark lg:text-5xl",children:"Connect your exam website to AlignEx"}),e.jsx("p",{className:"mt-5 max-w-3xl text-base leading-7 text-slate-600",children:"Keep your candidates, questions, and exam authoring in your own application. Publish a ready exam to AlignEx for secure online delivery, then receive signed results back on your server."}),e.jsxs("div",{className:"mt-6 flex flex-wrap gap-3",children:[e.jsxs("a",{href:"#setup",className:"inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-primaryDark",children:["Follow integration steps ",e.jsx(l,{className:"h-4 w-4"})]}),e.jsx("a",{href:"#api",className:"inline-flex items-center gap-2 rounded-md border border-border bg-white px-4 py-2 text-sm font-semibold text-slateDark hover:bg-slate-50",children:"API endpoints"})]})]})}),e.jsxs("section",{className:"mx-auto max-w-5xl space-y-5 px-6 py-10 lg:px-8",children:[e.jsxs("div",{className:"rounded-md border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950",children:[e.jsx("strong",{children:"Current scope:"})," Online delivery through a client-pushed exam package. The client website does not need an AlignEx SDK or AlignEx database tables. Offline Center Server fetching and synchronization are not available in this milestone."]}),e.jsxs("div",{id:"setup",className:"scroll-mt-24 space-y-5",children:[e.jsxs(a,{number:1,title:"Register a client app",children:[e.jsx("p",{children:"An AlignEx organization, institution, school, or center administrator creates a website integration from the Website Integrations page for that entity and registers your HTTPS result-webhook URL. Credentials are isolated per entity. Copy the bearer token and webhook secret when shown; AlignEx will not display them again."}),e.jsx("p",{children:"Store secrets only on your backend. Do not place them in browser JavaScript, candidate links, logs, or source control. Credential rotation replaces both secrets."}),e.jsx(t,{children:`ALIGNEX_BASE_URL=https://alignex.example.com
ALIGNEX_CLIENT_TOKEN=<client_id>.<secret>
ALIGNEX_WEBHOOK_SECRET=<webhook-secret>`})]}),e.jsxs(a,{number:2,title:"Verify your server connection",children:[e.jsx("p",{children:"Use your server-side bearer token to confirm the app is active and read its scopes and contract version."}),e.jsx(t,{children:`curl --fail-with-body \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Accept: application/json" \\
  "\${ALIGNEX_BASE_URL}/api/integrations/v1/me"`})]}),e.jsxs(a,{number:3,title:"Prepare and hash the exam package",children:[e.jsxs("p",{children:["Send exam metadata, candidates, fixed papers, and questions. AlignEx supports online single-choice, multiple-choice, and true/false exams in this contract. Marks should be decimal strings, such as ",e.jsx("code",{children:'"10.00"'}),"."]}),e.jsx(t,{language:"json",children:_}),e.jsxs("p",{children:["Calculate ",e.jsx("code",{children:"package_hash"})," as SHA-256 of compact UTF-8 JSON with the hash field omitted, object keys recursively sorted, and array order preserved. Example PHP:"]}),e.jsx(t,{language:"php",children:y}),e.jsx("p",{children:"Keep this exact package content for retries. Reusing the same package ID and revision with changed content returns a conflict; publish changes as a higher revision."})]}),e.jsxs(a,{number:4,title:"Publish from your backend",children:[e.jsxs("p",{children:["Post the complete package as JSON. The first accepted publish returns ",e.jsx("code",{children:"201"}),"; an identical retry returns ",e.jsx("code",{children:"200"}),"."]}),e.jsx(t,{children:`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Content-Type: application/json" \\
  --data-binary @exam-package.json`}),e.jsx("p",{children:"Save the acknowledgement's package ID, revision, hash, and AlignEx exam ID in your own system."})]}),e.jsxs(a,{number:5,title:"Launch the candidate",children:[e.jsx("p",{children:"When the candidate is ready, your backend requests a launch link for their external candidate ID. Redirect the candidate's browser to the returned URL."}),e.jsx(t,{children:`curl --fail-with-body \\
  -X POST "\${ALIGNEX_BASE_URL}/api/integrations/v1/candidate-launches" \\
  -H "Authorization: Bearer \${ALIGNEX_CLIENT_TOKEN}" \\
  -H "Content-Type: application/json" \\
  --data '{"package_id":"recruitment-2026-001","revision":1,"external_candidate_id":"candidate-001"}'`}),e.jsx("p",{children:"The launch link is single-use and expires after five minutes or at the exam end time. Request a fresh link if it expires or the candidate needs to resume an in-progress attempt. Do not log or track the launch token."})]}),e.jsxs(a,{number:6,title:"Reconcile delivery status",children:[e.jsx("p",{children:"Poll the package status endpoint at a reasonable interval for candidate attempt state and callback delivery state. Prefer result webhooks for completion rather than rapid polling."}),e.jsx(t,{children:'curl --fail-with-body \\\n  -H "Authorization: Bearer ${ALIGNEX_CLIENT_TOKEN}" \\\n  "${ALIGNEX_BASE_URL}/api/integrations/v1/exam-packages/recruitment-2026-001/1"'}),e.jsxs("p",{children:["Attempt states include ",e.jsx("code",{children:"not_started"}),", ",e.jsx("code",{children:"in_progress"}),", ",e.jsx("code",{children:"submitted"}),", ",e.jsx("code",{children:"auto_submitted"}),", and ",e.jsx("code",{children:"disqualified"}),"."]})]}),e.jsxs(a,{number:7,title:"Verify and store result callbacks",children:[e.jsx("p",{children:"AlignEx signs the exact raw request body with HMAC-SHA256. Validate the signature and timestamp before parsing or trusting the event; compare signatures in constant time."}),e.jsx(t,{language:"php",children:N}),e.jsxs("p",{children:["Persist each event in a durable inbox with a unique constraint on event ID before returning ",e.jsx("code",{children:"2xx"}),". Callbacks may be retried, so process duplicates idempotently."]}),e.jsxs("p",{children:["Submitted attempts use ",e.jsx("code",{children:"exam.attempt.completed"}),". Disqualified attempts use ",e.jsx("code",{children:"exam.attempt.disqualified"})," and do not contain scores."]})]})]}),e.jsxs("section",{className:"rounded-md border border-border bg-white p-5 shadow-sm",children:[e.jsxs("h2",{className:"flex items-center gap-2 text-xl font-bold text-primaryDark",children:[e.jsx(m,{className:"h-5 w-5"})," Security and operational notes"]}),e.jsxs("ul",{className:"mt-4 grid gap-3 text-sm leading-6 text-slate-600 sm:grid-cols-2",children:[e.jsxs("li",{className:"flex gap-2",children:[e.jsx(x,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Keep the bearer token and webhook secret server-side and rotate them together."]}),e.jsxs("li",{className:"flex gap-2",children:[e.jsx(p,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Package bodies are limited to 10 MiB; publish is limited to 10 requests/minute per integration."]}),e.jsxs("li",{className:"flex gap-2",children:[e.jsx(f,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Callback delivery is retried. Return non-2xx only when the event was not durably stored."]}),e.jsxs("li",{className:"flex gap-2",children:[e.jsx(u,{className:"mt-1 h-4 w-4 shrink-0 text-primary"})," Keep the package hash and array order unchanged when retrying a publish."]})]})]}),e.jsxs("section",{id:"api",className:"scroll-mt-24 rounded-md border border-border bg-white p-5 shadow-sm",children:[e.jsx("h2",{className:"text-xl font-bold text-primaryDark",children:"API endpoints"}),e.jsx("div",{className:"mt-4 divide-y divide-border text-sm",children:[["GET","/api/integrations/v1/me","Verify credentials and inspect integration scopes."],["POST","/api/integrations/v1/exam-packages","Publish an immutable exam package revision."],["GET","/api/integrations/v1/exam-packages/{package_id}/{revision}","Read package, attempt, and callback delivery status."],["POST","/api/integrations/v1/candidate-launches","Issue a one-time candidate launch link."]].map(([i,s,n])=>e.jsxs("div",{className:"grid gap-1 py-3 sm:grid-cols-[4rem_1fr_1.2fr] sm:gap-4",children:[e.jsx("span",{className:"font-bold text-primary",children:i}),e.jsx("code",{className:"break-all text-slateDark",children:s}),e.jsx("span",{className:"text-slate-600",children:n})]},s))})]}),e.jsxs("section",{className:"rounded-md border border-green-200 bg-green-50 p-5",children:[e.jsx("h2",{className:"text-lg font-bold text-primaryDark",children:"Ready to connect?"}),e.jsx("p",{className:"mt-2 text-sm leading-6 text-slate-700",children:"Register your AlignEx organization, create an integration, and follow the steps above from your server application."}),e.jsxs("div",{className:"mt-4 flex flex-wrap gap-3",children:[e.jsx(o,{asChild:!0,children:e.jsxs(r,{href:"/register-admin",children:["Create an organization ",e.jsx(l,{className:"h-4 w-4"})]})}),e.jsx(o,{asChild:!0,variant:"secondary",children:e.jsx(r,{href:"/documentation",children:"Browse public documentation"})})]})]})]}),e.jsx("footer",{className:"border-t border-border bg-white",children:e.jsx("div",{className:"mx-auto max-w-7xl px-6 py-8 text-sm text-slate-500 lg:px-8",children:"AlignEx developer documentation for client-owned exam applications."})})]})]})}export{R as default};
