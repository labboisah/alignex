<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['client_app_integration_id', 'external_candidate_id', 'candidate_id'])]
class ClientAppCandidateMapping extends Model
{
    public function integration(): BelongsTo
    {
        return $this->belongsTo(ClientAppIntegration::class, 'client_app_integration_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }
}
