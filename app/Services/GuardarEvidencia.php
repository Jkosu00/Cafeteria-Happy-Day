<?php

namespace App\Services;

use App\Models\CaseFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GuardarEvidencia
{
    public function execute(CaseFile $case, UploadedFile $file, array $metadata, int $actor, callable $after): mixed
    {
        $path = null;
        try {
            return DB::transaction(function () use ($case, $file, $metadata, $actor, $after, &$path) {
                $locked = CaseFile::query()->lockForUpdate()->findOrFail($case->id);
                $hash = hash_file('sha256', $file->getRealPath());
                $evidence = $locked->evidence()->where('sha256', $hash)->first();
                if (! $evidence) {
                    $path = $file->store("evidence/{$case->id}", 'local');
                    abort_unless($path, 500, 'La evidencia no pudo guardarse.');
                    $evidence = $locked->evidence()->create($metadata + ['user_id' => $actor, 'sha256' => $hash, 'mime' => $file->getMimeType(), 'path' => $path]);
                    $locked->audit($actor, 'evidencia.guardada', $evidence);
                }

                return $after($evidence);
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }
}
