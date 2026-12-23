<?php

namespace App\Http\Requests\Expertise;

class UpdateReportRequest extends StoreReportRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('report'));
    }
}
