[Sebelumnya: Modul 05](./05-alur-belajar-pelajaran-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 07](./07-profil-gamifikasi-dan-kamus-learner.md)

# Modul 06: Kuis Bagian dan Remedial Adaptif

Pada modul ini, kita membangun alur evaluasi akhir setiap unit belajar berupa **Kuis Bagian** beserta mekanisme **Remedial Adaptif** saat pelajar belum mencapai ambang kelulusan. Anda akan menyusun `QuizService` untuk validasi kelayakan, penilaian atomik di server, pembukaan bagian berikutnya, serta pembuatan rekomendasi remedial otomatis. Selanjutnya, Anda akan membuat `QuizController` dan antarmuka fokus `QuizPlayer.jsx` tanpa membocorkan kunci jawaban ke browser, mendaftarkan rute kuis pelajar, dan memverifikasi seluruh siklus gagal kuis, remedial, hingga lulus melalui `QuizAndRemedialTest`.

---

## Task 6.1: Membangun `QuizService` (Validasi Kelayakan, Evaluasi Atomik, Pembukaan Bagian Baru, dan Pemicu Remedial)

### Tujuan dan Konsep

Kuis Bagian merupakan gerbang evaluasi sebelum pelajar dapat melanjutkan ke bagian berikutnya. Karena Kuis Bagian menentukan perubahan status kelulusan, pembukaan `unit_unlocks`, pemberian `+25 XP`, pembaruan lencana, dan pembuatan daftar remedial di `remedial_assignments`, seluruh alur logikanya tidak boleh berada di controller dan tidak boleh dijalankan secara parsial.

`QuizService` memastikan empat jaminan utama:
1. **Validasi kelayakan terpusat:** Sebelum memulai atau melanjutkan percobaan kuis, `startOrResumeAttempt` berkonsultasi dengan `AccessControlService::canStartUnitQuiz()` untuk memastikan kuis berstatus `published`, unit sudah terbuka, seluruh 5 pelajaran unit berstatus `published` dan telah diselesaikan oleh pelajar, serta tidak ada tugas remedial terbaru yang masih berstatus selain `completed`.
2. **Penilaian atomik di dalam `DB::transaction()`:** `submitAttempt` memverifikasi bahwa percobaan masih berstatus `in_progress` dan seluruh soal telah dijawab, lalu menilai tiap jawaban lewat `ScoringService` dan menyimpan rincian ke `quiz_responses`.
3. **Pembukaan bagian baru dan gamifikasi saat lulus (`>= passing_score`):** Jika nilai akhir memenuhi ambang lulus (default `75`), sistem mencatat pembukaan unit dengan `order_number` berikutnya ke `unit_unlocks` menggunakan `firstOrCreate`, memberikan `+25 XP` satu kali lewat `GamificationService::awardXpOnce()`, dan mengevaluasi lencana baru. Unit yang sudah terbuka tidak pernah terkunci kembali.
4. **Pemicu remedial adaptif saat gagal (`< passing_score`):** Jika nilai akhir di bawah ambang lulus, `RecommendationService::generateFromFailedQuiz()` mengelompokkan jawaban salah berdasarkan `primary_lesson_id`, mengurutkannya berdasarkan `error_count DESC` lalu `order_number ASC`, dan mengambil maksimal 3 pelajaran untuk dibuatkan baris `remedial_assignments`.

### Berkas yang Dibuat atau Diubah

- `app/Services/QuizService.php` (baru)

### Langkah dan Kode Lengkap

Buat berkas `app/Services/QuizService.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\XpActivityType;
use App\Models\Profile;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\QuizResponse;
use App\Models\Unit;
use App\Models\UnitUnlock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizService
{
    public function __construct(
        private AccessControlService $accessControlService,
        private ScoringService $scoringService,
        private RecommendationService $recommendationService,
        private GamificationService $gamificationService,
    ) {
    }

    public function startOrResumeAttempt(Profile $profile, Unit $unit): QuizAttempt
    {
        $eligibility = $this->accessControlService->canStartUnitQuiz($profile, $unit);
        if (! $eligibility['allowed']) {
            throw ValidationException::withMessages([
                'quiz' => $eligibility['reason'],
            ]);
        }

        $quiz = $unit->quiz;

        return DB::transaction(function () use ($profile, $quiz) {
            $existing = QuizAttempt::where('user_id', $profile->id)
                ->where('quiz_id', $quiz->id)
                ->where('status', AttemptStatus::InProgress)
                ->first();

            if ($existing) {
                return $existing;
            }

            $nextAttemptNumber = (int) QuizAttempt::where('user_id', $profile->id)
                ->where('quiz_id', $quiz->id)
                ->max('attempt_number') + 1;

            return QuizAttempt::create([
                'user_id' => $profile->id,
                'quiz_id' => $quiz->id,
                'attempt_number' => $nextAttemptNumber,
                'status' => AttemptStatus::InProgress,
                'content_version' => $quiz->content_version,
                'started_at' => now(),
            ]);
        });
    }

    public function submitAttempt(QuizAttempt $attempt, array $responsesInput): array
    {
        if ($attempt->status !== AttemptStatus::InProgress) {
            throw ValidationException::withMessages([
                'attempt' => 'Percobaan kuis ini sudah selesai.',
            ]);
        }

        return DB::transaction(function () use ($attempt, $responsesInput) {
            $quiz = $attempt->quiz()->with(['unit', 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->firstOrFail();
            $questions = $quiz->questions;

            $mappedInput = collect($responsesInput)->keyBy('question_id');

            foreach ($questions as $question) {
                $item = $mappedInput->get($question->id);
                if (! $item || empty($item['response_data'])) {
                    throw ValidationException::withMessages([
                        'responses' => 'Semua soal kuis wajib dijawab sebelum dikirim.',
                    ]);
                }
            }

            $totalMax = 0.0;
            $totalEarned = 0.0;
            $reviewItems = [];

            foreach ($questions as $question) {
                $responseData = $mappedInput->get($question->id)['response_data'];
                $grade = $this->scoringService->gradeQuestion($question, $responseData);

                QuizResponse::updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'question_id' => $question->id,
                    ],
                    [
                        'response_data' => $responseData,
                        'is_correct' => $grade['is_correct'],
                        'earned_points' => $grade['earned_points'],
                        'submitted_at' => now(),
                    ]
                );

                $totalMax += (float) $question->points;
                $totalEarned += (float) $grade['earned_points'];

                $reviewItems[] = [
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'is_correct' => $grade['is_correct'],
                    'earned_points' => $grade['earned_points'],
                    'max_points' => (float) $question->points,
                    'explanation' => $question->explanation,
                    'primary_lesson_title' => $question->primaryLesson?->title,
                ];
            }

            $score = $this->scoringService->calculatePercentage($totalEarned, $totalMax);
            $passed = $score >= (float) $quiz->passing_score;
            $status = $passed ? AttemptStatus::Passed : AttemptStatus::Failed;

            $attempt->update([
                'score' => $score,
                'status' => $status,
                'completed_at' => now(),
            ]);

            $profile = $attempt->profile;
            $xpAwarded = 0;
            $newBadges = [];
            $unlockedNextUnit = null;
            $remedials = [];

            if ($passed) {
                $nextUnit = Unit::where('order_number', $quiz->unit->order_number + 1)->first();
                if ($nextUnit) {
                    UnitUnlock::firstOrCreate(
                        [
                            'user_id' => $profile->id,
                            'unit_id' => $nextUnit->id,
                        ],
                        ['unlocked_at' => now()]
                    );
                    $unlockedNextUnit = [
                        'id' => $nextUnit->id,
                        'title' => $nextUnit->title,
                        'order_number' => $nextUnit->order_number,
                    ];
                }

                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Quiz,
                    $quiz->id,
                    GamificationService::XP_QUIZ
                );
                $newBadges = $this->gamificationService->checkAndAwardBadges($profile);
            } else {
                $generated = $this->recommendationService->generateFromFailedQuiz($attempt);
                $remedials = $generated->map(function ($r) {
                    $r->loadMissing('lesson:id,title,order_number');
                    return [
                        'id' => $r->id,
                        'lesson_id' => $r->lesson_id,
                        'lesson_title' => $r->lesson?->title,
                        'lesson_order' => $r->lesson?->order_number,
                        'error_count' => $r->error_count,
                        'priority_order' => $r->priority_order,
                    ];
                })->values()->toArray();
            }

            return [
                'score' => $score,
                'status' => $status->value,
                'xp_awarded' => $xpAwarded,
                'new_badges' => $newBadges,
                'unlocked_next_unit' => $unlockedNextUnit,
                'remedials' => $remedials,
                'review_items' => $reviewItems,
            ];
        });
    }
}
```

### Bedah Kode Penting

#### 1. `app/Services/QuizService.php`

- **Fungsi & Tujuan:** Menjadi pusat logika bisnis Kuis Bagian di layer service (`app/Services/`) agar controller tetap tipis. Service ini mengoordinasikan validasi kelayakan kuis, pengelolaan percobaan aktif (*attempt*), penilaian jawaban di server, pembukaan bagian berikutnya, pemberian XP & lencana, serta pemicu remedial adaptif saat nilai di bawah ambang kelulusan.
- **Penjelasan Kode:**
  - `__construct(...)`: Menyuntikkan empat service kolaborator via *constructor property promotion*: `AccessControlService` (cek kelayakan), `ScoringService` (penilaian 4 jenis soal & persentase), `RecommendationService` (pembuatan remedial adaptif), dan `GamificationService` (pemberian XP idempoten & evaluasi lencana).
  - `startOrResumeAttempt(Profile $profile, Unit $unit)`:
    - Memanggil `AccessControlService::canStartUnitQuiz($profile, $unit)`. Jika `allowed === false`, langsung melempar `ValidationException` dengan pesan alasan dari service.
    - Mencari percobaan `InProgress` yang sudah ada agar pelajar bisa melanjutkan kuis yang sempat ditinggalkan tanpa membuat duplikat; bila belum ada, membuat `QuizAttempt` baru dengan `attempt_number` inkremental dan `content_version` mengikuti versi kuis saat itu.
  - `submitAttempt(QuizAttempt $attempt, array $responsesInput)`:
    - Menolak pengiriman ulang jika `$attempt->status !== AttemptStatus::InProgress` dengan `ValidationException`.
    - Memetakan `$responsesInput` dengan `keyBy('question_id')` lalu memvalidasi bahwa setiap soal di `$quiz->questions` memiliki `response_data` tidak kosong sebelum penilaian dimulai.
    - Menilai setiap soal melalui `ScoringService::gradeQuestion($question, $responseData)`, mengakumulasi `$totalMax` dan `$totalEarned`, serta menyusun array `$reviewItems` (hanya berisi teks soal, status benar/salah, poin, penjelasan, dan judul `primaryLesson` — tanpa menyertakan payload kunci jawaban).
    - Menghitung nilai akhir lewat `ScoringService::calculatePercentage($totalEarned, $totalMax)`, membandingkannya dengan `(float) $quiz->passing_score` (default `75`), lalu memperbarui status percobaan menjadi `AttemptStatus::Passed` atau `AttemptStatus::Failed`.
    - Pada cabang **lulus (`$passed === true`)**: membuka unit berikutnya (`order_number + 1`), memberikan `+25 XP` satu kali (`GamificationService::XP_QUIZ`), dan mengevaluasi lencana baru.
    - Pada cabang **gagal (`$passed === false`)**: memanggil `RecommendationService::generateFromFailedQuiz($attempt)` lalu memetakan hasilnya ke array `remedials` untuk ditampilkan ke UI.
    - Mengembalikan ringkasan terstruktur berisi `score`, `status`, `xp_awarded`, `new_badges`, `unlocked_next_unit`, `remedials`, dan `review_items`.
- **Breakdown Query & Transaksi:**
  - `DB::transaction()` pada `startOrResumeAttempt`:
    - `QuizAttempt::where('user_id', $profile->id)->where('quiz_id', $quiz->id)->where('status', AttemptStatus::InProgress)->first()`: Mengambil percobaan aktif jika ada (idempoten).
    - `QuizAttempt::where('user_id', $profile->id)->where('quiz_id', $quiz->id)->max('attempt_number') + 1`: Menghitung nomor percobaan berikutnya secara berurutan tanpa menimpa riwayat percobaan lama.
    - `QuizAttempt::create([...])`: Menyisipkan baris percobaan baru berstatus `InProgress` beserta `content_version` dan `started_at`.
  - `DB::transaction()` pada `submitAttempt`:
    - `$attempt->quiz()->with(['unit', 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->firstOrFail()`: Memuat kuis, unit, soal beserta `answerKey` (hanya di server untuk evaluasi), serta proyeksi minimal `primaryLesson` (`id`, `title`, `order_number`).
    - `QuizResponse::updateOrCreate(['attempt_id' => $attempt->id, 'question_id' => $question->id], [...])`: Menyimpan atau memperbarui detail jawaban per soal beserta hasil `is_correct` dan `earned_points`.
    - `$attempt->update(['score' => $score, 'status' => $status, 'completed_at' => now()])`: Mengunci skor akhir dan status percobaan secara atomik.
    - `Unit::where('order_number', $quiz->unit->order_number + 1)->first()` dan `UnitUnlock::firstOrCreate(['user_id' => $profile->id, 'unit_id' => $nextUnit->id], ['unlocked_at' => now()])`: Mencari bagian selanjutnya dan membukanya secara idempoten (bagian yang sudah terbuka tidak akan dibuat ganda atau terkunci ulang).
    - `$this->gamificationService->awardXpOnce(...)` & `checkAndAwardBadges($profile)`: Mencatat transaksi XP `+25` dengan penjagaan unique constraint dan mengevaluasi lencana dalam transaksi yang sama agar tidak pernah terjadi lulus tanpa XP atau sebaliknya.
    - `$this->recommendationService->generateFromFailedQuiz($attempt)` diikuti `$r->loadMissing('lesson:id,title,order_number')`: Membentuk maksimal 3 `RemedialAssignment` berdasarkan kesalahan terbanyak dan memuat metadata pelajaran secara efisien tanpa N+1 berlebihan.

### Checkpoint Verifikasi

Pastikan `app/Services/QuizService.php` lolos pemeriksaan sintaks PHP:

```bash
php -l app/Services/QuizService.php
```

Pastikan keluaran menampilkan `No syntax errors detected in app/Services/QuizService.php`.

---

## Task 6.2: Membangun Pemutar Kuis Bagian Fokus (`QuizPlayer`)

### Tujuan dan Konsep

Untuk menjaga prinsip **aturan domain nomor 1 (kunci jawaban tidak pernah dikirim ke browser pelajar)**, `QuizController@show` wajib melakukan proyeksi kolom eksplisit saat memuat `questions` dan tidak pernah memuat relasi `answerKey`. Selain itu, controller tetap tipis: pemeriksaan kelayakan ditangani `AccessControlService::canStartUnitQuiz()`, inisiasi percobaan didelegasikan ke `QuizService::startOrResumeAttempt()`, dan pengiriman jawaban pada `QuizController@submit` divalidasi lalu diteruskan ke `QuizService::submitAttempt()` sebelum mengembalikan hasil evaluasi melalui flash session `quiz_result`.

Di sisi antarmuka, halaman `Learner/QuizPlayer.jsx` berjalan di atas `FocusLayout` tanpa bilah navigasi penuh agar pelajar tetap fokus. Halaman ini mendukung keempat jenis soal terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`), menyediakan navigasi nomor soal cepat, memvalidasi bahwa seluruh soal sudah terisi sebelum dikirim, dan menampilkan layar hasil evaluasi (status lulus/belum lulus, skor, XP, bagian baru yang terbuka, daftar rekomendasi remedial wajib, serta pembahasan setiap butir soal).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/QuizController.php` (baru)
- `resources/js/Pages/Learner/QuizPlayer.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/QuizController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Http\Controllers\Controller;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Services\AccessControlService;
use App\Services\QuizService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QuizController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
        private QuizService $quizService,
    ) {
    }

    public function show(Request $request, Unit $unit): Response
    {
        $profile = $request->user()->profile;
        $eligibility = $this->accessControlService->canStartUnitQuiz($profile, $unit);

        if (! $eligibility['allowed']) {
            abort(422, $eligibility['reason']);
        }

        $attempt = $this->quizService->startOrResumeAttempt($profile, $unit);
        $quiz = $unit->quiz()->with([
            'questions' => fn ($q) => $q->select([
                'id',
                'quiz_id',
                'primary_lesson_id',
                'question_type',
                'question_text',
                'question_data',
                'points',
                'order_number',
            ])->orderBy('order_number'),
        ])->firstOrFail();

        return Inertia::render('Learner/QuizPlayer', [
            'unit' => [
                'id' => $unit->id,
                'title' => $unit->title,
                'order_number' => $unit->order_number,
            ],
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'passing_score' => $quiz->passing_score,
            ],
            'attempt' => [
                'id' => $attempt->id,
                'attempt_number' => $attempt->attempt_number,
            ],
            'questions' => $quiz->questions->map(fn (QuizQuestion $q) => [
                'id' => $q->id,
                'question_type' => $q->question_type->value,
                'question_text' => $q->question_text,
                'question_data' => $q->question_data,
                'points' => $q->points,
                'order_number' => $q->order_number,
            ])->values(),
        ]);
    }

    public function submit(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
            'responses' => ['required', 'array'],
            'responses.*.question_id' => ['required', 'uuid'],
            'responses.*.response_data' => ['required', 'array'],
        ]);

        $profile = $request->user()->profile;
        $quiz = $unit->quiz()->firstOrFail();

        $attempt = QuizAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('quiz_id', $quiz->id)
            ->firstOrFail();

        $result = $this->quizService->submitAttempt($attempt, $validated['responses']);

        return back()->with('quiz_result', $result);
    }
}
```

2. Buat berkas `resources/js/Pages/Learner/QuizPlayer.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Sparkles, AlertTriangle, AlertCircle } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';

export default function QuizPlayer({ unit, quiz, attempt, questions }) {
    const { flash, errors } = usePage().props;
    const quizResult = flash?.quiz_result;

    const [answers, setAnswers] = useState({});
    const [confirmError, setConfirmError] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const answeredCount = questions.filter((q) => Boolean(answers[q.id])).length;

    const handleSubmit = () => {
        if (answeredCount < questions.length) {
            setConfirmError(`Masih ada ${questions.length - answeredCount} soal yang belum dijawab.`);
            return;
        }
        setConfirmError('');
        setSubmitting(true);

        const payload = questions.map((q) => ({
            question_id: q.id,
            response_data: answers[q.id],
        }));

        router.post(
            `/learner/quizzes/${unit.id}/submit`,
            {
                attempt_id: attempt.id,
                responses: payload,
            },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            }
        );
    };

    return (
        <FocusLayout
            closeHref="/learner"
            progressValue={quizResult ? questions.length : answeredCount}
            progressMax={Math.max(1, questions.length)}
            progressTone="accent"
            progressLabel={`${answeredCount} / ${questions.length} terjawab`}
        >
            <Head title={quiz.title} />

            {quizResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={quizResult.status}
                            labelOverride={quizResult.status === 'passed' ? 'Lulus Kuis Bagian' : 'Belum Lulus Kuis Bagian'}
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">{quizResult.score} / 100</h1>

                        {quizResult.xp_awarded > 0 && (
                            <span className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-[10px] bg-accent text-ink text-sm font-bold">
                                <Sparkles className="w-4 h-4" aria-hidden="true" />
                                +{quizResult.xp_awarded} XP
                            </span>
                        )}

                        {quizResult.unlocked_next_unit && (
                            <p className="text-sm font-semibold text-success">
                                Bagian {quizResult.unlocked_next_unit.order_number} ({quizResult.unlocked_next_unit.title}) kini terbuka!
                            </p>
                        )}
                    </div>

                    {quizResult.remedials?.length > 0 && (
                        <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-5 space-y-3">
                            <div className="flex items-center gap-2 font-display font-bold text-lg text-ink">
                                <AlertTriangle className="w-5 h-5" aria-hidden="true" />
                                <span>Rekomendasi Remedial Wajib (Maks. 3 Pelajaran)</span>
                            </div>
                            <p className="text-sm text-ink-soft">
                                Selesaikan pelajaran berikut terlebih dahulu sebelum mengulang Kuis Bagian:
                            </p>
                            <div className="space-y-2">
                                {quizResult.remedials.map((r) => (
                                    <div key={r.id} className="bg-surface border border-accent-border rounded-[12px] p-3.5 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="text-xs font-bold text-ink-soft">
                                                Prioritas #{r.priority_order} | {r.error_count} kesalahan
                                            </p>
                                            <p className="font-bold text-ink">
                                                Pelajaran {unit.order_number}.{r.lesson_order}: {r.lesson_title}
                                            </p>
                                        </div>
                                        <TactileButton
                                            variant="accent"
                                            href={`/learner/lessons/${r.lesson_id}?mode=remedial&assignment=${r.id}`}
                                            className="min-h-11 px-4 text-xs"
                                        >
                                            Mulai Remedial
                                        </TactileButton>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="space-y-2.5">
                        <h2 className="font-display text-lg font-bold text-ink">Pembahasan Jawaban</h2>
                        {quizResult.review_items?.map((item, idx) => (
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

                    <div className="flex justify-center">
                        <TactileButton variant="brand" href="/learner">
                            Kembali ke Jalur Belajar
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
                            Jawab seluruh {questions.length} soal dengan nilai kelulusan minimal {quiz.passing_score}.
                        </p>
                        <div className="flex flex-wrap gap-1.5 pt-1">
                            {questions.map((q, idx) => (
                                <a
                                    key={q.id}
                                    href={`#quiz-q-${idx + 1}`}
                                    className={`w-9 h-9 rounded-[8px] flex items-center justify-center text-xs font-bold border ${
                                        answers[q.id]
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
                            id={`quiz-q-${idx + 1}`}
                            key={q.id}
                            className={`bg-surface border rounded-[16px] p-5 space-y-4 ${
                                confirmError && !answers[q.id] ? 'border-2 border-brand' : 'border-border-subtle'
                            }`}
                        >
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-bold text-ink-soft">
                                    Soal {idx + 1} / {questions.length} ({q.points} poin)
                                </span>
                                {!answers[q.id] && confirmError && (
                                    <span className="text-xs font-bold text-brand">Belum dijawab</span>
                                )}
                            </div>
                            <p className="font-semibold text-ink">{q.question_text}</p>

                            {q.question_type === 'word_order' ? (
                                <WordOrder
                                    question={q}
                                    value={answers[q.id]}
                                    disabled={submitting}
                                    onChange={(val) => setAnswers({ ...answers, [q.id]: val })}
                                />
                            ) : q.question_type === 'matching' ? (
                                <MatchingPairs
                                    question={q}
                                    value={answers[q.id]}
                                    disabled={submitting}
                                    onChange={(val) => setAnswers({ ...answers, [q.id]: val })}
                                />
                            ) : q.question_type === 'fill_blank' ? (
                                <FillBlank
                                    question={q}
                                    value={answers[q.id]}
                                    disabled={submitting}
                                    onChange={(val) => setAnswers({ ...answers, [q.id]: val })}
                                />
                            ) : (
                                <MultipleChoice
                                    question={q}
                                    value={answers[q.id]}
                                    disabled={submitting}
                                    onChange={(val) => setAnswers({ ...answers, [q.id]: val })}
                                />
                            )}
                        </section>
                    ))}

                    {(confirmError || errors?.responses) && (
                        <div role="alert" className="p-4 rounded-[12px] bg-brand-tint border border-brand text-brand text-sm font-semibold flex items-center gap-2">
                            <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                            <span>{confirmError || errors.responses}</span>
                        </div>
                    )}

                    <div className="flex justify-end">
                        <TactileButton variant="brand" disabled={submitting} onClick={handleSubmit}>
                            {submitting ? 'Menilai Jawaban...' : 'Kirim Jawaban Kuis Bagian'}
                        </TactileButton>
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

### Bedah Kode Penting

#### 1. `app/Http/Controllers/Learner/QuizController.php`

- **Fungsi & Tujuan:** Menjadi *thin controller* untuk rute pemutar Kuis Bagian sisi Pelajar (`show` dan `submit`). Controller memverifikasi kelayakan akses, menjaga agar kunci jawaban tidak pernah bocor ke *props* Inertia, memvalidasi format payload jawaban, dan mendelegasikan evaluasi ke `QuizService`.
- **Penjelasan Kode:**
  - `__construct(...)`: Menyuntikkan `AccessControlService` dan `QuizService`.
  - `show(Request $request, Unit $unit)`:
    - Mengambil profil pengguna aktif lalu memanggil `AccessControlService::canStartUnitQuiz($profile, $unit)`. Jika tidak layak (`! $eligibility['allowed']`), permintaan dihentikan dengan `abort(422, $eligibility['reason'])`.
    - Memulai atau melanjutkan percobaan aktif lewat `QuizService::startOrResumeAttempt($profile, $unit)`.
    - Memuat kuis beserta daftar soal yang telah diproyeksikan, lalu merender halaman `Learner/QuizPlayer` dengan *props* `unit`, `quiz`, `attempt`, dan `questions` (mengonversi enum `question_type` ke string via `->value`).
  - `submit(Request $request, Unit $unit)`:
    - Memvalidasi bentuk request (`attempt_id` berformat UUID, `responses` berupa array dengan setiap elemen memiliki `question_id` UUID dan `response_data` array).
    - Memastikan `QuizAttempt` benar-benar milik profil login dan kuis unit terkait, lalu meneruskannya ke `QuizService::submitAttempt($attempt, $validated['responses'])`.
    - Mengembalikan `back()->with('quiz_result', $result)` agar halaman `QuizPlayer` menampilkan hasil evaluasi lewat flash session Inertia.
- **Breakdown Query & Transaksi:**
  - `$unit->quiz()->with(['questions' => fn ($q) => $q->select(['id', 'quiz_id', 'primary_lesson_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number'])->orderBy('order_number')])->firstOrFail()`: Menggunakan proyeksi `select()` eksplisit dan **tidak** melakukan *eager-load* `answerKey` maupun menyertakan kolom `explanation` agar kunci jawaban tidak pernah muncul di HTML atau payload `data-page` Inertia.
  - `$unit->quiz()->firstOrFail()`: Memastikan unit target benar-benar memiliki kuis.
  - `QuizAttempt::where('id', $validated['attempt_id'])->where('user_id', $profile->id)->where('quiz_id', $quiz->id)->firstOrFail()`: Validasi kepemilikan percobaan di level query agar pelajar tidak bisa mengirim jawaban atas `attempt_id` milik pelajar lain atau milik bagian lain (menghasilkan 404 jika tidak cocok).

#### 2. `resources/js/Pages/Learner/QuizPlayer.jsx`

- **Fungsi & Tujuan:** Menyediakan antarmuka pengerjaan Kuis Bagian bebas distraksi di atas `FocusLayout` yang mendukung keempat tipe soal terstruktur serta menampilkan layar hasil evaluasi, lencana XP, notifikasi pembukaan bagian baru, rekomendasi remedial wajib, dan pembahasan per soal.
- **Penjelasan Kode:**
  - **Props & State:** Menerima `unit`, `quiz`, `attempt`, dan `questions`, serta membaca `flash?.quiz_result` dan `errors` dari `usePage().props`. State lokal menyimpan `answers` (peta `{ [questionId]: responseData }`), `confirmError` (pesan validasi lokal bila ada soal kosong), dan `submitting` (status kirim untuk menonaktifkan input).
  - **Kalkulasi Progres & Pengiriman (`handleSubmit`):** `answeredCount` menghitung soal yang sudah terisi untuk menggerakkan bilah progres `FocusLayout`. Sebelum mengirim, `handleSubmit` memeriksa `answeredCount < questions.length`; jika lengkap, ia membentuk array `payload` (`question_id`, `response_data`) dan mengirim `router.post('/learner/quizzes/${unit.id}/submit', ...)` dengan `preserveScroll: true` dan reset `submitting` di `onFinish`.
  - **Mode Hasil Evaluasi (`quizResult` ada):**
    - Menampilkan `StatusBadge` dengan label eksplisit (`Lulus Kuis Bagian` / `Belum Lulus Kuis Bagian`), skor akhir, lencana `+XP` dengan kontras aksesibel (`bg-accent text-ink`), serta pesan pembukaan `unlocked_next_unit`.
    - Jika `quizResult.remedials?.length > 0`, merender kartu **Rekomendasi Remedial Wajib** yang menampilkan `priority_order`, `error_count`, judul pelajaran, dan tombol `Mulai Remedial` menuju `/learner/lessons/${r.lesson_id}?mode=remedial&assignment=${r.id}`.
    - Menampilkan daftar **Pembahasan Jawaban** (`review_items`) lengkap dengan teks status (`Benar` / `Belum tepat`), perolehan poin, dan `explanation`, lalu tombol kembali ke `/learner`.
  - **Mode Pengerjaan Soal (`quizResult` kosong):**
    - Menampilkan header evaluasi dan navigasi cepat nomor soal (`#quiz-q-${idx + 1}`) yang berubah warna saat soal sudah terjawab.
    - Merender tiap soal dan memilih komponen sesuai `q.question_type`: `WordOrder`, `MatchingPairs`, `FillBlank`, atau `MultipleChoice`. Soal yang belum dijawab saat gagal validasi ditandai bingkai `border-brand` dan teks `Belum dijawab`.
    - Menampilkan pesan error validasi di elemen `role="alert"` serta tombol kirim `TactileButton` yang berubah label menjadi `Menilai Jawaban...` saat `submitting`.

### Checkpoint Verifikasi

Pastikan controller bebas galat sintaks dan bundel frontend dapat dikompilasi tanpa galat impor komponen:

```bash
php -l app/Http/Controllers/Learner/QuizController.php
npm run build
```

Pastikan tidak ada error sintaks PHP maupun error bundling Vite pada `QuizPlayer.jsx`.

---

## Task 6.3: Mendaftarkan Rute Kuis dan Menjalankan `QuizAndRemedialTest`

### Tujuan dan Konsep

Controller dan komponen React baru dapat diakses pelajar setelah rute `learner.quizzes.show` dan `learner.quizzes.submit` didaftarkan ke grup rute `learner` yang dilindungi middleware `auth` dan `role:learner` di `routes/web.php`. Untuk memastikan seluruh kontrak domain berjalan utuh dari awal hingga akhir, kita juga menambahkan `tests/Feature/QuizAndRemedialTest.php` yang menguji prasyarat 5 pelajaran, pemblokiran kuis ulang selama remedial masih tertunda, penyelesaian 3 remedial adaptif (`+5 XP` per remedial), pembukaan kembali kuis bagian, hingga kelulusan kuis yang membuka Bagian 2 dan memberikan `+25 XP`.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` (diubah: penambahan `use` dan rute `learner.quizzes.*`)
- `tests/Feature/QuizAndRemedialTest.php` (baru)

### Langkah dan Kode Lengkap

1. Buka `routes/web.php`. Pastikan statement `use` berikut terdaftar pada bagian impor controller (dengan alias `LearnerQuizController` agar nantinya tidak bertabrakan dengan `Admin\QuizController` pada Modul 08):

```php
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
```

Lalu pastikan grup rute `learner` di `routes/web.php` mendaftarkan rute `learner.quizzes.show` dan `learner.quizzes.submit` sebagai berikut:

```php
Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', [LearningPathController::class, 'index'])->name('home');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/activities/{activity}/complete', [LessonController::class, 'completeActivity'])->name('lessons.activities.complete');
    Route::post('/lessons/{lesson}/responses', [LessonController::class, 'storeResponse'])->name('lessons.responses.store');
    Route::post('/lessons/{lesson}/finish', [LessonController::class, 'finish'])->name('lessons.finish');

    Route::get('/quizzes/{unit}', [LearnerQuizController::class, 'show'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/submit', [LearnerQuizController::class, 'submit'])->name('quizzes.submit');
});
```

2. Buat berkas `tests/Feature/QuizAndRemedialTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Enums\RemedialStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonAttempt;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\UnitUnlock;
use App\Models\User;
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;

test('unit quiz requires all 5 lessons, blocks retake until remedials complete, and unlocks next unit on pass', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);

    $this->post('/register', [
        'full_name' => 'Pejuang Quiz',
        'email' => 'quiz@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect('/learner');

    $user = User::where('email', 'quiz@example.com')->firstOrFail();
    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $unit2 = Unit::where('order_number', 2)->firstOrFail();
    $lessons = Lesson::where('unit_id', $unit1->id)->orderBy('order_number')->get();
    $quiz = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();

    // Publish all 5 lessons (with 1 simple question each for remedial testing) & mark regular progress complete
    foreach ($lessons as $lesson) {
        $act = $lesson->activities()->create([
            'activity_type' => 'exercise',
            'title' => 'Latihan',
            'order_number' => 1,
            'is_required' => true,
        ]);
        $lq = $act->questions()->create([
            'question_type' => QuestionType::MultipleChoice,
            'question_text' => 'Soal remedial',
            'question_data' => ['options' => [['id' => 'A', 'label' => 'Benar'], ['id' => 'B', 'label' => 'Salah']]],
            'points' => 10,
            'order_number' => 1,
        ]);
        $lq->answerKey()->create(['answer_key' => ['correct_option' => 'A']]);
        $lesson->update(['status' => ContentStatus::Published]);
    }

    // Populate 15 quiz questions (3 per lesson) & publish quiz
    $quizQuestions = collect();
    $order = 1;
    foreach ($lessons as $lesson) {
        for ($i = 0; $i < 3; $i++) {
            $qq = $quiz->questions()->create([
                'primary_lesson_id' => $lesson->id,
                'question_type' => QuestionType::MultipleChoice,
                'question_text' => "Quiz Q{$order}",
                'question_data' => ['options' => [['id' => 'A', 'label' => 'Benar'], ['id' => 'B', 'label' => 'Salah']]],
                'points' => 10,
                'order_number' => $order++,
            ]);
            $qq->answerKey()->create(['answer_key' => ['correct_option' => 'A']]);
            $quizQuestions->push($qq);
        }
    }
    $quiz->update(['status' => ContentStatus::Published]);

    // Blocked before 5 lessons completed
    $this->get("/learner/quizzes/{$unit1->id}")->assertStatus(422);

    // Complete 5 lessons regularly
    foreach ($lessons as $lesson) {
        LearnerLessonProgress::create([
            'user_id' => $user->id,
            'lesson_id' => $lesson->id,
            'completed_content_version' => 1,
            'best_score' => 100,
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    // Start & Fail Quiz (< 75)
    $this->get("/learner/quizzes/{$unit1->id}")->assertOk();
    $attempt1 = QuizAttempt::firstOrFail();

    $wrongResponses = $quizQuestions->map(fn ($qq) => [
        'question_id' => $qq->id,
        'response_data' => ['selected_option' => 'B'],
    ])->toArray();

    $this->post("/learner/quizzes/{$unit1->id}/submit", [
        'attempt_id' => $attempt1->id,
        'responses' => $wrongResponses,
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'failed');

    $remedials = RemedialAssignment::where('user_id', $user->id)->get();
    expect($remedials)->toHaveCount(3);

    // Retaking quiz is blocked while remedial pending
    $this->get("/learner/quizzes/{$unit1->id}")->assertStatus(422);

    // Complete all 3 remedials
    foreach ($remedials as $remedial) {
        $this->get("/learner/lessons/{$remedial->lesson_id}?mode=remedial&assignment={$remedial->id}")->assertOk();
        $remAttempt = LessonAttempt::where('remedial_assignment_id', $remedial->id)->firstOrFail();
        $lq = $remedial->lesson->activities()->first()->questions()->first();

        $this->post("/learner/lessons/{$remedial->lesson_id}/responses", [
            'attempt_id' => $remAttempt->id,
            'question_id' => $lq->id,
            'response_data' => ['selected_option' => 'A'],
        ]);
        $this->post("/learner/lessons/{$remedial->lesson_id}/finish", [
            'attempt_id' => $remAttempt->id,
        ])->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 5);

        expect($remedial->fresh()->status)->toBe(RemedialStatus::Completed);
        expect(LearnerLessonProgress::where('user_id', $user->id)->where('lesson_id', $remedial->lesson_id)->first()->best_score)->toBe(100.0);
    }

    // Quiz retake unlocked & pass unlocks Bagian 2 + 25 XP
    $this->get("/learner/quizzes/{$unit1->id}")->assertOk();
    $attempt2 = QuizAttempt::orderByDesc('attempt_number')->firstOrFail();

    $correctResponses = $quizQuestions->map(fn ($qq) => [
        'question_id' => $qq->id,
        'response_data' => ['selected_option' => 'A'],
    ])->toArray();

    $this->post("/learner/quizzes/{$unit1->id}/submit", [
        'attempt_id' => $attempt2->id,
        'responses' => $correctResponses,
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 25);

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeTrue();
    expect(XpTransaction::where('user_id', $user->id)->sum('xp_amount'))->toBe(40); // 3*5 remedial + 25 quiz
});
```

### Bedah Kode Penting

#### 1. `routes/web.php`

- **Fungsi & Tujuan:** Menghubungkan URL Kuis Bagian Pelajar ke `Learner\QuizController` di bawah proteksi autentikasi dan RBAC peran `learner`.
- **Penjelasan Kode:**
  - `use App\Http\Controllers\Learner\QuizController as LearnerQuizController;`: Memberikan alias pada controller kuis Pelajar agar tidak bentrok dengan `Admin\QuizController` (`AdminQuizController`) yang didaftarkan pada Modul 08.
  - Grup `Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')`: Memastikan hanya pengguna aktif berstatus `learner` yang dapat mengakses rute kuis; peran lain otomatis ditolak `403` oleh middleware `EnsureUserHasRole`.
  - `GET /quizzes/{unit}` (`learner.quizzes.show`) memuat pemutar kuis melalui `show`, sedangkan `POST /quizzes/{unit}/submit` (`learner.quizzes.submit`) memproses pengiriman jawaban melalui `submit`.

#### 2. `tests/Feature/QuizAndRemedialTest.php`

- **Fungsi & Tujuan:** Pengujian fitur *end-to-end* berbasis Pest yang memverifikasi keseluruhan siklus hidup Kuis Bagian dan Remedial Adaptif dari kondisi terkunci hingga pembukaan Bagian 2 dan akumulasi XP.
- **Penjelasan Kode:**
  - **Persiapan Data:** Menjalankan `InitialCurriculumSeeder` dan `BadgeSeeder`, mendaftarkan akun pelajar baru via `POST /register`, lalu menerbitkan seluruh 5 pelajaran di Bagian 1 (masing-masing dengan 1 aktivitas latihan + 1 soal PG + kunci jawaban `'A'`) serta 15 soal Kuis Bagian 1 (3 soal per `primary_lesson_id`) berstatus `Published`.
  - **Fase 1 — Prasyarat 5 Pelajaran:** Mengakses `GET /learner/quizzes/{$unit1->id}` sebelum 5 pelajaran selesai dan memastikan ditolak dengan HTTP `422`. Setelah 5 baris `LearnerLessonProgress` berstatus `completed` dibuat, akses kuis menjadi `200 OK`.
  - **Fase 2 — Gagal Kuis & Pemblokiran Ulang:** Mengirim seluruh 15 jawaban salah (`selected_option: 'B'`) ke `POST /learner/quizzes/{$unit1->id}/submit`, memverifikasi flash `quiz_result` berstatus `'failed'`, terbentuk tepat `3` `RemedialAssignment`, dan percobaan membuka ulang kuis langsung diblokir `422`.
  - **Fase 3 — Penyelesaian 3 Remedial (`+5 XP` per remedial):** Untuk setiap tugas remedial, membuka `/learner/lessons/{lesson_id}?mode=remedial&assignment={id}`, mengirim jawaban benar `'A'` ke `/responses` lalu memanggil `/finish`, memverifikasi status `'passed'`, `xp_awarded === 5`, status remedial menjadi `RemedialStatus::Completed`, serta `best_score` reguler tetap `100.0`.
  - **Fase 4 — Lulus Kuis & Pembukaan Bagian 2:** Setelah seluruh remedial selesai, akses kuis kembali `200 OK` (membuat `attempt_number = 2`). Mengirim 15 jawaban benar menghasilkan status `'passed'`, `xp_awarded === 25`, terbukanya Bagian 2 di `unit_unlocks`, dan total XP di `xp_transactions` tepat `40` (`3 × 5 + 25`).
- **Breakdown Query & Transaksi:**
  - `Unit::where('order_number', 1/2)->firstOrFail()`, `Lesson::where('unit_id', $unit1->id)->orderBy('order_number')->get()`, dan `UnitQuiz::where('unit_id', $unit1->id)->firstOrFail()`: Mengambil entitas kurikulum hasil seeder.
  - `LearnerLessonProgress::create([...])`: Menyimulasikan penyelesaian 5 pelajaran reguler dengan `best_score = 100`.
  - `QuizAttempt::firstOrFail()` dan `QuizAttempt::orderByDesc('attempt_number')->firstOrFail()`: Memverifikasi pembuatan percobaan pertama dan percobaan ulang bernomor urut berikutnya.
  - `RemedialAssignment::where('user_id', $user->id)->get()` & `LessonAttempt::where('remedial_assignment_id', $remedial->id)->firstOrFail()`: Memastikan batas maksimal 3 remedial dan keterikatan percobaan pelajaran mode remedial pada `remedial_assignment_id`.
  - `UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists()` dan `XpTransaction::where('user_id', $user->id)->sum('xp_amount')`: Memverifikasi efek samping transaksi kelulusan kuis di database.

### Checkpoint Verifikasi

Jalankan pengujian fitur kuis bagian serta remedial dan kompilasi aset frontend:

```bash
php artisan test --filter=QuizAndRemedialTest
npm run build
```

Pastikan `QuizAndRemedialTest` lulus (`1 passed`) dan `npm run build` selesai membangun bundel produksi Vite tanpa error.

---

[Sebelumnya: Modul 05](./05-alur-belajar-pelajaran-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 07](./07-profil-gamifikasi-dan-kamus-learner.md)
