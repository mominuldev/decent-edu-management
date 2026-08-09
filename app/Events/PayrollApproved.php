<?php

namespace App\Events;

use App\Models\Payroll\PayrollRun;
use Illuminate\Foundation\Events\Dispatchable;

class PayrollApproved
{
    use Dispatchable;

    public function __construct(public PayrollRun $run) {}
}
