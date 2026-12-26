<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** @property-read Pivot|null $pivot */
final class Organization extends Model
{
    protected $table = 'workbench_organizations';

    protected $fillable = ['name', 'slug'];

    public $timestamps = false;
}
