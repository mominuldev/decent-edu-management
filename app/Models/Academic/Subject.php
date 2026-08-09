<?php

namespace App\Models\Academic;

class Subject extends SetupModel
{
    protected $fillable = ['name', 'name_bn', 'code', 'type', 'serial', 'status'];
}
