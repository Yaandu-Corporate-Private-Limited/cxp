<?php

namespace App\Modules\Access;

use Illuminate\Auth\EloquentUserProvider;

class ActiveStaffProvider extends EloquentUserProvider
{
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->where('active', true);
    }
}
