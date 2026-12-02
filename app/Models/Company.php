<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    public const TRENDY = 'trendy';
    public const ALKUS = 'alkus';
    public const QLA = 'qla.dev';

    protected $connection = 'mysql';
}
