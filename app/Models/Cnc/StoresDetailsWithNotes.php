<?php

namespace App\Models\Cnc;

trait StoresDetailsWithNotes
{
    private const DETAILS_PREFIX = "CNC_DETAILS_V1\n";

    private function notesAndDetails(): array
    {
        $raw = $this->attributes['napomena'] ?? null;
        if (is_string($raw) && str_starts_with($raw, self::DETAILS_PREFIX)) {
            $stored = json_decode(substr($raw, strlen(self::DETAILS_PREFIX)), true);
            if (is_array($stored['details'] ?? null) && array_key_exists('notes', $stored)) {
                return $stored;
            }
        }

        return ['notes' => $raw, 'details' => []];
    }

    public function getNapomenaAttribute(): ?string
    {
        return $this->notesAndDetails()['notes'];
    }

    public function setNapomenaAttribute(?string $notes): void
    {
        $this->storeNotesAndDetails($notes, $this->notesAndDetails()['details']);
    }

    public function mergeDetails(array $details): void
    {
        $stored = $this->notesAndDetails();
        $this->storeNotesAndDetails($stored['notes'], array_replace($stored['details'], $details));
    }

    private function storeNotesAndDetails(?string $notes, array $details): void
    {
        $this->attributes['napomena'] = $details === [] ? $notes : self::DETAILS_PREFIX . $this->asJson([
            'notes' => $notes,
            'details' => $details,
        ]);
    }
}
