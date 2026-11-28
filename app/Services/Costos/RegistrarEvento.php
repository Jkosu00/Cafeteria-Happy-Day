<?php

namespace App\Services\Costos;

use App\Models\Batch;
use App\Models\BatchEvent;
use App\Models\CaseFile;
use Illuminate\Validation\ValidationException;

class RegistrarEvento
{
    public function execute(CaseFile $case, Batch $batch, array $data, int $actor): BatchEvent
    {
        $key = $data['event_key'];
        if ($same = $case->batches()->join('batch_events', 'batch_events.batch_id', '=', 'batches.id')
            ->where('batch_events.event_key', $key)->value('batch_events.batch_id')) {
            if ((int) $same !== $batch->id) {
                throw ValidationException::withMessages(['event_key' => 'La referencia de evento corresponde a otro lote.']);
            }

            return $batch->events()->where('event_key', $key)->firstOrFail();
        }

        $correction = $data['correction_of'] ?? null;
        if ($correction) {
            $original = $batch->events()->findOrFail($correction);
            if ($original->successor()->exists() || blank($data['note'] ?? null)) {
                throw ValidationException::withMessages(['correction_of' => 'Selecciona un evento vigente y documenta el motivo de corrección.']);
            }
        }
        $discard = (float) ($data['kg'] ?? 0);
        $existing = $batch->losses()->where('event_id', '<>', $correction ?? 0)
            ->whereDoesntHave('event.successor')->sum('kg');
        if (bccomp(bcadd((string) $existing, (string) ($data['kg'] ?? '0'), 6), (string) $batch->processed_kg, 6) > 0) {
            throw ValidationException::withMessages(['kg' => 'El descarte acumulado supera los kg procesados del lote.']);
        }

        $event = $batch->events()->create([
            'case_id' => $case->id, 'actor_id' => $actor, 'event_key' => $key, 'kind' => $data['kind'], 'stage' => $data['stage'],
            'observed_at' => $data['observed_at'], 'responsible' => $data['responsible'], 'value' => $data['value'] ?? null, 'unit' => $data['unit'] ?? null,
            'instrument' => $data['instrument'] ?? null, 'note' => $data['note'] ?? null, 'evidence_id' => $data['evidence_id'] ?? null, 'correction_of' => $correction,
        ]);
        if ($discard > 0) {
            $batch->losses()->create([
                'case_id' => $case->id, 'event_id' => $event->id, 'cause' => $data['cause'], 'kg' => $data['kg'],
                'avoidable_cost_kg' => $data['avoidable_cost_kg'] ?? null, 'abnormal' => $data['abnormal'] ?? false,
                'storage_related' => $data['stage'] === 'storage' && ($data['storage_related'] ?? false),
            ]);
        }
        $case->audit($actor, 'lote.evento_registrado', $event, ['descarte_kg' => $discard, 'correccion' => $correction]);

        return $event;
    }
}
