<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

class RespaldoHappyDay extends Command
{
    protected $signature = 'happyday:backup {destination : Directorio privado para guardar la copia}';

    protected $description = 'Respalda PostgreSQL y los anexos privados en un mismo archivo';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->error('El respaldo requiere PostgreSQL.');

            return self::FAILURE;
        }
        $folder = (string) $this->argument('destination');
        File::ensureDirectoryExists($folder);
        $folder = realpath($folder);
        if (! $folder) {
            return self::FAILURE;
        }
        $name = 'happy-day-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        $dump = $folder.DIRECTORY_SEPARATOR.$name.'.dump.part';
        $temporary = $folder.DIRECTORY_SEPARATOR.$name.'.zip.part';
        $archive = $folder.DIRECTORY_SEPARATOR.$name.'.zip';
        $configuration = DB::connection()->getConfig();

        try {
            DB::transaction(function () use ($configuration, $dump, $temporary, $archive) {
                DB::table('cases')->orderBy('id')->lockForUpdate()->get(['id']);
                $process = new Process([
                    config('happyday.pg_dump'),
                    '--host='.$configuration['host'], '--port='.$configuration['port'], '--username='.$configuration['username'],
                    '--format=custom', '--file='.$dump, '--no-password', $configuration['database'],
                ], base_path(), ['PGPASSWORD' => $configuration['password'] ?? '']);
                $process->setTimeout(120)->mustRun();

                $zip = new ZipArchive;
                if ($zip->open($temporary, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                    throw new \RuntimeException('No se pudo crear el respaldo.');
                }
                try {
                    $zip->addFile($dump, 'base.dump');
                    foreach (Storage::disk('local')->allFiles() as $path) {
                        $zip->addFile(Storage::disk('local')->path($path), 'private/'.$path);
                    }
                    $zip->addFromString('LEEME.txt', "Copia privada de una instalación de Happy Day.\nRestaura base.dump con pg_restore. Copia private/ a la raíz del disco privado.\nUsa la clave APP_KEY de la instalación original.\n");
                } finally {
                    if (! $zip->close()) {
                        throw new \RuntimeException('No se pudo cerrar el archivo de respaldo.');
                    }
                }
                if (! rename($temporary, $archive)) {
                    throw new \RuntimeException('No se pudo publicar el archivo de respaldo.');
                }
            });
            $this->info($archive);

            return self::SUCCESS;
        } finally {
            if (is_file($dump)) {
                unlink($dump);
            }
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
