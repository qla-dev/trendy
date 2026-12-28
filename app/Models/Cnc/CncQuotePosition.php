<?php

namespace App\Models\Cnc;

use Illuminate\Database\Eloquent\Model;

class CncQuotePosition extends Model
{
    protected $connection = 'mysql';
    protected $table = 'cnc_quote_positions';

    protected $guarded = ['id'];

    protected $appends = ['comment', 'calculation_details'];

    protected $casts = [
        'surface_protection' => 'array',
        'heat_treatment' => 'array',
        'other_operation' => 'array',
        'staffelpreise' => 'array',
    ];

    private function storedPositionData(): array
    {
        $stored = $this->fromJson($this->attributes['staffel_kolicine'] ?? null);
        if (isset($stored['comment']) || array_key_exists('details', $stored ?? [])) {
            return $stored;
        }

        return ['quantities' => $stored, 'comment' => '', 'details' => []];
    }

    private function storePositionData(array $data): void
    {
        $stored = $data['comment'] === '' && empty($data['details'])
            ? $data['quantities']
            : $data;
        $this->attributes['staffel_kolicine'] = $stored === null ? null : $this->asJson($stored);
    }

    public function getStaffelKolicineAttribute(): ?array
    {
        return $this->storedPositionData()['quantities'] ?? null;
    }

    public function setStaffelKolicineAttribute(?array $quantities): void
    {
        $data = $this->storedPositionData();
        $data['quantities'] = $quantities;
        $this->storePositionData($data);
    }

    public function getCommentAttribute(): string
    {
        return $this->storedPositionData()['comment'] ?? '';
    }

    public function setCommentAttribute(?string $value): void
    {
        $data = $this->storedPositionData();
        $data['comment'] = trim($value ?? '');
        $this->storePositionData($data);
    }

    public function getCalculationDetailsAttribute(): array
    {
        return $this->storedPositionData()['details'] ?? [];
    }

    public function setCalculationDetailsAttribute(?array $details): void
    {
        $data = $this->storedPositionData();
        $data['details'] = $details ?? [];
        $this->storePositionData($data);
    }

    public function quote()
    {
        return $this->belongsTo(CncQuote::class, 'quote_id');
    }
}
