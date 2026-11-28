<?php

namespace App\Support;

use App\Models\CaseFile;
use App\Models\User;

final class BusinessWorkspace
{
    public const ROLES = [
        'owner' => 'Administración / Propietaria',
        'cashier' => 'Caja y atención',
        'stock' => 'Recepción y cocina',
        'accounting' => 'Contabilidad',
        'engineering' => 'Análisis económico',
        'reviewer' => 'Revisión académica',
    ];

    public static function technical(): bool
    {
        if (! app()->environment('testing')) {
            return false;
        }

        $database = config('database.connections.'.config('database.default').'.database');

        return $database === ':memory:' || preg_match('/_(test|browser)(_[a-z0-9]+)?$/i', (string) $database) === 1;
    }

    public static function admits(User $user): bool
    {
        return self::technical() || (! $user->disabled_at && ! in_array(mb_strtolower($user->email), self::retiredEmails(), true));
    }

    public static function retiredEmails(): array
    {
        return array_unique(['demo@happyday.local', 'revision@happyday.local', mb_strtolower(config('happyday.demo_email'))]);
    }

    public static function home(User $user, CaseFile $case): string
    {
        foreach ([
            'posManage' => 'pos.overview',
            'posSell' => 'pos.index',
            'kitchenWork' => 'stock.index',
            'account' => 'accounting.home',
            'evaluate' => 'investment.index',
            'review' => 'reports.index',
            'manage' => 'cases.team',
        ] as $ability => $route) {
            if ($user->can($ability, $case)) {
                return $route;
            }
        }

        return 'cases.profile';
    }
}

