<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'cpu_model',
    'cpu_cores',
    'ram_gb',
    'storage_gb',
    'os',
    'network',
    'recommended_exam_minutes',
    'approved_candidate_capacity',
    'notes',
    'is_active',
    'sort_order',
])]
class ServerBenchmark extends Model
{
    use HasFactory;

    protected $casts = [
        'is_active' => 'boolean',
        'approved_candidate_capacity' => 'integer',
        'recommended_exam_minutes' => 'integer',
        'cpu_cores' => 'integer',
        'ram_gb' => 'integer',
        'storage_gb' => 'integer',
        'sort_order' => 'integer',
    ];

    public function activations(): HasMany
    {
        return $this->hasMany(OfflineServerActivation::class);
    }
}
