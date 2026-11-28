<?php

namespace App\Policies;

use App\Models\CaseFile;
use App\Models\User;
use App\Support\BusinessWorkspace;
use Illuminate\Support\Facades\DB;

class CaseFilePolicy
{
    public function view(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case);
    }

    public function manage(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['admin', 'owner']);
    }

    public function account(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['accounting']);
    }

    public function bookRead(User $user, CaseFile $case): bool
    {
        return $this->account($user, $case) || $this->technicalRead($user, $case);
    }

    public function operate(User $user, CaseFile $case): bool
    {
        return $this->account($user, $case)
            || (BusinessWorkspace::technical() && $this->has($user, $case, ['cashier', 'owner']));
    }

    public function evaluate(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['engineering']);
    }

    public function costRead(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['accounting', 'engineering']) || $this->technicalRead($user, $case);
    }

    public function decisionRead(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['engineering', 'owner', 'reviewer']) || $this->technicalRead($user, $case);
    }

    public function preparationRead(User $user, CaseFile $case): bool
    {
        return $this->stockRead($user, $case) || $this->evaluate($user, $case);
    }

    public function reportRead(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['accounting', 'engineering', 'owner', 'reviewer']) || $this->technicalRead($user, $case);
    }

    public function profileRead(User $user, CaseFile $case): bool
    {
        return $this->manage($user, $case) || $this->evaluate($user, $case) || $this->technicalRead($user, $case);
    }

    public function support(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['accounting', 'engineering', 'owner']) || $this->technicalRead($user, $case);
    }

    public function evidenceRead(User $user, CaseFile $case): bool
    {
        return $this->support($user, $case) || $this->review($user, $case);
    }

    public function privateEvidence(User $user, CaseFile $case): bool
    {
        return $this->account($user, $case) || (BusinessWorkspace::technical() && $this->has($user, $case, ['admin', 'engineering']));
    }

    public function review(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['reviewer']);
    }

    public function posSell(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, BusinessWorkspace::technical() ? ['cashier', 'owner'] : ['cashier']);
    }

    public function posManage(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, ['owner']) || (BusinessWorkspace::technical() && $this->has($user, $case, ['admin']));
    }

    public function posInspect(User $user, CaseFile $case): bool
    {
        return $this->posManage($user, $case) || $this->account($user, $case);
    }

    public function kitchenWork(User $user, CaseFile $case): bool
    {
        return $this->has($user, $case, BusinessWorkspace::technical() ? ['stock', 'owner', 'accounting'] : ['stock']);
    }

    public function stockRead(User $user, CaseFile $case): bool
    {
        return $this->kitchenWork($user, $case) || $this->stockValue($user, $case);
    }

    public function stockValue(User $user, CaseFile $case): bool
    {
        return $this->account($user, $case) || $this->posManage($user, $case);
    }

    public function posSimulate(User $user, CaseFile $case): bool
    {
        return BusinessWorkspace::technical() && $case->scope === 'demo' && $this->has($user, $case, ['owner', 'engineering']);
    }

    private function technicalRead(User $user, CaseFile $case): bool
    {
        return BusinessWorkspace::technical() && $this->has($user, $case, ['admin', 'owner', 'accounting', 'engineering', 'reviewer']);
    }

    private function has(User $user, CaseFile $case, array $roles = []): bool
    {
        if (! BusinessWorkspace::admits($user) || ($case->scope !== 'real' && ! BusinessWorkspace::technical())) {
            return false;
        }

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
