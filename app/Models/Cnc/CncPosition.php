<?php

namespace App\Models\Cnc;

use Illuminate\Database\Eloquent\Model;

class CncPosition extends Model
{
    use StoresDetailsWithNotes;

    protected $appends = ['position_details'];

    protected $connection = 'mysql';
    protected $table = 'cnc_positions';

    protected $guarded = ['id'];

    public function getPositionDetailsAttribute(): array
    {
        return $this->notesAndDetails()['details'];
    }
}
