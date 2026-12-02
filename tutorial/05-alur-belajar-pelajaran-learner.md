[Sebelumnya: Modul 04](./04-engine-soal-dan-layanan-inti.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md)

# Modul 05: Alur Belajar Pelajaran Pelajar (`LearningPath` & `LessonPlayer`)

Pada modul ini, kita membangun pengalaman belajar inti untuk peran `learner` pada mode reguler: layanan transaksi belajar `LearningService` (v1), halaman jalur belajar zig-zag `LearningPath` (v1), pemutar pelajaran fokus `LessonPlayer` yang menjaga ketat kerahasiaan kunci jawaban, pembaruan shared flash Inertia serta rute `learner`, hingga pengujian keamanan dan kelulusan `LessonLearningAndSecurityTest` (v1).

*(Dukungan Kuis Bagian dan mode remedial ditambahkan pada Modul 06, sedangkan pemberian XP, Level, Badge, dan tombol Kamus ditambahkan pada Modul 07.)*

---

## Task 5.1: Membangun `LearningService` v1 (Mode Reguler dan Transaksi Kelulusan)

### Tujuan dan Konsep

Seluruh logika bisnis selama pelajar mengerjakan satu pelajaran dipusatkan di `App\Services\LearningService`. Pemisahan ini menjaga controller tetap tipis dan memastikan aturan kritis berikut berjalan atomik di dalam `DB::transaction()`:

1. **Sesi percobaan reguler (`startOrResumeAttempt`):** Mencari percobaan berstatus `in_progress` dengan `attempt_type = 'regular'` untuk kombinasi `(user_id, lesson_id)`. Jika belum ada, sistem membuat `LessonAttempt` baru dengan `attempt_number` berurutan, `'remedial_assignment_id' => null`, dan `content_version` pelajaran saat itu.
2. **Progres aktivitas (`completeActivity`):** Menyimpan penyelesaian aktivitas pada `LessonActivityProgress` menggunakan `progress_type` dan `remedial_assignment_id` milik `$attempt`, sehingga sejak awal skemanya sudah siap memisahkan progres reguler dan remedial.
3. **Penilaian jawaban di server (`submitResponse`):** Memastikan percobaan masih `in_progress`, memanggil `ScoringService::gradeQuestion()` (yang baru me-load `answerKey` di sisi server), menyimpan `LessonResponse`, lalu otomatis menandai aktivitas latihan selesai jika seluruh soal dalam aktivitas tersebut sudah terjawab.
4. **Transaksi kelulusan (`finishAttempt`):** Memverifikasi bahwa seluruh aktivitas materi wajib (`is_required`) sudah diselesaikan dan seluruh soal latihan sudah dijawab. Jika skor akhir memenuhi ambang lulus `75.0`, sistem memperbarui `LearnerLessonProgress` dengan `best_score = max(...)` serta mengembalikan `xp_awarded => 0` dan `new_badges => []` (nanti diisi oleh `GamificationService` di Modul 07).

### Berkas yang Dibuat atau Diubah

- `app/Services/LearningService.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/LearningService.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonActivityProgress;
use App\Models\LessonAttempt;
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
use App\Models\Profile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LearningService
{
    public function __construct(private ScoringService $scoringService) {}

    public function startOrResumeAttempt(Profile $profile, Lesson $lesson): LessonAttempt
    {
        return DB::transaction(function () use ($profile, $lesson) {
            $existing = LessonAttempt::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->where('attempt_type', 'regular')
                ->where('status', AttemptStatus::InProgress)
                ->first();

            if ($existing) {
                return $existing;
            }

            $nextAttemptNumber = (int) LessonAttempt::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->max('attempt_number') + 1;

            return LessonAttempt::create([
                'user_id' => $profile->id,
                'lesson_id' => $lesson->id,
                'attempt_type' => 'regular',
                'remedial_assignment_id' => null,
                'attempt_number' => $nextAttemptNumber,
                'status' => AttemptStatus::InProgress,
                'content_version' => $lesson->content_version,
                'started_at' => now(),
            ]);
        });
    }

    public function completeActivity(
        Profile $profile,
        Lesson $lesson,
        LessonActivity $activity,
        LessonAttempt $attempt
    ): void {
        LessonActivityProgress::updateOrCreate(
            [
                'user_id' => $profile->id,
                'lesson_id' => $lesson->id,
                'activity_id' => $activity->id,
                'progress_type' => $attempt->attempt_type,
                'remedial_assignment_id' => $attempt->remedial_assignment_id,
            ],
            [
                'status' => 'completed',
                'completed_at' => now(),
            ]
        );
    }

    public function submitResponse(LessonAttempt $attempt, LessonQuestion $question, array $responseData): array
    {
        if ($attempt->status !== AttemptStatus::InProgress) {
            throw ValidationException::withMessages([
                'attempt' => 'Percobaan pelajaran ini sudah selesai.',
            ]);
        }

        $result = $this->scoringService->gradeQuestion($question, $responseData);

        DB::transaction(function () use ($attempt, $question, $responseData, $result) {
            LessonResponse::updateOrCreate(
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                ],
                [
                    'response_data' => $responseData,
                    'is_correct' => $result['is_correct'],
                    'earned_points' => $result['earned_points'],
                    'submitted_at' => now(),
                ]
            );

            $activity = $question->activity;
            $totalQuestionsInActivity = $activity->questions()->count();
            $answeredCount = LessonResponse::where('attempt_id', $attempt->id)
                ->whereIn('question_id', $activity->questions()->pluck('id'))
                ->count();

            if ($answeredCount >= $totalQuestionsInActivity) {
                $this->completeActivity($attempt->profile, $attempt->lesson, $activity, $attempt);
            }
        });

        return [
            'is_correct' => $result['is_correct'],
            'earned_points' => $result['earned_points'],
            'max_points' => (float) $question->points,
            'explanation' => $question->explanation,
        ];
    }

    public function finishAttempt(LessonAttempt $attempt): array
    {
        return DB::transaction(function () use ($attempt) {
            $lesson = $attempt->lesson()->with(['activities.questions'])->firstOrFail();
            $profile = $attempt->profile;

            $requiredMaterials = $lesson->activities
                ->where('activity_type', ActivityType::Material)
                ->where('is_required', true);

            $completedActivityIds = LessonActivityProgress::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->where('progress_type', $attempt->attempt_type)
                ->where('remedial_assignment_id', $attempt->remedial_assignment_id)
                ->where('status', 'completed')
                ->pluck('activity_id');

            foreach ($requiredMaterials as $materialActivity) {
                if (! $completedActivityIds->contains($materialActivity->id)) {
                    throw ValidationException::withMessages([
                        'materials' => 'Selesaikan seluruh aktivitas materi terlebih dahulu sebelum mengakhiri pelajaran.',
                    ]);
                }
            }

            $allQuestions = $lesson->activities
                ->where('activity_type', ActivityType::Exercise)
                ->flatMap(fn (LessonActivity $act) => $act->questions);

            $responses = LessonResponse::where('attempt_id', $attempt->id)->get()->keyBy('question_id');

            if ($allQuestions->isNotEmpty() && $responses->count() < $allQuestions->count()) {
                throw ValidationException::withMessages([
                    'questions' => 'Seluruh soal latihan wajib dijawab sebelum menyelesaikan pelajaran.',
                ]);
            }

            $maxPoints = (float) $allQuestions->sum('points');
            $earnedPoints = (float) $responses->sum('earned_points');
            $score = $allQuestions->isEmpty()
                ? 100.0
                : $this->scoringService->calculatePercentage($earnedPoints, $maxPoints);

            $passed = $score >= 75.0;
            $status = $passed ? AttemptStatus::Passed : AttemptStatus::Failed;

            $attempt->update([
                'score' => $score,
                'status' => $status,
                'completed_at' => now(),
            ]);

            if ($passed && $attempt->attempt_type === 'regular') {
                $existingProgress = LearnerLessonProgress::where('user_id', $profile->id)
                    ->where('lesson_id', $lesson->id)
                    ->first();

                $bestScore = $existingProgress
                    ? max((float) ($existingProgress->best_score ?? 0), $score)
                    : $score;

                LearnerLessonProgress::updateOrCreate(
                    [
                        'user_id' => $profile->id,
                        'lesson_id' => $lesson->id,
                    ],
                    [
                        'completed_content_version' => $lesson->content_version,
                        'best_score' => $bestScore,
                        'status' => 'completed',
                        'completed_at' => $existingProgress?->completed_at ?? now(),
                    ]
                );
            }

            $reviewItems = $allQuestions->map(function (LessonQuestion $q) use ($responses) {
                $resp = $responses->get($q->id);

                return [
                    'question_id' => $q->id,
                    'question_text' => $q->question_text,
                    'is_correct' => (bool) ($resp?->is_correct ?? false),
                    'earned_points' => (float) ($resp?->earned_points ?? 0),
                    'max_points' => (float) $q->points,
                    'explanation' => $q->explanation,
                ];
            })->values();

            return [
                'score' => $score,
                'status' => $status->value,
                'xp_awarded' => 0,
                'new_badges' => [],
                'review_items' => $reviewItems,
            ];
        });
    }
}
```

**Penjelasan Kode — `app/Services/LearningService.php` (v1)**
- **Fungsi & Tujuan:** Menjadi layanan inti untuk siklus pengerjaan pelajaran mode reguler oleh Pelajar: memulai/melanjutkan percobaan, mencatat penyelesaian aktivitas, menilai jawaban per soal di server, serta menutup percobaan dan mencatat kelulusan ke `learner_lesson_progress` secara atomik.
- **Penjelasan Kode:**
  - `__construct(private ScoringService $scoringService)`: Pada v1 hanya menyuntikkan `ScoringService` (integrasi `GamificationService` dan `RemedialAssignment` ditambahkan pada Modul 06 dan Modul 07).
  - `startOrResumeAttempt(Profile $profile, Lesson $lesson): LessonAttempt`: Mencari percobaan `AttemptStatus::InProgress` dengan `'attempt_type' => 'regular'`. Jika belum ada, membuat `LessonAttempt` baru dengan `attempt_number` berurutan, `'remedial_assignment_id' => null`, dan `content_version` pelajaran saat itu.
  - `completeActivity(Profile $profile, Lesson $lesson, LessonActivity $activity, LessonAttempt $attempt): void`: Menandai aktivitas selesai pada `LessonActivityProgress` dengan menyertakan `'progress_type' => $attempt->attempt_type` dan `'remedial_assignment_id' => $attempt->remedial_assignment_id`.
  - `submitResponse(LessonAttempt $attempt, LessonQuestion $question, array $responseData): array`:
    1. Menolak pengiriman jika `$attempt->status !== AttemptStatus::InProgress` melalui `ValidationException`.
    2. Menilai jawaban di server lewat `$this->scoringService->gradeQuestion($question, $responseData)` (hanya di sini `answerKey` dimuat di server).
    3. Menyimpan jawaban ke `LessonResponse`, lalu otomatis memanggil `completeActivity()` apabila seluruh soal dalam aktivitas tersebut sudah terjawab.
    4. Mengembalikan umpan balik (`is_correct`, `earned_points`, `max_points`, `explanation`) yang baru aman dikirim setelah Pelajar menjawab.
  - `finishAttempt(LessonAttempt $attempt): array`:
    1. Memverifikasi bahwa seluruh aktivitas bertipe `ActivityType::Material` dengan `is_required = true` telah diselesaikan, dan seluruh soal aktivitas `ActivityType::Exercise` telah dijawab.
    2. Menghitung skor akhir dengan `ScoringService::calculatePercentage()` (atau `100.0` bila pelajaran tidak memiliki soal), lalu mengecek ambang lulus domain `$passed = $score >= 75.0`.
    3. Memperbarui `LessonAttempt` (`score`, `status`, `completed_at`).
    4. Jika lulus dan mode reguler: memperbarui `LearnerLessonProgress` dengan `best_score = max(...)`, mencatat `completed_content_version`, dan mempertahankan `completed_at` pertama kali lulus.
    5. Mengembalikan array hasil dengan `'xp_awarded' => 0` dan `'new_badges' => []` bersama `review_items` pembahasan soal (pada Modul 07 nilai XP dan badge baru akan diisi oleh `GamificationService`).
- **Breakdown Query & Transaksi:**
  - `DB::transaction(...)` pada `startOrResumeAttempt()`: Membungkus pengecekan `LessonAttempt::where(...)->first()`, perhitungan `max('attempt_number') + 1`, dan `LessonAttempt::create([...])` agar nomor urut percobaan selalu konsisten.
  - `LessonActivityProgress::updateOrCreate([...], ['status' => 'completed', 'completed_at' => now()])` pada `completeActivity()`: Bersifat idempoten saat tombol "Tandai Selesai" ditekan ulang.
  - `DB::transaction(...)` pada `submitResponse()`: Membungkus `LessonResponse::updateOrCreate(...)` bersama dua query hitungan soal aktivitas (`$activity->questions()->count()` dan `LessonResponse::where(...)->whereIn(...)->count()`).
  - `DB::transaction(...)` pada `finishAttempt()`: Membungkus `$attempt->lesson()->with(['activities.questions'])->firstOrFail()`, `LessonActivityProgress::where(...)->pluck('activity_id')`, `LessonResponse::where('attempt_id', $attempt->id)->get()->keyBy('question_id')`, `$attempt->update([...])`, dan `LearnerLessonProgress::updateOrCreate([...])` secara atomik.

### Checkpoint Verifikasi

Pastikan tidak ada error sintaks PHP pada layanan baru:

```powershell
php -l app/Services/LearningService.php
```

**Penjelasan Kode — Verifikasi `LearningService`**
- **Fungsi & Tujuan:** Memeriksa validitas sintaks PHP berkas `app/Services/LearningService.php` sebelum dipakai oleh controller.
- **Penjelasan Kode:** Perintah `php -l` melakukan *linting* tanpa mengeksekusi kode.

---

## Task 5.2: Membangun Halaman Jalur Belajar Zig-Zag (`LearningPath`) v1

### Tujuan dan Konsep

Halaman `/learner` (`LearningPath`) adalah beranda pelajar yang menampilkan seluruh bagian berstatus `published` beserta simpul pelajaran dalam tata letak vertikal zig-zag. Setiap simpul pelajaran memiliki empat kemungkinan status (`completed`, `active`, `unpublished`, `locked`) yang dihitung sepenuhnya di server oleh `LearningPathController` dan `AccessControlService`.

Pelajaran yang belum berstatus `published` tidak diizinkan dibuka oleh pelajar, tetapi tetap ditampilkan sebagai simpul abu-abu berikon jam dengan keterangan `Segera hadir (dalam validasi)` agar struktur 5 pelajaran per bagian tetap konsisten. Pada versi `v1` ini, panel kanan (`rightRail`) menampilkan kartu **Progres Kurikulum**, sementara kartu Level/XP, tombol Kamus, `QuizNode`, dan kartu Rekomendasi Remedial akan ditambahkan secara bertahap di Modul 06 dan Modul 07.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LearningPathController.php` `[BARU]`
- `resources/js/Pages/Learner/LearningPath.jsx` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/LearningPathController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Unit;
use App\Services\AccessControlService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LearningPathController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
    ) {
    }

    public function index(Request $request): Response
    {
        $profile = $request->user()->profile;

        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
        ])
            ->where('status', ContentStatus::Published)
            ->orderBy('order_number')
            ->get();

        $completedProgress = LearnerLessonProgress::where('user_id', $profile->id)
            ->where('status', 'completed')
            ->get()
            ->keyBy('lesson_id');

        $totalPublishedLessons = 0;
        $completedPublishedLessons = 0;

        $unitsPayload = $units->map(function (Unit $unit) use (
            $profile,
            $completedProgress,
            &$totalPublishedLessons,
            &$completedPublishedLessons
        ) {
            $unitUnlocked = $this->accessControlService->isUnitUnlocked($profile, $unit);

            $lessonsPayload = $unit->lessons->map(function (Lesson $lesson) use (
                $profile,
                $unitUnlocked,
                $completedProgress,
                &$totalPublishedLessons,
                &$completedPublishedLessons
            ) {
                $isPublished = $lesson->status === ContentStatus::Published;
                if ($isPublished) {
                    $totalPublishedLessons++;
                }

                $progress = $completedProgress->get($lesson->id);
                $isCompleted = $isPublished
                    && $progress
                    && (int) $progress->completed_content_version === (int) $lesson->content_version;

                if ($isCompleted) {
                    $completedPublishedLessons++;
                }

                $nodeStatus = 'locked';
                if (! $isPublished) {
                    $nodeStatus = 'unpublished';
                } elseif ($isCompleted) {
                    $nodeStatus = 'completed';
                } elseif ($unitUnlocked && $this->accessControlService->isLessonUnlocked($profile, $lesson)) {
                    $nodeStatus = 'active';
                }

                return [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'order_number' => $lesson->order_number,
                    'node_status' => $nodeStatus,
                    'best_score' => $progress?->best_score,
                ];
            })->values();

            return [
                'id' => $unit->id,
                'title' => $unit->title,
                'description' => $unit->description,
                'order_number' => $unit->order_number,
                'is_unlocked' => $unitUnlocked,
                'lessons' => $lessonsPayload,
                'quiz' => null,
                'active_remedials' => [],
            ];
        })->values();

        return Inertia::render('Learner/LearningPath', [
            'units' => $unitsPayload,
            'summary' => [
                'completed_lessons' => $completedPublishedLessons,
                'total_lessons' => $totalPublishedLessons,
            ],
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (v1)**
- **Fungsi & Tujuan:** Menjadi controller tipis untuk halaman beranda Pelajar (`/learner`), menyusun status setiap unit, simpul pelajaran, dan ringkasan progres kurikulum sebelum dirender oleh `Learner/LearningPath`.
- **Penjelasan Kode:**
  - `__construct(private AccessControlService $accessControlService)`: Pada v1 hanya menyuntikkan `AccessControlService`.
  - `index(Request $request): Response`:
    1. Mengambil seluruh unit `ContentStatus::Published` beserta relasi `lessons` terurut, serta daftar progres pelajaran yang sudah lulus (`$completedProgress`).
    2. Untuk setiap unit, memetakan setiap pelajaran menjadi salah satu dari 4 `node_status`: `unpublished` (belum terbit), `completed` (terbit & `completed_content_version === content_version`), `active` (unit terbuka & lolos `isLessonUnlocked()`), atau `locked`. Pengecekan `completed_content_version` mencegah kelulusan lama dianggap sah apabila Admin menerbitkan revisi pelajaran.
    3. Mengirim `'quiz' => null` dan `'active_remedials' => []` sebagai bentuk payload awal sebelum fitur Kuis Bagian & Remedial ditambahkan di Modul 06, serta `summary` berisi `completed_lessons` dan `total_lessons` (hanya menghitung pelajaran `published`).
- **Breakdown Query & Transaksi:**
  - `Unit::with(['lessons' => fn ($q) => $q->orderBy('order_number')])->where('status', ContentStatus::Published)->orderBy('order_number')->get()`: Hanya memuat unit berstatus `published` sesuai aturan domain bahwa konten belum terbit tidak tampil ke Pelajar, sekaligus eager-load `lessons` terurut untuk mencegah N+1 query.
  - `LearnerLessonProgress::where('user_id', $profile->id)->where('status', 'completed')->get()->keyBy('lesson_id')`: Memuat seluruh progres selesai dalam satu query lalu mengindeksnya berdasarkan `lesson_id` untuk lookup cepat di memori.
  - Controller ini bersifat baca-saja (*read-only*) tanpa mutasi DB maupun `DB::transaction()`, dan sama sekali tidak memuat relasi `questions` maupun `answerKey`.

2. Buat berkas `resources/js/Pages/Learner/LearningPath.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { Play, Check, Lock, Clock, Star } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import ProgressBar from '../../Components/UI/ProgressBar';
import EmptyState from '../../Components/UI/EmptyState';

const ZIGZAG_OFFSETS = ['translate-x-0', 'sm:translate-x-10', 'sm:-translate-x-8', 'sm:translate-x-8', 'translate-x-0'];

function LessonNode({ unitOrder, lesson, index }) {
    const offset = ZIGZAG_OFFSETS[index % ZIGZAG_OFFSETS.length];
    const status = lesson.node_status;

    const circleContent = () => {
        if (status === 'completed') {
            return (
                <Link
                    href={`/learner/lessons/${lesson.id}`}
                    aria-label={`Ulangi Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title} (Selesai)`}
                    className="w-[72px] h-[72px] rounded-full tactile-success flex items-center justify-center"
                >
                    <Check className="w-8 h-8 text-white stroke-[2.75]" aria-hidden="true" />
                </Link>
            );
        }

        if (status === 'active') {
            return (
                <div className="flex flex-col items-center gap-2">
                    <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                        MULAI
                    </span>
                    <Link
                        href={`/learner/lessons/${lesson.id}`}
                        aria-label={`Mulai Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title}`}
                        className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                    >
                        <Play className="w-8 h-8 text-ink fill-ink ml-0.5" aria-hidden="true" />
                    </Link>
                </div>
            );
        }

        if (status === 'unpublished') {
            return (
                <div
                    aria-label={`Pelajaran ${unitOrder}.${lesson.order_number}: Segera hadir (dalam validasi)`}
                    className="w-[72px] h-[72px] rounded-full bg-surface-soft border-2 border-dashed border-border-control flex items-center justify-center text-ink-soft"
                >
                    <Clock className="w-6 h-6" aria-hidden="true" />
                </div>
            );
        }

        return (
            <div
                aria-label={`Pelajaran ${unitOrder}.${lesson.order_number}: Terkunci`}
                className="w-[72px] h-[72px] rounded-full tactile-locked flex items-center justify-center"
            >
                <Lock className="w-6 h-6 text-ink-soft" aria-hidden="true" />
            </div>
        );
    };

    return (
        <div className={`flex flex-col items-center text-center max-w-[240px] ${offset}`}>
            {circleContent()}
            <p className="mt-2.5 text-xs font-bold text-ink-soft">
                Pelajaran {unitOrder}.{lesson.order_number}
            </p>
            <p className="text-sm font-bold text-ink leading-snug">{lesson.title}</p>
            {status === 'unpublished' && (
                <span className="mt-1 text-xs font-medium text-ink-soft">
                    Segera hadir (dalam validasi)
                </span>
            )}
        </div>
    );
}

export default function LearningPath({ units, summary }) {
    const rightRail = (
        <div className="space-y-4">
            <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                <h2 className="font-display text-base font-bold text-ink">Progres Kurikulum</h2>
                <ProgressBar
                    value={summary.completed_lessons}
                    max={Math.max(1, summary.total_lessons)}
                    tone="success"
                    label="Pelajaran terbit yang sudah lulus"
                />
                <p className="text-xs text-ink-soft">
                    {summary.completed_lessons} dari {summary.total_lessons} pelajaran terbit selesai.
                </p>
            </div>
        </div>
    );

    return (
        <AppLayout rightRail={rightRail}>
            <Head title="Jalur Belajar Bahasa Pasan" />

            <div className="space-y-8">
                <div>
                    <h1 className="font-display text-[24px] sm:text-[26px] lg:text-[28px] font-bold text-ink">
                        Jalur Belajar Bahasa Pasan
                    </h1>
                    <p className="text-sm sm:text-[15px] text-ink-soft mt-1">
                        Ikuti pelajaran secara berurutan, lalu taklukkan Kuis Bagian untuk membuka bagian berikutnya.
                    </p>
                </div>

                {units.length === 0 ? (
                    <EmptyState
                        title="Kurikulum belum tersedia"
                        description="Materi pembelajaran sedang disiapkan oleh Admin dan Validator."
                    />
                ) : (
                    <div className="space-y-10">
                        {units.map((unit) => (
                            <section key={unit.id} className="space-y-6">
                                {/* Bagian Banner */}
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
                                            {unit.is_unlocked ? (
                                                <>
                                                    <Star className="w-3.5 h-3.5" aria-hidden="true" />
                                                    <span>Aktif</span>
                                                </>
                                            ) : (
                                                <>
                                                    <Lock className="w-3.5 h-3.5" aria-hidden="true" />
                                                    <span>Terkunci</span>
                                                </>
                                            )}
                                        </span>
                                    </div>
                                </div>

                                {/* Vertical Zig-Zag Nodes */}
                                <div className="flex flex-col items-center gap-7 py-2">
                                    {unit.lessons.map((lesson, idx) => (
                                        <LessonNode
                                            key={lesson.id}
                                            unitOrder={unit.order_number}
                                            lesson={lesson}
                                            index={idx}
                                        />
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

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (v1)**
- **Fungsi & Tujuan:** Merender beranda jalur belajar vertikal zig-zag untuk Pelajar lengkap dengan banner per bagian, simpul pelajaran, dan panel kanan (`rightRail`) berisi kartu Progres Kurikulum.
- **Penjelasan Kode:**
  - `ZIGZAG_OFFSETS`: Array kelas offset responsif (`translate-x-0`, `sm:translate-x-10`, `sm:-translate-x-8`, `sm:translate-x-8`, `translate-x-0`) berprefix `sm:` agar pada layar ponsel sempit seluruh simpul tetap lurus di tengah tanpa *horizontal overflow*.
  - Sub-komponen `LessonNode({ unitOrder, lesson, index })`: Merender lingkaran simpul sesuai `lesson.node_status`:
    - `completed`: `<Link>` menuju `/learner/lessons/${lesson.id}` dengan kelas `tactile-success` dan ikon `Check`.
    - `active`: Badge teks `MULAI` + `<Link>` berukuran `84x84px` (`tactile-accent`, ikon `Play` berwarna `text-ink`).
    - `unpublished`: Elemen non-interaktif bergaris putus-putus dengan ikon `Clock` dan teks `Segera hadir (dalam validasi)`.
    - `locked`: Elemen non-interaktif `tactile-locked` dengan ikon `Lock`.
  - Komponen utama `LearningPath({ units, summary })`:
    - Membangun `rightRail` berisi kartu `Progres Kurikulum` (`ProgressBar` tone `success`). Kartu Level/XP, tombol Kamus, `QuizNode`, dan kartu Rekomendasi Remedial baru ditambahkan pada Modul 06 dan Modul 07.
    - Menampilkan `<EmptyState />` bila `units.length === 0`, atau merender daftar `<section>` tiap unit berisi banner `tactile-brand` dan daftar simpul pelajaran zig-zag.
  - **Aksesibilitas:** Status tidak hanya mengandalkan warna (memadukan warna, ikon berbeda, teks label, dan `aria-label` deskriptif pada setiap simpul), teks di atas `--color-accent` memakai `text-ink`, dan seluruh simpul interaktif memenuhi target sentuh ≥ 44px (`72px` hingga `84px`).

### Checkpoint Verifikasi

Periksa sintaks controller dan pastikan build Vite berhasil memproses halaman `LearningPath.jsx`:

```powershell
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

**Penjelasan Kode — Verifikasi `LearningPath`**
- **Fungsi & Tujuan:** Memastikan `LearningPathController.php` bebas error sintaks PHP dan `LearningPath.jsx` terkompilasi tanpa error impor di Vite.
- **Penjelasan Kode:** `php -l` memeriksa sintaks controller, sementara `npm run build` menguji bundling React/Inertia.

---

## Task 5.3: Membangun Pemutar Pelajaran Fokus (`LessonPlayer`) Tanpa Membocorkan Kunci Jawaban

### Tujuan dan Konsep

Saat pelajar membuka `/learner/lessons/{lesson}`, seluruh antarmuka berpindah ke `FocusLayout` tanpa bilah navigasi agar perhatian terpusat pada satu aktivitas per langkah (`stepIndex`). Controller `LessonController` (v1) mengawal tiga gerbang utama sekaligus:

1. **Penegakan status terbit dan urutan akses:** Pelajaran yang belum berstatus `ContentStatus::Published` mengembalikan HTTP `404`. Untuk mode reguler, `AccessControlService::isLessonUnlocked()` memastikan pelajaran sebelumnya sudah lulus (jika belum, mengembalikan HTTP `403`). *(Cabang mode remedial ditambahkan di Modul 06).*
2. **Proyeksi kolom eksplisit anti-bocor kunci jawaban:** Saat memuat soal latihan (`activities.questions`), controller hanya memilih kolom aman (`id`, `activity_id`, `question_type`, `question_text`, `question_data`, `points`, `order_number`), **tidak** menyertakan kolom `explanation` sebelum dijawab, dan **dilarang** melakukan *eager-load* relasi `answerKey`. Dengan demikian, baik atribut `data-page` pada HTML awal maupun respons JSON Inertia tidak pernah memuat kunci jawaban.
3. **Alur bertahap di `LessonPlayer.jsx`:** Aktivitas materi menampilkan teks penjelasan, catatan, kosakata kunci, serta contoh kalimat, lalu ditandai selesai lewat `POST /learner/lessons/{lesson}/activities/{activity}/complete`. Aktivitas latihan merender komponen soal sesuai jenisnya (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`), mengirim jawaban per soal ke `POST /learner/lessons/{lesson}/responses`, menampilkan umpan balik `flash.lesson_feedback`, dan mengakhiri percobaan lewat `POST /learner/lessons/{lesson}/finish` untuk menampilkan layar hasil (`flash.lesson_result`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LessonController.php` `[BARU]`
- `resources/js/Pages/Learner/LessonPlayer.jsx` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/LessonController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonActivityProgress;
use App\Models\LessonAttempt;
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
use App\Services\AccessControlService;
use App\Services\LearningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LessonController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
        private LearningService $learningService,
    ) {
    }

    public function show(Request $request, Lesson $lesson): Response
    {
        if ($lesson->status !== ContentStatus::Published) {
            abort(404, 'Lesson ini belum diterbitkan.');
        }

        $profile = $request->user()->profile;
        $mode = 'regular';

        if (! $this->accessControlService->isLessonUnlocked($profile, $lesson)) {
            abort(403, 'Selesaikan lesson sebelumnya terlebih dahulu.');
        }

        $attempt = $this->learningService->startOrResumeAttempt($profile, $lesson);

        $lesson->load([
            'unit:id,title,order_number',
            'activities' => fn ($q) => $q->orderBy('order_number'),
            'activities.material.vocabularies:id,pasan_word,indonesian_meaning,category',
            'activities.material.examples:id,material_id,pasan_text,indonesian_translation,order_number',
            'activities.questions' => fn ($q) => $q->select([
                'id',
                'activity_id',
                'question_type',
                'question_text',
                'question_data',
                'points',
                'order_number',
            ])->orderBy('order_number'),
        ]);

        $completedActivityIds = LessonActivityProgress::where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->where('progress_type', 'regular')
            ->whereNull('remedial_assignment_id')
            ->where('status', 'completed')
            ->pluck('activity_id')
            ->values();

        $submittedResponses = LessonResponse::where('attempt_id', $attempt->id)
            ->get(['question_id', 'response_data', 'is_correct', 'earned_points'])
            ->keyBy('question_id');

        $activitiesPayload = $lesson->activities->map(fn (LessonActivity $act) => [
            'id' => $act->id,
            'activity_type' => $act->activity_type->value,
            'title' => $act->title,
            'instruction' => $act->instruction,
            'order_number' => $act->order_number,
            'is_required' => $act->is_required,
            'material' => $act->activity_type === ActivityType::Material && $act->material ? [
                'id' => $act->material->id,
                'content' => $act->material->content,
                'explanation' => $act->material->explanation,
                'vocabularies' => $act->material->vocabularies->map(fn ($v) => [
                    'id' => $v->id,
                    'pasan_word' => $v->pasan_word,
                    'indonesian_meaning' => $v->indonesian_meaning,
                    'category' => $v->category,
                ])->values(),
                'examples' => $act->material->examples->map(fn ($ex) => [
                    'id' => $ex->id,
                    'pasan_text' => $ex->pasan_text,
                    'indonesian_translation' => $ex->indonesian_translation,
                ])->values(),
            ] : null,
            'questions' => $act->activity_type === ActivityType::Exercise ? $act->questions->map(fn (LessonQuestion $q) => [
                'id' => $q->id,
                'question_type' => $q->question_type->value,
                'question_text' => $q->question_text,
                'question_data' => $q->question_data,
                'points' => $q->points,
                'order_number' => $q->order_number,
            ])->values() : [],
        ])->values();

        return Inertia::render('Learner/LessonPlayer', [
            'lesson' => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'order_number' => $lesson->order_number,
                'unit_title' => $lesson->unit?->title,
                'unit_order' => $lesson->unit?->order_number,
            ],
            'attempt' => [
                'id' => $attempt->id,
                'attempt_number' => $attempt->attempt_number,
                'attempt_type' => $attempt->attempt_type,
                'remedial_assignment_id' => $attempt->remedial_assignment_id,
            ],
            'activities' => $activitiesPayload,
            'completed_activity_ids' => $completedActivityIds,
            'submitted_responses' => $submittedResponses,
            'mode' => $mode,
        ]);
    }

    public function completeActivity(Request $request, Lesson $lesson, LessonActivity $activity): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
        ]);

        $profile = $request->user()->profile;
        $attempt = LessonAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();

        if ($activity->lesson_id !== $lesson->id) {
            abort(404);
        }

        $this->learningService->completeActivity($profile, $lesson, $activity, $attempt);

        return back();
    }

    public function storeResponse(Request $request, Lesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
            'question_id' => ['required', 'uuid'],
            'response_data' => ['required', 'array'],
        ]);

        $profile = $request->user()->profile;
        $attempt = LessonAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();

        $question = LessonQuestion::where('id', $validated['question_id'])
            ->whereHas('activity', fn ($q) => $q->where('lesson_id', $lesson->id))
            ->firstOrFail();

        $feedback = $this->learningService->submitResponse($attempt, $question, $validated['response_data']);

        return back()->with('lesson_feedback', [
            'question_id' => $question->id,
            ...$feedback,
        ]);
    }

    public function finish(Request $request, Lesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
        ]);

        $profile = $request->user()->profile;
        $attempt = LessonAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();

        $result = $this->learningService->finishAttempt($attempt);

        return back()->with('lesson_result', $result);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (v1)**
- **Fungsi & Tujuan:** Mengatur seluruh endpoint HTTP untuk pemutar pelajaran Pelajar (`/learner/lessons/{lesson}` dan aksi `completeActivity`, `storeResponse`, `finish`), menegakkan gerbang akses mode reguler, serta menjamin kunci jawaban tidak pernah keluar ke browser Pelajar.
- **Penjelasan Kode:**
  - `show(Request $request, Lesson $lesson): Response`:
    1. Menolak pelajaran yang belum `ContentStatus::Published` dengan HTTP `404`.
    2. Menetapkan `$mode = 'regular'` dan memeriksa `AccessControlService::isLessonUnlocked()`; mengembalikan HTTP `403` jika pelajaran sebelumnya belum lulus.
    3. Memulai atau melanjutkan percobaan melalui `LearningService::startOrResumeAttempt($profile, $lesson)`.
    4. Memuat aktivitas materi beserta kosakata/contoh dan aktivitas latihan dengan proyeksi kolom eksplisit, lalu memetakan `$activitiesPayload` secara manual ke 6 properti soal aman saja (`id`, `question_type`, `question_text`, `question_data`, `points`, `order_number`)—**tanpa** `answer_key` maupun `explanation`—sebelum dikirim ke `Inertia::render('Learner/LessonPlayer', ...)`. Ini krusial karena Inertia menyisipkan seluruh `props` ke atribut `data-page` pada HTML awal dan payload JSON XHR.
  - `completeActivity(Request $request, Lesson $lesson, LessonActivity $activity): RedirectResponse`: Memvalidasi `attempt_id` (UUID), memastikan kepemilikan percobaan serta kecocokan `$activity->lesson_id === $lesson->id` (`404` jika tidak cocok), lalu memanggil `LearningService::completeActivity()` dan `return back()`.
  - `storeResponse(Request $request, Lesson $lesson): RedirectResponse`: Memvalidasi `attempt_id`, `question_id`, dan `response_data` (array), memastikan kepemilikan percobaan dan bahwa soal milik `$lesson`, memanggil `LearningService::submitResponse()` (di sinilah `ScoringService` baru me-load `answerKey` di server), lalu mengembalikan umpan balik lewat flash session `lesson_feedback`.
  - `finish(Request $request, Lesson $lesson): RedirectResponse`: Memvalidasi `attempt_id`, memverifikasi kepemilikan percobaan, memanggil `LearningService::finishAttempt()`, lalu mengembalikan ringkasan skor, XP, lencana, dan pembahasan lewat flash session `lesson_result`.
- **Breakdown Query & Transaksi:**
  - `$lesson->load([... 'activities.questions' => fn ($q) => $q->select(['id', 'activity_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number'])->orderBy('order_number')])`: Query proyeksi kolom eksplisit yang **dilarang** me-load relasi `answerKey` dan sengaja tidak mengambil kolom `explanation` demi aturan keamanan kunci jawaban.
  - `LessonActivityProgress::where('user_id', $profile->id)->where('lesson_id', $lesson->id)->where('progress_type', 'regular')->whereNull('remedial_assignment_id')->where('status', 'completed')->pluck('activity_id')`: Memuat daftar ID aktivitas selesai untuk mode reguler (`remedial_assignment_id = null`).
  - `LessonResponse::where('attempt_id', $attempt->id)->get(['question_id', 'response_data', 'is_correct', 'earned_points'])->keyBy('question_id')`: Memulihkan jawaban yang sudah dikirim saat Pelajar melanjutkan percobaan `InProgress`.
  - `LessonAttempt::where('id', $validated['attempt_id'])->where('user_id', $profile->id)->where('lesson_id', $lesson->id)->firstOrFail()` (di `completeActivity`, `storeResponse`, `finish`) serta `LessonQuestion::where('id', $validated['question_id'])->whereHas('activity', fn ($q) => $q->where('lesson_id', $lesson->id))->firstOrFail()` (di `storeResponse`): Mencegah manipulasi ID lintas pengguna atau lintas pelajaran. Seluruh transaksi `DB::transaction()` dikelola di dalam `LearningService`.

2. Buat berkas `resources/js/Pages/Learner/LessonPlayer.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, AlertCircle, Sparkles, BookOpen, RotateCcw } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';
import EmptyState from '../../Components/UI/EmptyState';

export default function LessonPlayer({
    lesson,
    attempt,
    activities,
    completed_activity_ids,
    submitted_responses,
    mode,
}) {
    const { flash } = usePage().props;
    const lessonFeedback = flash?.lesson_feedback;
    const lessonResult = flash?.lesson_result;

    const [stepIndex, setStepIndex] = useState(0);
    const [answers, setAnswers] = useState(() => {
        const init = {};
        Object.entries(submitted_responses || {}).forEach(([qId, r]) => {
            init[qId] = r.response_data;
        });
        return init;
    });
    const [submitting, setSubmitting] = useState(false);

    const totalSteps = activities.length;
    const current = activities[stepIndex];

    const handleCompleteMaterial = () => {
        setSubmitting(true);
        router.post(
            `/learner/lessons/${lesson.id}/activities/${current.id}/complete`,
            { attempt_id: attempt.id },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
                onSuccess: () => {
                    if (stepIndex < totalSteps - 1) {
                        setStepIndex(stepIndex + 1);
                    }
                },
            }
        );
    };

    const handleSubmitQuestion = (questionId) => {
        const responseData = answers[questionId];
        if (!responseData) return;

        setSubmitting(true);
        router.post(
            `/learner/lessons/${lesson.id}/responses`,
            {
                attempt_id: attempt.id,
                question_id: questionId,
                response_data: responseData,
            },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const handleFinishLesson = () => {
        setSubmitting(true);
        router.post(
            `/learner/lessons/${lesson.id}/finish`,
            { attempt_id: attempt.id },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const renderQuestion = (q) => {
        const saved = submitted_responses?.[q.id];
        const props = {
            question: q,
            value: answers[q.id],
            disabled: submitting,
            onChange: (val) => setAnswers({ ...answers, [q.id]: val }),
        };

        return (
            <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold text-ink-soft">
                        Soal {q.order_number} ({q.points} poin)
                    </span>
                    {saved && (
                        <StatusBadge
                            status={saved.is_correct ? 'passed' : 'failed'}
                            labelOverride={saved.is_correct ? 'Tersimpan: Benar' : 'Tersimpan: Periksa Lagi'}
                        />
                    )}
                </div>

                <p className="font-semibold text-base text-ink">{q.question_text}</p>

                {q.question_type === 'word_order' ? (
                    <WordOrder {...props} />
                ) : q.question_type === 'matching' ? (
                    <MatchingPairs {...props} />
                ) : q.question_type === 'fill_blank' ? (
                    <FillBlank {...props} />
                ) : (
                    <MultipleChoice {...props} />
                )}

                {lessonFeedback && lessonFeedback.question_id === q.id && (
                    <div
                        className={`p-3.5 rounded-[12px] border text-sm space-y-1 animate-slide-up ${
                            lessonFeedback.is_correct
                                ? 'bg-success-tint border-success text-ink'
                                : 'bg-brand-tint border-brand text-ink'
                        }`}
                    >
                        <p className="font-bold flex items-center gap-1.5">
                            {lessonFeedback.is_correct ? (
                                <CheckCircle2 className="w-4 h-4 text-success" aria-hidden="true" />
                            ) : (
                                <AlertCircle className="w-4 h-4 text-brand" aria-hidden="true" />
                            )}
                            <span>
                                {lessonFeedback.is_correct ? 'Jawaban tepat!' : 'Belum tepat.'} ({lessonFeedback.earned_points} / {lessonFeedback.max_points} poin)
                            </span>
                        </p>
                        {lessonFeedback.explanation && (
                            <p className="text-ink-soft">{lessonFeedback.explanation}</p>
                        )}
                    </div>
                )}

                <div className="flex justify-end">
                    <TactileButton
                        variant="accent"
                        disabled={submitting || !answers[q.id]}
                        onClick={() => handleSubmitQuestion(q.id)}
                        className="min-h-11 px-4 text-sm"
                    >
                        Periksa Jawaban
                    </TactileButton>
                </div>
            </div>
        );
    };

    const allQuestionsInCurrent = current?.questions || [];
    const allCurrentQuestionsSubmitted = allQuestionsInCurrent.every(
        (q) => Boolean(submitted_responses?.[q.id])
    );

    return (
        <FocusLayout
            closeHref="/learner"
            progressValue={lessonResult ? totalSteps : stepIndex + 1}
            progressMax={Math.max(1, totalSteps)}
            progressTone={mode === 'remedial' ? 'accent' : 'success'}
            progressLabel={
                totalSteps > 0
                    ? `${mode === 'remedial' ? 'Remedial ' : ''}${stepIndex + 1} / ${totalSteps}`
                    : 'Kosong'
            }
        >
            <Head title={lesson.title} />

            {totalSteps === 0 ? (
                <EmptyState
                    title="Materi pelajaran belum tersedia"
                    description="Pelajaran ini belum memiliki aktivitas materi maupun latihan."
                    actionLabel="Kembali ke Jalur Belajar"
                    actionHref="/learner"
                />
            ) : lessonResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={lessonResult.status}
                            labelOverride={lessonResult.status === 'passed' ? 'Lulus Pelajaran' : 'Belum Lulus (Min. 75)'}
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">
                            {lessonResult.score} / 100
                        </h1>
                        {lessonResult.xp_awarded > 0 && (
                            <span className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-[10px] bg-accent text-ink text-sm font-bold">
                                <Sparkles className="w-4 h-4" aria-hidden="true" />
                                +{lessonResult.xp_awarded} XP
                            </span>
                        )}
                    </div>

                    {lessonResult.new_badges?.length > 0 && (
                        <div className="p-4 rounded-[16px] bg-accent-tint border border-accent-border text-sm text-ink">
                            <p className="font-bold">Lencana Baru Diraih:</p>
                            <ul className="list-disc pl-5 mt-1">
                                {lessonResult.new_badges.map((b) => (
                                    <li key={b.code}>{b.name}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {lessonResult.review_items?.length > 0 && (
                        <div className="space-y-2.5">
                            <h2 className="font-display text-lg font-bold text-ink">Pembahasan Soal</h2>
                            {lessonResult.review_items.map((item, idx) => (
                                <div key={item.question_id} className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle space-y-1">
                                    <p className="font-semibold text-sm text-ink">
                                        {idx + 1}. {item.question_text}
                                    </p>
                                    <p className={`text-xs font-bold ${item.is_correct ? 'text-success' : 'text-brand'}`}>
                                        {item.is_correct ? 'Benar' : 'Perlu diperbaiki'} ({item.earned_points} / {item.max_points} poin)
                                    </p>
                                    {item.explanation && <p className="text-xs text-ink-soft">{item.explanation}</p>}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="flex flex-wrap justify-center gap-3 pt-2">
                        {lessonResult.status !== 'passed' && (
                            <TactileButton
                                variant="accent"
                                onClick={() => router.visit(window.location.href)}
                            >
                                <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                <span>Ulangi Latihan</span>
                            </TactileButton>
                        )}
                        <TactileButton variant="brand" href="/learner">
                            Kembali ke Jalur Belajar
                        </TactileButton>
                    </div>
                </div>
            ) : (
                <div className="space-y-6">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            Bagian {lesson.unit_order}: {lesson.unit_title} | Pelajaran {lesson.unit_order}.{lesson.order_number}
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
                            {current.questions.map((q) => renderQuestion(q))}
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                        <TactileButton
                            variant="neutral"
                            disabled={stepIndex === 0 || submitting}
                            onClick={() => setStepIndex(Math.max(0, stepIndex - 1))}
                        >
                            Sebelumnya
                        </TactileButton>

                        {current.activity_type === 'material' ? (
                            stepIndex < totalSteps - 1 ? (
                                <TactileButton variant="success" disabled={submitting} onClick={handleCompleteMaterial}>
                                    Tandai Selesai & Lanjut
                                </TactileButton>
                            ) : (
                                <TactileButton
                                    variant="success"
                                    disabled={submitting}
                                    onClick={() => {
                                        router.post(
                                            `/learner/lessons/${lesson.id}/activities/${current.id}/complete`,
                                            { attempt_id: attempt.id },
                                            { onSuccess: () => handleFinishLesson() }
                                        );
                                    }}
                                >
                                    Tandai Selesai & Akhiri
                                </TactileButton>
                            )
                        ) : stepIndex < totalSteps - 1 ? (
                            <TactileButton
                                variant="brand"
                                disabled={!allCurrentQuestionsSubmitted || submitting}
                                onClick={() => setStepIndex(stepIndex + 1)}
                            >
                                Lanjut ke Aktivitas Berikutnya
                            </TactileButton>
                        ) : (
                            <TactileButton
                                variant="success"
                                disabled={!allCurrentQuestionsSubmitted || submitting}
                                onClick={handleFinishLesson}
                            >
                                Selesaikan Pelajaran
                            </TactileButton>
                        )}
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Learner/LessonPlayer.jsx`**
- **Fungsi & Tujuan:** Menyediakan antarmuka pemutar pelajaran terfokus (`FocusLayout`) satu aktivitas per langkah untuk materi maupun 4 jenis soal latihan, lengkap dengan umpan balik instan per soal dan layar hasil akhir pelajaran.
- **Penjelasan Kode:**
  - **Props & Flash:** Menerima `lesson`, `attempt`, `activities`, `completed_activity_ids`, `submitted_responses`, `mode`, serta membaca `flash.lesson_feedback` dan `flash.lesson_result` dari `usePage().props`. Aman bekerja saat `mode === 'regular'`, `xp_awarded === 0`, dan `new_badges === []` (blok XP dan lencana baru otomatis tersembunyi hingga aktif di Modul 07).
  - **State Lokal:**
    - `stepIndex` (`useState(0)`): Indeks aktivitas yang sedang aktif.
    - `answers` (`useState(() => ...)`): Diinisialisasi dari `submitted_responses` agar jawaban sebelumnya langsung terisi saat sesi dilanjutkan (*resume*).
    - `submitting` (`useState(false)`): Mengunci tombol aksi selama request Inertia berlangsung untuk mencegah submit ganda.
  - **Handler:**
    - `handleCompleteMaterial()`: Mengirim `POST /learner/lessons/${lesson.id}/activities/${current.id}/complete` dengan `preserveScroll: true`, lalu otomatis memajukan `stepIndex` saat sukses.
    - `handleSubmitQuestion(questionId)`: Mengirim `POST /learner/lessons/${lesson.id}/responses` berisi `attempt_id`, `question_id`, dan `response_data` untuk satu soal.
    - `handleFinishLesson()`: Mengirim `POST /learner/lessons/${lesson.id}/finish` untuk memicu perhitungan skor akhir dan kelulusan di server.
  - **Rendering & Kondisi:**
    - `renderQuestion(q)`: Memilih komponen soal berdasarkan `q.question_type` (`WordOrder`, `MatchingPairs`, `FillBlank`, atau `MultipleChoice`), menampilkan `StatusBadge` jika sudah tersimpan, merender kotak umpan balik `lessonFeedback` (ikon `CheckCircle2`/`AlertCircle`, skor, dan `explanation`), serta tombol **Periksa Jawaban** (`disabled={submitting || !answers[q.id]}`).
    - `allCurrentQuestionsSubmitted`: Memastikan tombol **Lanjut ke Aktivitas Berikutnya** atau **Selesaikan Pelajaran** baru aktif setelah seluruh soal pada langkah latihan saat ini terkirim ke server.
    - Tiga cabang tampilan utama di dalam `FocusLayout`: (1) `<EmptyState />` jika `totalSteps === 0`, (2) kartu hasil `lessonResult` (skor `/ 100`, badge kelulusan, `+XP` jika > 0, daftar `new_badges` jika ada, `review_items`, dan tombol **Ulangi Latihan** jika belum lulus), atau (3) tampilan langkah aktif (kartu materi dengan catatan/kosakata/contoh kalimat, atau daftar soal latihan) beserta tombol navigasi **Sebelumnya** dan tombol lanjut/selesai.
  - **Aksesibilitas:** Memakai `FocusLayout` dengan progress bar dinamis (tone `accent` untuk remedial, `success` untuk reguler), target sentuh `min-h-11`, ikon pendamping status (`CheckCircle2`, `AlertCircle`, `Sparkles`, `BookOpen`, `RotateCcw`), dan kontras `bg-accent text-ink` pada badge XP.

### Checkpoint Verifikasi

Periksa sintaks controller dan pastikan build Vite berhasil memproses halaman `LessonPlayer.jsx`:

```powershell
php -l app/Http/Controllers/Learner/LessonController.php
npm run build
```

**Penjelasan Kode — Verifikasi `LessonPlayer`**
- **Fungsi & Tujuan:** Memastikan `LessonController.php` valid secara sintaks PHP dan `LessonPlayer.jsx` beserta seluruh komponen soal terkompilasi tanpa error di Vite.
- **Penjelasan Kode:** `php -l` memeriksa sintaks PHP, dan `npm run build` memverifikasi proses bundling produksi frontend.

---

## Task 5.4: Memperbarui Flash Middleware, Mendaftarkan Rute Pelajaran Learner, dan Menjalankan `LessonLearningAndSecurityTest` (v1)

### Tujuan dan Konsep

Agar `LessonPlayer.jsx` dapat membaca umpan balik soal (`lesson_feedback`) dan hasil akhir pelajaran (`lesson_result`) dari `usePage().props.flash`, kita memastikan kedua key flash tersebut terdaftar di `HandleInertiaRequests`. Selanjutnya, kita memperbarui `routes/web.php` untuk mengganti placeholder `/learner` dari Modul 03 dengan `LearningPathController@index` (`learner.home`) serta mendaftarkan keempat rute pemutar pelajaran `LessonController` (`learner.lessons.show`, `learner.lessons.activities.complete`, `learner.lessons.responses.store`, dan `learner.lessons.finish`). Berkat `SectionOneContentSeeder` dari Modul 02, Pelajaran 1.1–1.5 sudah berstatus `published` sehingga Anda dapat langsung membuka dan mengujinya di browser begitu modul ini selesai.

Setelah rute terdaftar, kita menulis fitur test `tests/Feature/LessonLearningAndSecurityTest.php` (v1) untuk memverifikasi kontrak kritis berikut:
1. Pelajaran berstatus `draft` mengembalikan HTTP `404` saat diakses pelajar.
2. Atribut `data-page` HTML dan props Inertia di `/learner/lessons/{lesson}` tidak pernah mengandung `answer_key`, `explanation`, maupun string kunci rahasia (`DO_NOT_LEAK`, `correct_option`, `correct_order`).
3. Percobaan 1 gagal (skor di bawah `75`) menghasilkan `status = failed`.
4. Percobaan 2 lulus (`>= 75`) menghasilkan `status = passed` serta mencatat `LearnerLessonProgress` berstatus `completed` dengan `best_score = 100.0`.

*(Asersi perolehan `+10 XP` pada kelulusan pertama dan pencegahan duplikasi `+0 XP` pada pengulangan akan ditambahkan ke file test ini pada Modul 07 saat membangun sistem Gamifikasi.)*

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`
- `routes/web.php` `[UBAH]`
- `tests/Feature/LessonLearningAndSecurityTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buka `app/Http/Middleware/HandleInertiaRequests.php` dan pastikan kedua key flash pelajaran (`'lesson_feedback'` dan `'lesson_result'`) tercantum pada array `'flash'` di dalam method `share()`:

```php
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                // + TAMBAHKAN: flash umpan balik per soal dan hasil akhir pelajaran
                'lesson_feedback' => fn () => $request->session()->get('lesson_feedback'),
                'lesson_result' => fn () => $request->session()->get('lesson_result'),
            ],
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php`**
- **Fungsi & Tujuan:** Membagikan pesan sesi sementara (`flash.lesson_feedback` dan `flash.lesson_result`) secara otomatis ke seluruh halaman Inertia agar `LessonPlayer.jsx` dapat membaca hasil evaluasi per soal maupun skor akhir lewat `usePage().props.flash`.
- **Penjelasan Kode:** Closure `fn () => $request->session()->get(...)` bersifat *lazy*, sehingga hanya dievaluasi saat Inertia merespons request dan otomatis bernilai `null` pada halaman yang tidak mengirim flash tersebut. *(Jika di proyek Anda key ini sudah tersedia sejak Modul 03, pastikan kedua baris di atas tetap ada.)*

2. Buka `routes/web.php`, lalu tambahkan `use` untuk `LearningPathController` dan `LessonController` pada bagian impor di atas berkas:

```php
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
// + TAMBAHKAN: controller jalur belajar dan pemutar pelajaran Learner
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
```

**Penjelasan Kode — Impor Controller di `routes/web.php`**
- **Fungsi & Tujuan:** Mengimpor `LearningPathController` dan `LessonController` agar dapat direferensikan oleh definisi rute di dalam grup `learner`.
- **Penjelasan Kode:** Tetap mempertahankan seluruh statement `use` dari Modul 03 (`LoginController`, `LogoutController`, `RegisterController`, `WelcomeController`).

3. Masih di `routes/web.php`, ganti grup rute `prefix('learner')` placeholder dari Modul 03 dengan definisi rute lengkap Pelajaran Learner berikut:

```php
Route::post('/logout', [LogoutController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// ~ UBAH: ganti rute placeholder learner dengan controller jalur belajar & pemutar pelajaran
Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', [LearningPathController::class, 'index'])->name('home');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/activities/{activity}/complete', [LessonController::class, 'completeActivity'])->name('lessons.activities.complete');
    Route::post('/lessons/{lesson}/responses', [LessonController::class, 'storeResponse'])->name('lessons.responses.store');
    Route::post('/lessons/{lesson}/finish', [LessonController::class, 'finish'])->name('lessons.finish');
});

Route::middleware(['auth', 'role:validator'])->prefix('validator')->name('validator.')->group(function () {
```

**Penjelasan Kode — Grup Rute `learner` di `routes/web.php`**
- **Fungsi & Tujuan:** Menghubungkan endpoint jalur belajar dan pemutar pelajaran Pelajar ke `LearningPathController` dan `LessonController` di bawah proteksi autentikasi serta middleware peran `role:learner`.
- **Penjelasan Kode:**
  - Grup `Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')` memastikan seluruh 5 rute (`learner.home`, `learner.lessons.show`, `learner.lessons.activities.complete`, `learner.lessons.responses.store`, `learner.lessons.finish`) hanya bisa diakses pengguna terautentikasi berstatus aktif dengan peran `learner` (pengguna lintas peran otomatis mendapat HTTP `403` dari `EnsureUserHasRole`).
  - Route model binding `{lesson}` dan `{activity}` secara otomatis me-resolve UUID menjadi instance model Eloquent sebelum masuk ke controller. Rute kuis ditambahkan di Modul 06, sedangkan rute kamus dan profil ditambahkan di Modul 07.

4. Buat berkas `tests/Feature/LessonLearningAndSecurityTest.php` (v1) dengan isi lengkap berikut:

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonAttempt;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\InitialCurriculumSeeder;
use Inertia\Testing\AssertableInertia as Assert;

function registerLearner($test, string $email = 'siswa@example.com'): User
{
    $test->post('/register', [
        'full_name' => 'Siswa Uji',
        'email' => $email,
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect('/learner');

    return User::where('email', $email)->firstOrFail();
}

test('unpublished lessons are hidden from learner and answer keys never appear in learner inertia props', function () {
    $this->seed(InitialCurriculumSeeder::class);
    $learner = registerLearner($this);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $lesson1 = Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail();

    // Draft lesson cannot be opened
    $this->get("/learner/lessons/{$lesson1->id}")->assertNotFound();

    // Add material + exercise with secret answer_key and publish
    $matAct = $lesson1->activities()->create([
        'activity_type' => ActivityType::Material,
        'title' => 'Materi 1',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $matAct->material()->create(['content' => 'Konten materi']);

    $exAct = $lesson1->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan 1',
        'order_number' => 2,
        'is_required' => true,
    ]);
    $question = $exAct->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Pilih opsi rahasia',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Salah'], ['id' => 'B', 'label' => 'Benar']]],
        'explanation' => 'Pembahasan rahasia',
        'points' => 10,
        'order_number' => 1,
    ]);
    $question->answerKey()->create(['answer_key' => ['correct_option' => 'B', 'secret_marker' => 'DO_NOT_LEAK']]);

    $wordOrderQuestion = $exAct->questions()->create([
        'question_type' => QuestionType::WordOrder,
        'question_text' => 'Susun kata rahasia',
        'question_data' => [
            'words' => [
                ['id' => 'W1', 'text' => 'ren'],
                ['id' => 'W2', 'text' => "ya'"],
                ['id' => 'W3', 'text' => 'kumu'],
            ],
        ],
        'explanation' => 'Pembahasan susun kata',
        'points' => 10,
        'order_number' => 2,
    ]);
    $wordOrderQuestion->answerKey()->create(['answer_key' => ['correct_order' => ['W2', 'W1']]]);
    $lesson1->update(['status' => ContentStatus::Published]);

    $response = $this->get("/learner/lessons/{$lesson1->id}");
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/LessonPlayer')
        ->missing('activities.0.questions.0.answer_key')
        ->missing('activities.1.questions.0.answer_key')
        ->missing('activities.1.questions.0.explanation')
        ->missing('activities.1.questions.1.answer_key')
        ->missing('activities.1.questions.1.explanation')
    );

    expect($response->getContent())->not->toContain('DO_NOT_LEAK');
    expect($response->getContent())->not->toContain('correct_option');
    expect($response->getContent())->not->toContain('correct_order');

    // Attempt 1: fail (< 75) -> status failed
    $attemptId = LessonAttempt::firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/activities/{$matAct->id}/complete", ['attempt_id' => $attemptId]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attemptId,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'A'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attemptId,
        'question_id' => $wordOrderQuestion->id,
        'response_data' => ['ordered_words' => ['W1', 'W2']],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attemptId])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'failed');

    // Attempt 2: pass (>= 75) -> status passed & LearnerLessonProgress tercatat
    $this->get("/learner/lessons/{$lesson1->id}")->assertOk();
    $attempt2Id = LessonAttempt::orderByDesc('attempt_number')->firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt2Id,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'B'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt2Id,
        'question_id' => $wordOrderQuestion->id,
        'response_data' => ['ordered_words' => ['W2', 'W1']],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attempt2Id])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed');

    $progress = LearnerLessonProgress::where('user_id', $learner->id)
        ->where('lesson_id', $lesson1->id)
        ->firstOrFail();

    expect($progress->status)->toBe('completed');
    expect((float) $progress->best_score)->toBe(100.0);
});
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (v1)**
- **Fungsi & Tujuan:** Feature test *end-to-end* yang membuktikan kontrak domain belajar reguler dan keamanan kunci jawaban: konten `draft` tidak dapat diakses Pelajar (`404`), kunci jawaban & pembahasan tidak pernah bocor ke props Inertia maupun HTML mentah, percobaan gagal (`< 75`) berstatus `failed`, serta percobaan lulus (`>= 75`) berstatus `passed` dan mencatat `LearnerLessonProgress` dengan `best_score = 100.0`. Asersi XP (`+10 XP` pada kelulusan pertama dan `+0 XP` anti-duplikasi saat mengulang) baru ditambahkan saat Modul 07 membangun sistem Gamifikasi (`GamificationService`).
- **Penjelasan Kode:**
  - Helper `registerLearner($test, string $email)`: Mendaftarkan akun baru lewat `POST /register`, memverifikasi redirect ke `/learner`, dan mengembalikan instance `User` yang otomatis berperan `learner` dengan Bagian 1 terbuka.
  - Test `unpublished lessons are hidden from learner and answer keys never appear in learner inertia props`:
    1. Menjalankan `InitialCurriculumSeeder`, lalu memastikan akses ke Pelajaran 1.1 yang masih `draft` menghasilkan `assertNotFound()` (`404`).
    2. Menambahkan 1 aktivitas materi dan 1 aktivitas latihan berisi dua soal (`MultipleChoice` dengan kunci rahasia `secret_marker => 'DO_NOT_LEAK'` dan `WordOrder` dengan `correct_order => ['W2', 'W1']`), lalu menerbitkan pelajaran (`ContentStatus::Published`).
    3. Mengakses `GET /learner/lessons/{lesson}` dan mengaudit dua lapis: (a) `assertInertia(...)->missing(...)` memastikan properti `answer_key` dan `explanation` tidak ada di props, dan (b) `expect($response->getContent())->not->toContain(...)` memeriksa HTML mentah (termasuk atribut `data-page`) agar string `DO_NOT_LEAK`, `correct_option`, dan `correct_order` benar-benar absen.
    4. **Percobaan 1 (Gagal):** Menyelesaikan materi, menjawab kedua soal secara salah, memanggil `/finish`, dan memverifikasi flash `lesson_result` berstatus `'failed'`.
    5. **Percobaan 2 (Lulus):** Membuka ulang pelajaran untuk membuat percobaan baru (`$attempt2Id`), menjawab kedua soal secara benar, memanggil `/finish`, memverifikasi `status === 'passed'`, lalu memeriksa baris `LearnerLessonProgress` berstatus `'completed'` dengan `best_score` bernilai `100.0`. Materi tidak perlu dikirim ulang karena `LessonActivityProgress` sudah mencatat penyelesaian kombinasi `(user_id, lesson_id, progress_type, remedial_assignment_id)` yang sama.
- **Breakdown Query & Transaksi:**
  - `Unit::where('order_number', 1)->firstOrFail()` dan `Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail()`: Mengambil Pelajaran 1.1 hasil seeder.
  - `$lesson1->activities()->create(...)`, `$matAct->material()->create(...)`, `$exAct->questions()->create(...)`, `$question->answerKey()->create(...)`, dan `$lesson1->update(['status' => ContentStatus::Published])`: Membangun struktur materi, soal, dan kunci jawaban rahasia secara nyata di database uji.
  - `LessonAttempt::firstOrFail()` dan `LessonAttempt::orderByDesc('attempt_number')->firstOrFail()`: Mengambil ID percobaan terbaru yang dibuat secara transaksional oleh `LearningService::startOrResumeAttempt()` saat `GET /learner/lessons/{lesson}` dipanggil.
  - `LearnerLessonProgress::where('user_id', $learner->id)->where('lesson_id', $lesson1->id)->firstOrFail()`: Memverifikasi langsung di tabel `learner_lesson_progress` bahwa kelulusan tercatat `completed` dengan `best_score = 100.0`.

### Checkpoint Verifikasi

Jalankan pengujian fitur keamanan serta alur belajar, verifikasi seeder Bagian 1, dan pastikan build aset produksi frontend berhasil:

```powershell
php artisan test --filter=LessonLearningAndSecurityTest
php artisan test --filter=SectionOneContentSeederTest
npm run build
```

**Penjelasan Kode — Verifikasi Modul 05**
- **Fungsi & Tujuan:** Memastikan alur belajar pelajaran reguler, perlindungan anti-bocor kunci jawaban, isi seeder Bagian 1, dan kompilasi aset frontend seluruhnya berjalan bersih.
- **Penjelasan Kode:** Kedua perintah `php artisan test --filter=...` menjalankan feature test terkait pada SQLite `:memory:`, sedangkan `npm run build` memastikan seluruh halaman React (`LearningPath.jsx` dan `LessonPlayer.jsx`) terkompilasi tanpa galat.

---

[Sebelumnya: Modul 04](./04-engine-soal-dan-layanan-inti.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md)
