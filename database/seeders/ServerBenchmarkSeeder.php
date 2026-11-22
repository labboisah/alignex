<?php

namespace Database\Seeders;

use App\Models\ServerBenchmark;
use Illuminate\Database\Seeder;

class ServerBenchmarkSeeder extends Seeder
{
    /**
     * Seed the application's server benchmark catalog.
     */
    public function run(): void
    {
        $profiles = [
            [
                'name' => 'Starter Bench 15',
                'cpu_model' => 'Intel Core i5-12400',
                'cpu_cores' => 6,
                'ram_gb' => 16,
                'storage_gb' => 256,
                'os' => 'Windows 11 Pro',
                'network' => '1 Gbps',
                'recommended_exam_minutes' => 90,
                'approved_candidate_capacity' => 15,
                'notes' => 'For light classroom and low-volume offline sessions.',
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Small Room Bench 25',
                'cpu_model' => 'Intel Core i7-12700',
                'cpu_cores' => 8,
                'ram_gb' => 32,
                'storage_gb' => 512,
                'os' => 'Windows 11 Pro',
                'network' => '1 Gbps',
                'recommended_exam_minutes' => 120,
                'approved_candidate_capacity' => 25,
                'notes' => 'Recommended for small CBT rooms and limited candidate batches.',
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Mid Bench 50',
                'cpu_model' => 'Intel Core i7-13700',
                'cpu_cores' => 12,
                'ram_gb' => 32,
                'storage_gb' => 1,
                'os' => 'Windows 11 Pro',
                'network' => '1 Gbps',
                'recommended_exam_minutes' => 120,
                'approved_candidate_capacity' => 50,
                'notes' => 'Balanced profile for standard offline center operations.',
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'name' => 'Standard Bench 100',
                'cpu_model' => 'Intel Core i9-13900K',
                'cpu_cores' => 16,
                'ram_gb' => 64,
                'storage_gb' => 1,
                'os' => 'Windows Server 2022',
                'network' => '2.5 Gbps',
                'recommended_exam_minutes' => 150,
                'approved_candidate_capacity' => 100,
                'notes' => 'Production-ready profile for larger exam windows and mixed workloads.',
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'name' => 'Large Bench 150',
                'cpu_model' => 'AMD Ryzen 9 7950X',
                'cpu_cores' => 16,
                'ram_gb' => 64,
                'storage_gb' => 2,
                'os' => 'Windows Server 2022',
                'network' => '2.5 Gbps',
                'recommended_exam_minutes' => 150,
                'approved_candidate_capacity' => 150,
                'notes' => 'Suitable for larger offline halls or multiple concurrent exam rooms.',
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'name' => 'High Capacity Bench 200',
                'cpu_model' => 'AMD Ryzen 9 7950X3D',
                'cpu_cores' => 24,
                'ram_gb' => 128,
                'storage_gb' => 2,
                'os' => 'Windows Server 2022',
                'network' => '10 Gbps',
                'recommended_exam_minutes' => 180,
                'approved_candidate_capacity' => 200,
                'notes' => 'High-throughput benchmark for major offline exam intake periods.',
                'is_active' => true,
                'sort_order' => 6,
            ],
            [
                'name' => 'Enterprise Bench 250',
                'cpu_model' => 'Dual Intel Xeon 8468',
                'cpu_cores' => 48,
                'ram_gb' => 256,
                'storage_gb' => 4,
                'os' => 'Windows Server 2022',
                'network' => '10 Gbps',
                'recommended_exam_minutes' => 180,
                'approved_candidate_capacity' => 250,
                'notes' => 'Approved for the largest offline delivery environments and dense exam workloads.',
                'is_active' => true,
                'sort_order' => 7,
            ],
        ];

        foreach ($profiles as $profile) {
            ServerBenchmark::query()->updateOrCreate(
                ['name' => $profile['name']],
                $profile,
            );
        }
    }
}
