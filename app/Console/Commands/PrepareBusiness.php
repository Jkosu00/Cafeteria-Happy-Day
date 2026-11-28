<?php

namespace App\Console\Commands;

use App\Models\CaseFile;
use App\Models\User;
use App\Support\BusinessWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class PrepareBusiness extends Command
{
    protected $signature = 'happyday:empresa {access : Ruta privada fuera del código} {--recuperar= : Cuenta inicial que requiere una nueva contraseña}';
    protected $description = 'Habilita los puestos del negocio y guarda el acceso inicial en un archivo privado';

    public function handle(): int
    {
        $path = $this->argument('access');
        File::ensureDirectoryExists(dirname($path), 0700);
        $original = is_file($path) ? File::get($path) : null;
        $written = false;
        try {
            DB::transaction(function () use ($path, &$written) {
                $case = CaseFile::where('scope', 'real')->lockForUpdate()->firstOrFail();
                $case->update(['name' => 'Cafetería Happy Day']);
                User::whereIn('email', BusinessWorkspace::retiredEmails())->whereNull('disabled_at')->update(['disabled_at' => now()]);
                $recover = $this->option('recuperar');
                if ($recover !== null && ! array_key_exists($recover, BusinessWorkspace::ROLES)) {
                    throw new RuntimeException('Selecciona un puesto válido para recuperar.');
                }
                $sheet = is_file($path) ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR) : [];
                $changed = false;
                foreach (BusinessWorkspace::ROLES as $role => $label) {
                    $user = User::where('initial_profile', $role)->first();
                    if ($user && $recover !== $role) {
                        continue;
                    }
                    if ($recover === $role && (! $user || $user->disabled_at || ! DB::table('memberships')->where('case_id',$case->id)->where('user_id',$user->id)->where('role',$role)->exists())) {
                        throw new RuntimeException('La cuenta inicial no está activa. Solicita acceso a Administración.');
                    }
                    $password = 'HD-'.bin2hex(random_bytes(16)).'!';
                    if ($user) {
                        $user->forceFill(['password' => $password, 'remember_token' => null])->save();
                        if (config('session.driver') === 'database') {
                            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
                        }
                    } else {
                        $name = $role.'@happyday.local';
                        $suffix = 0;
                        while (User::where('email', $name)->exists()) {
                            $name = $role.'-'.++$suffix.'@happyday.local';
                        }
                        $user = new User(['name' => $label, 'email' => $name, 'password' => $password]);
                        $user->forceFill(['initial_profile' => $role])->save();
                        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $user->id, 'role' => $role]);
                    }
                    $sheet[$role] = ['puesto' => $label, 'correo' => $user->email, 'contraseña' => $password];
                    $changed = true;
                }
                if ($changed) {
                    $this->writePrivate($path, json_encode($sheet, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    $written = true;
                }
            });
        } catch (\Throwable $error) {
            if ($written && $original !== null) {
                $this->writePrivate($path, $original);
            } elseif ($written) {
                File::delete($path);
            }
            throw $error;
        }

        $this->info('Los puestos del negocio están habilitados.');

        return self::SUCCESS;
    }

    private function writePrivate(string $path, string $content): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        try {
            File::put($temporary, $content.PHP_EOL, true);
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($temporary, 0600);
            }
            if (! rename($temporary, $path)) {
                throw new RuntimeException('No se pudo guardar el archivo privado de acceso.');
            }
        } finally {
            File::delete($temporary);
        }
    }
}

