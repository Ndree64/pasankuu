<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\Vocabulary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(): Response
    {
        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
            'quiz' => fn ($q) => $q->select(['id', 'unit_id', 'title', 'status', 'content_version'])->withCount('questions'),
        ])
            ->orderBy('order_number')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'title' => $unit->title,
                'description' => $unit->description,
                'order_number' => $unit->order_number,
                'status' => $unit->status->value,
                'quiz' => $unit->quiz ? [
                    'id' => $unit->quiz->id,
                    'title' => $unit->quiz->title,
                    'status' => $unit->quiz->status->value,
                    'content_version' => $unit->quiz->content_version,
                    'questions_count' => (int) ($unit->quiz->questions_count ?? 0),
                ] : null,
                'lessons' => $unit->lessons->map(fn (Lesson $lesson) => [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'order_number' => $lesson->order_number,
                    'content_version' => $lesson->content_version,
                    'status' => $lesson->status->value,
                ])->values(),
            ]);

        return Inertia::render('Admin/Units', [
            'units' => $units,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
        ]);

        $nextOrder = DB::transaction(function () use ($validated) {
            $nextOrder = (int) Unit::max('order_number') + 1;

            $unit = Unit::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'order_number' => $nextOrder,
                'status' => ContentStatus::Published,
            ]);

            UnitQuiz::create([
                'unit_id' => $unit->id,
                'title' => "Kuis Bagian {$nextOrder}: {$validated['title']}",
                'description' => "Evaluasi pemahaman seluruh materi pada Bagian {$nextOrder}.",
                'passing_score' => 75.00,
                'content_version' => 1,
                'status' => ContentStatus::Draft,
            ]);

            return $nextOrder;
        });

        return back()->with('success', "Bagian {$nextOrder} berhasil ditambahkan.");
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
        ]);

        $unit->update([
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) && trim($validated['description']) !== ''
                ? trim($validated['description'])
                : null,
        ]);

        return back()->with('success', "Bagian {$unit->order_number} berhasil diperbarui.");
    }

    public function storeLesson(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'order_number' => ['nullable', 'integer', 'min:1'],
        ]);

        $orderNumber = $validated['order_number'] ?? ((int) $unit->lessons()->max('order_number') + 1);

        if ($unit->lessons()->where('order_number', $orderNumber)->exists()) {
            return back()->withErrors([
                'order_number' => "Nomor urut pelajaran {$orderNumber} sudah digunakan pada bagian ini.",
            ]);
        }

        $lesson = $unit->lessons()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'objective' => $validated['objective'] ?? null,
            'order_number' => $orderNumber,
            'content_version' => 1,
            'status' => ContentStatus::Draft,
        ]);

        return redirect()
            ->route('admin.lessons.edit', $lesson)
            ->with('success', 'Pelajaran draf baru berhasil ditambahkan.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        if (Unit::count() <= 1) {
            return back()->withErrors([
                'unit' => 'Minimal harus ada 1 bagian di kurikulum.',
            ]);
        }

        $hasPending = $unit->lessons()->where('status', ContentStatus::PendingReview)->exists()
            || $unit->quiz?->status === ContentStatus::PendingReview;

        if ($hasPending) {
            return back()->withErrors([
                'unit' => 'Bagian tidak dapat dihapus karena masih ada pelajaran atau kuis yang menunggu tinjauan Validator.',
            ]);
        }

        DB::transaction(function () use ($unit) {
            Vocabulary::whereIn('first_lesson_id', $unit->lessons()->pluck('id'))->delete();
            $unit->delete();

            Unit::orderBy('order_number')->get()->each(function (Unit $remaining, int $index) {
                $targetOrder = $index + 1;
                if ($remaining->order_number !== $targetOrder) {
                    $remaining->update(['order_number' => $targetOrder]);
                }
            });
        });

        return back()->with('success', 'Bagian berhasil dihapus.');
    }

    public function destroyLesson(Lesson $lesson): RedirectResponse
    {
        if ($lesson->status === ContentStatus::PendingReview) {
            return back()->withErrors([
                'lesson' => 'Pelajaran yang sedang menunggu tinjauan Validator tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($lesson) {
            $unit = $lesson->unit;
            Vocabulary::where('first_lesson_id', $lesson->id)->delete();
            $lesson->delete();

            $unit->lessons()->orderBy('order_number')->get()->each(function (Lesson $remaining, int $index) {
                $targetOrder = $index + 1;
                if ($remaining->order_number !== $targetOrder) {
                    $remaining->update(['order_number' => $targetOrder]);
                }
            });
        });

        return back()->with('success', 'Pelajaran berhasil dihapus.');
    }
}
