<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Illuminate\Database\Eloquent\Model;

final class Organization extends Model
{
    protected $table = 'workbench_organizations';

    protected $fillable = ['name'];

    public $timestamps = false;
}
