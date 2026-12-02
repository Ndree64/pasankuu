[Sebelumnya: Modul 08](./08-panel-admin-kurikulum-dan-validator.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 10](./10-konsolidasi-pengujian-dan-deployment.md)

# Modul 09: Panel Validator dan Mode Pratinjau Stateless

Pada modul ini, kita membangun seluruh ruang kerja peran **Validator** beserta **Mode Pratinjau (`/preview`)** yang dapat diakses oleh Admin dan Validator. Validator bertugas memeriksa paket pelajaran maupun kuis bagian yang diajukan Admin (`pending_review`), menelaah materi, kosakata, contoh kalimat, soal, dan kunci jawaban, lalu memberikan keputusan menyetujui (`approved`) atau meminta revisi (`changes_requested`) dengan catatan wajib. Sementara itu, Mode Pratinjau memungkinkan Admin dan Validator menyimulasikan alur belajar dan evaluasi skor secara *stateless* tanpa menyentuh tabel progres, percobaan, remedial, maupun XP Pelajar.

---

## Task 9.1: Membangun Antrean Tinjauan dan Riwayat Validasi

### Tujuan dan Konsep

Saat Admin mengajukan pelajaran atau kuis bagian untuk ditinjau, `ContentValidationService::submitForReview` membuat baris baru pada tabel `content_reviews` dengan status `pending`. Halaman **Antrean Validasi (`ReviewQueue`)** menjadi pintu masuk utama Validator (`/validator`) yang menampilkan ringkasan jumlah tinjauan per status (`pending`, `approved`, `changes_requested`, dan total), filter tab interaktif, serta daftar paket konten yang dapat langsung diperiksa.

Selain antrean aktif, Validator juga membutuhkan jejak audit keputusan yang sudah selesai diproses. Halaman **Riwayat Validasi (`ReviewHistory`)** di `/validator/riwayat` menampilkan seluruh catatan tinjauan selain status `pending`, diurutkan dari keputusan terbaru (`reviewed_at DESC`), lengkap dengan nama peninjau, versi konten, status akhir, dan isi catatan validasi (`review_note`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Validator/ReviewQueueController.php` (baru)
- `resources/js/Pages/Validator/ReviewQueue.jsx` (baru)
- `app/Http/Controllers/Validator/ReviewHistoryController.php` (baru)
- `resources/js/Pages/Validator/ReviewHistory.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Validator/ReviewQueueController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\ContentReview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewQueueController extends Controller
{
    public function index(Request $request): Response
    {
        $statusFilter = $request->query('status', 'pending');

        $counts = [
            'pending' => ContentReview::where('status', ReviewStatus::Pending)->count(),
            'approved' => ContentReview::where('status', ReviewStatus::Approved)->count(),
            'changes_requested' => ContentReview::where('status', ReviewStatus::ChangesRequested)->count(),
            'total' => ContentReview::count(),
        ];

        $query = ContentReview::with([
            'lesson.unit:id,title,order_number',
            'quiz.unit:id,title,order_number',
            'submitter:id,full_name',
        ])->orderByDesc('submitted_at');

        if (in_array($statusFilter, ['pending', 'approved', 'changes_requested'], true)) {
            $query->where('status', $statusFilter);
        }

        $reviews = $query->get()->map(function (ContentReview $review) {
            $isLesson = $review->lesson_id !== null;
            $target = $isLesson ? $review->lesson : $review->quiz;

            return [
                'id' => $review->id,
                'type' => $isLesson ? 'lesson' : 'quiz',
                'target_id' => $target?->id,
                'title' => $target?->title ?? '-',
                'unit_title' => $target?->unit?->title ?? '-',
                'unit_order' => $target?->unit?->order_number,
                'content_version' => $review->content_version,
                'status' => $review->status->value,
                'submitted_by' => $review->submitter?->full_name,
                'submitted_at' => $review->submitted_at?->toDateTimeString(),
                'review_note' => $review->review_note,
            ];
        })->values();

        return Inertia::render('Validator/ReviewQueue', [
            'counts' => $counts,
            'reviews' => $reviews,
            'active_filter' => $statusFilter,
        ]);
    }
}
```

2. Buat berkas `resources/js/Pages/Validator/ReviewQueue.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, router } from '@inertiajs/react';
import { Eye, Clock, CheckCircle2, AlertTriangle, ClipboardList } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

export default function ReviewQueue({ counts, reviews, active_filter }) {
    const tabs = [
        { key: 'pending', label: `Menunggu Tinjauan (${counts.pending})` },
        { key: 'approved', label: `Disetujui (${counts.approved})` },
        { key: 'changes_requested', label: `Perlu Revisi (${counts.changes_requested})` },
        { key: 'all', label: `Semua (${counts.total})` },
    ];

    return (
        <AppLayout>
            <Head title="Antrean Tinjauan Validator" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Antrean Validasi Konten
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Periksa ketepatan Bahasa Pasan, soal, dan kunci jawaban sebelum disetujui untuk diterbitkan Admin.
                        </p>
                    </div>
                    <TactileButton variant="accent" href="/preview">
                        <Eye className="w-4 h-4" aria-hidden="true" />
                        <span>Buka Mode Pratinjau</span>
                    </TactileButton>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-accent-tint border border-accent-border rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Menunggu</span>
                            <Clock className="w-4 h-4 text-ink" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.pending}</p>
                    </div>
                    <div className="bg-success-tint border border-success rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Disetujui</span>
                            <CheckCircle2 className="w-4 h-4 text-success" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.approved}</p>
                    </div>
                    <div className="bg-brand-tint border border-brand rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Perlu Revisi</span>
                            <AlertTriangle className="w-4 h-4 text-brand" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.changes_requested}</p>
                    </div>
                    <div className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Total</span>
                            <ClipboardList className="w-4 h-4 text-ink-soft" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.total}</p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    {tabs.map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => router.get('/validator', { status: tab.key })}
                            className={`min-h-11 px-4 rounded-[12px] text-sm font-bold border ${
                                active_filter === tab.key
                                    ? 'bg-brand text-white border-brand-lip'
                                    : 'bg-surface text-ink-soft border-border-control hover:bg-surface-soft'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {reviews.length === 0 ? (
                    <EmptyState
                        title="Tidak ada konten pada filter ini"
                        description="Belum ada pengajuan konten dari Admin untuk status yang dipilih."
                    />
                ) : (
                    <div className="space-y-3">
                        {reviews.map((item) => (
                            <div
                                key={item.id}
                                className="bg-surface border border-border-subtle rounded-[16px] p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                            >
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-xs font-bold uppercase text-ink-soft">
                                            {item.unit_title} | {item.type === 'lesson' ? 'Pelajaran' : 'Kuis Bagian'} v{item.content_version}
                                        </span>
                                        <StatusBadge status={item.status} />
                                    </div>
                                    <p className="font-display font-bold text-lg text-ink">{item.title}</p>
                                    <p className="text-xs text-ink-soft">
                                        Diajukan oleh {item.submitted_by || 'Admin'} pada {item.submitted_at}
                                    </p>
                                </div>

                                <TactileButton
                                    variant="brand"
                                    href={`/validator/reviews/${item.type}/${item.target_id}`}
                                    className="min-h-11 px-4 text-xs shrink-0"
                                >
                                    Periksa Paket
                                </TactileButton>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

3. Buat berkas `app/Http/Controllers/Validator/ReviewHistoryController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\ContentReview;
use Inertia\Inertia;
use Inertia\Response;

class ReviewHistoryController extends Controller
{
    public function index(): Response
    {
        $history = ContentReview::with([
            'lesson.unit:id,title',
            'quiz.unit:id,title',
            'reviewer:id,full_name',
        ])
            ->where('status', '!=', ReviewStatus::Pending)
            ->orderByDesc('reviewed_at')
            ->get()
            ->map(function (ContentReview $review) {
                $isLesson = $review->lesson_id !== null;
                $target = $isLesson ? $review->lesson : $review->quiz;

                return [
                    'id' => $review->id,
                    'type' => $isLesson ? 'lesson' : 'quiz',
                    'target_id' => $target?->id,
                    'title' => $target?->title ?? '-',
                    'unit_title' => $target?->unit?->title ?? '-',
                    'content_version' => $review->content_version,
                    'status' => $review->status->value,
                    'review_note' => $review->review_note,
                    'reviewer_name' => $review->reviewer?->full_name,
                    'reviewed_at' => $review->reviewed_at?->toDateTimeString(),
                ];
            })->values();

        return Inertia::render('Validator/ReviewHistory', [
            'history' => $history,
        ]);
    }
}
```

4. Buat berkas `resources/js/Pages/Validator/ReviewHistory.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import EmptyState from '../../Components/UI/EmptyState';

export default function ReviewHistory({ history }) {
    return (
        <AppLayout>
            <Head title="Riwayat Validasi" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Riwayat Keputusan Validasi
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Catatan keputusan persetujuan dan permintaan revisi yang sudah diproses.
                    </p>
                </div>

                {history.length === 0 ? (
                    <EmptyState
                        title="Belum ada riwayat validasi"
                        description="Keputusan pemeriksaan pelajaran maupun kuis akan tercatat otomatis di halaman ini."
                    />
                ) : (
                    <div className="space-y-3">
                        {history.map((item) => (
                            <div key={item.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 sm:p-5 space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-display font-bold text-base text-ink">{item.title}</span>
                                        <StatusBadge status={item.status} />
                                    </div>
                                    <span className="text-xs text-ink-soft">{item.reviewed_at}</span>
                                </div>
                                <p className="text-xs text-ink-soft">
                                    {item.unit_title} | {item.type === 'lesson' ? 'Pelajaran' : 'Kuis Bagian'} v{item.content_version} | Oleh {item.reviewer_name || 'Validator'}
                                </p>
                                {item.review_note && (
                                    <p className="text-sm text-ink bg-surface-soft border border-border-subtle p-3 rounded-[10px]">
                                        {item.review_note}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

### Bedah Kode Penting

1. **Penyatuan Target Polimorfik Ringan (`ReviewQueueController` dan `ReviewHistoryController`)**:
   - Tabel `content_reviews` memiliki kolom nullable `lesson_id` dan `quiz_id`. Kedua controller mengecek `$review->lesson_id !== null` untuk menentukan `type` (`'lesson'` atau `'quiz'`) dan memetakan `$target` secara seragam sehingga UI React tidak perlu menangani struktur data terpisah.
   - `ReviewQueueController::index()` menghitung `$counts` untuk keempat kartu statistik di atas seluruh data `ContentReview`, lalu menyaring daftar `reviews` sesuai query `?status=...` dengan nilai bawaan `'pending'`. Jika filter bernilai `'all'` atau nilai selain tiga status `ReviewStatus`, seluruh baris dikembalikan.
2. **Pemisahan Status Pending dan Riwayat**:
   - `ReviewHistoryController::index()` menyaring `where('status', '!=', ReviewStatus::Pending)` dan mengurutkan berdasarkan `reviewed_at` menurun agar hanya keputusan final (`approved` dan `changes_requested`) yang muncul di log riwayat.
3. **Aksesibilitas Kontrol dan Token Desain**:
   - Tombol tab filter pada `ReviewQueue.jsx` menggunakan `min-h-11` (minimal 44px untuk target sentuh) serta token semantik Tailwind v4 (`bg-accent-tint`, `bg-success-tint`, `bg-brand-tint`, `text-ink`, `text-ink-soft`) dan komponen `<StatusBadge />` yang menggabungkan label teks dan warna agar status tidak hanya bergantung pada warna.

### Checkpoint Verifikasi

Pastikan keempat berkas (`ReviewQueueController.php`, `ReviewQueue.jsx`, `ReviewHistoryController.php`, `ReviewHistory.jsx`) sudah tersimpan dan lolos pemeriksaan sintaks PHP:

```bash
php -l app/Http/Controllers/Validator/ReviewQueueController.php
php -l app/Http/Controllers/Validator/ReviewHistoryController.php
```

---

## Task 9.2: Membangun Halaman Detail Pemeriksaan Konten dan Keputusan Validasi

### Tujuan dan Konsep

Saat Validator menekan tombol **Periksa Paket** di halaman antrean, aplikasi membuka `/validator/reviews/{type}/{id}` dengan `type` bernilai `'lesson'` atau `'quiz'`. Berbeda dari sisi Pelajar yang dilarang keras menerima kunci jawaban, peran Validator justru **wajib** melihat materi lengkap beserta kunci jawaban dan pembahasan agar dapat memverifikasi ketepatan Bahasa Pasan sebelum disetujui.

Halaman **Detail Pemeriksaan (`ReviewDetail`)** menyajikan dua tab untuk paket pelajaran (**Materi & Kosakata** serta **Soal & Kunci Jawaban**) atau langsung daftar soal untuk paket kuis bagian dengan memanfaatkan komponen `<QuestionSummary />`. Jika status tinjauan masih `pending`, form keputusan di bagian bawah memungkinkan Validator memilih **Setujui Konten** (catatan opsional) atau **Minta Revisi** (catatan `review_note` wajib minimal 3 karakter) yang diteruskan ke `ContentValidationService::approve()` dan `ContentValidationService::requestChanges()`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Validator/ReviewDetailController.php` (baru)
- `resources/js/Pages/Validator/ReviewDetail.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Validator/ReviewDetailController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Http\Controllers\Controller;
use App\Models\ContentReview;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\UnitQuiz;
use App\Services\ContentValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewDetailController extends Controller
{
    public function __construct(private ContentValidationService $validationService)
    {
    }

    public function show(string $type, string $id): Response
    {
        if (! in_array($type, ['lesson', 'quiz'], true)) {
            abort(404);
        }

        if ($type === 'lesson') {
            $lesson = Lesson::with([
                'unit:id,title,order_number',
                'activities' => fn ($q) => $q->orderBy('order_number'),
                'activities.material.vocabularies',
                'activities.material.examples',
                'activities.questions.answerKey',
            ])->findOrFail($id);

            $review = ContentReview::where('lesson_id', $lesson->id)
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('submitted_at')
                ->firstOrFail();

            $package = [
                'id' => $lesson->id,
                'type' => 'lesson',
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'unit_title' => $lesson->unit?->title,
                'content_version' => $lesson->content_version,
                'status' => $lesson->status->value,
                'activities' => $lesson->activities->map(fn (LessonActivity $act) => [
                    'id' => $act->id,
                    'activity_type' => $act->activity_type->value,
                    'title' => $act->title,
                    'order_number' => $act->order_number,
                    'material' => $act->material ? [
                        'content' => $act->material->content,
                        'explanation' => $act->material->explanation,
                        'vocabularies' => $act->material->vocabularies->map(fn ($v) => [
                            'id' => $v->id,
                            'pasan_word' => $v->pasan_word,
                            'indonesian_meaning' => $v->indonesian_meaning,
                            'category' => $v->category,
                            'source_note' => $v->source_note,
                        ])->values(),
                        'examples' => $act->material->examples->map(fn ($ex) => [
                            'id' => $ex->id,
                            'pasan_text' => $ex->pasan_text,
                            'indonesian_translation' => $ex->indonesian_translation,
                        ])->values(),
                    ] : null,
                    'questions' => $act->questions->map(fn (LessonQuestion $q) => [
                        'id' => $q->id,
                        'question_type' => $q->question_type->value,
                        'question_text' => $q->question_text,
                        'question_data' => $q->question_data,
                        'answer_key' => $q->answerKey?->answer_key ?? [],
                        'explanation' => $q->explanation,
                        'points' => $q->points,
                    ])->values(),
                ])->values(),
            ];
        } else {
            $quiz = UnitQuiz::with([
                'unit:id,title,order_number',
                'questions' => fn ($q) => $q->orderBy('order_number'),
                'questions.primaryLesson:id,title,order_number',
                'questions.answerKey',
            ])->findOrFail($id);

            $review = ContentReview::where('quiz_id', $quiz->id)
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('submitted_at')
                ->firstOrFail();

            $package = [
                'id' => $quiz->id,
                'type' => 'quiz',
                'title' => $quiz->title,
                'description' => $quiz->description,
                'unit_title' => $quiz->unit?->title,
                'content_version' => $quiz->content_version,
                'status' => $quiz->status->value,
                'questions' => $quiz->questions->map(fn (QuizQuestion $q) => [
                    'id' => $q->id,
                    'primary_lesson_title' => $q->primaryLesson?->title,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'answer_key' => $q->answerKey?->answer_key ?? [],
                    'explanation' => $q->explanation,
                    'points' => $q->points,
                ])->values(),
            ];
        }

        return Inertia::render('Validator/ReviewDetail', [
            'review' => [
                'id' => $review->id,
                'status' => $review->status->value,
                'content_version' => $review->content_version,
                'review_note' => $review->review_note,
                'submitted_at' => $review->submitted_at?->toDateTimeString(),
            ],
            'package' => $package,
        ]);
    }

    public function approve(Request $request, ContentReview $review): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->validationService->approve($review, $request->user()->profile, $validated['review_note'] ?? null);

        return redirect()
            ->route('validator.queue')
            ->with('success', 'Konten disetujui. Admin kini dapat menerbitkannya ke Pelajar.');
    }

    public function requestChanges(Request $request, ContentReview $review): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $this->validationService->requestChanges($review, $request->user()->profile, $validated['review_note']);

        return redirect()
            ->route('validator.queue')
            ->with('success', 'Permintaan revisi dan catatan validasi berhasil dikirim ke Admin.');
    }
}
```

2. Buat berkas `resources/js/Pages/Validator/ReviewDetail.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ShieldAlert, CheckCircle2, AlertTriangle, Eye, AlertCircle, ArrowLeft, BookOpen } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';

export default function ReviewDetail({ review, package: pkg }) {
    const [tab, setTab] = useState(pkg.type === 'lesson' ? 'materials' : 'questions');
    const { data, setData, post, processing, errors } = useForm({
        review_note: review.review_note || '',
    });

    const isPending = review.status === 'pending';
    const questionsList = pkg.type === 'lesson' ? pkg.activities.flatMap((a) => a.questions) : pkg.questions;

    return (
        <AppLayout>
            <Head title={`Periksa: ${pkg.title}`} />

            <div className="space-y-6">
                <Link
                    href="/validator"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Antrean Tinjauan</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            {pkg.unit_title} | {pkg.type === 'lesson' ? 'Paket Pelajaran' : 'Paket Kuis Bagian'} v{pkg.content_version}
                        </p>
                        <div className="flex flex-wrap items-center gap-2.5 mt-1">
                            <h1 className="font-display text-2xl font-bold text-ink">{pkg.title}</h1>
                            <StatusBadge status={review.status} />
                        </div>
                    </div>

                    <TactileButton
                        variant="accent"
                        href={pkg.type === 'lesson' ? `/preview/lessons/${pkg.id}` : '/preview'}
                    >
                        <Eye className="w-4 h-4" aria-hidden="true" />
                        <span>Uji di Mode Pratinjau</span>
                    </TactileButton>
                </div>

                <div className="bg-surface-soft border border-border-control rounded-[16px] p-4 flex items-start gap-3">
                    <ShieldAlert className="w-5 h-5 text-ink shrink-0 mt-0.5" aria-hidden="true" />
                    <p className="text-sm text-ink-soft">
                        Catatan peran: Validator memeriksa keakuratan Bahasa Pasan dan soal, lalu menyetujui atau meminta revisi. Penerbitan akhir ke Pelajar dilakukan oleh Admin.
                    </p>
                </div>

                {pkg.type === 'lesson' && (
                    <div role="tablist" className="flex gap-2 border-b border-border-subtle pb-2">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={tab === 'materials'}
                            onClick={() => setTab('materials')}
                            className={`min-h-11 px-4 rounded-[12px] text-sm font-bold ${
                                tab === 'materials' ? 'bg-brand text-white' : 'bg-surface border border-border-control text-ink-soft'
                            }`}
                        >
                            Materi & Kosakata
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={tab === 'questions'}
                            onClick={() => setTab('questions')}
                            className={`min-h-11 px-4 rounded-[12px] text-sm font-bold ${
                                tab === 'questions' ? 'bg-brand text-white' : 'bg-surface border border-border-control text-ink-soft'
                            }`}
                        >
                            Soal & Kunci Jawaban ({questionsList.length})
                        </button>
                    </div>
                )}

                {pkg.type === 'lesson' && tab === 'materials' && (
                    <div className="space-y-4">
                        {pkg.activities
                            .filter((a) => a.activity_type === 'material')
                            .map((act) => (
                                <section key={act.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4">
                                    <div className="flex items-center gap-2 text-brand font-bold text-sm">
                                        <BookOpen className="w-4 h-4" aria-hidden="true" />
                                        <span>{act.title}</span>
                                    </div>
                                    <p className="text-base text-ink whitespace-pre-line leading-relaxed">
                                        {act.material?.content || '(Materi masih kosong)'}
                                    </p>
                                    {act.material?.explanation && (
                                        <div className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle text-sm text-ink-soft">
                                            <strong className="text-ink">Catatan:</strong> {act.material.explanation}
                                        </div>
                                    )}
                                    {act.material?.vocabularies?.length > 0 && (
                                        <div className="space-y-2 pt-1">
                                            <p className="text-xs font-bold uppercase text-ink-soft">Kosakata</p>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                                {act.material.vocabularies.map((v) => (
                                                    <div key={v.id} className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                                                        <p className="font-bold text-ink">{v.pasan_word}</p>
                                                        <p className="text-sm text-ink-soft">{v.indonesian_meaning}</p>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                    {act.material?.examples?.length > 0 && (
                                        <div className="space-y-2 pt-1">
                                            <p className="text-xs font-bold uppercase text-ink-soft">Contoh Kalimat</p>
                                            <div className="space-y-2">
                                                {act.material.examples.map((ex) => (
                                                    <div key={ex.id} className="p-3 rounded-[12px] bg-surface-highlight border border-border-subtle">
                                                        <p className="font-bold text-ink">{ex.pasan_text}</p>
                                                        <p className="text-sm text-ink-soft">{ex.indonesian_translation}</p>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </section>
                            ))}
                    </div>
                )}

                {tab === 'questions' && (
                    <div className="space-y-3">
                        {questionsList.map((q, idx) => (
                            <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                                <p className="text-xs font-bold text-ink-soft">
                                    Soal #{idx + 1} | {questionTypeLabel(q.question_type)} | {q.points} poin
                                    {q.primary_lesson_title ? ` | Pelajaran: ${q.primary_lesson_title}` : ''}
                                </p>
                                <p className="font-semibold text-base text-ink">{q.question_text}</p>
                                <QuestionSummary question={q} />
                                {q.explanation && (
                                    <p className="text-xs text-ink-soft bg-surface-soft p-3 rounded-[10px]">
                                        Pembahasan: {q.explanation}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                {isPending && (
                    <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 sm:p-6 space-y-4">
                        <h2 className="font-display text-lg font-bold text-ink">Keputusan Validasi</h2>
                        <div>
                            <label htmlFor="review_note" className="block text-sm font-semibold text-ink mb-1.5">
                                Catatan Validasi (wajib diisi jika meminta revisi)
                            </label>
                            <textarea
                                id="review_note"
                                rows={3}
                                value={data.review_note}
                                onChange={(e) => setData('review_note', e.target.value)}
                                placeholder="Tuliskan masukan ketepatan kosakata, ejaan Bahasa Pasan, atau soal..."
                                className="w-full p-3 rounded-[12px] border border-border-control text-sm"
                            />
                            {errors.review_note && (
                                <p className="mt-1 text-xs font-semibold text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.review_note}</span>
                                </p>
                            )}
                        </div>

                        <div className="flex flex-wrap gap-3 justify-end">
                            <TactileButton
                                variant="neutral"
                                disabled={processing}
                                onClick={() => post(`/validator/reviews/${review.id}/request-changes`)}
                            >
                                <AlertTriangle className="w-4 h-4 text-brand" aria-hidden="true" />
                                <span>Minta Revisi</span>
                            </TactileButton>

                            <TactileButton
                                variant="success"
                                disabled={processing}
                                onClick={() => post(`/validator/reviews/${review.id}/approve`)}
                            >
                                <CheckCircle2 className="w-4 h-4" aria-hidden="true" />
                                <span>Setujui Konten</span>
                            </TactileButton>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

### Bedah Kode Penting

1. **Prioritas Pemilihan Baris Tinjauan Terbaru (`ReviewDetailController::show`)**:
   - Karena sebuah pelajaran atau kuis dapat diajukan ulang berkali-kali (menghasilkan lebih dari satu baris `content_reviews`), query menggunakan `orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")` lalu `orderByDesc('submitted_at')` agar tinjauan yang masih aktif (`pending`) selalu diprioritaskan di atas riwayat tinjauan terdahulu.
2. **Pemisahan Ketat Wewenang Validasi vs Penerbitan**:
   - `ReviewDetailController::approve()` memvalidasi `review_note` secara opsional dan memanggil `ContentValidationService::approve()`, yang hanya mengubah status konten menjadi `approved` (serta menyinkronkan kosakata materi terkait) tanpa menerbitkannya langsung ke Pelajar.
   - `ReviewDetailController::requestChanges()` mewajibkan `review_note` minimal 3 karakter (`['required', 'string', 'min:3', 'max:2000']`) dan memanggil `ContentValidationService::requestChanges()`, yang mengembalikan status konten menjadi `changes_requested` agar Admin dapat memperbaikinya kembali.
3. **Tampilan Soal Bersama Kunci Jawaban di `ReviewDetail.jsx`**:
   - Komponen `ReviewDetail` menggunakan `<QuestionSummary question={q} />` (yang telah kita bangun di Modul 05) untuk merender opsi pilihan ganda, pasangan `matching`, dan rumpang `fill_blank` lengkap dengan penyorotan jawaban benar, serta menyediakan tombol pintas **Uji di Mode Pratinjau** untuk mencoba langsung interaksi soalnya.
   - Panel keputusan (`Keputusan Validasi`) hanya dirender saat `isPending` bernilai `true` (`review.status === 'pending'`), menjaga integritas alur ketika halaman dibuka untuk paket yang sudah diputuskan.

### Checkpoint Verifikasi

Pastikan kedua berkas sudah dibuat dan lolos pemeriksaan sintaks PHP:

```bash
php -l app/Http/Controllers/Validator/ReviewDetailController.php
```

---

## Task 9.3: Membangun Halaman Kamus Referensi di Panel Validator (`/validator/kamus`)

### Tujuan dan Konsep

Validator bertindak sebagai penjaga kualitas bahasa yang memeriksa entri kamus sebelum tampil ke Pelajar. Melalui `ReferenceDictionaryController`, Validator dapat melihat seluruh entri kamus mandiri (`Vocabulary::dictionary()`), mencari kata, menyaring berdasarkan status (`all`, `pending_review`, `approved`, `changes_requested`, `draft`), serta memutuskan entri yang berstatus `pending_review` lewat aksi Setujui (`approve`) atau Minta Revisi (`requestChanges`).

Sesuai aturan domain, Validator tidak pernah menerbitkan pelajaran/kuis dan tidak mengubah isi kata kamus secara langsung; wewenangnya terbatas pada persetujuan atau pengembalian revisi agar integritas peran tetap terjaga.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Validator/ReferenceDictionaryController.php` (baru)
- `resources/js/Pages/Validator/ReferenceDictionary.jsx` (baru)

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Validator/ReferenceDictionaryController.php`

Buat berkas `app/Http/Controllers/Validator/ReferenceDictionaryController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Http\Controllers\Controller;
use App\Models\Vocabulary;
use App\Services\DictionaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReferenceDictionaryController extends Controller
{
    public function __construct(private DictionaryService $dictionary)
    {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $query = Vocabulary::dictionary();

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('pasan_word', 'like', "%{$q}%")
                    ->orWhere('indonesian_meaning', 'like', "%{$q}%");
            });
        }

        if (in_array($status, ['draft', 'pending_review', 'approved', 'changes_requested'], true)) {
            $query->where('validation_status', $status);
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

        return Inertia::render('Validator/ReferenceDictionary', [
            'vocabularies' => $vocabularies,
            'filters' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }

    public function approve(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->approve($vocabulary);

        return back()->with('success', 'Entri kamus disetujui dan kini tampil bagi Pelajar.');
    }

    public function requestChanges(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->requestChanges($vocabulary);

        return back()->with('success', 'Entri kamus dikembalikan ke Admin untuk direvisi.');
    }
}
```

#### 2. `resources/js/Pages/Validator/ReferenceDictionary.jsx`

Buat berkas `resources/js/Pages/Validator/ReferenceDictionary.jsx` dengan isi lengkap berikut:

```jsx
import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Search, CheckCircle2, AlertTriangle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

const STATUS_CHIPS = [
    { key: 'all', label: 'Semua Status' },
    { key: 'pending_review', label: 'Menunggu Tinjauan' },
    { key: 'approved', label: 'Disetujui' },
    { key: 'changes_requested', label: 'Perlu Revisi' },
    { key: 'draft', label: 'Draf' },
];

export default function ReferenceDictionary({ vocabularies, filters }) {
    const [q, setQ] = useState(filters.q || '');

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get('/validator/kamus', { q, status: filters.status }, { preserveState: true, replace: true });
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const decide = (action, id) =>
        router.post(`/validator/kamus/${id}/${action}`, {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Kamus Referensi Validator" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Kamus Referensi Validator
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Periksa entri kamus yang diajukan Admin. Entri yang disetujui langsung tampil di kamus Pelajar.
                    </p>
                </div>

                <div className="space-y-3">
                    <div className="relative">
                        <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <label htmlFor="val_dict_search" className="sr-only">
                            Cari kata Bahasa Pasan atau arti Indonesia
                        </label>
                        <input
                            id="val_dict_search"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari kata Bahasa Pasan atau arti..."
                            className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {STATUS_CHIPS.map((chip) => (
                            <button
                                key={chip.key}
                                type="button"
                                onClick={() =>
                                    router.get(
                                        '/validator/kamus',
                                        { q, status: chip.key },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className={`min-h-11 px-4 rounded-[10px] text-sm font-bold border ${filters.status === chip.key
                                    ? 'bg-brand text-white border-brand-lip'
                                    : 'bg-surface text-ink-soft border-border-control hover:bg-surface-soft'
                                    }`}
                            >
                                {chip.label}
                            </button>
                        ))}
                    </div>
                </div>

                {vocabularies.length === 0 ? (
                    <EmptyState
                        title="Belum ada entri kamus"
                        description="Entri akan muncul di sini setelah Admin menambahkan dan mengajukannya."
                    />
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        {vocabularies.map((v) => (
                            <article key={v.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h2 className="font-bold text-lg text-ink">{v.pasan_word}</h2>
                                        <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                    </div>
                                    <StatusBadge status={v.validation_status} />
                                </div>
                                {v.source_note && <p className="text-xs text-ink-soft">{v.source_note}</p>}
                                {v.validation_status === 'pending_review' && (
                                    <div className="flex flex-wrap gap-2 justify-end">
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => decide('request-changes', v.id)}
                                            className="min-h-11 px-3 text-xs"
                                        >
                                            <AlertTriangle className="w-3.5 h-3.5 text-brand" aria-hidden="true" />
                                            <span>Minta Revisi</span>
                                        </TactileButton>
                                        <TactileButton
                                            variant="success"
                                            onClick={() => decide('approve', v.id)}
                                            className="min-h-11 px-3 text-xs"
                                        >
                                            <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Setujui</span>
                                        </TactileButton>
                                    </div>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

### Bedah Kode Penting

1. **Penyaringan status di server dengan daftar putih (*whitelist*):**
   - `ReferenceDictionaryController@index` memvalidasi nilai query `$status` terhadap daftar status yang diizinkan (`draft`, `pending_review`, `approved`, `changes_requested`) menggunakan `in_array(..., true)`. Jika nilainya `all` atau tidak dikenal, seluruh status kamus mandiri tetap ditampilkan.
2. **Keputusan tinjauan terpusat di `DictionaryService`:**
   - Baik `approve()` maupun `requestChanges()` memanggil method di `DictionaryService`, sehingga pengamanan `ensureEntry()` (menolak kosakata milik lesson) dan `requirePending()` (menolak keputusan pada entri yang belum diajukan) tetap berjalan meski permintaan dikirim langsung ke endpoint HTTP.
3. **Antarmuka chip filter dan kartu keputusan (`ReferenceDictionary.jsx`):**
   - Parameter `q` dan `filters.status` saling dipertahankan saat pengguna mengetik pencarian atau menekan chip filter status, sehingga pencarian tidak mereset filter status yang aktif.
   - Tombol Minta Revisi dan Setujui hanya dirender ketika `v.validation_status === 'pending_review'`, dan setiap status tetap menampilkan `StatusBadge` agar informasi tidak bergantung pada warna saja.

### Checkpoint Verifikasi

Pastikan controller Validator tidak memiliki kesalahan sintaks PHP:

```bash
php -l app/Http/Controllers/Validator/ReferenceDictionaryController.php
```

---

---

## Task 9.4: Membangun Mode Pratinjau Stateless (`/preview`)

### Tujuan dan Konsep

Admin dan Validator membutuhkan cara untuk menguji pengalaman belajar yang sesungguhnya (alur zig-zag unit, tampilan materi, interaksi soal `MultipleChoice`, `WordOrder`, `MatchingPairs`, dan `FillBlank`, serta kalkulasi nilai dan simulasi rekomendasi remedial) sebelum atau sesudah konten diterbitkan. **Mode Pratinjau (`/preview`)** melayani kebutuhan ini dengan satu aturan domain mutlak: **seluruh sesi bersifat *stateless***.

Artinya, `PreviewController` memanfaatkan `ScoringService` untuk menilai jawaban di memori PHP, lalu mengirim hasilnya lewat Inertia flash session `preview_result` tanpa pernah melakukan `INSERT` atau `UPDATE` ke `lesson_attempts`, `quiz_attempts`, `learner_lesson_progress`, `remedial_assignments`, maupun `xp_transactions`. Selain itu, Mode Pratinjau membebaskan Admin dan Validator dari kunci urutan unit/pelajaran serta menyediakan filter **Semua Status** vs **Hanya Terbit** di halaman jalur pratinjau (`PreviewPath.jsx`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/PreviewController.php` (baru)
- `resources/js/Pages/Preview/PreviewPath.jsx` (baru)
- `resources/js/Pages/Preview/PreviewLesson.jsx` (baru)
- `resources/js/Pages/Preview/PreviewQuiz.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/PreviewController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Services\ScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PreviewController extends Controller
{
    public function __construct(private ScoringService $scoringService)
    {
    }

    public function path(Request $request): Response
    {
        $filter = $request->query('filter', 'all');
        $onlyPublished = $filter === 'published';

        $units = Unit::with([
            'lessons' => function ($q) use ($onlyPublished) {
                $q->orderBy('order_number');
                if ($onlyPublished) {
                    $q->where('status', ContentStatus::Published);
                }
            },
            'quiz',
        ])
            ->orderBy('order_number')
            ->get()
            ->map(function (Unit $unit) use ($onlyPublished) {
                $quiz = $unit->quiz;
                if ($onlyPublished && $quiz && $quiz->status !== ContentStatus::Published) {
                    $quiz = null;
                }

                return [
                    'id' => $unit->id,
                    'title' => $unit->title,
                    'description' => $unit->description,
                    'order_number' => $unit->order_number,
                    'lessons' => $unit->lessons->map(fn (Lesson $lesson) => [
                        'id' => $lesson->id,
                        'title' => $lesson->title,
                        'order_number' => $lesson->order_number,
                        'status' => $lesson->status->value,
                        'content_version' => $lesson->content_version,
                    ])->values(),
                    'quiz' => $quiz ? [
                        'id' => $quiz->id,
                        'title' => $quiz->title,
                        'status' => $quiz->status->value,
                    ] : null,
                ];
            })->values();

        return Inertia::render('Preview/PreviewPath', [
            'units' => $units,
            'filter' => $onlyPublished ? 'published' : 'all',
        ]);
    }

    public function showLesson(Lesson $lesson): Response
    {
        $lesson->load([
            'unit:id,title,order_number',
            'activities' => fn ($q) => $q->orderBy('order_number'),
            'activities.material.vocabularies',
            'activities.material.examples',
            'activities.questions' => fn ($q) => $q->orderBy('order_number'),
        ]);

        return Inertia::render('Preview/PreviewLesson', [
            'lesson' => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'status' => $lesson->status->value,
                'unit_title' => $lesson->unit?->title,
            ],
            'activities' => $lesson->activities->map(fn (LessonActivity $act) => [
                'id' => $act->id,
                'activity_type' => $act->activity_type->value,
                'title' => $act->title,
                'instruction' => $act->instruction,
                'order_number' => $act->order_number,
                'material' => $act->material ? [
                    'content' => $act->material->content,
                    'explanation' => $act->material->explanation,
                    'vocabularies' => $act->material->vocabularies->map(fn ($v) => [
                        'id' => $v->id,
                        'pasan_word' => $v->pasan_word,
                        'indonesian_meaning' => $v->indonesian_meaning,
                    ])->values(),
                    'examples' => $act->material->examples->map(fn ($ex) => [
                        'id' => $ex->id,
                        'pasan_text' => $ex->pasan_text,
                        'indonesian_translation' => $ex->indonesian_translation,
                    ])->values(),
                ] : null,
                'questions' => $act->questions->map(fn (LessonQuestion $q) => [
                    'id' => $q->id,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'points' => $q->points,
                    'order_number' => $q->order_number,
                ])->values(),
            ])->values(),
        ]);
    }

    public function evaluateLesson(Request $request, Lesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'responses' => ['array'],
        ]);

        $lesson->load('activities.questions.answerKey');
        $questions = $lesson->activities->flatMap(fn (LessonActivity $a) => $a->questions);

        $responses = $validated['responses'] ?? [];
        $maxPoints = 0.0;
        $earnedPoints = 0.0;
        $items = [];

        foreach ($questions as $question) {
            $resp = $responses[$question->id] ?? [];
            $grade = $this->scoringService->gradeQuestion($question, is_array($resp) ? $resp : []);
            $maxPoints += (float) $question->points;
            $earnedPoints += (float) $grade['earned_points'];

            $items[] = [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'is_correct' => $grade['is_correct'],
                'earned_points' => $grade['earned_points'],
                'max_points' => (float) $question->points,
                'explanation' => $question->explanation,
            ];
        }

        $score = $questions->isEmpty() ? 100.0 : $this->scoringService->calculatePercentage($earnedPoints, $maxPoints);

        return back()->with('preview_result', [
            'score' => $score,
            'passed' => $score >= 75.0,
            'items' => $items,
        ]);
    }

    public function showQuiz(Unit $unit): Response
    {
        $quiz = $unit->quiz()->with([
            'questions' => fn ($q) => $q->orderBy('order_number'),
            'questions.primaryLesson:id,title,order_number',
        ])->firstOrFail();

        return Inertia::render('Preview/PreviewQuiz', [
            'unit' => [
                'id' => $unit->id,
                'title' => $unit->title,
                'order_number' => $unit->order_number,
            ],
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'status' => $quiz->status->value,
                'passing_score' => $quiz->passing_score,
            ],
            'questions' => $quiz->questions->map(fn (QuizQuestion $q) => [
                'id' => $q->id,
                'question_type' => $q->question_type->value,
                'question_text' => $q->question_text,
                'question_data' => $q->question_data,
                'points' => $q->points,
                'order_number' => $q->order_number,
                'primary_lesson_title' => $q->primaryLesson?->title,
            ])->values(),
        ]);
    }

    public function evaluateQuiz(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'responses' => ['array'],
        ]);

        $quiz = $unit->quiz()->with(['questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->firstOrFail();
        $responses = $validated['responses'] ?? [];

        $maxPoints = 0.0;
        $earnedPoints = 0.0;
        $items = [];
        $errorsByLesson = [];

        foreach ($quiz->questions as $question) {
            $resp = $responses[$question->id] ?? [];
            $grade = $this->scoringService->gradeQuestion($question, is_array($resp) ? $resp : []);
            $maxPoints += (float) $question->points;
            $earnedPoints += (float) $grade['earned_points'];

            if (! $grade['is_correct'] && $question->primaryLesson) {
                $lid = $question->primaryLesson->id;
                if (! isset($errorsByLesson[$lid])) {
                    $errorsByLesson[$lid] = [
                        'lesson_id' => $lid,
                        'lesson_title' => $question->primaryLesson->title,
                        'order_number' => $question->primaryLesson->order_number,
                        'error_count' => 0,
                    ];
                }
                $errorsByLesson[$lid]['error_count']++;
            }

            $items[] = [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'is_correct' => $grade['is_correct'],
                'earned_points' => $grade['earned_points'],
                'max_points' => (float) $question->points,
                'explanation' => $question->explanation,
            ];
        }

        $score = $this->scoringService->calculatePercentage($earnedPoints, $maxPoints);
        $passed = $score >= (float) $quiz->passing_score;

        $simulatedRemedials = [];
        if (! $passed) {
            $simulatedRemedials = collect($errorsByLesson)
                ->sort(fn ($a, $b) => $b['error_count'] !== $a['error_count']
                    ? $b['error_count'] <=> $a['error_count']
                    : $a['order_number'] <=> $b['order_number'])
                ->take(3)
                ->values()
                ->toArray();
        }

        return back()->with('preview_result', [
            'score' => $score,
            'passed' => $passed,
            'items' => $items,
            'simulated_remedials' => $simulatedRemedials,
        ]);
    }
}
```

2. Buat berkas `resources/js/Pages/Preview/PreviewPath.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Play, Check, Clock, Trophy, Star, Eye, Layers } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import EmptyState from '../../Components/UI/EmptyState';

const ZIGZAG_OFFSETS = ['translate-x-0', 'sm:translate-x-10', 'sm:-translate-x-8', 'sm:translate-x-8', 'translate-x-0'];

function PreviewLessonNode({ unitOrder, lesson, index }) {
    const offset = ZIGZAG_OFFSETS[index % ZIGZAG_OFFSETS.length];
    const isPublished = lesson.status === 'published';

    return (
        <div className={`flex flex-col items-center text-center max-w-[240px] ${offset}`}>
            {isPublished ? (
                <div className="flex flex-col items-center gap-2">
                    <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                        SIMULASI
                    </span>
                    <Link
                        href={`/preview/lessons/${lesson.id}`}
                        aria-label={`Simulasi Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title}`}
                        className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                    >
                        <Play className="w-8 h-8 text-ink fill-ink ml-0.5" aria-hidden="true" />
                    </Link>
                </div>
            ) : (
                <Link
                    href={`/preview/lessons/${lesson.id}`}
                    aria-label={`Simulasi Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title}`}
                    className="w-[72px] h-[72px] rounded-full bg-surface border-2 border-dashed border-accent-border flex items-center justify-center text-ink hover:bg-accent-tint transition-colors"
                >
                    {lesson.status === 'approved' ? (
                        <Check className="w-7 h-7 text-success" aria-hidden="true" />
                    ) : (
                        <Clock className="w-6 h-6 text-ink-soft" aria-hidden="true" />
                    )}
                </Link>
            )}

            <p className="mt-2.5 text-xs font-bold text-ink-soft">
                Pelajaran {unitOrder}.{lesson.order_number} (v{lesson.content_version})
            </p>
            <p className="text-sm font-bold text-ink leading-snug">{lesson.title}</p>
            <div className="mt-1.5">
                <StatusBadge status={lesson.status} />
            </div>
        </div>
    );
}

export default function PreviewPath({ units, filter }) {
    const totalLessons = units.reduce((acc, u) => acc + u.lessons.length, 0);
    const publishedLessons = units.reduce(
        (acc, u) => acc + u.lessons.filter((l) => l.status === 'published').length,
        0
    );

    const previewControls = (
        <div className="flex items-center gap-1.5">
            <button
                type="button"
                onClick={() => router.get('/preview', { filter: 'all' })}
                className={`min-h-11 px-3 rounded-[10px] text-xs font-bold border ${
                    filter === 'all' ? 'bg-ink text-canvas border-ink' : 'bg-surface text-ink border-accent-border'
                }`}
            >
                Semua Status
            </button>
            <button
                type="button"
                onClick={() => router.get('/preview', { filter: 'published' })}
                className={`min-h-11 px-3 rounded-[10px] text-xs font-bold border ${
                    filter === 'published' ? 'bg-ink text-canvas border-ink' : 'bg-surface text-ink border-accent-border'
                }`}
            >
                Hanya Terbit
            </button>
        </div>
    );

    const rightRail = (
        <div className="space-y-4">
            <div className="bg-accent-tint border-2 border-accent-border rounded-[20px] shadow-focal p-5 space-y-2.5">
                <div className="flex items-center gap-2 text-ink font-display font-bold text-lg">
                    <Eye className="w-5 h-5 shrink-0" aria-hidden="true" />
                    <span>Tentang Mode Pratinjau</span>
                </div>
                <p className="text-sm text-ink-soft leading-relaxed">
                    Tata letak di halaman ini mengikuti jalur belajar Pelajar. Anda dapat mencoba pelajaran maupun kuis status apa pun tanpa batasan kunci urutan dan tanpa mengubah basis data.
                </p>
            </div>

            <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                <div className="flex items-center gap-2 font-display font-bold text-base text-ink">
                    <Layers className="w-4 h-4 text-brand" aria-hidden="true" />
                    <span>Ringkasan Kurikulum</span>
                </div>
                <dl className="grid grid-cols-2 gap-2.5 text-sm">
                    <div className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                        <dt className="text-xs text-ink-soft">Ditampilkan</dt>
                        <dd className="font-display text-2xl font-bold text-ink mt-0.5">{totalLessons}</dd>
                    </div>
                    <div className="p-3 rounded-[12px] bg-success-tint border border-success">
                        <dt className="text-xs text-ink-soft">Sudah Terbit</dt>
                        <dd className="font-display text-2xl font-bold text-ink mt-0.5">{publishedLessons}</dd>
                    </div>
                </dl>
            </div>
        </div>
    );

    return (
        <AppLayout isPreview previewControls={previewControls} rightRail={rightRail}>
            <Head title="Mode Pratinjau Jalur Belajar" />

            <div className="space-y-8">
                <div>
                    <h1 className="font-display text-[24px] sm:text-[26px] lg:text-[28px] font-bold text-ink">
                        Jalur Belajar Bahasa Pasan (Pratinjau)
                    </h1>
                    <p className="text-sm sm:text-[15px] text-ink-soft mt-1">
                        Klik butir pelajaran atau piala Kuis Bagian mana saja untuk menguji materi dan penilaian tanpa menyimpan progres.
                    </p>
                </div>

                {units.length === 0 ? (
                    <EmptyState
                        title="Belum ada konten pada filter ini"
                        description="Ubah filter ke Semua Status untuk melihat pelajaran yang masih berstatus Draf atau Menunggu Tinjauan."
                    />
                ) : (
                    <div className="space-y-10">
                        {units.map((unit) => (
                            <section key={unit.id} className="space-y-6">
                                <div className="tactile-brand rounded-[20px] p-5 sm:p-6">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="space-y-1 max-w-xl">
                                            <p className="text-xs font-bold uppercase tracking-[0.08em] text-white/90">
                                                BAGIAN {unit.order_number}
                                            </p>
                                            <h2 className="font-display text-xl sm:text-[22px] font-bold text-white leading-snug">
                                                {unit.title}
                                            </h2>
                                            {unit.description && (
                                                <p className="text-sm text-white/90 leading-relaxed">
                                                    {unit.description}
                                                </p>
                                            )}
                                        </div>

                                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] bg-white/15 border border-white/25 text-xs font-bold text-white shrink-0">
                                            <Star className="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Pratinjau Bebas</span>
                                        </span>
                                    </div>
                                </div>

                                <div className="flex flex-col items-center gap-7 py-2">
                                    {unit.lessons.length === 0 ? (
                                        <p className="text-sm text-ink-soft py-2">
                                            Belum ada pelajaran yang cocok dengan filter aktif di bagian ini.
                                        </p>
                                    ) : (
                                        unit.lessons.map((lesson, idx) => (
                                            <PreviewLessonNode
                                                key={lesson.id}
                                                unitOrder={unit.order_number}
                                                lesson={lesson}
                                                index={idx}
                                            />
                                        ))
                                    )}

                                    {unit.quiz && (
                                        <div className="flex flex-col items-center text-center max-w-[240px] pt-2">
                                            <div className="flex flex-col items-center gap-2">
                                                <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                                                    SIMULASI KUIS
                                                </span>
                                                <Link
                                                    href={`/preview/quizzes/${unit.id}`}
                                                    aria-label={`Simulasi ${unit.quiz.title}`}
                                                    className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                                                >
                                                    <Trophy className="w-8 h-8 text-ink" aria-hidden="true" />
                                                </Link>
                                            </div>
                                            <p className="mt-2.5 text-xs font-bold text-ink-soft">
                                                Evaluasi Bagian {unit.order_number}
                                            </p>
                                            <p className="text-sm font-bold text-ink">{unit.quiz.title}</p>
                                            <div className="mt-1.5">
                                                <StatusBadge status={unit.quiz.status} />
                                            </div>
                                        </div>
                                    )}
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

3. Buat berkas `resources/js/Pages/Preview/PreviewLesson.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { BookOpen, RotateCcw } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';
import EmptyState from '../../Components/UI/EmptyState';

export default function PreviewLesson({ lesson, activities }) {
    const { flash } = usePage().props;
    const previewResult = flash?.preview_result;
    const [stepIndex, setStepIndex] = useState(0);
    const [responses, setResponses] = useState({});

    const totalSteps = activities.length;
    const current = activities[stepIndex];

    const handleEvaluate = () => {
        router.post(`/preview/lessons/${lesson.id}/evaluate`, { responses }, { preserveScroll: true });
    };

    const renderQuestion = (q) => {
        const props = {
            question: q,
            value: responses[q.id],
            onChange: (val) => setResponses({ ...responses, [q.id]: val }),
        };

        if (q.question_type === 'word_order') return <WordOrder key={q.id} {...props} />;
        if (q.question_type === 'matching') return <MatchingPairs key={q.id} {...props} />;
        if (q.question_type === 'fill_blank') return <FillBlank key={q.id} {...props} />;
        return <MultipleChoice key={q.id} {...props} />;
    };

    return (
        <FocusLayout
            isPreview
            closeHref="/preview"
            progressValue={previewResult ? totalSteps : totalSteps > 0 ? stepIndex + 1 : 1}
            progressMax={Math.max(1, totalSteps)}
            progressTone="accent"
            progressLabel={totalSteps > 0 ? `Aktivitas ${stepIndex + 1} / ${totalSteps}` : 'Kosong'}
        >
            <Head title={`Pratinjau: ${lesson.title}`} />

            {totalSteps === 0 ? (
                <EmptyState
                    title="Belum ada aktivitas di pelajaran ini"
                    description="Tambahkan materi atau latihan di Editor Pelajaran Admin terlebih dahulu."
                    actionLabel="Kembali ke Pratinjau"
                    actionHref="/preview"
                />
            ) : previewResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={previewResult.passed ? 'passed' : 'failed'}
                            labelOverride={
                                previewResult.passed
                                    ? 'Simulasi Lulus (Tidak Disimpan)'
                                    : 'Simulasi Belum Lulus (Min. 75)'
                            }
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">{previewResult.score} / 100</h1>
                    </div>

                    <div className="space-y-2.5">
                        <h2 className="font-display text-lg font-bold text-ink">Pembahasan Simulasi Soal</h2>
                        {previewResult.items.map((item, idx) => (
                            <div
                                key={item.question_id}
                                className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle space-y-1"
                            >
                                <p className="font-semibold text-sm text-ink">
                                    {idx + 1}. {item.question_text}
                                </p>
                                <p className={`text-xs font-bold ${item.is_correct ? 'text-success' : 'text-brand'}`}>
                                    {item.is_correct ? 'Benar' : 'Belum tepat'} ({item.earned_points} / {item.max_points} poin)
                                </p>
                                {item.explanation && <p className="text-xs text-ink-soft">{item.explanation}</p>}
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-wrap justify-center gap-3 pt-2">
                        <TactileButton
                            variant="accent"
                            onClick={() => router.visit(`/preview/lessons/${lesson.id}`)}
                        >
                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                            <span>Ulangi Simulasi</span>
                        </TactileButton>
                        <TactileButton variant="neutral" href="/preview">
                            Kembali ke Pratinjau
                        </TactileButton>
                    </div>
                </div>
            ) : (
                <div className="space-y-6">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            {lesson.unit_title} | {lesson.title}
                        </p>
                        <h1 className="font-display text-2xl font-bold text-ink mt-1">{current.title}</h1>
                        {current.instruction && (
                            <p className="text-sm text-ink-soft mt-1">{current.instruction}</p>
                        )}
                    </div>

                    {current.activity_type === 'material' ? (
                        <div className="bg-surface border border-border-subtle rounded-[20px] p-6 space-y-5">
                            <div className="flex items-center gap-2 text-brand font-bold text-sm">
                                <BookOpen className="w-4 h-4" aria-hidden="true" />
                                <span>Materi Singkat</span>
                            </div>

                            <p className="text-base text-ink leading-relaxed whitespace-pre-line">
                                {current.material?.content || '(Materi sedang dilengkapi.)'}
                            </p>

                            {current.material?.explanation && (
                                <div className="p-4 rounded-[12px] bg-surface-soft border border-border-subtle text-sm text-ink-soft">
                                    <strong className="text-ink">Catatan:</strong> {current.material.explanation}
                                </div>
                            )}

                            {current.material?.vocabularies?.length > 0 && (
                                <div className="space-y-2">
                                    <h2 className="font-display text-base font-bold text-ink">Kosakata Kunci</h2>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        {current.material.vocabularies.map((v) => (
                                            <div key={v.id} className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle">
                                                <p className="font-bold text-ink">{v.pasan_word}</p>
                                                <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {current.material?.examples?.length > 0 && (
                                <div className="space-y-2">
                                    <h2 className="font-display text-base font-bold text-ink">Contoh Kalimat</h2>
                                    <div className="space-y-2">
                                        {current.material.examples.map((ex) => (
                                            <div key={ex.id} className="p-3.5 rounded-[12px] bg-surface-highlight border border-border-subtle">
                                                <p className="font-bold text-ink">{ex.pasan_text}</p>
                                                <p className="text-sm text-ink-soft">{ex.indonesian_translation}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="space-y-4">
                            {current.questions.map((q, idx) => (
                                <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4">
                                    <span className="text-xs font-bold text-ink-soft">
                                        Soal {idx + 1} ({q.points} poin)
                                    </span>
                                    <p className="font-semibold text-base text-ink">{q.question_text}</p>
                                    {renderQuestion(q)}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="flex flex-wrap justify-between gap-3 pt-2">
                        <TactileButton
                            variant="neutral"
                            disabled={stepIndex === 0}
                            onClick={() => setStepIndex(Math.max(0, stepIndex - 1))}
                        >
                            Sebelumnya
                        </TactileButton>

                        {stepIndex < totalSteps - 1 ? (
                            <TactileButton variant="success" onClick={() => setStepIndex(stepIndex + 1)}>
                                Lanjut ke Aktivitas Berikutnya
                            </TactileButton>
                        ) : (
                            <TactileButton variant="accent" onClick={handleEvaluate}>
                                Hitung Simulasi Nilai
                            </TactileButton>
                        )}
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

4. Buat berkas `resources/js/Pages/Preview/PreviewQuiz.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, RotateCcw } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';
import EmptyState from '../../Components/UI/EmptyState';

export default function PreviewQuiz({ unit, quiz, questions }) {
    const { flash } = usePage().props;
    const previewResult = flash?.preview_result;
    const [responses, setResponses] = useState({});

    const answeredCount = questions.filter((q) => Boolean(responses[q.id])).length;

    const renderQuestion = (q) => {
        const props = {
            question: q,
            value: responses[q.id],
            onChange: (val) => setResponses({ ...responses, [q.id]: val }),
        };

        if (q.question_type === 'word_order') return <WordOrder {...props} />;
        if (q.question_type === 'matching') return <MatchingPairs {...props} />;
        if (q.question_type === 'fill_blank') return <FillBlank {...props} />;
        return <MultipleChoice {...props} />;
    };

    return (
        <FocusLayout
            isPreview
            closeHref="/preview"
            progressValue={previewResult ? questions.length : answeredCount}
            progressMax={Math.max(1, questions.length)}
            progressTone="accent"
            progressLabel={`${answeredCount} / ${questions.length} terjawab`}
        >
            <Head title={`Pratinjau: ${quiz.title}`} />

            {questions.length === 0 ? (
                <EmptyState
                    title="Belum ada soal pada Kuis Bagian ini"
                    description="Tambahkan 15 sampai 20 soal pada Manajemen Kuis Bagian Admin."
                    actionLabel="Kembali ke Pratinjau"
                    actionHref="/preview"
                />
            ) : previewResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={previewResult.passed ? 'passed' : 'failed'}
                            labelOverride={
                                previewResult.passed
                                    ? 'Simulasi Lulus Kuis Bagian (Tidak Disimpan)'
                                    : 'Simulasi Belum Lulus Kuis Bagian'
                            }
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">{previewResult.score} / 100</h1>
                    </div>

                    {previewResult.simulated_remedials?.length > 0 && (
                        <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-5 space-y-3">
                            <div className="flex items-center gap-2 font-display font-bold text-lg text-ink">
                                <AlertTriangle className="w-5 h-5" aria-hidden="true" />
                                <span>Simulasi Rekomendasi Remedial (Maks. 3 Pelajaran)</span>
                            </div>
                            <div className="space-y-2">
                                {previewResult.simulated_remedials.map((r, idx) => (
                                    <div
                                        key={r.lesson_id}
                                        className="bg-surface border border-accent-border rounded-[12px] p-3.5 flex items-center justify-between gap-2"
                                    >
                                        <div>
                                            <p className="text-xs font-bold text-ink-soft">
                                                Prioritas #{idx + 1} | {r.error_count} kesalahan
                                            </p>
                                            <p className="font-bold text-ink">{r.lesson_title}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="space-y-2.5">
                        <h2 className="font-display text-lg font-bold text-ink">Pembahasan Simulasi Jawaban</h2>
                        {previewResult.items?.map((item, idx) => (
                            <div key={item.question_id} className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle space-y-1">
                                <p className="font-semibold text-sm text-ink">
                                    {idx + 1}. {item.question_text}
                                </p>
                                <p className={`text-xs font-bold ${item.is_correct ? 'text-success' : 'text-brand'}`}>
                                    {item.is_correct ? 'Benar' : 'Belum tepat'} ({item.earned_points} / {item.max_points} poin)
                                </p>
                                {item.explanation && <p className="text-xs text-ink-soft">{item.explanation}</p>}
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-wrap justify-center gap-3">
                        <TactileButton variant="accent" onClick={() => router.visit(`/preview/quizzes/${unit.id}`)}>
                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                            <span>Ulangi Simulasi</span>
                        </TactileButton>
                        <TactileButton variant="neutral" href="/preview">
                            Kembali ke Pratinjau
                        </TactileButton>
                    </div>
                </div>
            ) : (
                <div className="space-y-6">
                    <div className="bg-surface border border-border-subtle rounded-[20px] p-5 space-y-3">
                        <p className="text-xs font-bold uppercase text-ink-soft">
                            Evaluasi Bagian {unit.order_number}: {unit.title}
                        </p>
                        <h1 className="font-display text-2xl font-bold text-ink">{quiz.title}</h1>
                        <p className="text-sm text-ink-soft">
                            Simulasi {questions.length} soal dengan nilai kelulusan minimal {quiz.passing_score}.
                        </p>
                        <div className="flex flex-wrap gap-1.5 pt-1">
                            {questions.map((q, idx) => (
                                <a
                                    key={q.id}
                                    href={`#preview-quiz-q-${idx + 1}`}
                                    className={`w-9 h-9 rounded-[8px] flex items-center justify-center text-xs font-bold border ${
                                        responses[q.id]
                                            ? 'bg-success text-white border-success-lip'
                                            : 'bg-surface-soft text-ink-soft border-border-control'
                                    }`}
                                >
                                    {idx + 1}
                                </a>
                            ))}
                        </div>
                    </div>

                    {questions.map((q, idx) => (
                        <section
                            id={`preview-quiz-q-${idx + 1}`}
                            key={q.id}
                            className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4"
                        >
                            <span className="text-xs font-bold text-ink-soft">
                                Soal {idx + 1} / {questions.length} | Sumber: {q.primary_lesson_title} ({q.points} poin)
                            </span>
                            <p className="font-semibold text-ink">{q.question_text}</p>
                            {renderQuestion(q)}
                        </section>
                    ))}

                    <div className="flex justify-end">
                        <TactileButton
                            variant="accent"
                            onClick={() =>
                                router.post(`/preview/quizzes/${unit.id}/evaluate`, { responses }, { preserveScroll: true })
                            }
                        >
                            Hitung Simulasi Kuis
                        </TactileButton>
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

### Bedah Kode Penting

1. **Evaluasi Murni di Memori dan Flash Session (`PreviewController::evaluateLesson` & `evaluateQuiz`)**:
   - Kedua metode evaluasi memanggil `ScoringService::gradeQuestion()` dan `ScoringService::calculatePercentage()` di memori PHP, lalu mengembalikan `back()->with('preview_result', [...])`.
   - Tidak ada satu pun model penulisan progres (`LessonAttempt`, `QuizAttempt`, `LearnerLessonProgress`, `RemedialAssignment`, atau `XpTransaction`) yang diimpor atau dipanggil di `PreviewController`.
   - Saat menampilkan pelajaran (`showLesson`) atau kuis (`showQuiz`), kunci jawaban tetap tidak dikirim ke props Inertia karena penilaian dilakukan di server saat `POST evaluate`.
2. **Simulasi Rekomendasi Remedial Tanpa Menyentuh Database (`evaluateQuiz`)**:
   - Bila `$passed` bernilai `false` (`$score < (float) $quiz->passing_score`), `evaluateQuiz()` menghitung frekuensi kesalahan per `primary_lesson_id`, mengurutkannya menurut `error_count DESC` lalu `order_number ASC`, dan mengambil maksimal 3 pelajaran (`->take(3)`) ke dalam array `simulated_remedials` untuk ditampilkan di `PreviewQuiz.jsx`.
3. **Konsistensi Antarmuka Pratinjau (`AppLayout` & `FocusLayout`)**:
   - `PreviewPath.jsx` meneruskan `isPreview` dan `previewControls` ke `AppLayout` sehingga muncul banner kuning penanda Mode Pratinjau beserta tombol filter **Semua Status** / **Hanya Terbit**.
   - `PreviewLesson.jsx` dan `PreviewQuiz.jsx` menggunakan `FocusLayout` dengan `isPreview`, `closeHref="/preview"`, dan `progressTone="accent"` sehingga pengguna selalu sadar sedang berada di simulasi yang tidak menyimpan progres.

### Checkpoint Verifikasi

Pastikan `PreviewController.php` lolos pemeriksaan sintaks PHP dan ketiga halaman React di `resources/js/Pages/Preview/` sudah tersimpan:

```bash
php -l app/Http/Controllers/PreviewController.php
```

---

## Task 9.5: Memperbarui Rute `/validator/*` serta `/preview/*` dan Menjalankan `ContentValidationAndPreviewTest`

### Tujuan dan Konsep

Pada Modul 03, rute `/validator/*` dan `/preview/*` masih berupa placeholder sementara sebelum controller masing-masing selesai dibangun, termasuk rute kamus referensi Validator (`/validator/kamus/*`) dari Task 9.3. Sekarang seluruh controller Validator (`ReviewQueueController`, `ReviewDetailController`, `ReviewHistoryController`) dan `PreviewController` sudah tersedia, sehingga blok rute `validator.*` dan `preview.*` di `routes/web.php` perlu dihubungkan ke controller aslinya sambil mempertahankan rute `validator.dictionary*`.

Setelah rute terhubung, kita menulis dan menjalankan `tests/Feature/ContentValidationAndPreviewTest.php` untuk memverifikasi siklus hidup penuh (`draft` -> `pending_review` -> `changes_requested` -> `approved` -> `published`), penguncian edit saat `pending_review`, larangan terbit langsung oleh Validator maupun sebelum disetujui, serta sifat *stateless* Mode Pratinjau.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` (diubah: mengimpor controller Validator & Preview serta memperbarui grup rute `validator.*` dan `preview.*`)
- `tests/Feature/ContentValidationAndPreviewTest.php` (baru)
- `tests/Feature/DictionaryManagementTest.php` (baru)

### Langkah dan Kode Lengkap

1. Perbarui bagian import `use` di bagian atas `routes/web.php` menjadi lengkap berikut (menggabungkan controller dari Modul 03 sampai Modul 09 yang sudah dibuat hingga tahap ini):

```php
<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DictionaryController as AdminDictionaryController;
use App\Http\Controllers\Admin\LessonBuilderController;
use App\Http\Controllers\Admin\QuizController as AdminQuizController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\ValidatorManagementController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Learner\DictionaryController;
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
use App\Http\Controllers\Learner\ProfileController;
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\Validator\ReferenceDictionaryController;
use App\Http\Controllers\Validator\ReviewDetailController;
use App\Http\Controllers\Validator\ReviewHistoryController;
use App\Http\Controllers\Validator\ReviewQueueController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
```

2. Ganti blok grup rute `validator.*` di `routes/web.php` (mengganti placeholder Modul 03 sambil mempertahankan rute kamus Validator dari Task 9.3) dengan blok lengkap berikut:

```php
Route::middleware(['auth', 'role:validator'])->prefix('validator')->name('validator.')->group(function () {
    Route::get('/', [ReviewQueueController::class, 'index'])->name('queue');
    Route::get('/reviews/{type}/{id}', [ReviewDetailController::class, 'show'])->name('reviews.show');
    Route::post('/reviews/{review}/approve', [ReviewDetailController::class, 'approve'])->name('reviews.approve');
    Route::post('/reviews/{review}/request-changes', [ReviewDetailController::class, 'requestChanges'])->name('reviews.request-changes');
    Route::get('/riwayat', [ReviewHistoryController::class, 'index'])->name('history');
    Route::get('/kamus', [ReferenceDictionaryController::class, 'index'])->name('dictionary');
    Route::post('/kamus/{vocabulary}/approve', [ReferenceDictionaryController::class, 'approve'])->name('dictionary.approve');
    Route::post('/kamus/{vocabulary}/request-changes', [ReferenceDictionaryController::class, 'requestChanges'])->name('dictionary.request-changes');
});
```

3. Ganti blok grup rute `preview.*` di `routes/web.php` dengan blok lengkap berikut:

```php
Route::middleware(['auth', 'role:admin,validator'])->prefix('preview')->name('preview.')->group(function () {
    Route::get('/', [PreviewController::class, 'path'])->name('path');
    Route::get('/lessons/{lesson}', [PreviewController::class, 'showLesson'])->name('lessons.show');
    Route::post('/lessons/{lesson}/evaluate', [PreviewController::class, 'evaluateLesson'])->name('lessons.evaluate');
    Route::get('/quizzes/{unit}', [PreviewController::class, 'showQuiz'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/evaluate', [PreviewController::class, 'evaluateQuiz'])->name('quizzes.evaluate');
});
```

4. Buat berkas `tests/Feature/ContentValidationAndPreviewTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\ContentReview;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonAttempt;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Models\XpTransaction;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;

test('content follows draft -> pending_review -> changes_requested -> approved -> published lifecycle', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $lesson = Lesson::firstOrFail();

    // Admin submits for review
    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/submit-review")
        ->assertRedirect();

    expect($lesson->fresh()->status)->toBe(ContentStatus::PendingReview);

    // Locked while pending_review
    $this->actingAs($admin)
        ->put("/admin/lessons/{$lesson->id}", ['title' => 'Tidak Boleh Ubah'])
        ->assertSessionHasErrors('status');

    // Admin cannot publish unapproved lesson
    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/publish")
        ->assertSessionHasErrors('status');

    // Validator cannot publish directly
    $this->actingAs($validator)
        ->post("/admin/lessons/{$lesson->id}/publish")
        ->assertForbidden();

    $review = ContentReview::where('lesson_id', $lesson->id)->firstOrFail();

    // Validator requests changes with note
    $this->actingAs($validator)
        ->post("/validator/reviews/{$review->id}/request-changes", ['review_note' => 'Perbaiki ejaan'])
        ->assertRedirect();

    expect($lesson->fresh()->status)->toBe(ContentStatus::ChangesRequested);

    // Admin resubmits, Validator approves, Admin publishes
    $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/submit-review")->assertRedirect();
    $review2 = ContentReview::where('lesson_id', $lesson->id)
        ->where('status', 'pending')
        ->firstOrFail();

    $this->actingAs($validator)->post("/validator/reviews/{$review2->id}/approve")->assertRedirect();
    expect($lesson->fresh()->status)->toBe(ContentStatus::Approved);

    $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/publish")->assertRedirect();
    expect($lesson->fresh()->status)->toBe(ContentStatus::Published);
});

test('preview mode is stateless and writes no learner progress, attempts, remedials, or xp', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $validator = User::where('username', 'validator')->firstOrFail();
    $lesson = Lesson::firstOrFail();
    $unit = Unit::findOrFail($lesson->unit_id);

    $activity = $lesson->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Pratinjau',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $question = $activity->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Pertanyaan Pratinjau',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Ya']]],
        'points' => 10,
        'order_number' => 1,
    ]);
    $question->answerKey()->create(['answer_key' => ['correct_option' => 'A']]);

    $this->actingAs($validator);

    $this->get('/preview')->assertOk();
    $this->get("/preview/lessons/{$lesson->id}")->assertOk();
    $this->post("/preview/lessons/{$lesson->id}/evaluate", [
        'responses' => [$question->id => ['selected_option' => 'A']],
    ])->assertSessionHas('preview_result');

    $this->post("/preview/quizzes/{$unit->id}/evaluate", ['responses' => []])
        ->assertSessionHas('preview_result');

    expect(LessonAttempt::count())->toBe(0);
    expect(QuizAttempt::count())->toBe(0);
    expect(LearnerLessonProgress::count())->toBe(0);
    expect(RemedialAssignment::count())->toBe(0);
    expect(XpTransaction::count())->toBe(0);
});
```

5. Buat berkas `tests/Feature/DictionaryManagementTest.php` dengan isi lengkap berikut:

Buat berkas pengujian `tests/Feature/DictionaryManagementTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\User;
use App\Models\Vocabulary;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('admin inputs dictionary entry, validator approves it, and learner sees it alphabetically', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $learner = User::create(['email' => 'kamus@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $learner->id, 'full_name' => 'Pelajar Kamus', 'role' => UserRole::Learner, 'is_active' => true]);

    $this->actingAs($admin)
        ->post('/admin/kamus', ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat', 'source_note' => 'Tuturan umum'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->post('/admin/kamus', ['pasan_word' => 'Aya', 'indonesian_meaning' => 'Ayam'])->assertSessionHasNoErrors();

    $this->post('/admin/kamus', ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat'])
        ->assertSessionHasErrors('indonesian_meaning');

    $entry = Vocabulary::dictionary()->where('pasan_word', 'Tabea')->firstOrFail();
    expect($entry->validation_status)->toBe(ContentStatus::Draft);

    $this->actingAs($learner)->get('/learner/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 0));

    $this->actingAs($admin)->post("/admin/kamus/{$entry->id}/submit-review")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::PendingReview);

    $this->put("/admin/kamus/{$entry->id}", ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam'])
        ->assertSessionHasErrors('status');

    $this->actingAs($validator)->post("/validator/kamus/{$entry->id}/request-changes")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::ChangesRequested);

    $this->actingAs($admin)->post("/admin/kamus/{$entry->id}/submit-review");
    $this->actingAs($validator)->post("/validator/kamus/{$entry->id}/approve")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::Approved);

    $aya = Vocabulary::dictionary()->where('pasan_word', 'Aya')->firstOrFail();
    $this->actingAs($admin)->post("/admin/kamus/{$aya->id}/submit-review");
    $this->actingAs($validator)->post("/validator/kamus/{$aya->id}/approve");

    $this->actingAs($learner)->get('/learner/kamus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Dictionary')
        ->has('vocabularies', 2)
        ->where('vocabularies.0.pasan_word', 'Aya')
        ->where('vocabularies.1.pasan_word', 'Tabea')
        ->where('letters', ['A', 'T'])
    );

    $this->get('/learner/kamus?letter=T')->assertInertia(fn (Assert $page) => $page
        ->has('vocabularies', 1)
        ->where('vocabularies.0.pasan_word', 'Tabea')
    );

    // Mengubah entri yang sudah disetujui mengembalikannya ke Draf dan menyembunyikannya dari Pelajar.
    $this->actingAs($admin)->put("/admin/kamus/{$entry->id}", ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat bapak'])
        ->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::Draft);

    $this->actingAs($learner)->get('/learner/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 1));
});

test('lesson material vocabulary stays out of the dictionary and is removed with its lesson', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", ['activity_type' => 'material', 'title' => 'Materi'])->assertRedirect();
    $activity = $lesson->activities()->firstOrFail();

    $this->put("/admin/activities/{$activity->id}/material", [
        'content' => 'Isi materi',
        'vocabularies' => [['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat']],
    ])->assertSessionHasNoErrors();

    expect(Vocabulary::count())->toBe(1);
    expect(Vocabulary::dictionary()->count())->toBe(0);

    $this->get('/admin/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 0));

    $this->delete("/admin/lessons/{$lesson->id}")->assertSessionHasNoErrors();
    expect(Vocabulary::count())->toBe(0);
});
```

### Bedah Kode Penting

1. **Penjagaan Middleware RBAC pada Grup Rute**:
   - Grup `validator.*` diproteksi oleh `['auth', 'role:validator']` sehingga Admin maupun Pelajar yang mencoba mengakses rute persetujuan Validator otomatis ditolak dengan HTTP `403`.
   - Grup `preview.*` diproteksi oleh `['auth', 'role:admin,validator']` sehingga baik Admin maupun Validator dapat menyimulasikan jalur belajar, sementara Pelajar tetap ditolak (`403`).
2. **Skenario Uji Siklus Validasi (`ContentValidationAndPreviewTest`)**:
   - Tes pertama memastikan seluruh transisi status berjalan sesuai aturan domain: penguncian edit saat `pending_review`, penolakan `publish` sebelum `approved`, pemblokiran `publish` dari akun Validator (`assertForbidden()`), pengiriman revisi (`changes_requested`), pengajuan ulang (`ContentReview` kedua berstatus `pending`), persetujuan Validator (`approved`), dan penerbitan akhir oleh Admin (`published`).
3. **Skenario Uji Mode Pratinjau Stateless**:
   - Tes kedua memverifikasi bahwa membuka `/preview`, `/preview/lessons/{lesson}`, serta mengirimkan payload jawaban ke `/preview/lessons/{lesson}/evaluate` dan `/preview/quizzes/{unit}/evaluate` menghasilkan flash session `preview_result` dengan nol baris baru di `lesson_attempts`, `quiz_attempts`, `learner_lesson_progress`, `remedial_assignments`, dan `xp_transactions`.

### Checkpoint Verifikasi

Jalankan tes fitur validasi konten, mode pratinjau, dan kamus lintas peran beserta build produksi frontend:

```bash
php artisan test --filter=ContentValidationAndPreviewTest
php artisan test --filter=DictionaryManagementTest
npm run build
```

Pastikan seluruh test case pada `ContentValidationAndPreviewTest` dan `DictionaryManagementTest` lulus tanpa error serta `npm run build` selesai membangun aset Vite tanpa kegagalan.

---

[Sebelumnya: Modul 08](./08-panel-admin-kurikulum-dan-validator.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 10](./10-konsolidasi-pengujian-dan-deployment.md)
