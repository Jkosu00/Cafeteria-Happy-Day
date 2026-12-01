<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\ImportBatch;
use App\Models\Period;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use ZipArchive;

class ImportarLibro
{
    private const HEADERS = [
        'Movimientos' => ['ID movimiento', 'Fecha', 'Concepto', 'Importe USD', 'Pago o pendiente', 'Tipo de dato', 'Evidencia 1', 'Evidencia 2', 'Nota'],
        'Diario' => ['ID asiento', 'Fecha', 'Código cuenta', 'Concepto', 'Debe USD', 'Haber USD', 'ID movimiento', 'Evidencia'],
        'Balanza' => ['Código cuenta', 'Cuenta', 'Apertura debe', 'Apertura haber'],
        'Evidencias' => ['ID dato', 'Dato', 'Fuente actual', 'Naturaleza', 'Soporte por reunir 1', 'Soporte por reunir 2', 'Estado', 'ID y fecha del soporte recibido'],
    ];

    public function read(UploadedFile $file, string $csvSheet): array
    {
        if (strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            $handle = fopen($file->getRealPath(), 'rb');
            try {
                $header = fgetcsv($handle, 0, ',', '"', '') ?: [];
                if (isset($header[0])) {
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
                }
                $this->assertHeader($csvSheet, $header);
                $rows = [];
                for ($line = 2; ($row = fgetcsv($handle, 0, ',', '"', '')) !== false; $line++) {
                    if ($line > 1001) {
                        throw ValidationException::withMessages(['file' => 'Cada hoja admite como máximo 1,000 filas.']);
                    }
                    $rows[$line] = $this->normalize($row);
                }

                return [$csvSheet => $rows];
            } finally {
                fclose($handle);
            }
        }

        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages(['file' => 'El archivo XLSX no se pudo abrir.']);
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        $zip->close();
        if ($size > 20_000_000) {
            throw ValidationException::withMessages(['file' => 'Reduce las hojas o guarda un archivo con hasta 20 MB descomprimidos.']);
        }
        $reader = new Xlsx;
        $reader->setReadDataOnly(true)->setReadEmptyCells(false)->setLoadSheetsOnly(array_keys(self::HEADERS));
        try {
            $workbook = $reader->load($file->getRealPath());
        } catch (Exception $e) {
            throw ValidationException::withMessages(['file' => 'No se pudo leer el XLSX. Guárdalo de nuevo con las hojas de la plantilla.']);
        }
        try {
            $result = [];
            foreach ($workbook->getWorksheetIterator() as $sheet) {
                $name = $sheet->getTitle();
                $width = count(self::HEADERS[$name]);
                $read = static function (int $row) use ($sheet, $width): array {
                    $values = [];
                    for ($column = 1; $column <= $width; $column++) {
                        $cell = $sheet->getCell([$column, $row]);
                        $values[] = $cell->getDataType() === DataType::TYPE_FORMULA ? null : $cell->getValue();
                    }

                    return $values;
                };
                $this->assertHeader($name, $read(4));
                $last = $sheet->getHighestDataRow();
                if ($last > 1004) {
                    throw ValidationException::withMessages(['file' => "$name supera las 1,000 filas."]);
                }
                for ($line = 5; $line <= $last; $line++) {
                    $result[$name][$line] = $this->normalize($read($line));
                }
            }
            if (! $result) {
                throw ValidationException::withMessages(['file' => 'El libro debe incluir Movimientos, Diario, Balanza o Evidencias.']);
            }

            return $result;
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function inspect(CaseFile $case, Period $period, array $sheets, ?int $defaultEvidence = null): array
    {
        $accounts = $case->accounts()->where('active', true)->pluck('id', 'code');
        $sources = $case->evidence()->get();
        $errors = [];
        $movements = [];
        $entries = [];
        $pending = [];
        $resolve = function (?string $value) use ($sources): ?int {
            if (! $value) {
                return null;
            }
            if (preg_match('/^(?:#|Anexo\s+)?(\d+)$/i', $value, $match)) {
                return $sources->firstWhere('id', (int) $match[1])?->id;
            }

            return $sources->first(fn ($source) => mb_strtolower($source->title) === mb_strtolower($value))?->id;
        };
        foreach ($sheets['Movimientos'] ?? [] as $row => $values) {
            if (! array_filter($values, fn ($value) => $value !== null)) {
                continue;
            }
            [$id,$date,$description,$amount,$payment,$type,$support1,$support2,$note] = array_pad($values, 9, null);
            $prefix = "Movimientos, fila $row";
            $date = $this->date($date);
            $amount = $this->money($amount);
            if (! $id || mb_strlen($id) > 100 || isset($movements[$id])) {
                $errors[] = "$prefix, ID movimiento: ingresa un identificador único de hasta 100 caracteres.";

                continue;
            }
            if (! $this->inside($period, $date) || ! $description || mb_strlen($description) > 500 || $amount === null || (float) $amount <= 0) {
                $errors[] = "$prefix, Fecha / Concepto / Importe USD: usa una fecha del mes, un concepto y un importe positivo de hasta dos decimales.";

                continue;
            }
            $attached = array_values(array_unique(array_filter([$resolve($support1), $resolve($support2), $defaultEvidence])));
            $movements[$id] = ['reference' => $id, 'occurred_on' => $date, 'description' => $description, 'amount' => $amount,
                'type' => match (mb_strtolower($type ?? '')) {
                    'venta','sale' => 'sale','compra','purchase' => 'purchase','nómina','nomina','payroll' => 'payroll','gasto','expense' => 'expense',default => 'other'
                },
                'paid_on' => $this->inside($period, $this->date($payment)) ? $this->date($payment) : (in_array(mb_strtolower($payment ?? ''), ['pagado', 'contado', 'cobrado'], true) ? $date : null),
                'evidence_id' => $attached[0] ?? null, 'supports' => $attached, 'pending_text' => array_values(array_filter([$resolve($support1) ? null : $support1, $resolve($support2) ? null : $support2])), 'row' => $row];
        }
        $existing = $case->movements()->whereIn('reference', array_keys($movements))->get()->keyBy('reference');
        foreach ($movements as $id => $movement) {
            if (! isset($existing[$id])) {
                continue;
            }
            $other = $existing[$id];
            if ($other->period_id !== $period->id || $other->occurred_on->toDateString() !== $movement['occurred_on'] ||
                bccomp($other->amount, $movement['amount'], 2) !== 0 || $other->description !== $movement['description']) {
                $errors[] = "Movimientos, fila {$movement['row']}, ID movimiento: existe con datos diferentes.";
            }
        }
        foreach ($sheets['Diario'] ?? [] as $row => $values) {
            if (! array_filter($values, fn ($value) => $value !== null)) {
                continue;
            }
            [$key,$date,$code,$description,$debit,$credit,$reference,$support] = array_pad($values, 8, null);
            $prefix = "Diario, fila $row";
            $date = $this->date($date);
            $debit = $this->money($debit ?? '0');
            $credit = $this->money($credit ?? '0');
            if (! $key || mb_strlen($key) > 100 || ! $this->inside($period, $date) || ! $description || mb_strlen($description) > 500 ||
                ! $code || ! isset($accounts[$code]) || $debit === null || $credit === null || (((float) $debit > 0) === ((float) $credit > 0))) {
                $errors[] = "$prefix, ID asiento / Fecha / Código cuenta / Debe / Haber: verifica el periodo, la cuenta activa y un solo importe positivo.";

                continue;
            }
            $reference = mb_substr($reference ?? "IMP-$key", 0, 100);
            $held = $existing->get($reference) ?? $case->movements()->where('reference', $reference)->first();
            if ($held && $held->period_id !== $period->id) {
                $errors[] = "$prefix, ID movimiento: pertenece a otro periodo.";

                continue;
            }
            if (! isset($entries[$key])) {
                $entries[$key] = ['external_key' => $key, 'posted_on' => $date, 'description' => $description,
                    'reference' => $reference, 'kind' => 'regular', 'evidence_id' => $resolve($support) ?? $defaultEvidence, 'row' => $row, 'lines' => []];
            }
            $entry = &$entries[$key];
            if ($entry['posted_on'] !== $date || $entry['reference'] !== $reference) {
                $errors[] = "$prefix, Fecha / ID movimiento: usa la misma fecha y referencia en todo el asiento.";
                unset($entry);

                continue;
            }
            $entry['evidence_id'] ??= $resolve($support) ?? $defaultEvidence;
            $entry['lines'][] = ['account_id' => $accounts[$code], 'debit' => $debit, 'credit' => $credit];
            unset($entry);
        }
        $opening = [];
        foreach ($sheets['Balanza'] ?? [] as $row => $values) {
            [$code,$name,$debit,$credit] = array_pad($values, 4, null);
            if ($debit === null && $credit === null) {
                continue;
            }
            $debit = $this->money($debit ?? '0');
            $credit = $this->money($credit ?? '0');
            if ($debit === null || $credit === null || ! isset($accounts[$code]) || ($debit > 0 && $credit > 0)) {
                $errors[] = "Balanza, fila $row, Código cuenta / Apertura: ingresa una cuenta activa y un saldo de un solo lado.";

                continue;
            }
            if ((float) $debit || (float) $credit) {
                $opening[] = ['account_id' => $accounts[$code], 'debit' => $debit, 'credit' => $credit];
            }
        }
        if ($opening) {
            $key = 'APERTURA-'.$period->starts_on->format('Ym');
            if ($period->entries()->where('kind', 'opening')->where(fn ($q) => $q->whereNull('external_key')->orWhere('external_key', '<>', $key))->exists()) {
                $errors[] = 'Balanza: el mes ya tiene una apertura. Elimina sus saldos de la plantilla si el diario ya los contiene.';
            }
            $entries[$key] = ['external_key' => $key, 'posted_on' => $period->starts_on->toDateString(), 'description' => 'Saldos iniciales importados',
                'reference' => $key, 'kind' => 'opening', 'evidence_id' => $defaultEvidence, 'row' => 4, 'lines' => $opening];
        }
        $current = $case->entries()->whereIn('external_key', array_keys($entries))->with('lines')->get()->keyBy('external_key');
        foreach ($entries as $key => $entry) {
            $prefix = "Diario/Balanza, fila {$entry['row']}";
            $total = app(Libro::class)->totales($entry['lines']);
            if (count($entry['lines']) < 2 || bccomp($total['difference'], '0', 2) !== 0) {
                $errors[] = "$prefix, Debe/Haber: cuadra el asiento $key; diferencia USD {$total['difference']}.";
            }
            if ($other = $current->get($key)) {
                $otherLines = $other->lines->map->only(['account_id', 'debit', 'credit'])->all();
                if ($other->period_id !== $period->id || $other->posted_on->toDateString() !== $entry['posted_on'] || $otherLines !== $entry['lines']
                    || $other->movement?->reference !== $entry['reference'] || $other->description !== $entry['description']) {
                    $errors[] = "$prefix, ID asiento: $key ya existe con otros datos.";
                }
            }
            if (! isset($movements[$entry['reference']]) && ! $case->movements()->where('reference', $entry['reference'])->exists()) {
                $movements[$entry['reference']] = ['reference' => $entry['reference'], 'occurred_on' => $entry['posted_on'], 'description' => $entry['description'],
                    'amount' => $total['debit'], 'type' => 'other', 'paid_on' => null, 'evidence_id' => $entry['evidence_id'], 'supports' => array_filter([$entry['evidence_id']]), 'pending_text' => [], 'row' => $entry['row']];
            }
        }
        foreach ($sheets['Evidencias'] ?? [] as $row => $values) {
            [$key,$label,$origin,$nature,$request1,$request2,$state,$received] = array_pad($values, 8, null);
            if ($key === null && $label === null) {
                continue;
            }
            if (! $key || ! $label || mb_strlen($key) > 100 || mb_strlen($label) > 180) {
                $errors[] = "Evidencias, fila $row, ID dato / Dato: identifica el dato pendiente.";

                continue;
            }
            $pending[$key] = ['key' => 'import.'.$key, 'label' => $label, 'dependency' => 'Completa el respaldo y documenta qué cálculo usa esta cifra.', 'unit' => 'por definir',
                'note' => mb_substr(implode(' · ', array_filter([$origin, $nature, $request1, $request2, $state, $received ? 'Referencia declarada: '.$received : null])), 0, 1200)];
        }

        return compact('movements', 'entries', 'pending', 'errors') + ['matches' => $existing->count() + $current->count(), 'default_evidence' => $defaultEvidence];
    }

    public function confirm(CaseFile $case, Period $period, ImportBatch $batch, array $data, int $actor): void
    {
        if ($data['errors']) {
            throw ValidationException::withMessages(['file' => $data['errors']]);
        }
        if (!$data['movements'] && !$data['entries'] && !$data['pending'] && !$data['matches']) {
            throw ValidationException::withMessages(['file' => 'El archivo no contiene movimientos, asientos ni datos pendientes para importar.']);
        }
        $movements = [];
        foreach ($data['movements'] as $reference => $values) {
            $movement = $case->movements()->firstOrCreate(['reference' => $reference],
                array_diff_key($values, array_flip(['supports', 'pending_text', 'row'])) + ['period_id' => $period->id]);
            foreach ($values['supports'] as $id) {
                $movement->evidences()->syncWithoutDetaching([$id => ['case_id' => $case->id]]);
            }
            if (! $movement->evidence_id && $values['evidence_id']) {
                $movement->update(['evidence_id' => $values['evidence_id']]);
            }
            $movements[$reference] = $movement;
        }
        foreach ($data['entries'] as $key => $values) {
            if ($case->entries()->where('external_key', $key)->exists()) {
                continue;
            }
            $movement = $movements[$values['reference']] ?? $case->movements()->where('reference', $values['reference'])->firstOrFail();
            if (! $movement->evidence_id && $values['evidence_id']) {
                $movement->update(['evidence_id' => $values['evidence_id']]);
            }
            $entry = $case->entries()->create(['period_id' => $period->id, 'movement_id' => $movement->id, 'user_id' => $actor,
                'kind' => $values['kind'], 'posted_on' => $values['posted_on'], 'description' => $values['description'], 'external_key' => $key]);
            $entry->lines()->createMany(array_map(fn ($line) => $line + ['case_id' => $case->id], $values['lines']));
            $case->audit($actor, 'asiento.importado', $entry, ['lote' => $batch->id, 'fila' => $values['row']]);
        }
        foreach ($data['pending'] as $datum) {
            $case->inputs()->firstOrCreate(['key' => $datum['key']], $datum);
        }
        $batch->update(['state' => 'confirmed']);
        $case->audit($actor, 'importacion.confirmada', $batch, ['movimientos' => count($movements), 'asientos' => count($data['entries'])]);
    }

    private function assertHeader(string $name, array $header): void
    {
        $expected = self::HEADERS[$name] ?? [];
        if (! $expected || array_slice($header, 0, count($expected)) !== $expected) {
            throw ValidationException::withMessages(['file' => "La hoja $name tiene encabezados diferentes. Usa la plantilla suministrada."]);
        }
    }

    private function normalize(array $row): array
    {
        return array_map(function ($v) {
            if (! is_scalar($v)) {
                return null;
            }
            $value = trim((string) $v);

            return $value === '' || str_starts_with($value, '=') ? null : $value;
        }, $row);
    }

    private function money(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $value) ? bcadd($value, '0', 2) : null;
    }

    private function date(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }
        if (ctype_digit($raw) && (int) $raw >= 1 && (int) $raw <= 100000) {
            return Date::excelToDateTimeObject((int) $raw)->format('Y-m-d');
        }
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $raw);
            if ($date && $date->format($format) === $raw) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function inside(Period $period,?string $date): bool
    {
        return $date && $date >= $period->starts_on->toDateString() && $date <= $period->ends_on->toDateString();
    }
}
