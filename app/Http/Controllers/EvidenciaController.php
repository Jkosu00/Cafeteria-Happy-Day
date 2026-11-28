<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\Evidence;
use App\Services\GuardarEvidencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EvidenciaController extends Controller
{
    public function index(Request $request,CaseFile $case)
    {
        $filters=$request->validate(['q'=>'nullable|string|max:160','kind'=>['nullable',Rule::in(array_keys(Evidence::kinds()))],'month'=>'nullable|date_format:Y-m']);
        $files=$case->evidence()->when(!$request->user()->can('privateEvidence',$case),fn($q)=>$q->where(fn($allowed)=>$allowed->where('restricted',false)->orWhere('kind','manual')->orWhere('user_id',$request->user()->id)))
            ->when($filters['q'] ?? null,fn($q,$term)=>$q->where(fn($match)=>$match->where('title','ilike','%'.$term.'%')->orWhere('origin','ilike','%'.$term.'%')->orWhere('locator','ilike','%'.$term.'%')))
            ->when($filters['kind'] ?? null,fn($q,$kind)=>$q->where('kind',$kind))
            ->when($filters['month'] ?? null,function($q,$month){
                $start=\Carbon\CarbonImmutable::createFromFormat('!Y-m',$month);
                return $q->whereDate('document_date','>=',$start)->whereDate('document_date','<=',$start->endOfMonth());
            })->latest()->paginate(20)->withQueryString();
        $sources=$case->evidence()->when(!$request->user()->can('privateEvidence',$case),fn($q)=>$q->where(fn($allowed)=>$allowed->where('restricted',false)->orWhere('kind','manual')->orWhere('user_id',$request->user()->id)))->orderBy('title')->get();
        $inputs = $case->inputs()->where('key', 'not like', 'alt.%')->with('evidence')->orderBy('id')->get();

        return view('evidence.index', compact('case','files','inputs','sources'));
    }

    public function store(Request $request, CaseFile $case, GuardarEvidencia $service)
    {
        abort_unless($request->user()->can('support', $case) || ($request->user()->can('review', $case) && $request->input('kind') === 'manual'), 403);
        $data = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,txt,csv,xlsx|max:10240',
            'title' => 'required|string|max:180', 'kind' => ['required', Rule::in(array_keys(Evidence::kinds()))],
            'origin' => 'required|string|max:180', 'locator' => 'required|string|max:180', 'document_date' => 'nullable|date_format:Y-m-d',
        ]);
        unset($data['file']);
        $service->execute($case, $request->file('file'), $data + ['restricted' => true], $request->user()->id, fn ($evidence) => $evidence);

        return back()->with('status', 'Evidencia registrada. Si el archivo ya existía, se conservó su registro original.');
    }

    public function download(CaseFile $case, int $evidence)
    {
        Gate::authorize('evidenceRead', $case);
        $file = $case->evidence()->findOrFail($evidence);
        if ($file->restricted && !(request()->user()->can('review',$case) && $file->kind==='manual') && $file->user_id !== request()->user()->id) {
            Gate::authorize('privateEvidence', $case);
        }
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        $suffix = pathinfo($file->path, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($file->path, 'anexo-'.$file->id.($suffix ? '.'.$suffix : ''), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function visibility(Request $request, CaseFile $case, int $evidence)
    {
        Gate::authorize('account', $case);
        $data = $request->validate(['share'=>'required|boolean']);
        DB::transaction(function () use ($request,$case,$evidence,$data) {
            $file = $case->evidence()->lockForUpdate()->findOrFail($evidence);
            $file->update(['restricted'=>! $data['share']]);
            $case->audit($request->user()->id,'evidencia.visibilidad',$file,['compartida'=>(bool)$data['share']]);
        });

        return back()->with('status','Visibilidad del respaldo actualizada.');
    }

    public function updateInput(Request $request, CaseFile $case, int $input)
    {
        Gate::authorize('support', $case);
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'value' => 'nullable|numeric|min:-99999999999|max:99999999999',
            'nature' => ['required', Rule::in(['pending', 'estimated', 'documented'])],
            'effective_on' => 'nullable|date_format:Y-m-d', 'note' => 'nullable|string|max:1200',
            'sources' => 'nullable|array|max:20', 'sources.*' => ['integer', 'distinct', Rule::exists('evidence', 'id')->where('case_id', $case->id)],
        ]);
        DB::transaction(function () use ($case, $input, $request, $data) {
            $record = $case->inputs()->where('key', 'not like', 'alt.%')->lockForUpdate()->findOrFail($input);
            abort_unless($record->version === (int) $data['version'], 409, 'El dato cambió. Recarga antes de guardar.');
            $value = $data['nature'] === 'pending' ? null : ($data['value'] ?? null);
            $nature = $value === null ? 'pending' : $data['nature'];
            $record->update(['value' => $value, 'nature' => $nature, 'effective_on' => $data['effective_on'] ?? null,
                'note' => $data['note'] ?? null, 'version' => $record->version + 1]);
            $record->evidence()->syncWithPivotValues($data['sources'] ?? [], ['case_id' => $case->id, 'confirms' => $record->label]);
            $case->audit($request->user()->id, 'dato.versionado', $record, ['version' => $record->version, 'naturaleza' => $nature]);
        });

        return back()->with('status','Dato y respaldos guardados.');
    }
}
