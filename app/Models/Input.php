<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Input extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'decimal:10', 'effective_on' => 'date'];
    }

    public function evidence()
    {
        return $this->belongsToMany(Evidence::class, 'input_sources')->withPivot('confirms');
    }

    public function supported(): bool
    {
        if ($this->nature !== 'documented' || $this->value === null || ! $this->effective_on) {
            return false;
        }
        $documents = $this->evidence->reject(fn ($source) => in_array($source->kind, ['letter', 'manual', 'other'], true))
            ->filter(fn ($source) => $source->document_date && filled($source->origin));

        return $documents->pluck('kind')->unique()->count() >= 2
            && $documents->pluck('origin')->map(fn ($origin) => mb_strtolower(trim($origin)))->unique()->count() >= 2;
    }
}
