[Sebelumnya: Modul 07](./07-inc3a-panel-admin-kurikulum-dan-lesson-builder.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 09](./09-inc3c-panel-validator-dan-mode-pratinjau.md)

# Modul 08: Panel Admin — Kuis Bagian, Kamus, dan Manajemen Validator (Increment 3B)

Pada modul ini, kita menuntaskan seluruh fitur **Panel Admin** pada Increment 3B: membangun pengelola **Kuis Bagian** (aturan 15–20 soal, pemetaan `primary_lesson_id`, serta penyalinan soal dari pelajaran dalam satu bagian), layanan dan halaman **Kelola Kamus Mandiri Admin** (`DictionaryService` v1 khusus operasi Admin), halaman **Manajemen Akun Validator** (pembuatan akun berbasis username dan toggle `is_active`), melengkapi seluruh rute `/admin/*` pada `routes/web.php`, serta memverifikasinya dengan rangkaian tes fitur `AdminContentManagementTest`.

Mulailah dengan membuat branch Git baru untuk Increment 3B dari branch Increment 3A sebelumnya:

```powershell
git checkout -b inc-3b-admin-kuis-kamus
```

**Penjelasan Kode — Persiapan Branch Git**
- **Fungsi & Tujuan:** Mengisolasi pekerjaan Increment 3B (`QuizController`, `DictionaryService` v1, `Admin/DictionaryController`, `ValidatorManagementController`, pembaruan `routes/web.php`, dan `AdminContentManagementTest`) di branch tersendiri `inc-3b-admin-kuis-kamus`.
- **Penjelasan Kode:** Menjalankan `git checkout -b inc-3b-admin-kuis-kamus` di atas branch `inc-3a-admin-kurikulum` agar seluruh fondasi Modul 07 sudah tersedia.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database; perintah ini hanya membuat dan mengaktifkan branch Git lokal.

---

## Task 8.1: Pengelola Bank Soal Kuis Bagian (`Admin/QuizController` & `Quizzes.jsx`)

### Tujuan dan Konsep

Setiap Bagian (*Unit*) memiliki tepat satu `UnitQuiz` yang menjadi evaluasi akhir sebelum Pelajar membuka Bagian berikutnya. Berdasarkan aturan domain PASANKU:

1. Kuis Bagian wajib memuat **15 sampai 20 soal** sebelum dapat diajukan ke Validator (`ContentValidationService::submitForReview` menolak di bawah 15 soal, dan `QuizController::storeQuestion` / `importQuestions` menolak melebihi 20 soal).
2. Setiap soal Kuis Bagian wajib dipetakan ke tepat satu **`primary_lesson_id`** yang berada pada `unit_id` yang sama agar `RecommendationService` dapat menyusun remedial adaptif saat Pelajar gagal kuis.
3. Selain membuat soal manual dengan `QuestionEditor`, Admin dapat menyalin butir soal pelajaran dari Bagian yang sama (`importQuestions`) sebagai *snapshot* independen (mengubah soal pelajaran sumber tidak memutasi salinan soal kuis).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/QuizController.php` `[BARU]`
- `resources/js/Pages/Admin/Quizzes.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Admin/QuizController.php` `[BARU]`

Buat berkas `app/Http/Controllers/Admin/QuizController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveQuestionRequest;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Services\ContentValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QuizController extends Controller
{
    public function __construct(private ContentValidationService $validationService)
    {
    }

    public function index(Request $request): Response
    {
        $units = Unit::orderBy('order_number')->get(['id', 'title', 'order_number']);
        $selectedUnitId = $request->query('unit_id') ?: $units->first()?->id;

        $selectedQuiz = null;
        $unitLessons = [];
        $lessonQuestionBank = [];

        if ($selectedUnitId) {
            $selectedQuiz = UnitQuiz::with(['questions' => fn ($q) => $q->orderBy('order_number'), 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])
                ->where('unit_id', $selectedUnitId)
                ->first();

            $lessons = Lesson::where('unit_id', $selectedUnitId)
                ->with([
                    'activities' => fn ($q) => $q->where('activity_type', ActivityType::Exercise)->orderBy('order_number'),
                    'activities.questions.answerKey',
                ])
                ->orderBy('order_number')
                ->get();

            $unitLessons = $lessons->map(fn (Lesson $lesson) => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'order_number' => $lesson->order_number,
            ])->values()->all();

            $lessonQuestionBank = $lessons->map(fn (Lesson $lesson) => [
                'lesson_id' => $lesson->id,
                'order_number' => $lesson->order_number,
                'title' => $lesson->title,
                'status' => $lesson->status->value,
                'questions' => $lesson->activities
                    ->flatMap(fn (LessonActivity $activity) => $activity->questions)
                    ->map(fn (LessonQuestion $q) => [
                        'id' => $q->id,
                        'question_type' => $q->question_type->value,
                        'question_text' => $q->question_text,
                        'question_data' => $q->question_data,
                        'answer_key' => $q->answerKey?->answer_key ?? [],
                        'explanation' => $q->explanation,
                        'points' => $q->points,
                    ])
                    ->values(),
            ])->values();
        }

        return Inertia::render('Admin/Quizzes', [
            'units' => $units,
            'selected_unit_id' => $selectedUnitId,
            'unit_lessons' => $unitLessons,
            'lesson_question_bank' => $lessonQuestionBank,
            'selected_quiz' => $selectedQuiz ? [
                'id' => $selectedQuiz->id,
                'unit_id' => $selectedQuiz->unit_id,
                'title' => $selectedQuiz->title,
                'description' => $selectedQuiz->description,
                'passing_score' => $selectedQuiz->passing_score,
                'content_version' => $selectedQuiz->content_version,
                'status' => $selectedQuiz->status->value,
                'is_locked' => $selectedQuiz->status === ContentStatus::PendingReview,
                'questions' => $selectedQuiz->questions->map(fn (QuizQuestion $q) => [
                    'id' => $q->id,
                    'primary_lesson_id' => $q->primary_lesson_id,
                    'primary_lesson_title' => $q->primaryLesson?->title,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'answer_key' => $q->answerKey?->answer_key ?? [],
                    'explanation' => $q->explanation,
                    'points' => $q->points,
                    'order_number' => $q->order_number,
                ])->values(),
            ] : null,
        ]);
    }

    public function storeQuestion(SaveQuestionRequest $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->prepareForEdit($quiz);

        if ($quiz->questions()->count() >= 20) {
            return back()->withErrors([
                'questions' => 'Kuis Bagian maksimal memiliki 20 soal.',
            ]);
        }

        $validated = $request->validated();

        DB::transaction(function () use ($quiz, $validated) {
            $nextOrder = (int) $quiz->questions()->max('order_number') + 1;
            $question = $quiz->questions()->create([
                'primary_lesson_id' => $validated['primary_lesson_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
                'order_number' => $nextOrder,
            ]);

            $question->answerKey()->create([
                'answer_key' => $validated['answer_key'],
            ]);
        });

        return back()->with('success', 'Soal kuis berhasil ditambahkan.');
    }

    public function importQuestions(Request $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->ensureEditable($quiz);

        $validated = $request->validate([
            'lesson_question_ids' => ['required', 'array', 'min:1'],
            'lesson_question_ids.*' => ['required', 'uuid'],
        ], [
            'lesson_question_ids.required' => 'Pilih minimal satu soal pelajaran untuk disalin ke kuis.',
            'lesson_question_ids.min' => 'Pilih minimal satu soal pelajaran untuk disalin ke kuis.',
        ]);

        $requestedIds = $validated['lesson_question_ids'];
        $sources = LessonQuestion::with(['activity.lesson:id,unit_id', 'answerKey'])
            ->whereIn('id', $requestedIds)
            ->whereHas('activity.lesson', fn ($q) => $q->where('unit_id', $quiz->unit_id))
            ->get()
            ->keyBy('id');

        foreach ($requestedIds as $id) {
            if (! $sources->has($id)) {
                return back()->withErrors([
                    'lesson_question_ids' => 'Hanya soal dari pelajaran pada bagian yang sama yang dapat disalin ke kuis ini.',
                ]);
            }
        }

        $currentCount = $quiz->questions()->count();
        $incomingCount = count($requestedIds);

        if ($currentCount + $incomingCount > 20) {
            $remaining = max(0, 20 - $currentCount);

            return back()->withErrors([
                'questions' => "Kuis Bagian maksimal memiliki 20 soal (sisa slot saat ini: {$remaining} soal).",
            ]);
        }

        DB::transaction(function () use ($quiz, $requestedIds, $sources) {
            $this->validationService->bumpVersionIfPublished($quiz);
            $nextOrder = (int) $quiz->questions()->max('order_number') + 1;

            foreach ($requestedIds as $sourceId) {
                $source = $sources->get($sourceId);

                $question = $quiz->questions()->create([
                    'primary_lesson_id' => $source->activity->lesson_id,
                    'question_type' => $source->question_type,
                    'question_text' => $source->question_text,
                    'question_data' => $source->question_data,
                    'explanation' => $source->explanation,
                    'points' => $source->points,
                    'order_number' => $nextOrder++,
                ]);

                $question->answerKey()->create([
                    'answer_key' => $source->answerKey?->answer_key ?? [],
                ]);
            }
        });

        return back()->with('success', "{$incomingCount} soal pelajaran berhasil disalin ke Kuis Bagian.");
    }

    public function updateQuestion(SaveQuestionRequest $request, QuizQuestion $question): RedirectResponse
    {
        $quiz = $question->quiz;
        $this->validationService->prepareForEdit($quiz);

        $validated = $request->validated();

        DB::transaction(function () use ($question, $validated) {
            $question->update([
                'primary_lesson_id' => $validated['primary_lesson_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
            ]);

            $question->answerKey()->updateOrCreate(
                ['question_id' => $question->id],
                ['answer_key' => $validated['answer_key']]
            );
        });

        return back()->with('success', 'Soal kuis berhasil diperbarui.');
    }

    public function destroyQuestion(QuizQuestion $question): RedirectResponse
    {
        $quiz = $question->quiz;
        $this->validationService->prepareForEdit($quiz);

        DB::transaction(function () use ($question, $quiz) {
            $question->delete();
            $remaining = $quiz->questions()->orderBy('order_number')->get();
            foreach ($remaining as $index => $item) {
                $item->update(['order_number' => $index + 1]);
            }
        });

        return back()->with('success', 'Soal kuis berhasil dihapus.');
    }

    public function submitReview(Request $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->submitForReview($quiz, $request->user()->profile);

        return back()->with('success', 'Kuis Bagian berhasil diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->cancelReview($quiz);

        return back()->with('success', 'Pengajuan tinjauan Kuis Bagian dibatalkan.');
    }

    public function publish(UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->publish($quiz);

        return back()->with('success', 'Kuis Bagian berhasil diterbitkan ke Pelajar.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/QuizController.php`**
- **Fungsi & Tujuan:** Controller *thin* untuk mengelola Kuis Bagian (`/admin/quizzes`), menyediakan pemilih Bagian, bank soal pelajaran sumber, CRUD soal kuis terstruktur dengan `primary_lesson_id`, penyalinan soal dari pelajaran (`importQuestions`), serta aksi siklus validasi kuis.
- **Penjelasan Kode:**
  - `index(Request $request)`: Mengambil daftar Bagian berurutan, menentukan `$selectedUnitId` dari query `?unit_id` (atau Bagian pertama), memuat `UnitQuiz` beserta soal & `answerKey` serta `primaryLesson`, dan menyusun `lesson_question_bank` dari aktivitas bertipe `ActivityType::Exercise` di Bagian yang sama.
  - `storeQuestion()`, `updateQuestion()`, `destroyQuestion()`: Memanggil `$this->validationService->prepareForEdit($quiz)` sebelum memodifikasi soal. `storeQuestion()` menolak penambahan jika total soal sudah `>= 20`, sementara `destroyQuestion()` menata ulang `order_number` soal tersisa.
  - `importQuestions(Request $request, UnitQuiz $quiz)`: Memvalidasi seluruh ID soal pelajaran milik `unit_id` yang sama (`whereHas('activity.lesson', ...)`), menolak jika total soal setelah impor melebihi `20`, lalu menyalin tiap soal beserta `answer_key`-nya sebagai *snapshot* independen dengan `primary_lesson_id` menunjuk langsung ke `$source->activity->lesson_id`.
  - `submitReview()`, `cancelReview()`, `publish()`: Mendelegasikan transisi status dan pengecekan 15–20 soal ke `ContentValidationService`.
- **Breakdown Query & Transaksi:**
  - `index()`: Eager loading `UnitQuiz::with(['questions' => ..., 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])` serta `Lesson::where('unit_id', ...)->with(['activities' => ..., 'activities.questions.answerKey'])` menjaga query tetap efisien tanpa N+1.
  - `importQuestions()`: Menjalankan `LessonQuestion::with(['activity.lesson:id,unit_id', 'answerKey'])->whereIn('id', $requestedIds)->whereHas(...)->get()->keyBy('id')` untuk memverifikasi kepemilikan bagian secara serentak, lalu membungkus `bumpVersionIfPublished($quiz)` dan penyalinan soal + `answerKey` ke dalam `DB::transaction()`.
  - `storeQuestion()`, `updateQuestion()`, dan `destroyQuestion()` juga dibungkus `DB::transaction()` agar soal, kunci jawaban, dan urutan nomor selalu konsisten.

#### 2. `resources/js/Pages/Admin/Quizzes.jsx` `[BARU]`

Buat berkas `resources/js/Pages/Admin/Quizzes.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, CopyPlus, Send, Globe, RotateCcw, Lock, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import ProgressBar from '../../Components/UI/ProgressBar';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';
import QuestionEditor from '../../Components/Admin/QuestionEditor';

export default function Quizzes({
    units,
    selected_unit_id,
    unit_lessons,
    lesson_question_bank = [],
    selected_quiz,
}) {
    const { errors } = usePage().props;
    const [showAdd, setShowAdd] = useState(false);
    const [showImport, setShowImport] = useState(false);
    const [selectedImportIds, setSelectedImportIds] = useState([]);
    const [importing, setImporting] = useState(false);
    const [editingId, setEditingId] = useState(null);

    const questionCount = selected_quiz?.questions?.length || 0;
    const isCountValid = questionCount >= 15 && questionCount <= 20;
    const remainingSlots = Math.max(0, 20 - questionCount);
    const totalLessonQuestions = lesson_question_bank.reduce(
        (sum, lesson) => sum + (lesson.questions?.length || 0),
        0
    );
    const existingQuestionTexts = new Set(
        (selected_quiz?.questions || []).map((q) => q.question_text)
    );

    const toggleImportId = (questionId) => {
        setSelectedImportIds((prev) =>
            prev.includes(questionId)
                ? prev.filter((id) => id !== questionId)
                : [...prev, questionId]
        );
    };

    const handleImportSubmit = (e) => {
        e.preventDefault();
        if (!selected_quiz || selectedImportIds.length === 0 || selectedImportIds.length > remainingSlots) {
            return;
        }
        setImporting(true);
        router.post(
            `/admin/quizzes/${selected_quiz.id}/questions/import`,
            { lesson_question_ids: selectedImportIds },
            {
                preserveScroll: true,
                onFinish: () => setImporting(false),
                onSuccess: () => {
                    setShowImport(false);
                    setSelectedImportIds([]);
                },
            }
        );
    };

    return (
        <AppLayout>
            <Head title="Manajemen Kuis Bagian" />

            <div className="space-y-6">
                <Link
                    href="/admin/units"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Kurikulum</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Manajemen Kuis Bagian
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Setiap Kuis Bagian wajib berisi 15 sampai 20 soal dan dipetakan ke satu pelajaran sumber utama.
                        </p>
                    </div>

                    <div>
                        <label htmlFor="unit_selector" className="sr-only">
                            Pilih Bagian
                        </label>
                        <select
                            id="unit_selector"
                            value={selected_unit_id || ''}
                            onChange={(e) => {
                                setShowAdd(false);
                                setShowImport(false);
                                setSelectedImportIds([]);
                                router.get('/admin/quizzes', { unit_id: e.target.value });
                            }}
                            className="h-12 px-4 rounded-[12px] border border-border-control bg-surface font-semibold text-sm text-ink"
                        >
                            {units.map((u) => (
                                <option key={u.id} value={u.id}>
                                    Bagian {u.order_number}: {u.title}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {selected_quiz && (
                    <div className="space-y-5">
                        <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4">
                            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-display text-xl font-bold text-ink">{selected_quiz.title}</h2>
                                        <StatusBadge status={selected_quiz.status} />
                                    </div>
                                    <p className={`text-sm font-semibold ${isCountValid ? 'text-success' : 'text-brand'}`}>
                                        Jumlah soal saat ini: {questionCount} / 15 sampai 20 soal
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    {(selected_quiz.status === 'draft' || selected_quiz.status === 'changes_requested') && (
                                        <TactileButton
                                            variant="accent"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/submit-review`)}
                                        >
                                            <Send className="w-4 h-4" aria-hidden="true" />
                                            <span>Ajukan Validasi</span>
                                        </TactileButton>
                                    )}
                                    {selected_quiz.status === 'pending_review' && (
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/cancel-review`)}
                                        >
                                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                            <span>Batalkan Pengajuan</span>
                                        </TactileButton>
                                    )}
                                    {selected_quiz.status === 'approved' && (
                                        <TactileButton
                                            variant="success"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/publish`)}
                                        >
                                            <Globe className="w-4 h-4" aria-hidden="true" />
                                            <span>Terbitkan Kuis</span>
                                        </TactileButton>
                                    )}
                                </div>
                            </div>

                            <ProgressBar
                                value={Math.min(15, questionCount)}
                                max={15}
                                tone={isCountValid ? 'success' : 'accent'}
                                label="Kelengkapan minimal 15 soal Kuis Bagian"
                            />
                        </div>

                        {selected_quiz.is_locked && (
                            <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-4 flex items-center gap-3">
                                <Lock className="w-5 h-5 text-ink shrink-0" aria-hidden="true" />
                                <p className="text-sm font-semibold text-ink">
                                    Kuis sedang menunggu tinjauan Validator dan terkunci dari perubahan.
                                </p>
                            </div>
                        )}

                        {!isCountValid && (
                            <div className="bg-brand-tint border border-brand rounded-[16px] p-4 flex items-center gap-2.5 text-sm font-semibold text-brand">
                                <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                                <span>Tambahkan soal hingga berjumlah 15 sampai 20 soal sebelum mengajukan validasi.</span>
                            </div>
                        )}

                        {!selected_quiz.is_locked && questionCount < 20 && (
                            <div className="space-y-4">
                                {showImport ? (
                                    <form
                                        onSubmit={handleImportSubmit}
                                        className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4"
                                    >
                                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-border-subtle">
                                            <div>
                                                <h3 className="font-display text-lg font-bold text-ink">
                                                    Ambil dari Soal Pelajaran
                                                </h3>
                                                <p className="text-xs text-ink-soft">
                                                    Pilih soal dari pelajaran pada bagian ini (semua status diterima) untuk disalin ke kuis. Dipilih:{' '}
                                                    <strong className="text-ink">{selectedImportIds.length}</strong> | Sisa slot:{' '}
                                                    <strong className="text-ink">{remainingSlots} soal</strong>
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setShowImport(false);
                                                    setSelectedImportIds([]);
                                                }}
                                                className="self-start sm:self-auto min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink"
                                            >
                                                Tutup
                                            </button>
                                        </div>

                                        {(errors?.lesson_question_ids || errors?.questions) && (
                                            <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand flex items-start gap-2">
                                                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                                                <span>{errors.lesson_question_ids || errors.questions}</span>
                                            </div>
                                        )}

                                        {totalLessonQuestions === 0 ? (
                                            <EmptyState
                                                title="Belum ada soal di pelajaran pada bagian ini"
                                                description="Tambahkan soal latihan pada pelajaran terlebih dahulu atau gunakan tombol Tambah Soal Manual."
                                                actionLabel="Kelola Pelajaran di Kurikulum"
                                                actionHref="/admin/units"
                                            />
                                        ) : (
                                            <div className="space-y-4 max-h-[480px] overflow-y-auto pr-1">
                                                {lesson_question_bank.map((lesson) => {
                                                    if (!lesson.questions || lesson.questions.length === 0) {
                                                        return null;
                                                    }

                                                    return (
                                                        <div key={lesson.lesson_id} className="space-y-2.5">
                                                            <div className="flex flex-wrap items-center justify-between gap-2 px-1">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="text-sm font-bold text-ink">
                                                                        Pelajaran {lesson.order_number}: {lesson.title}
                                                                    </span>
                                                                    <StatusBadge status={lesson.status} />
                                                                </div>
                                                                <span className="text-xs font-semibold text-ink-soft">
                                                                    {lesson.questions.length} soal
                                                                </span>
                                                            </div>

                                                            <div className="space-y-2">
                                                                {lesson.questions.map((q) => {
                                                                    const isChecked = selectedImportIds.includes(q.id);
                                                                    const alreadyInQuiz = existingQuestionTexts.has(q.question_text);

                                                                    return (
                                                                        <label
                                                                            key={q.id}
                                                                            className={`flex items-start gap-3 p-3.5 rounded-[12px] border cursor-pointer transition-colors min-h-11 ${
                                                                                isChecked
                                                                                    ? 'bg-surface-highlight border-2 border-brand'
                                                                                    : 'bg-surface-soft border-border-subtle hover:bg-surface'
                                                                            }`}
                                                                        >
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={isChecked}
                                                                                disabled={importing}
                                                                                onChange={() => toggleImportId(q.id)}
                                                                                className="mt-1 w-4 h-4 accent-brand shrink-0"
                                                                            />
                                                                            <div className="flex-1 space-y-1 min-w-0">
                                                                                <div className="flex flex-wrap items-center gap-2">
                                                                                    <span className="text-xs font-bold text-ink-soft">
                                                                                        {questionTypeLabel(q.question_type)} | {q.points} poin
                                                                                    </span>
                                                                                    {alreadyInQuiz && (
                                                                                        <span className="px-2 py-0.5 rounded-[6px] bg-accent-tint border border-accent-border text-[11px] font-bold text-ink">
                                                                                            Sudah ada di kuis
                                                                                        </span>
                                                                                    )}
                                                                                </div>
                                                                                <p className="text-sm font-semibold text-ink">
                                                                                    {q.question_text}
                                                                                </p>
                                                                            </div>
                                                                        </label>
                                                                    );
                                                                })}
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}

                                        {selectedImportIds.length > remainingSlots && (
                                            <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand flex items-center gap-2">
                                                <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                                <span>
                                                    Jumlah pilihan ({selectedImportIds.length}) melebihi sisa kuota ({remainingSlots} soal). Kurangi pilihan Anda.
                                                </span>
                                            </div>
                                        )}

                                        <div className="flex flex-wrap justify-end gap-2 pt-2 border-t border-border-subtle">
                                            <TactileButton
                                                variant="neutral"
                                                disabled={importing}
                                                onClick={() => {
                                                    setShowImport(false);
                                                    setSelectedImportIds([]);
                                                }}
                                            >
                                                Batal
                                            </TactileButton>
                                            <TactileButton
                                                type="submit"
                                                variant="brand"
                                                disabled={
                                                    importing ||
                                                    selectedImportIds.length === 0 ||
                                                    selectedImportIds.length > remainingSlots
                                                }
                                            >
                                                <CopyPlus className="w-4 h-4" aria-hidden="true" />
                                                <span>
                                                    {importing
                                                        ? 'Menyalin Soal...'
                                                        : `Salin ${selectedImportIds.length} Soal ke Kuis`}
                                                </span>
                                            </TactileButton>
                                        </div>
                                    </form>
                                ) : showAdd ? (
                                    <QuestionEditor
                                        unitLessons={unit_lessons}
                                        disabled={selected_quiz.is_locked}
                                        errors={errors}
                                        onCancel={() => setShowAdd(false)}
                                        onSubmit={(payload) => {
                                            router.post(`/admin/quizzes/${selected_quiz.id}/questions`, payload, {
                                                onSuccess: () => setShowAdd(false),
                                            });
                                        }}
                                    />
                                ) : (
                                    <div className="flex flex-wrap gap-2.5">
                                        <TactileButton
                                            variant="brand"
                                            onClick={() => {
                                                setShowAdd(false);
                                                setShowImport(true);
                                            }}
                                        >
                                            <CopyPlus className="w-4 h-4" aria-hidden="true" />
                                            <span>Ambil dari Soal Pelajaran</span>
                                        </TactileButton>
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => {
                                                setShowImport(false);
                                                setShowAdd(true);
                                            }}
                                        >
                                            <Plus className="w-4 h-4" aria-hidden="true" />
                                            <span>Tambah Soal Manual</span>
                                        </TactileButton>
                                    </div>
                                )}
                            </div>
                        )}

                        {selected_quiz.questions.length === 0 ? (
                            <EmptyState
                                title="Belum ada soal di Kuis Bagian ini"
                                description="Mulai tambahkan soal terstruktur dan petakan masing-masing ke pelajaran sumber utama untuk rekomendasi remedial."
                            />
                        ) : (
                            <div className="space-y-3">
                                {selected_quiz.questions.map((q) => (
                                    <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="text-xs font-bold text-ink-soft">
                                                Soal #{q.order_number} | {questionTypeLabel(q.question_type)} | Sumber: {q.primary_lesson_title} | {q.points} poin
                                            </div>
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    disabled={selected_quiz.is_locked}
                                                    onClick={() => setEditingId(editingId === q.id ? null : q.id)}
                                                    className="min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold"
                                                >
                                                    Ubah
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={selected_quiz.is_locked}
                                                    onClick={() => router.delete(`/admin/quiz-questions/${q.id}`)}
                                                    className="min-h-11 px-3 rounded-[10px] bg-brand-tint text-xs font-bold text-brand"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>
                                        <p className="font-semibold text-ink">{q.question_text}</p>
                                        <QuestionSummary question={q} />

                                        {editingId === q.id && (
                                            <QuestionEditor
                                                initialQuestion={q}
                                                unitLessons={unit_lessons}
                                                disabled={selected_quiz.is_locked}
                                                errors={errors}
                                                onCancel={() => setEditingId(null)}
                                                onSubmit={(payload) => {
                                                    router.put(`/admin/quiz-questions/${q.id}`, payload, {
                                                        onSuccess: () => setEditingId(null),
                                                    });
                                                }}
                                            />
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Quizzes.jsx`**
- **Fungsi & Tujuan:** Antarmuka pengelola Kuis Bagian (`/admin/quizzes`) untuk berpindah antar Bagian, memantau pemenuhan kuota 15–20 soal, menyalin soal dari pelajaran di Bagian yang sama, serta menambah/mengubah soal manual dengan `primary_lesson_id`.
- **Penjelasan Kode:**
  - `ProgressBar` memvisualisasikan pencapaian minimal 15 soal (berubah ke tone `success` saat jumlah berada di rentang 15–20).
  - Fitur **Ambil dari Soal Pelajaran** (`showImport`): Menampilkan daftar soal dari `lesson_question_bank` dikelompokkan per pelajaran lengkap dengan penanda `Sudah ada di kuis` bila teks soal identik sudah ada, menghitung sisa slot (`remainingSlots = Math.max(0, 20 - questionCount)`), dan menonaktifkan tombol kirim bila melebihi kuota.
  - Fitur **Tambah Soal Manual** & **Ubah Soal**: Menggunakan ulang `<QuestionEditor unitLessons={unit_lessons} ... />` sehingga setiap soal wajib memetakan satu `primary_lesson_id`.
- **Breakdown Query & Skema/Transaksi:** Komponen Inertia murni; mengganti Bagian memicu `router.get('/admin/quizzes', { unit_id })`, sedangkan impor, tambah, ubah, hapus, ajukan, batal, dan terbitkan dikirim ke endpoint `admin.quizzes.*` dan `admin.quiz-questions.*`.

---

## Task 8.2: `DictionaryService` v1, Validasi & Kamus Admin (`Admin/DictionaryController` & `Dictionary.jsx`)

### Tujuan dan Konsep

Kamus Digital Bahasa Pasan di `/admin/kamus` dikelola secara mandiri oleh Admin dan **terpisah** dari kosakata di dalam materi pelajaran (`first_lesson_id IS NULL`, diakses melalui scope `Vocabulary::dictionary()`). Pada tahap ini kita membangun:

1. **`DictionaryService` (v1 — Operasi Admin):** Menangani `save()` (buat baru atau sunting sambil mengembalikan status ke `draft`), `delete()`, `submitForReview()`, dan `cancelReview()` beserta guard `ensureEntry()`, `ensureEditable()`, dan `requirePending()`. *(Method keputusan Validator `approve()` dan `requestChanges()` ditambahkan pada Modul 09 saat membangun Kamus Referensi Validator.)*
2. **`SaveVocabularyRequest`:** Menormalkan `pasan_word` dan `indonesian_meaning` dengan `trim()` lalu menegakkan keunikan pasangan kata–arti khusus entri kamus mandiri (`whereNull('first_lesson_id')`).
3. **`Admin/DictionaryController` & `Pages/Admin/Dictionary.jsx`:** Menyediakan pencarian dengan *debounce* 300 ms, pengelompokan entri secara alfabetis berdasarkan huruf awal, form tambah/ubah sebaris, dan tombol siklus validasi.

### Berkas yang Dibuat atau Diubah

- `app/Services/DictionaryService.php` `[BARU]` *(v1 — operasi Admin)*
- `app/Http/Requests/Admin/SaveVocabularyRequest.php` `[BARU]`
- `app/Http/Controllers/Admin/DictionaryController.php` `[BARU]`
- `resources/js/Pages/Admin/Dictionary.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Services/DictionaryService.php` `[BARU]` *(v1 — Operasi Admin)*

Buat berkas `app/Services/DictionaryService.php` dengan isi versi awal (v1) berikut:

```php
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
```

**Penjelasan Kode — `app/Services/DictionaryService.php` (v1)**
- **Fungsi & Tujuan:** Layanan domain khusus untuk mengelola entri kamus mandiri Admin (`first_lesson_id IS NULL`) pada versi awal (v1) — meliputi penyimpanan, penghapusan, pengajuan validasi, dan pembatalan pengajuan. *(Method `approve()` dan `requestChanges()` akan ditambahkan pada Modul 09.)*
- **Penjelasan Kode:**
  - `save(?Vocabulary $entry, array $data)`: Mengisi atribut dengan `validation_status => ContentStatus::Draft`. Jika `$entry === null`, membuat record baru; jika tidak, memanggil `ensureEditable($entry)` sebelum memperbarui agar suntingan selalu mengembalikan status ke `Draft` untuk validasi ulang.
  - `delete(Vocabulary $entry)`: Memanggil `ensureEditable($entry)` sebelum menghapus agar entri `pending_review` tetap terkunci.
  - `submitForReview(Vocabulary $entry)`: Memastikan entri milik kamus mandiri lalu mengizinkan pengajuan hanya dari status `Draft` atau `ChangesRequested`.
  - `cancelReview(Vocabulary $entry)`: Memanggil `ensureEntry()` dan `requirePending()` sebelum mengembalikan status ke `Draft`.
  - `ensureEntry()`, `ensureEditable()`, `requirePending()`: Tiga helper penjaga agar kosakata materi pelajaran (`first_lesson_id !== null`) langsung ditolak dengan `404` dan transisi status ilegal selalu melempar `ValidationException`.
- **Breakdown Query & Skema/Transaksi:**
  - `save()`: Menjalankan `INSERT INTO vocabularies` (`Vocabulary::create`) atau `UPDATE vocabularies` (`$entry->update`).
  - `delete()`: Menjalankan `DELETE FROM vocabularies WHERE id = ?`.
  - `submitForReview()` & `cancelReview()`: Menjalankan pembaruan status tunggal (`UPDATE vocabularies SET validation_status = ? WHERE id = ?`).

#### 2. `app/Http/Requests/Admin/SaveVocabularyRequest.php` `[BARU]`

Buat berkas `app/Http/Requests/Admin/SaveVocabularyRequest.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVocabularyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'pasan_word' => trim((string) $this->input('pasan_word', '')),
            'indonesian_meaning' => trim((string) $this->input('indonesian_meaning', '')),
        ]);
    }

    public function rules(): array
    {
        $current = $this->route('vocabulary');

        return [
            'pasan_word' => ['required', 'string', 'max:200'],
            'indonesian_meaning' => [
                'required',
                'string',
                'max:255',
                Rule::unique('vocabularies', 'indonesian_meaning')
                    ->whereNull('first_lesson_id')
                    ->where('pasan_word', $this->input('pasan_word'))
                    ->ignore($current?->id),
            ],
            'source_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'indonesian_meaning.unique' => 'Entri dengan kata dan arti yang sama sudah ada di kamus.',
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Requests/Admin/SaveVocabularyRequest.php`**
- **Fungsi & Tujuan:** `FormRequest` untuk memvalidasi pembuatan dan pembaruan entri kamus mandiri Admin agar kata Bahasa Pasan dan artinya bersih dari spasi berlebih serta bebas duplikasi.
- **Penjelasan Kode:**
  - `prepareForValidation()`: Melakukan `trim()` pada `pasan_word` dan `indonesian_meaning` sebelum aturan `required` dan `unique` dijalankan.
  - `rules()`: Mengambil parameter rute `$this->route('vocabulary')` untuk pengecualian ID saat operasi `update`, serta menetapkan panjang maksimum kolom sesuai skema `vocabularies`.
  - `messages()`: Memberikan pesan error berbahasa Indonesia saat ditemukan kombinasi kata dan arti yang duplikat.
- **Breakdown Query & Skema/Transaksi:**
  - `Rule::unique('vocabularies', 'indonesian_meaning')->whereNull('first_lesson_id')->where('pasan_word', ...)->ignore($current?->id)`: Mengeksekusi query `SELECT COUNT(*)` ke `vocabularies` khusus baris dengan `first_lesson_id IS NULL` agar kosakata materi pelajaran tidak memblokir penambahan entri kamus mandiri.

#### 3. `app/Http/Controllers/Admin/DictionaryController.php` `[BARU]`

Buat berkas `app/Http/Controllers/Admin/DictionaryController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveVocabularyRequest;
use App\Models\Vocabulary;
use App\Services\DictionaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DictionaryController extends Controller
{
    public function __construct(private DictionaryService $dictionary)
    {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $query = Vocabulary::dictionary();
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('pasan_word', 'like', "%{$q}%")
                    ->orWhere('indonesian_meaning', 'like', "%{$q}%");
            });
        }

        $vocabularies = $query->get()
            ->sortBy(fn (Vocabulary $v) => mb_strtolower($v->pasan_word))
            ->map(fn (Vocabulary $v) => [
                'id' => $v->id,
                'pasan_word' => $v->pasan_word,
                'indonesian_meaning' => $v->indonesian_meaning,
                'source_note' => $v->source_note,
                'validation_status' => $v->validation_status->value,
            ])
            ->values();

        return Inertia::render('Admin/Dictionary', [
            'vocabularies' => $vocabularies,
            'filters' => ['q' => $q],
        ]);
    }

    public function store(SaveVocabularyRequest $request): RedirectResponse
    {
        $this->dictionary->save(null, $request->validated());

        return back()->with('success', 'Entri kamus berhasil ditambahkan sebagai Draf.');
    }

    public function update(SaveVocabularyRequest $request, Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->save($vocabulary, $request->validated());

        return back()->with('success', 'Entri kamus berhasil diperbarui dan kembali berstatus Draf.');
    }

    public function destroy(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->delete($vocabulary);

        return back()->with('success', 'Entri kamus berhasil dihapus.');
    }

    public function submitReview(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->submitForReview($vocabulary);

        return back()->with('success', 'Entri kamus diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->cancelReview($vocabulary);

        return back()->with('success', 'Pengajuan entri kamus dibatalkan.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/DictionaryController.php`**
- **Fungsi & Tujuan:** Controller *thin* untuk halaman Kelola Kamus Admin (`/admin/kamus`) yang menyediakan pencarian serta mendelegasikan seluruh mutasi entri ke `DictionaryService`.
- **Penjelasan Kode:**
  - `index(Request $request)`: Membaca parameter query `?q`, memfilter `Vocabulary::dictionary()`, mengurutkan alfabetis *case-insensitive*, memproyeksikan 5 field eksplisit, lalu merender `Admin/Dictionary`.
  - `store()`, `update()`, `destroy()`, `submitReview()`, `cancelReview()`: Mengarahkan seluruh operasi ke `DictionaryService` dan mengembalikan `redirect()->back()` beserta pesan flash.
- **Breakdown Query & Skema/Transaksi:**
  - `index()`: Memakai scope `Vocabulary::dictionary()` (`whereNull('first_lesson_id')`) dan mengelompokkan kondisi `OR` pencarian di dalam closure `where(fn ($sub) => ...)` agar filter `first_lesson_id IS NULL` tetap terjaga.
  - Seluruh query tulis didelegasikan ke `DictionaryService`.

#### 4. `resources/js/Pages/Admin/Dictionary.jsx` `[BARU]`

Buat berkas `resources/js/Pages/Admin/Dictionary.jsx` dengan isi lengkap berikut:

```jsx
import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus, Search, Send, RotateCcw, Trash2, Pencil, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

function EntryForm({ initial = null, onDone, onCancel = null }) {
    const form = useForm({
        pasan_word: initial?.pasan_word ?? '',
        indonesian_meaning: initial?.indonesian_meaning ?? '',
        source_note: initial?.source_note ?? '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                if (!initial) form.reset();
                onDone();
            },
        };
        if (initial) {
            form.put(`/admin/kamus/${initial.id}`, options);
        } else {
            form.post('/admin/kamus', options);
        }
    };

    const field = (name, label, placeholder, required = true) => (
        <div>
            <label htmlFor={`${initial?.id ?? 'new'}_${name}`} className="block text-sm font-semibold text-ink mb-1">
                {label}
            </label>
            <input
                id={`${initial?.id ?? 'new'}_${name}`}
                type="text"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                placeholder={placeholder}
                required={required}
                className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
            />
            {form.errors[name] && (
                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                    <span>{form.errors[name]}</span>
                </p>
            )}
        </div>
    );

    return (
        <form onSubmit={handleSubmit} className="space-y-3 bg-surface-soft border border-border-subtle rounded-[16px] p-4">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                {field('pasan_word', 'Kata Bahasa Pasan', 'Contoh: Tabea')}
                {field('indonesian_meaning', 'Arti Bahasa Indonesia', 'Contoh: Salam hormat')}
                {field('source_note', 'Catatan Sumber (opsional)', 'Penutur atau asal data', false)}
            </div>
            <div className="flex flex-wrap gap-2 justify-end">
                {onCancel && (
                    <TactileButton variant="neutral" onClick={onCancel}>
                        Batal
                    </TactileButton>
                )}
                <TactileButton type="submit" variant="brand" disabled={form.processing}>
                    {form.processing ? 'Menyimpan...' : initial ? 'Simpan Perubahan' : 'Simpan Entri'}
                </TactileButton>
            </div>
        </form>
    );
}

function EntryRow({ entry }) {
    const [editing, setEditing] = useState(false);
    const locked = entry.validation_status === 'pending_review';
    const canSubmit = entry.validation_status === 'draft' || entry.validation_status === 'changes_requested';

    const act = (method, url) => router[method](url, {}, { preserveScroll: true });

    const handleDelete = () => {
        if (window.confirm(`Hapus entri "${entry.pasan_word}" dari kamus?`)) {
            act('delete', `/admin/kamus/${entry.id}`);
        }
    };

    return (
        <div className="p-4 space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="space-y-0.5 min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-bold text-lg text-ink">{entry.pasan_word}</span>
                        <StatusBadge status={entry.validation_status} />
                    </div>
                    <p className="text-sm font-semibold text-ink-soft">{entry.indonesian_meaning}</p>
                    {entry.source_note && <p className="text-xs text-ink-soft">{entry.source_note}</p>}
                </div>

                <div className="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        disabled={locked}
                        onClick={() => setEditing((prev) => !prev)}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                    >
                        <Pencil className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Ubah</span>
                    </button>
                    {canSubmit && (
                        <TactileButton
                            variant="accent"
                            onClick={() => act('post', `/admin/kamus/${entry.id}/submit-review`)}
                            className="min-h-11 px-3 text-xs"
                        >
                            <Send className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Ajukan Validasi</span>
                        </TactileButton>
                    )}
                    {locked && (
                        <TactileButton
                            variant="neutral"
                            onClick={() => act('post', `/admin/kamus/${entry.id}/cancel-review`)}
                            className="min-h-11 px-3 text-xs"
                        >
                            <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Batalkan Pengajuan</span>
                        </TactileButton>
                    )}
                    <button
                        type="button"
                        disabled={locked}
                        onClick={handleDelete}
                        aria-label={`Hapus ${entry.pasan_word}`}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] bg-brand-tint text-brand text-xs font-bold disabled:opacity-40"
                    >
                        <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Hapus</span>
                    </button>
                </div>
            </div>

            {editing && (
                <EntryForm initial={entry} onDone={() => setEditing(false)} onCancel={() => setEditing(false)} />
            )}
        </div>
    );
}

export default function Dictionary({ vocabularies, filters }) {
    const { errors } = usePage().props;
    const [q, setQ] = useState(filters.q || '');
    const [showAdd, setShowAdd] = useState(false);

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get('/admin/kamus', { q }, { preserveState: true, replace: true });
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const groups = vocabularies.reduce((acc, entry) => {
        const letter = entry.pasan_word.charAt(0).toUpperCase();
        (acc[letter] ||= []).push(entry);
        return acc;
    }, {});

    return (
        <AppLayout>
            <Head title="Kelola Kamus" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">Kelola Kamus</h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Entri kamus diinput langsung oleh Admin, lalu diperiksa Validator sebelum tampil bagi Pelajar. Kosakata pada materi pelajaran tidak otomatis masuk kamus.
                        </p>
                    </div>
                    <TactileButton variant="brand" onClick={() => setShowAdd((prev) => !prev)}>
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        <span>Tambah Entri</span>
                    </TactileButton>
                </div>

                {errors.status && (
                    <div role="alert" className="p-4 rounded-[16px] bg-brand-tint border border-brand text-sm font-semibold text-brand flex items-center gap-2.5">
                        <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                        <span>{errors.status}</span>
                    </div>
                )}

                {showAdd && <EntryForm onDone={() => setShowAdd(false)} onCancel={() => setShowAdd(false)} />}

                <div className="relative">
                    <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                    <label htmlFor="admin_dict_search" className="sr-only">
                        Cari kata Bahasa Pasan atau arti Indonesia
                    </label>
                    <input
                        id="admin_dict_search"
                        type="search"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Cari kata Bahasa Pasan atau arti..."
                        className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                    />
                </div>

                {vocabularies.length === 0 ? (
                    <EmptyState
                        title="Belum ada entri kamus"
                        description="Klik Tambah Entri untuk menambahkan kata Bahasa Pasan beserta artinya."
                    />
                ) : (
                    <div className="space-y-5">
                        {Object.entries(groups).map(([letter, entries]) => (
                            <section key={letter} className="space-y-2">
                                <h2 className="font-display text-lg font-bold text-brand">{letter}</h2>
                                <div className="bg-surface border border-border-subtle rounded-[16px] divide-y divide-border-subtle">
                                    {entries.map((entry) => (
                                        <EntryRow key={entry.id} entry={entry} />
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Dictionary.jsx`**
- **Fungsi & Tujuan:** Antarmuka pengelolaan Kamus Digital sisi Admin (`/admin/kamus`) lengkap dengan pencarian real-time, form tambah/ubah sebaris, dan tombol siklus validasi.
- **Penjelasan Kode:**
  - `EntryForm`: Komponen form terpadu untuk mode buat (`POST /admin/kamus`) maupun mode ubah (`PUT /admin/kamus/{id}`) memakai `useForm` dengan `preserveScroll: true`.
  - `EntryRow`: Mengatur tombol kontekstual berdasarkan `validation_status` — menonaktifkan `Ubah` dan `Hapus` saat `pending_review`, menampilkan `Ajukan Validasi` pada `draft`/`changes_requested`, serta `Batalkan Pengajuan` saat `pending_review`.
  - `Dictionary`: Menggunakan `useEffect` dengan *debounce* 300 ms untuk `router.get('/admin/kamus', { q }, { preserveState: true, replace: true })` dan mengelompokkan daftar entri berdasarkan huruf awal (`groups`).
- **Breakdown Query & Skema/Transaksi:** Komponen Inertia murni; membaca props `vocabularies` dan `filters` dari `Admin\DictionaryController::index()`.

---

## Task 8.3: Manajemen Akun Validator (`Admin/ValidatorManagementController` & `Validators.jsx`)

### Tujuan dan Konsep

Akun Validator dibuat khusus oleh Admin (tidak tersedia melalui registrasi publik) agar hanya penutur asli atau ahli Bahasa Pasan yang berwenang memeriksa konten. Untuk memudahkan penutur yang tidak memiliki email khusus, `ValidatorManagementController` mewajibkan `username` dan menjadikan `email` bersifat opsional (`nullable`), serta menyediakan aksi `toggleStatus` untuk mengaktifkan atau menonaktifkan akun Validator seketika.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/ValidatorManagementController.php` `[BARU]`
- `resources/js/Pages/Admin/Validators.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Admin/ValidatorManagementController.php` `[BARU]`

Buat berkas `app/Http/Controllers/Admin/ValidatorManagementController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ValidatorManagementController extends Controller
{
    public function index(): Response
    {
        $validators = Profile::with('user:id,username,email')
            ->where('role', UserRole::Validator)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Profile $profile) => [
                'id' => $profile->id,
                'full_name' => $profile->full_name,
                'username' => $profile->user?->username,
                'email' => $profile->user?->email,
                'is_active' => $profile->is_active,
                'created_at' => $profile->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/Validators', [
            'validators' => $validators,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'username' => strtolower(trim((string) $request->input('username', ''))),
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
        ]);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', 'unique:users,username'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
        ]);

        DB::transaction(function () use ($validated) {
            $user = User::create([
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
                'password' => Hash::make($validated['password']),
            ]);

            Profile::create([
                'id' => $user->id,
                'full_name' => trim($validated['full_name']),
                'role' => UserRole::Validator,
                'is_active' => true,
            ]);
        });

        return back()->with('success', 'Akun Validator baru berhasil ditambahkan.');
    }

    public function toggleStatus(Profile $profile): RedirectResponse
    {
        if ($profile->role !== UserRole::Validator) {
            abort(403, 'Hanya akun Validator yang dapat diubah statusnya di halaman ini.');
        }

        $profile->update([
            'is_active' => ! $profile->is_active,
        ]);

        $label = $profile->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun Validator {$profile->full_name} berhasil {$label}.");
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/ValidatorManagementController.php`**
- **Fungsi & Tujuan:** Mengelola daftar akun Validator, pembuatan akun baru (dengan username dan email opsional), serta pengubahan status aktif/nonaktif.
- **Penjelasan Kode:**
  - `index()`: Mengambil seluruh `Profile` dengan `role === UserRole::Validator` beserta data `username` dan `email` dari relasi `user`, diurutkan dari terbaru (`orderByDesc('created_at')`).
  - `store(Request $request)`: Menormalkan `username` dan `email` menjadi huruf kecil, memvalidasi format `username` (`^[a-z0-9._-]+$`) serta keunikan di tabel `users`, membuat `User` dan `Profile` dengan `role = UserRole::Validator` dan `is_active = true`.
  - `toggleStatus(Profile $profile)`: Menjaga batas keamanan dengan `abort(403, ...)` apabila target `Profile` bukan Validator, lalu membalik nilai boolean `is_active`.
- **Breakdown Query & Transaksi:**
  - `index()`: `Profile::with('user:id,username,email')->where('role', UserRole::Validator)->orderByDesc('created_at')->get()` menggunakan proyeksi kolom terbatas pada relasi `user`.
  - `store()`: Membungkus `User::create()` dan `Profile::create(['id' => $user->id, ...])` di dalam `DB::transaction()` sehingga tidak pernah ada akun `users` tanpa `profiles` yang sesuai.
  - `toggleStatus()`: Melakukan pembaruan baris tunggal `UPDATE profiles SET is_active = ? WHERE id = ?`.

#### 2. `resources/js/Pages/Admin/Validators.jsx` `[BARU]`

Buat berkas `resources/js/Pages/Admin/Validators.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { UserPlus, CheckCircle2, XCircle, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

export default function Validators({ validators }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        full_name: '',
        username: '',
        email: '',
        password: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/admin/validators', {
            onSuccess: () => reset(),
        });
    };

    return (
        <AppLayout>
            <Head title="Manajemen Akun Validator" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Manajemen Akun Validator
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Buat akun Validator menggunakan username agar penutur atau ahli bahasa dapat langsung masuk tanpa perlu email khusus.
                    </p>
                </div>

                <form
                    onSubmit={handleSubmit}
                    className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 sm:p-6 space-y-4"
                >
                    <h2 className="font-display text-lg font-bold text-ink flex items-center gap-2">
                        <UserPlus className="w-5 h-5 text-brand" aria-hidden="true" />
                        <span>Tambah Akun Validator</span>
                    </h2>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label htmlFor="val_name" className="block text-sm font-semibold text-ink mb-1">
                                Nama Lengkap
                            </label>
                            <input
                                id="val_name"
                                type="text"
                                value={data.full_name}
                                onChange={(e) => setData('full_name', e.target.value)}
                                placeholder="Nama penutur / ahli"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                                required
                            />
                            {errors.full_name && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.full_name}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="val_username" className="block text-sm font-semibold text-ink mb-1">
                                Username (huruf kecil, angka, titik, atau garis bawah)
                            </label>
                            <input
                                id="val_username"
                                type="text"
                                value={data.username}
                                onChange={(e) => setData('username', e.target.value)}
                                placeholder="validator_pasan"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                                required
                            />
                            {errors.username && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.username}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="val_email" className="block text-sm font-semibold text-ink mb-1">
                                Email (opsional)
                            </label>
                            <input
                                id="val_email"
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="Boleh dikosongkan"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                            />
                            {errors.email && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.email}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="val_pass" className="block text-sm font-semibold text-ink mb-1">
                                Password Awal
                            </label>
                            <input
                                id="val_pass"
                                type="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                placeholder="Minimal 8 karakter"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                                required
                            />
                            {errors.password && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.password}</span>
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <TactileButton type="submit" variant="brand" disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Buat Akun Validator'}
                        </TactileButton>
                    </div>
                </form>

                {validators.length === 0 ? (
                    <EmptyState
                        title="Belum ada akun Validator"
                        description="Tambahkan minimal satu Validator untuk memeriksa materi Bahasa Pasan."
                    />
                ) : (
                    <div className="bg-surface border border-border-subtle rounded-[16px] divide-y divide-border-subtle">
                        {validators.map((validator) => (
                            <div
                                key={validator.id}
                                className="p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                            >
                                <div>
                                    <p className="font-semibold text-ink">{validator.full_name}</p>
                                    <p className="text-sm text-ink-soft">
                                        {validator.username ? `@${validator.username}` : '-'}
                                        {validator.email ? ` | ${validator.email}` : ''}
                                    </p>
                                </div>

                                <div className="flex items-center gap-3">
                                    <span
                                        className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[8px] border text-xs font-semibold ${
                                            validator.is_active
                                                ? 'bg-success-tint text-success border-success'
                                                : 'bg-brand-tint text-brand border-brand'
                                        }`}
                                    >
                                        {validator.is_active ? (
                                            <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                        ) : (
                                            <XCircle className="w-3.5 h-3.5" aria-hidden="true" />
                                        )}
                                        <span>{validator.is_active ? 'Aktif' : 'Nonaktif'}</span>
                                    </span>

                                    <TactileButton
                                        variant="neutral"
                                        onClick={() => router.patch(`/admin/validators/${validator.id}/toggle-status`)}
                                        className="min-h-11 px-3.5 text-xs"
                                    >
                                        {validator.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                    </TactileButton>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Validators.jsx`**
- **Fungsi & Tujuan:** Antarmuka React untuk halaman Manajemen Akun Validator (`/admin/validators`), menyediakan formulir pembuatan akun Validator baru serta daftar akun lengkap dengan lencana status dan tombol toggle aktif/nonaktif.
- **Penjelasan Kode:**
  - Memakai `useForm` dengan field `full_name`, `username`, `email` (opsional, tanpa `required`), dan `password`, lalu mengirim `POST /admin/validators` dan memanggil `reset()` pada `onSuccess`.
  - Daftar akun menampilkan lencana status yang menggabungkan warna dan ikon (`CheckCircle2` `Aktif` atau `XCircle` `Nonaktif`) serta tombol `TactileButton` (`min-h-11`) untuk memicu `PATCH /admin/validators/{id}/toggle-status`.
- **Breakdown Query & Skema/Transaksi:** Komponen Inertia murni; membaca props `validators` dari `ValidatorManagementController::index()`.

---

## Task 8.4: Pembaruan Rute `/admin/*` & `AdminContentManagementTest`

### Tujuan dan Konsep

Setelah seluruh fitur Kuis Bagian, Kamus Admin, dan Manajemen Validator selesai ditulis, kita melengkapi grup rute `admin.*` di `routes/web.php` serta menulis rangkaian pengujian fitur otomatis `tests/Feature/AdminContentManagementTest.php` untuk membuktikan bahwa penguncian status, auto-versioning, validasi 4 jenis soal, batas 15–20 soal kuis, impor *snapshot* soal pelajaran, re-indexing bagian/pelajaran, dan RBAC berjalan sesuai spesifikasi.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` `[UBAH]`
- `tests/Feature/AdminContentManagementTest.php` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `routes/web.php` `[UBAH]`

Perbarui `routes/web.php` dengan menambahkan import `AdminDictionaryController`, `AdminQuizController`, dan `ValidatorManagementController` di bagian atas file:

```php
<?php

use App\Http\Controllers\Admin\DashboardController;
// + TAMBAHKAN impor controller Kuis, Kamus, dan Validator Admin
use App\Http\Controllers\Admin\DictionaryController as AdminDictionaryController;
use App\Http\Controllers\Admin\LessonBuilderController;
use App\Http\Controllers\Admin\QuizController as AdminQuizController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\ValidatorManagementController;
use App\Http\Controllers\Auth\LoginController;
```

**Penjelasan Kode — `routes/web.php` (Impor Controller Admin Increment 3B)**
- **Fungsi & Tujuan:** Menambahkan impor controller Kuis, Kamus, dan Manajemen Validator Admin ke `routes/web.php` tanpa bentrok nama dengan controller Pelajar.
- **Penjelasan Kode:** Menggunakan alias `AdminDictionaryController` dan `AdminQuizController` agar dapat berdampingan dengan `Learner\DictionaryController` dan `Learner\QuizController`.
- **Breakdown Query & Skema/Transaksi:** Deklarasi namespace PHP saja; tidak ada operasi database.

Selanjutnya, cari grup rute `admin.*` pada `routes/web.php` dan tambahkan rute Kuis Bagian (termasuk impor soal), Manajemen Validator, dan Kamus Admin tepat di dalam blok `Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(...)` setelah rute `lessons.publish`:

```php
    Route::post('/lessons/{lesson}/cancel-review', [LessonBuilderController::class, 'cancelReview'])->name('lessons.cancel-review');
    Route::post('/lessons/{lesson}/publish', [LessonBuilderController::class, 'publish'])->name('lessons.publish');

    // + TAMBAHKAN rute Kuis Bagian (termasuk import), Validator, dan Kamus Admin
    Route::get('/quizzes', [AdminQuizController::class, 'index'])->name('quizzes.index');
    Route::post('/quizzes/{quiz}/questions/import', [AdminQuizController::class, 'importQuestions'])->name('quizzes.questions.import');
    Route::post('/quizzes/{quiz}/questions', [AdminQuizController::class, 'storeQuestion'])->name('quizzes.questions.store');
    Route::put('/quiz-questions/{question}', [AdminQuizController::class, 'updateQuestion'])->name('quiz-questions.update');
    Route::delete('/quiz-questions/{question}', [AdminQuizController::class, 'destroyQuestion'])->name('quiz-questions.destroy');
    Route::post('/quizzes/{quiz}/submit-review', [AdminQuizController::class, 'submitReview'])->name('quizzes.submit-review');
    Route::post('/quizzes/{quiz}/cancel-review', [AdminQuizController::class, 'cancelReview'])->name('quizzes.cancel-review');
    Route::post('/quizzes/{quiz}/publish', [AdminQuizController::class, 'publish'])->name('quizzes.publish');

    Route::get('/validators', [ValidatorManagementController::class, 'index'])->name('validators.index');
    Route::post('/validators', [ValidatorManagementController::class, 'store'])->name('validators.store');
    Route::patch('/validators/{profile}/toggle-status', [ValidatorManagementController::class, 'toggleStatus'])->name('validators.toggle');

    Route::get('/kamus', [AdminDictionaryController::class, 'index'])->name('dictionary.index');
    Route::post('/kamus', [AdminDictionaryController::class, 'store'])->name('dictionary.store');
    Route::put('/kamus/{vocabulary}', [AdminDictionaryController::class, 'update'])->name('dictionary.update');
    Route::delete('/kamus/{vocabulary}', [AdminDictionaryController::class, 'destroy'])->name('dictionary.destroy');
    Route::post('/kamus/{vocabulary}/submit-review', [AdminDictionaryController::class, 'submitReview'])->name('dictionary.submit-review');
    Route::post('/kamus/{vocabulary}/cancel-review', [AdminDictionaryController::class, 'cancelReview'])->name('dictionary.cancel-review');
});
```

**Penjelasan Kode — `routes/web.php` (Penambahan Rute Kuis, Kamus, & Validator Admin)**
- **Fungsi & Tujuan:** Melengkapi grup rute `admin.*` agar seluruh halaman dan aksi Admin (Kuis Bagian, Kamus Mandiri, dan Manajemen Akun Validator) aktif dan terlindungi middleware `['auth', 'role:admin']`.
- **Penjelasan Kode:**
  - Alias `AdminDictionaryController` dan `AdminQuizController` mencegah tabrakan nama kelas dengan controller milik Pelajar (`Learner\DictionaryController` dan `Learner\QuizController`).
  - Rute `POST /quizzes/{quiz}/questions/import` ditempatkan sebelum `POST /quizzes/{quiz}/questions` agar segmen statis `/import` tidak tertukar.
  - Seluruh 17 rute tambahan tetap terikat di dalam grup `admin.*` dengan *route model binding* `{quiz}`, `{question}`, `{profile}`, dan `{vocabulary}`.
- **Breakdown Query & Transaksi:** Definisi rute HTTP saja; middleware `EnsureUserHasRole` (`role:admin`) dan resolusi model dari database berjalan di kernel Laravel sebelum controller dieksekusi.

#### 2. `tests/Feature/AdminContentManagementTest.php` `[BARU]`

Buat berkas `tests/Feature/AdminContentManagementTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\Profile;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use App\Services\ScoringService;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can build lesson activities, reorder them, manage validators, and version published edits', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Materi 1',
    ])->assertRedirect();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Latihan 1',
    ])->assertRedirect();

    $activities = LessonActivity::where('lesson_id', $lesson->id)->orderBy('order_number')->get();
    expect($activities)->toHaveCount(2);

    $this->patch("/admin/lessons/{$lesson->id}/activities/reorder", [
        'ordered_ids' => [$activities[1]->id, $activities[0]->id],
    ])->assertRedirect();

    expect($activities[1]->fresh()->order_number)->toBe(1);
    expect($activities[0]->fresh()->order_number)->toBe(2);

    $this->post("/admin/activities/{$activities[1]->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Apa arti kata uji?',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect();

    $lesson->update(['status' => ContentStatus::Published]);

    $this->put("/admin/lessons/{$lesson->id}", [
        'title' => 'Judul Revisi',
        'description' => 'Deskripsi baru',
        'objective' => 'Tujuan baru',
    ])->assertRedirect();

    $lesson->refresh();
    expect($lesson->content_version)->toBe(2);
    expect($lesson->status)->toBe(ContentStatus::Draft);

    $this->post('/admin/validators', [
        'full_name' => 'Validator Baru',
        'username' => 'validator_baru',
        'password' => 'password123',
    ])->assertRedirect();

    $newValidator = Profile::where('full_name', 'Validator Baru')->firstOrFail();
    expect($newValidator->role)->toBe(UserRole::Validator);
    expect($newValidator->user->username)->toBe('validator_baru');
    expect($newValidator->user->email)->toBeNull();
    expect($newValidator->is_active)->toBeTrue();

    $this->patch("/admin/validators/{$newValidator->id}/toggle-status")->assertRedirect();
    expect($newValidator->fresh()->is_active)->toBeFalse();
});

test('admin cannot submit unit quiz for review unless it has 15 to 20 questions mapped to unit lessons', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $unit = Unit::where('order_number', 1)->firstOrFail();
    $quiz = UnitQuiz::where('unit_id', $unit->id)->firstOrFail();
    $lesson = Lesson::where('unit_id', $unit->id)->firstOrFail();

    for ($i = 1; $i <= 14; $i++) {
        $this->post("/admin/quizzes/{$quiz->id}/questions", [
            'primary_lesson_id' => $lesson->id,
            'question_type' => QuestionType::MultipleChoice->value,
            'question_text' => "Soal {$i}",
            'question_data' => ['options' => [['id' => 'A', 'label' => 'A'], ['id' => 'B', 'label' => 'B']]],
            'answer_key' => ['correct_option' => 'A'],
            'points' => 10,
        ])->assertRedirect();
    }

    $this->post("/admin/quizzes/{$quiz->id}/submit-review")
        ->assertSessionHasErrors('questions');

    $this->post("/admin/quizzes/{$quiz->id}/questions", [
        'primary_lesson_id' => $lesson->id,
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Soal 15',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'A'], ['id' => 'B', 'label' => 'B']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect();

    $this->post("/admin/quizzes/{$quiz->id}/submit-review")
        ->assertSessionHasNoErrors();

    expect($quiz->fresh()->status)->toBe(ContentStatus::PendingReview);
});

test('admin can save complete material activity with vocabularies and examples', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Materi Awal',
    ])->assertRedirect();

    $materialActivity = LessonActivity::where('lesson_id', $lesson->id)->firstOrFail();

    $this->put("/admin/activities/{$materialActivity->id}/material", [
        'title' => 'Sapaan Pagi Pasan',
        'instruction' => 'Bacalah kosakata dan contoh berikut.',
        'estimated_duration' => 90,
        'content' => 'Materi pengenalan sapaan pagi.',
        'explanation' => 'Digunakan pada situasi formal maupun santai.',
        'vocabularies' => [
            [
                'pasan_word' => 'Tabea',
                'indonesian_meaning' => 'Salam hormat',
                'category' => 'Sapaan',
                'source_note' => 'Tuturan umum',
            ],
        ],
        'examples' => [
            [
                'pasan_text' => 'Tabea tuama',
                'indonesian_translation' => 'Salam hormat bapak',
            ],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $materialActivity->refresh()->load('material.vocabularies', 'material.examples');
    expect($materialActivity->title)->toBe('Sapaan Pagi Pasan');
    expect($materialActivity->instruction)->toBe('Bacalah kosakata dan contoh berikut.');
    expect($materialActivity->material->estimated_duration)->toBe(90);
    expect($materialActivity->material->vocabularies)->toHaveCount(1);
    expect($materialActivity->material->vocabularies->first()->source_note)->toBe('Tuturan umum');
    expect($materialActivity->material->examples)->toHaveCount(1);
});

test('admin can create all 4 structured question types and scoring service grades each accurately', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Latihan 4 Tipe',
    ])->assertRedirect();

    $exercise = LessonActivity::where('lesson_id', $lesson->id)
        ->where('activity_type', ActivityType::Exercise)
        ->firstOrFail();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Apa arti kata Pasan A?',
        'question_data' => [
            'options' => [
                ['id' => 'A', 'label' => 'Pagi'],
                ['id' => 'B', 'label' => 'Malam'],
            ],
        ],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => "Susun kalimat 'saya juga'",
        'question_data' => [
            'words' => [
                ['id' => 'W1', 'text' => 'ren'],
                ['id' => 'W2', 'text' => "ya'"],
                ['id' => 'W3', 'text' => 'kumu'],
            ],
        ],
        'answer_key' => ['correct_order' => ['W2', 'W1']],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::Matching->value,
        'question_text' => 'Cocokkan pasangan kata berikut',
        'question_data' => [
            'left_items' => [
                ['id' => 'L1', 'text' => 'Kiri 1'],
                ['id' => 'L2', 'text' => 'Kiri 2'],
            ],
            'right_items' => [
                ['id' => 'R1', 'text' => 'Kanan 1'],
                ['id' => 'R2', 'text' => 'Kanan 2'],
            ],
        ],
        'answer_key' => ['pairs' => ['L1' => 'R2', 'L2' => 'R1']],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::FillBlank->value,
        'question_text' => 'Lengkapi kalimat rumpang',
        'question_data' => [
            'template' => '___ kabar hari ini?',
            'choices' => [
                ['id' => 'A', 'label' => 'Apa'],
                ['id' => 'B', 'label' => 'Siapa'],
            ],
        ],
        'answer_key' => ['correct_choice' => 'A'],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $questions = LessonQuestion::where('activity_id', $exercise->id)->orderBy('order_number')->get();
    expect($questions)->toHaveCount(4);

    $scoring = app(ScoringService::class);
    expect($scoring->gradeQuestion($questions[0], ['selected_option' => 'A'])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[1], ['ordered_words' => ['W2', 'W1']])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[1], ['ordered_words' => ['W1', 'W2']])['earned_points'])->toBe(0.0);
    expect($scoring->gradeQuestion($questions[2], ['pairs' => ['L1' => 'R2', 'L2' => 'R1']])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[2], ['pairs' => ['L1' => 'R2', 'L2' => 'R2']])['earned_points'])->toBe(5.0);
    expect($scoring->gradeQuestion($questions[3], ['selected_choice' => 'A'])['is_correct'])->toBeTrue();
});

test('admin rejects malformed question payloads and mismatched activity actions', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Aktivitas Materi',
    ])->assertRedirect();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Aktivitas Latihan',
    ])->assertRedirect();

    $material = LessonActivity::where('lesson_id', $lesson->id)->where('activity_type', ActivityType::Material)->firstOrFail();
    $exercise = LessonActivity::where('lesson_id', $lesson->id)->where('activity_type', ActivityType::Exercise)->firstOrFail();

    // Wrong activity type guards
    $this->post("/admin/activities/{$material->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Tidak boleh di materi',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertSessionHasErrors('activity');

    $this->put("/admin/activities/{$exercise->id}/material", [
        'content' => 'Tidak boleh di latihan',
    ])->assertSessionHasErrors('activity');

    // Multiple choice with unknown correct_option
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Kunci tidak valid',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'Z'],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_option');

    // Matching with duplicate right target
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::Matching->value,
        'question_text' => 'Pasangan duplikat',
        'question_data' => [
            'left_items' => [['id' => 'L1', 'text' => 'Satu'], ['id' => 'L2', 'text' => 'Dua']],
            'right_items' => [['id' => 'R1', 'text' => 'One'], ['id' => 'R2', 'text' => 'Two']],
        ],
        'answer_key' => ['pairs' => ['L1' => 'R1', 'L2' => 'R1']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.pairs');

    // Fill blank missing ___ placeholder
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::FillBlank->value,
        'question_text' => 'Tanpa rumpang',
        'question_data' => [
            'template' => 'Kalimat tanpa garis bawah',
            'choices' => [['id' => 'A', 'label' => 'Apa'], ['id' => 'B', 'label' => 'Siapa']],
        ],
        'answer_key' => ['correct_choice' => 'A'],
        'points' => 10,
    ])->assertSessionHasErrors('question_data.template');

    // Word order referencing unknown word ID
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => 'Urutan ID tidak valid',
        'question_data' => [
            'words' => [['id' => 'W1', 'text' => 'Satu'], ['id' => 'W2', 'text' => 'Dua']],
        ],
        'answer_key' => ['correct_order' => ['W1', 'W9']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_order');

    // Word order duplicate word ID in correct_order
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => 'Urutan duplikat',
        'question_data' => [
            'words' => [['id' => 'W1', 'text' => 'Satu'], ['id' => 'W2', 'text' => 'Dua']],
        ],
        'answer_key' => ['correct_order' => ['W1', 'W1']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_order');
});

test('admin can create additional unit beyond 5 and view units with quiz question counts', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $this->post('/admin/units', [
        'title' => 'Kegiatan di Pasar',
        'description' => 'Kosakata jual beli sehari-hari.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $unit6 = Unit::where('order_number', 6)->firstOrFail();
    expect($unit6->title)->toBe('Kegiatan di Pasar');
    expect($unit6->status)->toBe(ContentStatus::Published);
    expect($unit6->quiz)->not->toBeNull();
    expect($unit6->quiz->status)->toBe(ContentStatus::Draft);
    expect((float) $unit6->quiz->passing_score)->toBe(75.0);

    $this->get('/admin/units')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Units')
        ->has('units', 6)
        ->where('units.5.title', 'Kegiatan di Pasar')
        ->where('units.5.quiz.questions_count', 0)
    );
});

test('admin can delete unit and lesson safely, reindexing remaining order numbers and blocking pending review', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $unit2 = Unit::where('order_number', 2)->firstOrFail();
    $lesson2 = Lesson::where('unit_id', $unit2->id)->where('order_number', 2)->firstOrFail();

    // Cannot delete pending_review lesson or unit containing one
    $lesson2->update(['status' => ContentStatus::PendingReview]);

    $this->delete("/admin/lessons/{$lesson2->id}")
        ->assertSessionHasErrors('lesson');
    $this->delete("/admin/units/{$unit2->id}")
        ->assertSessionHasErrors('unit');

    // Revert lesson to draft, delete lesson 2, verify remaining lessons reindex 1..4
    $lesson2->update(['status' => ContentStatus::Draft]);
    $this->delete("/admin/lessons/{$lesson2->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Lesson::where('unit_id', $unit2->id)->orderBy('order_number')->pluck('order_number')->all())
        ->toBe([1, 2, 3, 4]);

    // Delete Unit 2, verify remaining units reindex 1..4
    $this->delete("/admin/units/{$unit2->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Unit::find($unit2->id))->toBeNull();
    expect(Unit::orderBy('order_number')->pluck('order_number')->all())->toBe([1, 2, 3, 4]);
});

test('admin can update unit title and description, rejects empty title, and blocks non-admin', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $unit1 = Unit::where('order_number', 1)->firstOrFail();

    $this->actingAs($validator)
        ->put("/admin/units/{$unit1->id}", ['title' => 'Tidak Boleh'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->put("/admin/units/{$unit1->id}", ['title' => '   '])
        ->assertSessionHasErrors('title');

    $this->put("/admin/units/{$unit1->id}", [
        'title' => 'Sapaan Dasar Ratahan',
        'description' => 'Deskripsi baru bagian 1.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $unit1->refresh();
    expect($unit1->title)->toBe('Sapaan Dasar Ratahan');
    expect($unit1->description)->toBe('Deskripsi baru bagian 1.');

    $this->get('/admin/units')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Units')
        ->where('units.0.title', 'Sapaan Dasar Ratahan')
    );
});

test('admin can import lesson questions as independent quiz snapshots across statuses with guards', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $unit2 = Unit::where('order_number', 2)->firstOrFail();
    $quiz1 = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();

    $lessonDraft = Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail();
    $lessonPublished = Lesson::where('unit_id', $unit1->id)->where('order_number', 2)->firstOrFail();
    $lessonPublished->update(['status' => ContentStatus::Published]);

    $otherUnitLesson = Lesson::where('unit_id', $unit2->id)->where('order_number', 1)->firstOrFail();

    $actDraft = $lessonDraft->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Draf',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $qMc = $actDraft->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Soal PG Draf',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'explanation' => 'Penjelasan PG',
        'points' => 10,
        'order_number' => 1,
    ]);
    $qMc->answerKey()->create(['answer_key' => ['correct_option' => 'B']]);

    $actPublished = $lessonPublished->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Terbit',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $qWordOrder = $actPublished->questions()->create([
        'question_type' => QuestionType::WordOrder,
        'question_text' => 'Soal Susun Kata Terbit',
        'question_data' => ['words' => [['id' => 'W1', 'text' => 'ren'], ['id' => 'W2', 'text' => "ya'"], ['id' => 'W3', 'text' => 'se']]],
        'explanation' => 'Penjelasan Susun Kata',
        'points' => 15,
        'order_number' => 1,
    ]);
    $qWordOrder->answerKey()->create(['answer_key' => ['correct_order' => ['W2', 'W1']]]);

    $actOther = $otherUnitLesson->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Bagian 2',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $qOtherUnit = $actOther->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Soal Bagian Lain',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'X'], ['id' => 'B', 'label' => 'Y']]],
        'points' => 10,
        'order_number' => 1,
    ]);
    $qOtherUnit->answerKey()->create(['answer_key' => ['correct_option' => 'A']]);

    // Validator is forbidden (403)
    $this->actingAs($validator)
        ->post("/admin/quizzes/{$quiz1->id}/questions/import", [
            'lesson_question_ids' => [$qMc->id],
        ])
        ->assertForbidden();

    // Admin sees lesson_question_bank on /admin/quizzes
    $this->actingAs($admin)
        ->get("/admin/quizzes?unit_id={$unit1->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Quizzes')
            ->has('lesson_question_bank', 5)
            ->where('lesson_question_bank.0.status', 'draft')
            ->where('lesson_question_bank.0.questions.0.id', $qMc->id)
            ->where('lesson_question_bank.1.status', 'published')
            ->where('lesson_question_bank.1.questions.0.id', $qWordOrder->id)
        );

    // Import across draft & published lessons
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qMc->id, $qWordOrder->id],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $imported = QuizQuestion::with('answerKey')->where('quiz_id', $quiz1->id)->orderBy('order_number')->get();
    expect($imported)->toHaveCount(2);
    expect($imported[0]->primary_lesson_id)->toBe($lessonDraft->id);
    expect($imported[0]->question_text)->toBe('Soal PG Draf');
    expect($imported[0]->answerKey->answer_key)->toBe(['correct_option' => 'B']);
    expect($imported[1]->primary_lesson_id)->toBe($lessonPublished->id);
    expect($imported[1]->question_type)->toBe(QuestionType::WordOrder);
    expect($imported[1]->answerKey->answer_key)->toBe(['correct_order' => ['W2', 'W1']]);

    // Snapshot independence: modifying source question does not mutate quiz copy
    $qMc->update(['question_text' => 'Soal PG Draf Diubah']);
    $qMc->answerKey->update(['answer_key' => ['correct_option' => 'A']]);
    expect($imported[0]->fresh()->question_text)->toBe('Soal PG Draf');
    expect($imported[0]->answerKey->fresh()->answer_key)->toBe(['correct_option' => 'B']);

    // Duplicate copy of same question is allowed
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qWordOrder->id],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(QuizQuestion::where('quiz_id', $quiz1->id)->count())->toBe(3);

    // Reject cross-unit question
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qOtherUnit->id],
    ])->assertSessionHasErrors('lesson_question_ids');

    // Reject overflow > 20 questions
    $overflowIds = array_fill(0, 18, $qWordOrder->id);
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => $overflowIds,
    ])->assertSessionHasErrors('questions');

    // Reject import when quiz is pending_review
    $quiz1->update(['status' => ContentStatus::PendingReview]);
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qWordOrder->id],
    ])->assertSessionHasErrors('status');

    // Bump version and revert to draft when importing into published quiz
    $quiz1->update(['status' => ContentStatus::Published, 'content_version' => 1]);
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qWordOrder->id],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $quiz1->refresh();
    expect($quiz1->content_version)->toBe(2);
    expect($quiz1->status)->toBe(ContentStatus::Draft);
});
```

**Penjelasan Kode — `tests/Feature/AdminContentManagementTest.php`**
- **Fungsi & Tujuan:** Rangkaian tes fitur Pest end-to-end untuk memverifikasi seluruh kontrak perilaku Panel Admin: penyusunan aktivitas, auto-versioning, validasi 4 jenis soal, batas 15–20 soal kuis, impor *snapshot* soal pelajaran lintas status, penghapusan & *re-indexing* bagian/pelajaran, manajemen akun Validator, serta RBAC server.
- **Penjelasan Kode:**
  - **Test 1 (`admin can build lesson activities, reorder them, manage validators, and version published edits`):** Memverifikasi tambah & reorder aktivitas, tambah soal PG, kenaikan `content_version` ke `2` saat menyunting pelajaran `Published`, pembuatan Validator tanpa email, dan toggle `is_active`.
  - **Test 2 (`admin cannot submit unit quiz for review unless it has 15 to 20 questions mapped to unit lessons`):** Menguji penolakan pada 14 soal (`errors('questions')`) dan keberhasilan pengajuan setelah soal ke-15 ditambahkan.
  - **Test 3 (`admin can save complete material activity with vocabularies and examples`):** Memverifikasi penyimpanan penuh materi, durasi, kosakata beserta `source_note`, dan contoh kalimat.
  - **Test 4 (`admin can create all 4 structured question types and scoring service grades each accurately`):** Menguji pembuatan 4 tipe soal serta akurasi penilaian di `ScoringService::gradeQuestion()` (termasuk skor parsial `5.0` pada `Matching`).
  - **Test 5 (`admin rejects malformed question payloads and mismatched activity actions`):** Menguji seluruh guard negatif (`activity`, `correct_option`, duplikat `pairs`, missing `___`, dan `correct_order`).
  - **Test 6 (`admin can create additional unit beyond 5 and view units with quiz question counts`):** Memverifikasi penambahan Bagian 6 beserta pembuatan `UnitQuiz` otomatis dan tampilan props Inertia `Admin/Units`.
  - **Test 7 (`admin can delete unit and lesson safely, reindexing remaining order numbers and blocking pending review`):** Menguji pemblokiran hapus saat `PendingReview` dan *re-indexing* `[1, 2, 3, 4]` pascahapus.
  - **Test 8 (`admin can update unit title and description, rejects empty title, and blocks non-admin`):** Menguji penolakan Validator `403`, validasi judul kosong, dan pembaruan Bagian 1.
  - **Test 9 (`admin can import lesson questions as independent quiz snapshots across statuses with guards`):** Menguji RBAC `403` untuk Validator, tampilan `lesson_question_bank` di `Admin/Quizzes`, impor lintas status `draft`/`published`, independensi *snapshot* saat soal sumber diubah, penolakan lintas unit & overflow `> 20`, penguncian `pending_review`, dan auto-versioning kuis `published`.
- **Breakdown Query & Transaksi:**
  - Setiap test case memakai `$this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class])` pada database SQLite `:memory:` terisolasi, lalu mengecek state aktual melalui `fresh()`, `refresh()`, `firstOrFail()`, dan `assertInertia(...)`.

---

### Checkpoint Verifikasi Akhir Modul 08

1. Jalankan pengujian fitur Panel Admin dan kompilasi aset frontend Vite:

```powershell
php artisan test --filter=AdminContentManagementTest
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi CLI Modul 08**
- **Fungsi & Tujuan:** Memverifikasi seluruh skenario backend & Inertia Panel Admin lulus 100% dan seluruh halaman React (`Quizzes.jsx`, `Dictionary.jsx`, `Validators.jsx`) terkompilasi tanpa kesalahan.
- **Penjelasan Kode:** `php artisan test --filter=AdminContentManagementTest` menjalankan seluruh 9 test case di `AdminContentManagementTest`, dan `npm run build` membangun bundel produksi di `public/build/`.
- **Breakdown Query & Skema/Transaksi:** `php artisan test` menjalankan migrasi dan seeder pada database memori sementara secara terisolasi tanpa memengaruhi database MySQL lokal.

2. Verifikasi langsung di browser (dalam kondisi login sebagai Admin):
   - Buka **`/admin/quizzes`**: pilih Bagian dari dropdown, coba fitur **Ambil dari Soal Pelajaran** maupun **Tambah Soal Manual**, dan pastikan indikator kuota `15 sampai 20 soal` serta `primary_lesson_id` muncul rapi.
   - Buka **`/admin/kamus`**: tambah satu entri kamus baru, cari kata menggunakan kolom pencarian, dan coba ajukan validasi maupun batalkan pengajuan.
   - Buka **`/admin/validators`**: buat akun Validator baru berbasis username, lalu klik tombol **Nonaktifkan / Aktifkan** untuk memastikan toggle status berjalan tanpa error.

---

[Sebelumnya: Modul 07](./07-inc3a-panel-admin-kurikulum-dan-lesson-builder.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 09](./09-inc3c-panel-validator-dan-mode-pratinjau.md)
