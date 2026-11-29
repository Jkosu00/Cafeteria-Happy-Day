<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CobrarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('posSell',$this->route('case'));
    }

    public function rules(): array
    {
        return [
            'shift'=>'required|integer|min:1','key'=>'required|uuid','takeaway'=>'sometimes|boolean',
            'lines'=>'required|array|min:1|max:50','lines.*.item'=>'required|integer|min:1|distinct',
            'lines.*.version'=>'required|integer|min:1','lines.*.quantity'=>'required|decimal:0,4|gt:0|max:10000',
            'lines.*.consigned'=>'nullable|boolean','lines.*.discount'=>'nullable|decimal:0,2|min:0|max:100000','lines.*.lot'=>'nullable|integer|min:1',
            'payments'=>'required|array|min:1|max:4','payments.*.method'=>'required|in:cash,card,transfer,credit|distinct',
            'payments.*.applied'=>'required|decimal:0,2|min:0|max:1000000','payments.*.received'=>'nullable|decimal:0,2|min:0|max:1000000',
            'customer'=>'nullable|string|max:150','due_on'=>'nullable|date_format:Y-m-d',
            'document'=>'nullable|in:invoice,credit_fiscal','receiver.name'=>'nullable|string|max:140',
            'receiver.registration'=>'nullable|string|max:40','receiver.activity'=>'nullable|string|max:140',
            'receiver.address'=>'nullable|string|max:160',
        ];
    }
}
