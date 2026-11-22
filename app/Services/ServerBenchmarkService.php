<?php

namespace App\Services;

use App\Models\ServerBenchmark;

class ServerBenchmarkService
{
    /**
     * @return array{benchmark: ServerBenchmark|null, approved_capacity: int, action_message: string}
     */
    public function matchForExam(int $cpuCores, int $ramGb, int $storageGb, int $candidateCount): array
    {
        $candidateCount = max(1, $candidateCount);

        $benchmark = ServerBenchmark::query()
            ->where('is_active', true)
            ->orderByDesc('approved_candidate_capacity')
            ->get()
            ->first(function (ServerBenchmark $profile) use ($cpuCores, $ramGb, $storageGb): bool {
                return $cpuCores >= (int) $profile->cpu_cores
                    && $ramGb >= (int) $profile->ram_gb
                    && $storageGb >= (int) $profile->storage_gb;
            });

        if (! $benchmark) {
            $minimum = ServerBenchmark::query()->where('is_active', true)->orderBy('approved_candidate_capacity')->first();

            return [
                'benchmark' => null,
                'approved_capacity' => 0,
                'action_message' => $minimum
                    ? "This server is below the approved benchmark. Upgrade to at least {$minimum->name} or batch the exam to {$minimum->approved_candidate_capacity} candidates."
                    : 'This server is not in the approved benchmark catalog. Use a supported CBT server or split the exam into smaller batches.',
            ];
        }

        if ($candidateCount > (int) $benchmark->approved_candidate_capacity) {
            return [
                'benchmark' => $benchmark,
                'approved_capacity' => (int) $benchmark->approved_candidate_capacity,
                'action_message' => 'Use a higher-capacity server or split the exam into smaller batches.',
            ];
        }

        return [
            'benchmark' => $benchmark,
            'approved_capacity' => (int) $benchmark->approved_candidate_capacity,
            'action_message' => 'This server meets the approved offline benchmark for the current exam load.',
        ];
    }
}
