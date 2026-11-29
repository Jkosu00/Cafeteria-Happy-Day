<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\Evidence;
use App\Services\Contabilidad\CerrarPeriodo;
use App\Services\Contabilidad\Libro;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PeriodoController extends Controller
{
    public function index(Request $request,CaseFile $case)
    {
        $filters=$request->validate(['year'=>'nullable|integer|min:1900|max:2200','status'=>'nullable|in:open,review,closed,impact']);
        $periods=$case->periods()->withCount('entries')
            ->when($filters['year'] ?? null,fn($q,$year)=>$q->whereYear('starts_on',$year))
            ->when($filters['status'] ?? null,fn($q,$status)=>$status==='impact' ? $q->where('review_required',true) : $q->where('status',$status))
            ->latest('starts_on')->paginate(15)->withQueryString();

        return view('contabilidad.periods', compact('case', 'periods'));
    }

    public function store(Request $request, CaseFile $case)
    {
        Gate::authorize('account', $case);
        $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth();
        $period = DB::transaction(function () use ($request, $case, $start, $end) {
            $locked = CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            if ($locked->periods()->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $start)->exists()) {
                throw ValidationException::withMessages(['month' => 'Ya hay un periodo para ese mes.']);
            }
            $period = $locked->periods()->create(['starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()]);
            $locked->audit($request->user()->id, 'periodo.abierto', $period);

            return $period;
        });

        return redirect()->route('periods.show', [$case, $period])->with('status', 'Periodo abierto.');
    }

    public function show(Request $request, CaseFile $case, int $period)
    {
        $period = $case->periods()->findOrFail($period);
        $filters = $request->validate(['q'=>'nullable|string|max:150','account' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $accounts = $case->accounts()->orderBy('code')->get();
        $entries = $period->entries()->with('movement.dailyOperation')->withCount('lines')
            ->where('status', '<>', 'discarded')
            ->when($filters['q'] ?? null,fn($q,$term)=>$q->where(fn($search)=>$search->where('description','ilike','%'.$term.'%')
                ->orWhereHas('movement',fn($m)=>$m->where('reference','ilike','%'.$term.'%')->orWhereHas('dailyOperation',fn($op)=>$op->where('party','ilike','%'.$term.'%')))))
            ->when($filters['account'] ?? null, fn ($q, $account) => $q->whereHas('lines', fn ($lines) => $lines->where('account_id', $account)))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('posted_on', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('posted_on', '<=', $date))
            ->orderByDesc('posted_on')->orderByDesc('id')->paginate(25)->withQueryString();
        $pendingMovements = $case->movements()->where('period_id', $period->id)
            ->unresolved()->latest('occurred_on')->limit(50)->get();

        $impacts=$period->impacts()->with('entry')->whereNull('resolved_at')->latest()->get();
        $excluded=$case->movements()->where('period_id',$period->id)->whereNotNull('excluded_at')->latest('excluded_at')->get();
        return view('contabilidad.period',compact('case','period','entries','accounts','pendingMovements','impacts','excluded'));
    }

    public function ledger(Request $request, CaseFile $case, int $period, Libro $libro)
    {
        $period = $case->periods()->findOrFail($period);
        $accounts = $case->accounts()->orderBy('code')->get();
        $id = $request->integer('account');
        $account = $id ? $accounts->firstWhere('id', $id) : $accounts->firstWhere('code', '1101');
        abort_unless($account, 404);
        $ledger = $libro->mayor($case, $period, $account->id);

        return view('contabilidad.ledger', compact('case', 'period', 'accounts', 'account', 'ledger'));
    }

    public function worksheet(CaseFile $case, int $period, Libro $libro)
    {
        $period = $case->periods()->findOrFail($period);
        $sheet = $libro->worksheet($case, $period);
        $cash = $sheet['cash'];
        $reconciliations = $period->reconciliations()->with('account')->get()->keyBy('account_id');
        $eligible = $case->accounts()->whereIn('code', ['1101', '1102', '1104'])->orderBy('code')->get();
        $balances = $eligible->mapWithKeys(fn ($account) => [$account->id => $libro->mayor($case, $period, $account->id)['balance']]);
        $evidence = $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();

        return view('contabilidad.worksheet', compact('case', 'period', 'sheet', 'cash', 'reconciliations', 'eligible', 'balances', 'evidence'));
    }

    public function reconcile(Request $request, CaseFile $case, int $period)
    {
        Gate::authorize('account', $case);
        $data = $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('case_id', $case->id)->whereIn('code', ['1101', '1102', '1104'])],
            'observed' => 'required|regex:/^-?\d{1,13}(?:\.\d{1,2})?$/', 'note' => 'required|string|max:500',
            'evidence_id' => [$case->scope === 'real' ? 'required' : 'nullable', 'integer', Evidence::visibleRule($case, request()->user())],
        ]);
        DB::transaction(function () use ($request, $case, $period, $data) {
            $period = $case->periods()->lockForUpdate()->findOrFail($period);
            abort_if($period->status === 'closed', 409, 'El periodo está cerrado.');
            $record = $period->reconciliations()->updateOrCreate(['account_id' => $data['account_id']],
                ['case_id' => $case->id, 'user_id' => $request->user()->id, 'observed' => $data['observed'], 'note' => $data['note'], 'evidence_id' => $data['evidence_id'] ?? null]);
            $case->audit($request->user()->id, 'conciliacion.guardada', $record);
        });

        return back()->with('status', 'Conciliación guardada. Contrasta el saldo observado con el libro.');
    }

    public function transition(Request $request, CaseFile $case, int $period, CerrarPeriodo $service)
    {
        Gate::authorize('account', $case);
        $data = $request->validate([
            'action' => 'required|in:review,return,close,reopen', 'revision' => 'required|integer|min:1',
            'reason' => 'nullable|required_if:action,reopen,return|string|min:5|max:500',
        ]);
        $service->execute($case,$period,$data['action'],$request->user()->id,(int) $data['revision'],$data['reason'] ?? null);

        return back()->with('status','Estado del periodo actualizado.');
    }
}
