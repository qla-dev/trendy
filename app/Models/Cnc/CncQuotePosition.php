<?php

namespace App\Models\Cnc;

use Illuminate\Database\Eloquent\Model;

class CncQuotePosition extends Model
{
    protected $connection = 'mysql';
    protected $table = 'cnc_quote_positions';

    protected $guarded = ['id'];

    protected $appends = ['comment'];

    protected $casts = [
        'surface_protection' => 'array',
        'heat_treatment' => 'array',
        'other_operation' => 'array',
        'staffelpreise' => 'array',
    ];

    public function getStaffelKolicineAttribute($value): ?array
    {
        $stored = $this->fromJson($value);

        return isset($stored['comment']) ? ($stored['quantities'] ?? null) : $stored;
    }

    public function setStaffelKolicineAttribute(?array $quantities): void
    {
        $comment = $this->comment;
        $stored = $comment === '' ? $quantities : ['quantities' => $quantities, 'comment' => $comment];
        $this->attributes['staffel_kolicine'] = $stored === null ? null : $this->asJson($stored);
    }

    public function getCommentAttribute(): string
    {
        $stored = $this->fromJson($this->attributes['staffel_kolicine'] ?? null);

        return $stored['comment'] ?? '';
    }

    public function setCommentAttribute(?string $value): void
    {
        // Keep comments with their position using the existing JSON column.
        $comment = trim($value ?? '');
        $quantities = $this->staffel_kolicine;
        $stored = $comment === '' ? $quantities : ['quantities' => $quantities, 'comment' => $comment];
        $this->attributes['staffel_kolicine'] = $stored === null ? null : $this->asJson($stored);
    }

    public function quote()
    {
        return $this->belongsTo(CncQuote::class, 'quote_id');
    }
}
