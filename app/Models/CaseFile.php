<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CaseFile extends Model
{
    protected $table = 'cases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['team' => 'array', 'contact' => 'encrypted'];
    }

    public function periods(): HasMany
    {
        return $this->hasMany(Period::class, 'case_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(Evidence::class, 'case_id');
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(Input::class, 'case_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'case_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class, 'case_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'case_id');
    }

    public function reconciliations(): HasMany
    {
        return $this->hasMany(Reconciliation::class, 'case_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class, 'case_id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(InvestmentDecision::class,'case_id');
    }

    public function alternatives(): HasMany
    {
        return $this->hasMany(Alternative::class, 'case_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(Run::class, 'case_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'case_id');
    }

    public function audit(int $actor, string $action, Model $resource, array $details = []): void
    {
        AuditEvent::create(['case_id' => $this->id, 'user_id' => $actor, 'action' => $action,
            'resource' => $resource->getTable(), 'resource_id' => $resource->getKey(), 'details' => $details, 'created_at' => now()]);
    }
}
