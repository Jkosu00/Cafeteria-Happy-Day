<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\CaseFile;
use App\Models\User;
use App\Support\BusinessWorkspace;
use App\Services\Contabilidad\Jornada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CasoController extends Controller
{
    public function index(Request $request)
    {
        $cases = CaseFile::whereIn('id', DB::table('memberships')->where('user_id', $request->user()->id)->select('case_id'))->when(!BusinessWorkspace::technical(), fn ($query) => $query->where('scope', 'real'))->orderBy('scope')->get();
        if (!BusinessWorkspace::technical() && $cases->isEmpty()) {
            abort(403, 'Pide a Administración que habilite tu puesto de trabajo.');
        }
        if ($cases->count() === 1) {
            return redirect()->route('cases.show', $cases->first());
        }

        return view('cases.index', compact('cases'));
    }

    public function show(Request $request, CaseFile $case,Jornada $jornada)
    {
        if (!BusinessWorkspace::technical()) {
            return redirect()->route(BusinessWorkspace::home($request->user(), $case), $case);
        }
        if (!$request->user()->can('bookRead',$case)) {
            if ($request->user()->can('posSell',$case)) return redirect()->route('pos.index',$case);
            if ($request->user()->can('stockRead',$case)) return redirect()->route('stock.index',$case);
        }
        $period=$request->validate(['period'=>'nullable|integer|min:1'])['period'] ?? null;
        return view('cases.show',['case'=>$case]+$jornada->panel($case,$period===null ? null : (int)$period));
    }

    public function profile(CaseFile $case)
    {
        return view('cases.profile', compact('case'));
    }

    public function update(Request $request, CaseFile $case)
    {
        Gate::authorize('manage', $case);
        $data = $request->validate([
            'company' => 'required|string|max:180', 'activity' => 'required|string|max:200', 'process' => 'required|string|max:3000', 'decision' => 'required|string|max:2000',
            'contact' => 'nullable|string|max:1000', 'team' => 'nullable|array|max:4', 'team.*.name' => 'nullable|string|max:150',
            'team.*.major' => 'nullable|string|max:100', 'team.*.duty' => 'nullable|string|max:120',
        ]);
        $data['team'] = array_values(array_filter($data['team'] ?? [], fn ($member) => filled($member['name'] ?? null)));
        DB::transaction(function () use ($request, $case, $data) {
            $case->update($data);
            $case->audit($request->user()->id, 'ficha.editada', $case);
        });

        return back()->with('status', 'Ficha actualizada.');
    }

    public function team(CaseFile $case)
    {
        Gate::authorize('manage', $case);
        $members = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->where('case_id', $case->id)->whereNull('users.disabled_at')
            ->orderBy('users.name')->select('users.id', 'users.name', 'users.email', 'memberships.role')->get();
        $audit = AuditEvent::where('case_id', $case->id)->latest('id')->limit(35)->get();

        return view('cases.team', compact('case', 'members', 'audit'));
    }

    public function grant(Request $request, CaseFile $case)
    {
        Gate::authorize('manage', $case);
        $roles = BusinessWorkspace::technical() ? ['admin', ...array_keys(BusinessWorkspace::ROLES)] : array_keys(BusinessWorkspace::ROLES);
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:180',
            'password' => 'nullable|string|min:12|max:72', 'roles' => 'required|array|min:1', 'roles.*' => ['required', Rule::in($roles)]]);
        DB::transaction(function () use ($request, $case, $data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $email = mb_strtolower($data['email']);
            if (in_array($email, BusinessWorkspace::retiredEmails(), true)) {
                throw ValidationException::withMessages(['email' => 'Ingresa el correo individual de la persona.']);
            }
            $user = User::where('email', $email)->first();
            if (! $user && empty($data['password'])) {
                throw ValidationException::withMessages(['password' => 'Define una contraseña para la cuenta nueva.']);
            }
            $user ??= User::create(['email' => $email, 'name' => $data['name'], 'password' => Hash::make($data['password'])]);
            foreach (array_unique($data['roles']) as $role) {
                DB::table('memberships')->insertOrIgnore(['case_id' => $case->id, 'user_id' => $user->id, 'role' => $role]);
            }
            $case->audit($request->user()->id, 'equipo.roles_asignados', $user, ['roles' => $data['roles']]);
        });

        return back()->with('status', 'Permisos del expediente actualizados.');
    }

    public function revoke(Request $request, CaseFile $case, int $member, string $role)
    {
        Gate::authorize('manage', $case);
        abort_unless(in_array($role, ['admin', ...array_keys(BusinessWorkspace::ROLES)], true), 404);
        DB::transaction(function () use ($case, $member, $request, $role) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $memberships = DB::table('memberships')->where('case_id', $case->id);
            $removed = (clone $memberships)->where('user_id', $member)->where('role', $role)->delete();
            abort_unless($removed, 404);
            $hasManagement = (clone $memberships)->join('users', 'users.id', '=', 'memberships.user_id')
                ->whereIn('role', ['admin', 'owner'])->whereNull('users.disabled_at')
                ->whereNotIn('users.email', BusinessWorkspace::retiredEmails())->exists();
            if (! $hasManagement) {
                throw ValidationException::withMessages(['roles' => 'Conserva al menos una persona con acceso administrativo.']);
            }
            $case->audit($request->user()->id, 'equipo.rol_retirado', User::findOrFail($member), ['role' => $role]);
        });

        return redirect()->route('home')->with('status', 'Responsabilidad retirada.');
    }

    public function resetPassword(Request $request, CaseFile $case, int $member)
    {
        Gate::authorize('manage', $case);
        abort_unless(DB::table('memberships')->where('case_id', $case->id)->where('user_id', $member)->exists(), 404);
        $data = $request->validate(['password' => 'required|string|min:12|max:72|confirmed', 'current_password' => 'required|current_password']);
        $user = User::findOrFail($member);
        abort_unless(BusinessWorkspace::admits($user), 404);
        $this->savePassword($request, $case, $user, $data['password']);

        return back()->with('status', 'Contraseña actualizada. Entrégala en privado.');
    }

    public function changePassword(Request $request, CaseFile $case)
    {
        $data = $request->validate(['password' => 'required|string|min:12|max:72|confirmed', 'current_password' => 'required|current_password']);
        $this->savePassword($request, $case, $request->user(), $data['password']);

        return back()->with('status', 'Contraseña actualizada.');
    }

    private function savePassword(Request $request, CaseFile $case, User $user, string $password): void
    {
        DB::transaction(function () use ($request, $case, $user, $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table'))->where('user_id', $user->id)
                    ->where('id', '<>', $request->session()->getId())->delete();
            }
            $case->audit($request->user()->id, 'equipo.clave_actualizada', $user);
        });
    }
}
