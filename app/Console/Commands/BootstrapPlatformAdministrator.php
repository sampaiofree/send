<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BootstrapPlatformAdministrator extends Command
{
    protected $signature = 'send:bootstrap-platform-admin';

    protected $description = 'Create the first SaaS operator through the trusted server console';

    public function handle(ActivityRecorder $audit): int
    {
        if (User::query()->where('is_platform_admin', true)->exists()) {
            $this->error('Já existe uma identidade de administração SaaS.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nome do administrador SaaS'));
        $email = Str::lower(trim((string) $this->ask('E-mail do administrador SaaS')));
        $password = (string) $this->secret('Defina a senha (mínimo 12 caracteres)');
        $confirmation = (string) $this->secret('Confirme a senha');

        $validator = Validator::make(compact('name', 'email', 'password', 'confirmation'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
            'confirmation' => ['same:password'],
        ]);

        if ($validator->fails() || strlen($password) > 72) {
            $this->error('Dados inválidos, conta existente ou senha fora dos requisitos.');

            return self::FAILURE;
        }

        // A database-wide named lock serializes first-operator creation.
        $lock = 'send:platform-bootstrap:'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 32);
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock])->acquired !== 1) {
            $this->error('Não foi possível obter o bloqueio de provisionamento.');

            return self::FAILURE;
        }

        try {
            $created = DB::transaction(function () use ($name, $email, $password, $audit) {
                if (User::query()->where('is_platform_admin', true)->exists()) {
                    return false;
                }

                $actor = User::create(compact('name', 'email', 'password'));
                $actor->is_platform_admin = true;
                $actor->save();
                $audit->bootstrap($actor);

                return true;
            });
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }

        if (! $created) {
            $this->error('Já existe uma identidade de administração SaaS.');

            return self::FAILURE;
        }

        $this->info('Administrador SaaS criado. Acesse /admin/login com as credenciais definidas.');

        return self::SUCCESS;
    }
}
