[Sebelumnya: Modul 04](./04-engine-soal-dan-layanan-inti.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md)

# Modul 05: Alur Belajar Pelajaran Pelajar (`LearningPath` & `LessonPlayer`)

Pada modul ini, kita membangun pengalaman belajar utama untuk peran `learner`, mulai dari layanan transaksi belajar `LearningService`, halaman jalur belajar zig-zag (`LearningPath`), pemutar pelajaran fokus (`LessonPlayer`) yang ketat menjaga kerahasiaan kunci jawaban, hingga pendaftaran rute dan pengujian keamanan `LessonLearningAndSecurityTest`.

---

## Task 5.1: Membangun `LearningService` (Percobaan Reguler/Remedial dan Transaksi Kelulusan)

### Tujuan dan Konsep

Seluruh logika bisnis selama pelajar mengerjakan satu pelajaran dipusatkan di `App\Services\LearningService`. Pemisahan ini menjaga controller tetap tipis dan memastikan aturan kritis berikut berjalan atomik di dalam `DB::transaction()`:

1. **Sesi percobaan terpisah (`regular` dan `remedial`):** Metode `startOrResumeAttempt` mencari percobaan berstatus `in_progress` yang cocok dengan `user_id`, `lesson_id`, `attempt_type`, dan `remedial_assignment_id` (jika mode remedial). Jika belum ada, sistem membuat `LessonAttempt` baru dengan `attempt_number` berurutan dan `content_version` pelajaran saat itu.
2. **Progres aktivitas per mode:** Metode `completeActivity` menyimpan penyelesaian aktivitas pada `LessonActivityProgress` dengan memisahkan `progress_type` dan `remedial_assignment_id`, sehingga progres remedial tidak menimpa catatan percobaan reguler.
3. **Penilaian jawaban di server:** Metode `submitResponse` memastikan percobaan masih `in_progress`, memanggil `ScoringService::gradeQuestion()` (yang baru me-load `answerKey` di sisi server), menyimpan `LessonResponse`, lalu otomatis menandai aktivitas latihan selesai jika seluruh soal dalam aktivitas tersebut sudah terjawab.
4. **Transaksi kelulusan, XP, dan lencana:** Metode `finishAttempt` memverifikasi bahwa seluruh aktivitas materi wajib (`is_required`) sudah diselesaikan dan seluruh soal latihan sudah dijawab. Jika skor akhir memenuhi ambang lulus `75.0`, sistem memperbarui `LearnerLessonProgress` (mode reguler) atau `RemedialAssignment` (mode remedial), memberikan XP anti-duplikasi melalui `GamificationService::awardXpOnce()` (`+10` untuk reguler, `+5` untuk remedial), lalu mengecek perolehan lencana baru.

### Berkas yang Dibuat atau Diubah

- `app/Services/LearningService.php` (baru)

### Langkah dan Kode Lengkap

Buat berkas `app/Services/LearningService.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
use App\Enums\RemedialStatus;
use App\Enums\XpActivityType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonActivityProgress;
use App\Models\LessonAttempt;
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
use App\Models\Profile;
use App\Models\RemedialAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LearningService
{
    public function __construct(
        private ScoringService $scoringService,
        private GamificationService $gamificationService,
    ) {
    }

    public function startOrResumeAttempt(
        Profile $profile,
        Lesson $lesson,
        string $mode = 'regular',
        ?RemedialAssignment $remedial = null
    ): LessonAttempt {
        return DB::transaction(function () use ($profile, $lesson, $mode, $remedial) {
            $query = LessonAttempt::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->where('attempt_type', $mode)
                ->where('status', AttemptStatus::InProgress);

            if ($mode === 'remedial' && $remedial) {
                $query->where('remedial_assignment_id', $remedial->id);
                if ($remedial->status === RemedialStatus::Pending) {
                    $remedial->update(['status' => RemedialStatus::InProgress]);
                }
            }

            $existing = $query->first();
            if ($existing) {
                return $existing;
            }

            $nextAttemptNumber = (int) LessonAttempt::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->max('attempt_number') + 1;

            return LessonAttempt::create([
                'user_id' => $profile->id,
                'lesson_id' => $lesson->id,
                'attempt_type' => $mode,
                'remedial_assignment_id' => $mode === 'remedial' ? $remedial?->id : null,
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

            $xpAwarded = 0;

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

                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Lesson,
                    $lesson->id,
                    GamificationService::XP_LESSON
                );
            }

            if ($passed && $attempt->attempt_type === 'remedial' && $attempt->remedial_assignment_id) {
                RemedialAssignment::where('id', $attempt->remedial_assignment_id)->update([
                    'status' => RemedialStatus::Completed,
                    'completed_at' => now(),
                ]);

                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Remedial,
                    $lesson->id,
                    GamificationService::XP_REMEDIAL
                );
            }

            $newBadges = $passed ? $this->gamificationService->checkAndAwardBadges($profile) : [];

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
                'xp_awarded' => $xpAwarded,
                'new_badges' => $newBadges,
                'review_items' => $reviewItems,
            ];
        });
    }
}
```

### Bedah Kode Penting

- **Pemberian XP secara atomik dan sekali seumur hidup:** Di dalam `finishAttempt()`, pembaruan status `LessonAttempt`, pencatatan `LearnerLessonProgress` atau `RemedialAssignment`, pemanggilan `awardXpOnce()`, dan pengecekan lencana (`checkAndAwardBadges()`) seluruhnya dibungkus satu `DB::transaction()`. Karena `awardXpOnce()` memeriksa keberadaan transaksi berdasarkan `user_id`, `activity_type`, dan `reference_id`, pengulangan pelajaran yang sudah lulus akan mengembalikan `xp_awarded = 0`.
- **Pembahasan soal hanya muncul setelah selesai:** Di `submitResponse()`, umpan balik per soal hanya mengembalikan `is_correct`, `earned_points`, `max_points`, dan `explanation` setelah jawaban dikirim. Saat `finishAttempt()` berhasil, `review_items` ikut dikembalikan sebagai ringkasan pembahasan seluruh soal.
- **Pelurusan nilai `best_score`:** Pada percobaan reguler yang lulus, `best_score` dihitung menggunakan `max((float) ($existingProgress->best_score ?? 0), $score)` agar pengulangan pelajaran tidak pernah menurunkan skor terbaik yang sudah dicapai pelajar.

### Checkpoint Verifikasi

Pastikan tidak ada error sintaks PHP pada layanan baru:

```powershell
php -l app/Services/LearningService.php
```

---

## Task 5.2: Membangun Halaman Jalur Belajar Zig-Zag (`LearningPath`)

### Tujuan dan Konsep

Halaman `/learner` (`LearningPath`) adalah beranda pelajar yang menampilkan seluruh bagian berstatus `published` beserta simpul pelajaran dan kuis bagian dalam tata letak vertikal zig-zag. Setiap simpul pelajaran memiliki empat kemungkinan status (`completed`, `active`, `unpublished`, `locked`) yang dihitung sepenuhnya di server oleh `LearningPathController` dan `AccessControlService`.

Pelajaran yang belum berstatus `published` tidak diizinkan dibuka oleh pelajar, tetapi tetap ditampilkan sebagai simpul abu-abu berikon jam dengan keterangan `Segera hadir (dalam validasi)` agar struktur 5 pelajaran per bagian tetap konsisten. Di samping jalur belajar, panel kanan (`rightRail`) menampilkan ringkasan Level, total XP, progres kurikulum, serta pintasan ke `/learner/kamus`. Jika pelajar gagal pada Kuis Bagian terakhir, spanduk rekomendasi remedial muncul di bawah jalur bagian tersebut lengkap dengan tautan langsung menuju mode remedial (`?mode=remedial&assignment=...`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LearningPathController.php` (baru)
- `resources/js/Pages/Learner/LearningPath.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/LearningPathController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\AttemptStatus;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\Unit;
use App\Services\AccessControlService;
use App\Services\GamificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LearningPathController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
        private GamificationService $gamificationService,
    ) {
    }

    public function index(Request $request): Response
    {
        $profile = $request->user()->profile;

        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
            'quiz',
        ])
            ->where('status', ContentStatus::Published)
            ->orderBy('order_number')
            ->get();

        $completedProgress = LearnerLessonProgress::where('user_id', $profile->id)
            ->where('status', 'completed')
            ->get()
            ->keyBy('lesson_id');

        $passedQuizIds = QuizAttempt::where('user_id', $profile->id)
            ->where('status', AttemptStatus::Passed)
            ->pluck('quiz_id')
            ->unique();

        $totalPublishedLessons = 0;
        $completedPublishedLessons = 0;

        $unitsPayload = $units->map(function (Unit $unit) use (
            $profile,
            $completedProgress,
            $passedQuizIds,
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

            $activeRemedials = $this->accessControlService->activeRemedialsForUnit($profile, $unit);
            $latestFailedQuizScore = null;

            if ($activeRemedials->isNotEmpty()) {
                $latestFailedQuizScore = QuizAttempt::find($activeRemedials->first()->quiz_attempt_id)?->score;
            }

            $quiz = $unit->quiz;
            $quizStatus = 'locked';
            if (! $quiz || $quiz->status !== ContentStatus::Published) {
                $quizStatus = 'unpublished';
            } elseif ($passedQuizIds->contains($quiz->id)) {
                $quizStatus = 'completed';
            } else {
                $eligibility = $this->accessControlService->canStartUnitQuiz($profile, $unit);
                if ($eligibility['allowed']) {
                    $quizStatus = 'active';
                } elseif ($activeRemedials->contains(fn ($r) => $r->status->value !== 'completed')) {
                    $quizStatus = 'remedial_blocked';
                }
            }

            return [
                'id' => $unit->id,
                'title' => $unit->title,
                'description' => $unit->description,
                'order_number' => $unit->order_number,
                'is_unlocked' => $unitUnlocked,
                'lessons' => $lessonsPayload,
                'quiz' => $quiz ? [
                    'id' => $quiz->id,
                    'title' => $quiz->title,
                    'status' => $quizStatus,
                    'latest_failed_score' => $latestFailedQuizScore,
                ] : null,
                'active_remedials' => $activeRemedials->map(fn ($r) => [
                    'id' => $r->id,
                    'lesson_id' => $r->lesson_id,
                    'lesson_title' => $r->lesson?->title,
                    'lesson_order' => $r->lesson?->order_number,
                    'error_count' => $r->error_count,
                    'priority_order' => $r->priority_order,
                    'status' => $r->status->value,
                ])->values(),
            ];
        })->values();

        $totalXp = $this->gamificationService->totalXp($profile);

        return Inertia::render('Learner/LearningPath', [
            'units' => $unitsPayload,
            'summary' => [
                'total_xp' => $totalXp,
                'level' => $this->gamificationService->calculateLevelInfo($totalXp),
                'completed_lessons' => $completedPublishedLessons,
                'total_lessons' => $totalPublishedLessons,
            ],
        ]);
    }
}
```

2. Buat berkas `resources/js/Pages/Learner/LearningPath.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { Play, Check, Lock, Clock, Trophy, Star, Sparkles, AlertTriangle, BookMarked } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import ProgressBar from '../../Components/UI/ProgressBar';
import TactileButton from '../../Components/UI/TactileButton';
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

function QuizNode({ unit }) {
    const quiz = unit.quiz;
    if (!quiz) return null;

    const status = quiz.status;

    return (
        <div className="flex flex-col items-center text-center max-w-[240px] pt-2">
            {status === 'active' ? (
                <div className="flex flex-col items-center gap-2">
                    <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                        KUIS UNIT
                    </span>
                    <Link
                        href={`/learner/quizzes/${unit.id}`}
                        aria-label={`Mulai ${quiz.title}`}
                        className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                    >
                        <Trophy className="w-8 h-8 text-ink" aria-hidden="true" />
                    </Link>
                </div>
            ) : status === 'completed' ? (
                <Link
                    href={`/learner/quizzes/${unit.id}`}
                    aria-label={`${quiz.title} (Lulus)`}
                    className="w-[82px] h-[82px] rounded-full tactile-success flex items-center justify-center"
                >
                    <Trophy className="w-8 h-8 text-white" aria-hidden="true" />
                </Link>
            ) : (
                <div
                    aria-label={`${quiz.title} (${status === 'unpublished' ? 'Belum terbit' : 'Terkunci'})`}
                    className="w-[82px] h-[82px] rounded-full tactile-locked flex items-center justify-center"
                >
                    <Trophy className="w-7 h-7 text-ink-soft" aria-hidden="true" />
                </div>
            )}

            <p className="mt-2.5 text-xs font-bold text-ink-soft">Evaluasi Bagian {unit.order_number}</p>
            <p className="text-sm font-bold text-ink">{quiz.title}</p>
            {status === 'unpublished' && (
                <span className="mt-1 text-xs text-ink-soft">Segera hadir (dalam validasi)</span>
            )}
            {status === 'remedial_blocked' && (
                <span className="mt-1 text-xs font-semibold text-brand">
                    Terkunci sementara hingga remedial selesai
                </span>
            )}
        </div>
    );
}

export default function LearningPath({ units, summary }) {
    const rightRail = (
        <div className="space-y-4">
            <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-3">
                <div className="flex items-center justify-between gap-2">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            Tingkat {summary.level.level}
                        </p>
                        <h2 className="font-display text-lg font-bold text-ink">{summary.level.title}</h2>
                    </div>
                    <span className="inline-flex items-center gap-1 px-3 py-1 rounded-[8px] bg-accent text-ink text-sm font-bold">
                        <Sparkles className="w-4 h-4" aria-hidden="true" />
                        {summary.total_xp} XP
                    </span>
                </div>
                <ProgressBar
                    value={summary.level.progress_percent}
                    max={100}
                    tone="accent"
                    label="Progres menuju tingkat berikutnya"
                />
                <p className="text-xs text-ink-soft">
                    {summary.level.next_level_xp
                        ? `${summary.total_xp} / ${summary.level.next_level_xp} XP menuju tingkat berikutnya`
                        : 'Tingkat tertinggi tercapai'}
                </p>
            </div>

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
                <div className="pt-1">
                    <TactileButton variant="neutral" href="/learner/kamus" className="w-full min-h-11 text-sm">
                        <BookMarked className="w-4 h-4" aria-hidden="true" />
                        <span>Buka Kamus Bahasa Pasan</span>
                    </TactileButton>
                </div>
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
                                {/* Unit Banner */}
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

                                    <QuizNode unit={unit} />
                                </div>

                                {/* Kartu Remedial jika Kuis Bagian gagal */}
                                {unit.active_remedials?.length > 0 && (
                                    <div className="bg-accent-tint border-2 border-accent-border rounded-[20px] p-5 space-y-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <AlertTriangle className="w-5 h-5 text-ink shrink-0" aria-hidden="true" />
                                                <h3 className="font-display text-lg font-bold text-ink">
                                                    Rekomendasi Remedial Bagian {unit.order_number}
                                                </h3>
                                            </div>
                                            {unit.quiz?.latest_failed_score !== null && (
                                                <span className="px-2.5 py-1 rounded-[8px] bg-surface border border-accent-border text-xs font-bold text-ink">
                                                    Skor Kuis Terakhir: {unit.quiz.latest_failed_score} / 100
                                                </span>
                                            )}
                                        </div>

                                        <p className="text-sm text-ink-soft">
                                            Selesaikan pelajaran berikut dengan nilai minimal 75 untuk membuka kembali Kuis Bagian {unit.order_number}.
                                        </p>

                                        <div className="space-y-2.5">
                                            {unit.active_remedials.map((r) => (
                                                <div
                                                    key={r.id}
                                                    className="bg-surface border border-accent-border rounded-[14px] p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                                                >
                                                    <div>
                                                        <p className="text-xs font-bold text-ink-soft">
                                                            Prioritas #{r.priority_order} | {r.error_count} kesalahan di kuis
                                                        </p>
                                                        <p className="font-bold text-ink">
                                                            Pelajaran {unit.order_number}.{r.lesson_order}: {r.lesson_title}
                                                        </p>
                                                    </div>

                                                    {r.status === 'completed' ? (
                                                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] bg-success-tint border border-success text-success text-xs font-bold">
                                                            <Check className="w-4 h-4" aria-hidden="true" />
                                                            <span>Selesai</span>
                                                        </span>
                                                    ) : (
                                                        <TactileButton
                                                            variant="accent"
                                                            href={`/learner/lessons/${r.lesson_id}?mode=remedial&assignment=${r.id}`}
                                                            className="min-h-11 px-4 text-xs shrink-0"
                                                        >
                                                            Mulai Remedial
                                                        </TactileButton>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

### Bedah Kode Penting

- **Pencegahan kelulusan basi akibat revisi konten (`completed_content_version`):** Pada `LearningPathController`, `$isCompleted` hanya bernilai `true` jika `completed_content_version` di `LearnerLessonProgress` sama dengan `content_version` pelajaran yang sedang `published`. Ketika Admin mengedit pelajaran yang sudah terbit, versi konten naik dan pelajar melihat simpul menjadi aktif kembali.
- **Status tidak hanya mengandalkan warna:** Di `LearningPath.jsx`, setiap simpul `LessonNode` dan `QuizNode` memadukan warna (`tactile-success`, `tactile-accent`, `tactile-locked`), ikon berbeda (`Check`, `Play`, `Clock`, `Lock`, `Trophy`), badge teks `MULAI` atau `KUIS UNIT`, serta atribut `aria-label` yang deskriptif.
- **Tata letak zig-zag responsif:** Konstanta `ZIGZAG_OFFSETS` memakai prefix `sm:` (`sm:translate-x-10`, `sm:-translate-x-8`, `sm:translate-x-8`) sehingga pada layar ponsel sempit seluruh simpul tetap sejajar di tengah tanpa horizontal overflow.

### Checkpoint Verifikasi

Periksa sintaks controller dan pastikan build Vite berhasil memproses halaman `LearningPath.jsx`:

```powershell
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

---

## Task 5.3: Membangun Pemutar Pelajaran Fokus (`LessonPlayer`) Tanpa Membocorkan Kunci Jawaban

### Tujuan dan Konsep

Saat pelajar membuka `/learner/lessons/{lesson}`, seluruh antarmuka berpindah ke `FocusLayout` tanpa bilah navigasi agar perhatian terpusat pada satu aktivitas per langkah (`stepIndex`). Controller `LessonController` mengawal tiga gerbang utama sekaligus:

1. **Penegakan status terbit dan urutan akses:** Pelajaran yang belum berstatus `ContentStatus::Published` mengembalikan HTTP `404`. Untuk mode reguler, `AccessControlService::isLessonUnlocked()` memastikan pelajaran sebelumnya sudah lulus (jika belum, mengembalikan HTTP `403`). Untuk mode remedial (`?mode=remedial&assignment=...`), controller memverifikasi kepemilikan `RemedialAssignment` berdasarkan `user_id` dan `lesson_id`.
2. **Proyeksi kolom eksplisit anti-bocor kunci jawaban:** Saat memuat soal latihan (`activities.questions`), controller hanya memilih kolom aman (`id`, `activity_id`, `question_type`, `question_text`, `question_data`, `points`, `order_number`), **tidak** menyertakan kolom `explanation` sebelum dijawab, dan **dilarang** melakukan *eager-load* relasi `answerKey`. Dengan demikian, baik atribut `data-page` pada HTML awal maupun respons JSON Inertia tidak pernah memuat kunci jawaban.
3. **Alur bertahap di `LessonPlayer.jsx`:** Aktivitas materi menampilkan teks penjelasan, catatan, kosakata kunci, serta contoh kalimat, lalu ditandai selesai lewat `POST /learner/lessons/{lesson}/activities/{activity}/complete`. Aktivitas latihan merender komponen soal sesuai jenisnya (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`), mengirim jawaban per soal ke `POST /learner/lessons/{lesson}/responses`, menampilkan umpan balik `flash.lesson_feedback`, dan mengakhiri percobaan lewat `POST /learner/lessons/{lesson}/finish` untuk menampilkan layar hasil (`flash.lesson_result`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LessonController.php` (baru)
- `resources/js/Pages/Learner/LessonPlayer.jsx` (baru)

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
use App\Models\RemedialAssignment;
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
        $mode = $request->query('mode') === 'remedial' ? 'remedial' : 'regular';
        $assignmentId = $request->query('assignment');
        $remedial = null;

        if ($mode === 'remedial') {
            $remedial = RemedialAssignment::where('id', $assignmentId)
                ->where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->firstOrFail();
        } else {
            if (! $this->accessControlService->isLessonUnlocked($profile, $lesson)) {
                abort(403, 'Selesaikan lesson sebelumnya terlebih dahulu.');
            }
        }

        $attempt = $this->learningService->startOrResumeAttempt($profile, $lesson, $mode, $remedial);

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
            ->where('progress_type', $mode)
            ->where('remedial_assignment_id', $remedial?->id)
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

### Bedah Kode Penting

- **Proyeksi kolom eksplisit mencegah kebocoran ke atribut `data-page` HTML:** Pada `LessonController::show()`, relasi `activities.questions` di-load dengan `select(['id', 'activity_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number'])` dan relasi `answerKey` tidak pernah dimuat. Selain itu, saat membangun `$activitiesPayload`, setiap soal dipetakan ulang secara eksplisit ke 6 properti saja (`id`, `question_type`, `question_text`, `question_data`, `points`, `order_number`), tanpa `answer_key` maupun `explanation`. Mengapa ini krusial? Inertia.js menyisipkan seluruh `props` halaman ke dalam atribut `data-page` pada elemen `<div id="app" data-page="...">` di HTML awal maupun respons JSON XHR. Jika controller mengirim model Eloquent mentah atau melakukan *eager-load* `answerKey`, kunci jawaban dapat dibaca langsung lewat View Source atau DevTools Network sebelum pelajar menjawab satu soal pun.
- **Verifikasi kepemilikan attempt di setiap aksi POST:** Pada `completeActivity()`, `storeResponse()`, dan `finish()`, controller selalu memeriksa `LessonAttempt::where('id', $validated['attempt_id'])->where('user_id', $profile->id)->where('lesson_id', $lesson->id)->firstOrFail()`, serta memastikan `$activity` atau `$question` benar-benar milik `$lesson`. Pelajar tidak bisa memanipulasi `attempt_id` milik pengguna atau pelajaran lain.
- **Kesesuaian kunci jawaban saat evaluasi ulang:** Kunci jawaban pada `lesson_question_answer_keys` baru di-query di server oleh `ScoringService::gradeQuestion()` ketika `storeResponse()` memanggil `LearningService::submitResponse()`, sehingga `explanation` dan status kebenaran hanya dikirim via flash session setelah jawaban dikirimkan.

### Checkpoint Verifikasi

Periksa sintaks controller dan pastikan build Vite berhasil memproses halaman `LessonPlayer.jsx`:

```powershell
php -l app/Http/Controllers/Learner/LessonController.php
npm run build
```

---

## Task 5.4: Mendaftarkan Rute Pelajaran Learner dan Menjalankan `LessonLearningAndSecurityTest`

### Tujuan dan Konsep

Pada Modul 03, rute `/learner` masih berupa placeholder sementara sebelum halaman jalur belajar dibangun. Sekarang kita memperbarui `routes/web.php` untuk mengganti placeholder `/learner` dengan `LearningPathController@index` (`learner.home`) serta mendaftarkan keempat rute pemutar pelajaran `LessonController` (`learner.lessons.show`, `learner.lessons.activities.complete`, `learner.lessons.responses.store`, dan `learner.lessons.finish`). Berkat `SectionOneContentSeeder` dari Modul 02, Pelajaran 1.1–1.5 sudah berstatus `published` sehingga Anda dapat langsung membuka dan mengujinya di browser begitu modul ini selesai.

Setelah rute terdaftar, kita menulis fitur test `tests/Feature/LessonLearningAndSecurityTest.php` untuk memverifikasi empat kontrak penting sekaligus:
1. Pelajaran berstatus `draft` mengembalikan HTTP `404` saat diakses pelajar.
2. Atribut `data-page` HTML dan props Inertia di `/learner/lessons/{lesson}` tidak pernah mengandung `answer_key`, `explanation`, maupun string kunci rahasia (`DO_NOT_LEAK`, `correct_option`).
3. Percobaan gagal (skor di bawah `75`) menghasilkan `status = failed` dan `xp_awarded = 0`.
4. Percobaan lulus pertama kali memberikan `+10 XP`, sedangkan pengulangan lulus berikutnya menghasilkan `+0 XP` (total XP pelajar tetap `10`).

### Berkas yang Dibuat atau Diubah

- `routes/web.php` (diubah)
- `tests/Feature/LessonLearningAndSecurityTest.php` (baru)

### Langkah dan Kode Lengkap

1. Buka `routes/web.php`, lalu pastikan statement `use` untuk controller Learner berikut sudah diimpor di bagian atas berkas (tetap pertahankan statement `use` lain dari modul sebelumnya):

```php
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
```

2. Ganti grup rute `prefix('learner')` placeholder dari Modul 03 dengan definisi rute berikut (rute kuis ditambahkan di Modul 06, sedangkan rute kamus dan profil ditambahkan di Modul 07):

```php
Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', [LearningPathController::class, 'index'])->name('home');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/activities/{activity}/complete', [LessonController::class, 'completeActivity'])->name('lessons.activities.complete');
    Route::post('/lessons/{lesson}/responses', [LessonController::class, 'storeResponse'])->name('lessons.responses.store');
    Route::post('/lessons/{lesson}/finish', [LessonController::class, 'finish'])->name('lessons.finish');
});
```

3. Buat berkas `tests/Feature/LessonLearningAndSecurityTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\LessonAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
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
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);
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
    $lesson1->update(['status' => ContentStatus::Published]);

    $response = $this->get("/learner/lessons/{$lesson1->id}");
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/LessonPlayer')
        ->missing('activities.0.questions.0.answer_key')
        ->missing('activities.1.questions.0.answer_key')
        ->missing('activities.1.questions.0.explanation')
    );

    expect($response->getContent())->not->toContain('DO_NOT_LEAK');
    expect($response->getContent())->not->toContain('correct_option');

    // Attempt 1: fail (< 75) -> 0 XP
    $attemptId = LessonAttempt::firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/activities/{$matAct->id}/complete", ['attempt_id' => $attemptId]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attemptId,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'A'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attemptId])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'failed' && $res['xp_awarded'] === 0);

    // Attempt 2: pass (>= 75) -> +10 XP
    $this->get("/learner/lessons/{$lesson1->id}")->assertOk();
    $attempt2Id = LessonAttempt::orderByDesc('attempt_number')->firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt2Id,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'B'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attempt2Id])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 10);

    // Attempt 3: repeat pass -> +0 XP
    $this->get("/learner/lessons/{$lesson1->id}")->assertOk();
    $attempt3Id = LessonAttempt::orderByDesc('attempt_number')->firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt3Id,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'B'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attempt3Id])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 0);

    expect(XpTransaction::where('user_id', $learner->id)->sum('xp_amount'))->toBe(10);
});
```

### Bedah Kode Penting

- **Audit konten mentah HTML di luar `assertInertia`:** Pengujian `LessonLearningAndSecurityTest` tidak hanya memakai `assertInertia(...)->missing(...)`, tetapi juga memeriksa `$response->getContent()` secara langsung agar yakin tidak ada string `DO_NOT_LEAK` maupun `correct_option` yang bocor ke markup HTML atau atribut `data-page`.
- **Verifikasi perilaku percobaan berulang:** Pada percobaan kedua (`$attempt2Id`), aktivitas materi tidak perlu ditandai selesai ulang apabila `Learner` sudah menyelesaikan materi atau langsung mengerjakan latihan, dan kelulusan pertama langsung menganugerahkan `+10 XP`. Pada percobaan ketiga (`$attempt3Id`), kelulusan tetap tercatat sebagai `passed` tetapi `xp_awarded` bernilai `0` karena dijaga oleh `GamificationService::awardXpOnce()`. (Catatan: pada percobaan kedua dan ketiga, materi tidak perlu dikirim ulang karena pengecekan `LessonActivityProgress` di `LearningService::finishAttempt()` mencari status `completed` untuk kombinasi `user_id`, `lesson_id`, `progress_type`, dan `remedial_assignment_id` yang sama.)

### Checkpoint Verifikasi

Jalankan pengujian fitur keamanan serta alur belajar dan pastikan build aset produksi frontend berhasil:

```powershell
php artisan test --filter=LessonLearningAndSecurityTest
php artisan test --filter=SectionOneContentSeederTest
npm run build
```

---

---

[Sebelumnya: Modul 04](./04-engine-soal-dan-layanan-inti.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md)
