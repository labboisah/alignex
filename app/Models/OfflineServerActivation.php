<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['offline_activation_code_id', 'server_benchmark_id', 'organization_id', 'cbt_center_id', 'device_id', 'admin_email', 'center_name', 'license_key', 'kernelbridge_grant_uuid', 'installation_uuid', 'status', 'activated_at', 'expires_at', 'cpu_cores', 'ram_gb', 'storage_gb', 'os', 'hardware_summary', 'request_payload'])]
class OfflineServerActivation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'hardware_summary' => 'array',
            'request_payload' => 'array',
        ];
    }

    public function activationCode(): BelongsTo
    {
        return $this->belongsTo(OfflineActivationCode::class, 'offline_activation_code_id');
    }

    public function serverBenchmark(): BelongsTo
    {
        return $this->belongsTo(ServerBenchmark::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function cbtCenter(): BelongsTo
    {
        return $this->belongsTo(CbtCenter::class);
    }
}
