<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\Vocabulary;
use Illuminate\Validation\ValidationException;

class DictionaryService
{
    public function save(?Vocabulary $entry, array $data): Vocabulary
    {
        $attributes = [
            'pasan_word' => $data['pasan_word'],
            'indonesian_meaning' => $data['indonesian_meaning'],
            'source_note' => $data['source_note'] ?? null,
            'validation_status' => ContentStatus::Draft,
        ];

        if ($entry === null) {
            return Vocabulary::create($attributes);
        }

        $this->ensureEditable($entry);
        $entry->update($attributes);

        return $entry;
    }

    public function delete(Vocabulary $entry): void
    {
        $this->ensureEditable($entry);
        $entry->delete();
    }

    public function submitForReview(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);

        if (! in_array($entry->validation_status, [ContentStatus::Draft, ContentStatus::ChangesRequested], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hanya entri berstatus Draf atau Perlu Revisi yang dapat diajukan.',
            ]);
        }

        $entry->update(['validation_status' => ContentStatus::PendingReview]);
    }

    public function cancelReview(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang pengajuannya dapat dibatalkan.');

        $entry->update(['validation_status' => ContentStatus::Draft]);
    }

    public function approve(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang dapat diputuskan.');

        $entry->update(['validation_status' => ContentStatus::Approved]);
    }

    public function requestChanges(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang dapat diputuskan.');

        // shortcut: tanpa catatan revisi (tabel vocabularies belum punya kolom catatan), tambahkan kolom review_note bila Validator perlu menulis alasan.
        $entry->update(['validation_status' => ContentStatus::ChangesRequested]);
    }

    private function ensureEntry(Vocabulary $entry): void
    {
        abort_if($entry->first_lesson_id !== null, 404);
    }

    private function ensureEditable(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);

        if ($entry->validation_status === ContentStatus::PendingReview) {
            throw ValidationException::withMessages([
                'status' => 'Entri sedang menunggu tinjauan Validator dan terkunci dari perubahan.',
            ]);
        }
    }

    private function requirePending(Vocabulary $entry, string $message): void
    {
        if ($entry->validation_status !== ContentStatus::PendingReview) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
