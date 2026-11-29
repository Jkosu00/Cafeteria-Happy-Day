<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Input extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ledger_source' => 'array', 'value' => 'decimal:10', 'effective_on' => 'date'];
    }

    public function evidence()
    {
        return $this->belongsToMany(Evidence::class, 'input_sources')->withPivot('confirms');
    }

    public function sourceIdsForUpdate(CaseFile $case, User $user, array $selected): array
    {
        $visible = Evidence::query()->visibleTo($user, $case)->select('evidence.id');
        $hidden = $this->evidence()->whereNotIn('evidence.id', $visible)->pluck('evidence.id')->all();

        $authorized = Evidence::query()->visibleTo($user, $case)->whereIn('evidence.id', $selected)->pluck('id')->all();
        abort_unless(count($authorized) === count(array_unique($selected)), 403);

        return array_values(array_unique([...$authorized, ...$hidden]));
    }

    public function supported(bool $derived = false): bool
    {
        if ($this->nature !== 'documented' || (!$derived && $this->value === null) || ! $this->effective_on) {
            return false;
        }
        $documents = $this->evidence->reject(fn ($source) => in_array($source->kind, ['letter', 'manual', 'other'], true))
            ->filter(fn ($source) => $source->document_date && filled($source->origin));

        return $documents->pluck('kind')->unique()->count() >= 2
            && $documents->pluck('origin')->map(fn ($origin) => mb_strtolower(trim($origin)))->unique()->count() >= 2;
    }
}
