<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class Evidence extends Model
{
    protected $table = 'evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['restricted' => 'boolean', 'document_date' => 'date'];
    }

    public function scopeVisibleTo(Builder $query, User $user, CaseFile $case): Builder
    {
        $query->where('evidence.case_id', $case->id);
        if (!$user->can('evidenceRead', $case)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->can('privateEvidence', $case)) {
            return $query;
        }

        return $query->where(function ($visible) use ($user, $case) {
            $visible->where('evidence.restricted', false)->orWhere('evidence.user_id', $user->id);
            if ($user->can('review', $case)) {
                $visible->orWhere('evidence.kind', 'manual');
            }
        });
    }

    public static function visibleRule(CaseFile $case, User $user): Exists
    {
        $visible = self::query()->visibleTo($user, $case)->select('evidence.id')->toBase();

        return Rule::exists('evidence', 'id')->where(fn ($query) => $query->whereIn('evidence.id', $visible));
    }

    public static function kinds(): array
    {
        return ['sale' => 'Cierre o ticket', 'invoice' => 'Factura o cotización', 'book' => 'Registro contable', 'interview' => 'Entrevista formal', 'measurement' => 'Medición o fotografía', 'letter' => 'Carta de autorización', 'manual' => 'Memoria independiente', 'other' => 'Otro respaldo'];
    }
}
