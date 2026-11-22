<?php

namespace App\Http\Controllers;

use App\Models\ServerBenchmark;
use App\Services\RecordDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServerBenchmarkController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $benchmarks = ServerBenchmark::query()
            ->orderBy('approved_candidate_capacity')
            ->get()
            ->map(fn (ServerBenchmark $benchmark): array => [
                'id' => $benchmark->id,
                'name' => $benchmark->name,
                'cpu_model' => $benchmark->cpu_model,
                'cpu_cores' => $benchmark->cpu_cores,
                'ram_gb' => $benchmark->ram_gb,
                'storage_gb' => $benchmark->storage_gb,
                'os' => $benchmark->os,
                'network' => $benchmark->network,
                'recommended_exam_minutes' => $benchmark->recommended_exam_minutes,
                'approved_candidate_capacity' => $benchmark->approved_candidate_capacity,
                'notes' => $benchmark->notes,
                'is_active' => (bool) $benchmark->is_active,
            ])
            ->values();

        return Inertia::render('ServerBenchmarks/Index', [
            'benchmarks' => $benchmarks,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ServerBenchmark::query()->create($this->validated($request));

        return redirect()->route('server-benchmarks.index')->with('success', 'Server benchmark created.');
    }

    public function update(Request $request, ServerBenchmark $serverBenchmark): RedirectResponse
    {
        $serverBenchmark->update($this->validated($request, $serverBenchmark));

        return redirect()->route('server-benchmarks.index')->with('success', 'Server benchmark updated.');
    }

    public function destroy(ServerBenchmark $serverBenchmark): RedirectResponse
    {
        app(RecordDeletionService::class)->delete($serverBenchmark);

        return redirect()->route('server-benchmarks.index')->with('success', 'Server benchmark deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?ServerBenchmark $benchmark = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique(ServerBenchmark::class, 'name')->ignore($benchmark)],
            'cpu_model' => ['nullable', 'string', 'max:120'],
            'cpu_cores' => ['nullable', 'integer', 'min:1', 'max:256'],
            'ram_gb' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'storage_gb' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'os' => ['nullable', 'string', 'max:120'],
            'network' => ['nullable', 'string', 'max:120'],
            'recommended_exam_minutes' => ['nullable', 'integer', 'min:30', 'max:600'],
            'approved_candidate_capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);
    }
}
