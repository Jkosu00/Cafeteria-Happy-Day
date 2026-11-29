<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\Evidence;
use Illuminate\Validation\Rule;

class GuardarOperacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('account', $this->route('case'));
    }

    public function rules(): array
    {
        $case = $this->route('case');
        $selectedEvidence = Evidence::visibleRule($case, $this->user());

        return [
            'reference' => ['required', 'string', 'max:100'],
            'imported_movement' => ['nullable', 'integer', Rule::exists('movements', 'id')->where('case_id', $case->id)],
            'description' => ['required', 'string', 'max:500'],
            'posted_on' => ['required', 'date_format:Y-m-d'],
            'accrued_on' => ['nullable', 'date_format:Y-m-d'],
            'paid_on' => ['nullable', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::in(['opening', 'regular', 'adjustment'])],
            'type' => ['required', Rule::in(['sale', 'purchase', 'payroll', 'expense', 'other','collect','pay','loan'])],
            'evidence_id' => ['nullable', 'required_without:file', 'integer', $selectedEvidence],
            'file' => ['nullable', 'required_without:evidence_id', 'file', 'mimes:pdf,jpg,jpeg,png,csv,txt,xlsx', 'max:10240'],
            'lines' => ['required', 'array', 'min:2', 'max:60'],
            'lines.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('case_id', $case->id)->where('active', true)],
            'lines.*.debit' => ['nullable', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('lines', []) as $i => $line) {
                if (! is_array($line)) {
                    continue;
                }
                if (((float) ($line['debit'] ?? 0) > 0) === ((float) ($line['credit'] ?? 0) > 0)) {
                    $validator->errors()->add("lines.$i.debit", 'Cada línea debe tener un solo importe positivo, en debe o en haber.');
                }
            }
        }];
    }

    public function attributes(): array
    {
        return ['reference' => 'referencia', 'description' => 'concepto', 'posted_on' => 'fecha contable', 'file' => 'archivo', 'evidence_id' => 'evidencia', 'lines' => 'líneas', 'lines.*.account_id' => 'cuenta', 'lines.*.debit' => 'debe', 'lines.*.credit' => 'haber'];
    }
}
