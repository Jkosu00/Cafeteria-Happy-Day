<?php

namespace App\Policies;

use App\Models\CaseFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CaseFilePolicy
{
    public function view(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case);
    }

    public function manage(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['admin']);
    }

    public function account(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['accounting']);
    }

    public function operate(User $user, CaseFile $case): bool
    {
        return $this->has($user,$case,['accounting','cashier','owner']);
    }

    public function evaluate(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['engineering']);
    }

    public function support(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['admin', 'accounting', 'engineering', 'owner']);
    }

    public function privateEvidence(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['admin', 'accounting', 'engineering']);
    }

    public function review(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['reviewer']);
    }

    public function posSell(User $user, CaseFile $case): bool
    {
        return $this->has($user,$case,['cashier','owner']);
    }

    public function posManage(User $user, CaseFile $case): bool
    {
        return $this->has($user,$case,['owner']);
    }

    public function posInspect(User $user, CaseFile $case): bool
    {
        return $this->has($user,$case,['owner','accounting']);
    }

    public function stockOperate(User $user, CaseFile $case): bool
    {
        return $this->has($user,$case,['owner','stock','accounting']);
    }

    public function posSimulate(User $user, CaseFile $case): bool
    {
        return $case->scope==='demo' && $this->has($user,$case,['owner','engineering']);
    }

    public function financialView(User $user, CaseFile $case): bool
    {
        return $this->has($user,$case,['admin','owner','accounting','engineering','reviewer']);
    }

    private function has(User $user, CaseFile $case, array $roles = []): bool
    {
        $request = request();
        $key = "happyday.membership.{$user->id}.{$case->id}";
        if (! $request->attributes->has($key)) {
            $assigned = DB::table('memberships')->where('user_id', $user->id)->where('case_id', $case->id)->pluck('role')->all();
            $request->attributes->set($key, $assigned);
        }

        $assigned = $request->attributes->get($key);

        return $roles ? array_intersect($roles, $assigned) !== [] : $assigned !== [];
    }
}
