Sebelumnya [Modul 03](./03-autentikasi-middleware-dan-rbac.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | Selanjutnya [Modul 05](./05-alur-belajar-pelajaran-learner.md)

# Modul 04: Engine Soal dan Layanan Inti

Pada modul ini, kita membangun lapisan layanan inti (`app/Services/`) yang menampung seluruh logika bisnis domain Pasanku, mulai dari penilaian otomatis 4 tipe soal, perhitungan XP dan badge tanpa duplikasi, rekomendasi pelajaran remedial setelah gagal kuis, hingga aturan akses unit dan pelajaran. Di akhir modul, kita juga membangun 4 komponen soal interaktif untuk Pelajar beserta editor soal terstruktur untuk Admin.

Semua aturan sensitif (seperti membaca kunci jawaban, menghitung kelulusan, dan mencatat XP) ditempatkan di server agar controller tetap tipis dan kunci jawaban tidak pernah bocor ke browser Pelajar.

---

## Task 4.1: Membangun `ScoringService` (4 Tipe Soal dan Skor Parsial Matching) beserta Unit Test

### Tujuan dan Konsep

`ScoringService` bertugas menilai satu per satu jawaban Pelajar terhadap soal pelajaran (`LessonQuestion`) maupun soal kuis bagian (`QuizQuestion`), serta menghitung persentase nilai akhir. Sistem Pasanku mendukung 4 jenis soal dari enum `QuestionType`:

1. `multiple_choice`: pilihan ganda tunggal (mencakup terjemahan Bahasa Pasan ↔ Bahasa Indonesia) dengan payload jawaban `selected_option` yang dibandingkan terhadap `correct_option`.
2. `word_order`: menyusun balok kata (mendukung kata pengecoh) dengan payload `ordered_words` yang dibandingkan secara eksak terhadap `correct_order`.
3. `fill_blank`: kalimat rumpang dengan pilihan pengisi, menggunakan payload `selected_choice` yang dibandingkan terhadap `correct_choice`.
4. `matching`: mencocokkan pasangan kolom kiri dan kanan, menggunakan payload `pairs` (peta `leftId => rightId`). Berbeda dari tipe lain yang bersifat benar-salah mutlak, `matching` memberikan skor parsial proporsional sesuai jumlah pasangan yang tepat, namun `is_correct` hanya bernilai `true` jika seluruh pasangan benar.

### Berkas yang Dibuat atau Diubah

- `app/Services/ScoringService.php` (baru)
- `tests/Unit/ScoringServiceTest.php` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/ScoringService.php` dengan isi lengkap berikut.

```php
<?php

namespace App\Services;

use App\Enums\QuestionType;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;

class ScoringService
{
    public function gradeQuestion(LessonQuestion|QuizQuestion $question, array $responseData): array
    {
        if (! $question->relationLoaded('answerKey')) {
            $question->load('answerKey');
        }
        $answerKey = $question->answerKey?->answer_key ?? [];
        $maxPoints = (float) $question->points;

        return match ($question->question_type) {
            QuestionType::MultipleChoice => $this->gradeSingleChoice(
                $responseData['selected_option'] ?? null,
                $answerKey['correct_option'] ?? null,
                $maxPoints
            ),
            QuestionType::WordOrder => $this->gradeWordOrder(
                $responseData['ordered_words'] ?? [],
                $answerKey['correct_order'] ?? [],
                $maxPoints
            ),
            QuestionType::FillBlank => $this->gradeSingleChoice(
                $responseData['selected_choice'] ?? null,
                $answerKey['correct_choice'] ?? null,
                $maxPoints
            ),
            QuestionType::Matching => $this->gradeMatching(
                $responseData['pairs'] ?? [],
                $answerKey['pairs'] ?? [],
                $maxPoints
            ),
        };
    }

    public function calculatePercentage(float $earnedPoints, float $maxPoints): float
    {
        if ($maxPoints <= 0) {
            return 0.0;
        }

        return round(($earnedPoints / $maxPoints) * 100, 2);
    }

    private function gradeSingleChoice(mixed $selected, mixed $correct, float $maxPoints): array
    {
        $isCorrect = $selected !== null && $correct !== null && (string) $selected === (string) $correct;

        return [
            'is_correct' => $isCorrect,
            'earned_points' => $isCorrect ? $maxPoints : 0.0,
        ];
    }

    private function gradeWordOrder(mixed $givenOrder, mixed $expectedOrder, float $maxPoints): array
    {
        if (! is_array($givenOrder) || ! is_array($expectedOrder) || count($expectedOrder) === 0) {
            return [
                'is_correct' => false,
                'earned_points' => 0.0,
            ];
        }

        $normalizedGiven = array_values(array_map('strval', $givenOrder));
        $normalizedExpected = array_values(array_map('strval', $expectedOrder));
        $isCorrect = $normalizedGiven === $normalizedExpected;

        return [
            'is_correct' => $isCorrect,
            'earned_points' => $isCorrect ? $maxPoints : 0.0,
        ];
    }

    private function gradeMatching(mixed $givenPairs, mixed $expectedPairs, float $maxPoints): array
    {
        if (! is_array($givenPairs) || ! is_array($expectedPairs) || count($expectedPairs) === 0) {
            return [
                'is_correct' => false,
                'earned_points' => 0.0,
            ];
        }

        $totalPairs = count($expectedPairs);
        $correctPairs = 0;

        foreach ($expectedPairs as $leftId => $rightId) {
            if (isset($givenPairs[$leftId]) && (string) $givenPairs[$leftId] === (string) $rightId) {
                $correctPairs++;
            }
        }

        $earnedPoints = round(($correctPairs / $totalPairs) * $maxPoints, 2);

        return [
            'is_correct' => $correctPairs === $totalPairs,
            'earned_points' => $earnedPoints,
        ];
    }
}
```

2. Buat unit test pada `tests/Unit/ScoringServiceTest.php` untuk memverifikasi keempat jenis soal, skor parsial, serta pengaman pembagian nol.

```php
<?php

use App\Enums\QuestionType;
use App\Models\LessonQuestion;
use App\Models\LessonQuestionAnswerKey;
use App\Services\ScoringService;

test('scoring service grades multiple choice and fill blank questions', function () {
    $service = new ScoringService();

    $mc = new LessonQuestion(['question_type' => QuestionType::MultipleChoice, 'points' => 10]);
    $mc->setRelation('answerKey', new LessonQuestionAnswerKey(['answer_key' => ['correct_option' => 'B']]));

    expect($service->gradeQuestion($mc, ['selected_option' => 'B']))->toBe(['is_correct' => true, 'earned_points' => 10.0]);
    expect($service->gradeQuestion($mc, ['selected_option' => 'A']))->toBe(['is_correct' => false, 'earned_points' => 0.0]);

    $fill = new LessonQuestion(['question_type' => QuestionType::FillBlank, 'points' => 15]);
    $fill->setRelation('answerKey', new LessonQuestionAnswerKey(['answer_key' => ['correct_choice' => 'C']]));

    expect($service->gradeQuestion($fill, ['selected_choice' => 'C']))->toBe(['is_correct' => true, 'earned_points' => 15.0]);
    expect($service->gradeQuestion($fill, ['selected_choice' => 'A']))->toBe(['is_correct' => false, 'earned_points' => 0.0]);
});

test('scoring service grades word order questions strictly with distractor support', function () {
    $service = new ScoringService();

    $wordOrder = new LessonQuestion(['question_type' => QuestionType::WordOrder, 'points' => 10]);
    $wordOrder->setRelation('answerKey', new LessonQuestionAnswerKey([
        'answer_key' => ['correct_order' => ['W2', 'W1']],
    ]));

    expect($service->gradeQuestion($wordOrder, ['ordered_words' => ['W2', 'W1']]))
        ->toBe(['is_correct' => true, 'earned_points' => 10.0]);
    expect($service->gradeQuestion($wordOrder, ['ordered_words' => ['W1', 'W2']]))
        ->toBe(['is_correct' => false, 'earned_points' => 0.0]);
    expect($service->gradeQuestion($wordOrder, ['ordered_words' => ['W2']]))
        ->toBe(['is_correct' => false, 'earned_points' => 0.0]);
    expect($service->gradeQuestion($wordOrder, ['ordered_words' => ['W2', 'W1', 'W3']]))
        ->toBe(['is_correct' => false, 'earned_points' => 0.0]);
    expect($service->gradeQuestion($wordOrder, []))
        ->toBe(['is_correct' => false, 'earned_points' => 0.0]);
});

test('scoring service grades matching questions with partial credit', function () {
    $service = new ScoringService();

    $matching = new LessonQuestion(['question_type' => QuestionType::Matching, 'points' => 9]);
    $matching->setRelation('answerKey', new LessonQuestionAnswerKey([
        'answer_key' => ['pairs' => ['L1' => 'R2', 'L2' => 'R1', 'L3' => 'R3']],
    ]));

    $partial = $service->gradeQuestion($matching, ['pairs' => ['L1' => 'R2', 'L2' => 'R1', 'L3' => 'R1']]);
    expect($partial)->toBe(['is_correct' => false, 'earned_points' => 6.0]);

    $full = $service->gradeQuestion($matching, ['pairs' => ['L1' => 'R2', 'L2' => 'R1', 'L3' => 'R3']]);
    expect($full)->toBe(['is_correct' => true, 'earned_points' => 9.0]);
});

test('scoring service safely handles zero max points', function () {
    $service = new ScoringService();

    expect($service->calculatePercentage(0, 0))->toBe(0.0);
    expect($service->calculatePercentage(75, 100))->toBe(75.0);
});
```

### Bedah Kode Penting

- **Pemuatan kunci jawaban hanya saat grading**: `gradeQuestion()` mengecek `$question->relationLoaded('answerKey')` dan hanya memanggil `$question->load('answerKey')` di server saat proses penilaian berlangsung. Dengan pola ini, controller yang menampilkan soal ke browser Pelajar tetap aman tanpa pernah eager-load `answerKey`.
- **Union type `LessonQuestion|QuizQuestion`**: satu method `gradeQuestion()` dipakai ulang untuk menilai soal pelajaran maupun soal kuis bagian karena keduanya berbagi kontrak kolom `question_type`, `points`, dan relasi `answerKey`.
- **Perbandingan string yang aman**: pada `gradeSingleChoice()` dan `gradeMatching()`, pengecekan `!== null` dilakukan sebelum casting `(string)` agar jawaban kosong (`null`) tidak pernah dianggap cocok secara tidak sengaja, lalu dibulatkan hingga 2 angka desimal pada skor parsial `matching`.
- **Pengaman `calculatePercentage()`**: jika bobot total `$maxPoints <= 0`, method langsung mengembalikan `0.0` agar tidak memicu galat pembagian dengan nol.

### Checkpoint Verifikasi

Jalankan unit test khusus `ScoringServiceTest` untuk memastikan seluruh skenario penilaian lulus:

```bash
php artisan test tests/Unit/ScoringServiceTest.php
```

---

## Task 4.2: Membangun `GamificationService` (XP Anti-Duplikasi, 5 Level, dan Badge) beserta Unit Test

### Tujuan dan Konsep

`GamificationService` mengelola seluruh mekanisme gamifikasi sisi server untuk Pelajar:

1. **Pemberian XP anti-duplikasi**: nilai tetap diberikan sesuai aturan domain (`XP_LESSON = 10`, `XP_REMEDIAL = 5`, `XP_QUIZ = 25`). Satu aktivitas dengan `reference_id` yang sama hanya memberi XP satu kali saja, dijaga lewat pengecekan dalam `DB::transaction()` dan diperkuat oleh unique constraint pada tabel `xp_transactions`.
2. **Perhitungan 5 tingkat level**: memetakan total XP ke salah satu dari 5 level (`Pemula Pasan` mulai 0 XP, `Penjelajah Kata` 50 XP, `Perangkai Kalimat` 125 XP, `Penutur Muda` 225 XP, dan `Penjaga Warisan` 350 XP) lengkap dengan persentase progres menuju level berikutnya.
3. **Pemberian badge secara idempoten**: mengevaluasi 5 kriteria badge (`first_lesson`, `first_unit`, `comeback_learner`, `xp_collector_100`, `curriculum_master`) dan hanya menyisipkan baris baru pada `user_badges` jika Pelajar belum memilikinya.

### Berkas yang Dibuat atau Diubah

- `app/Services/GamificationService.php` (baru)
- `tests/Unit/GamificationServiceTest.php` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/GamificationService.php` dengan isi lengkap berikut.

```php
<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\RemedialStatus;
use App\Enums\XpActivityType;
use App\Models\Badge;
use App\Models\LearnerLessonProgress;
use App\Models\Profile;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\UserBadge;
use App\Models\XpTransaction;
use Illuminate\Support\Facades\DB;

class GamificationService
{
    public const XP_LESSON = 10;
    public const XP_REMEDIAL = 5;
    public const XP_QUIZ = 25;

    private const LEVEL_TIERS = [
        ['level' => 1, 'title' => 'Pemula Pasan', 'min_xp' => 0, 'next_xp' => 50],
        ['level' => 2, 'title' => 'Penjelajah Kata', 'min_xp' => 50, 'next_xp' => 125],
        ['level' => 3, 'title' => 'Perangkai Kalimat', 'min_xp' => 125, 'next_xp' => 225],
        ['level' => 4, 'title' => 'Penutur Muda', 'min_xp' => 225, 'next_xp' => 350],
        ['level' => 5, 'title' => 'Penjaga Warisan', 'min_xp' => 350, 'next_xp' => null],
    ];

    public function awardXpOnce(Profile $profile, XpActivityType $activityType, string $referenceId, int $xpAmount): int
    {
        return DB::transaction(function () use ($profile, $activityType, $referenceId, $xpAmount) {
            $existing = XpTransaction::where('user_id', $profile->id)
                ->where('activity_type', $activityType)
                ->where('reference_id', $referenceId)
                ->first();

            if ($existing) {
                return 0;
            }

            XpTransaction::create([
                'user_id' => $profile->id,
                'activity_type' => $activityType,
                'reference_id' => $referenceId,
                'xp_amount' => $xpAmount,
                'created_at' => now(),
            ]);

            return $xpAmount;
        });
    }

    public function totalXp(Profile $profile): int
    {
        return (int) XpTransaction::where('user_id', $profile->id)->sum('xp_amount');
    }

    public function calculateLevelInfo(int $totalXp): array
    {
        $activeTier = self::LEVEL_TIERS[0];

        foreach (self::LEVEL_TIERS as $tier) {
            if ($totalXp >= $tier['min_xp']) {
                $activeTier = $tier;
            }
        }

        $nextXp = $activeTier['next_xp'];
        $progressPercent = 100;

        if ($nextXp !== null && $nextXp > $activeTier['min_xp']) {
            $span = $nextXp - $activeTier['min_xp'];
            $gained = $totalXp - $activeTier['min_xp'];
            $progressPercent = min(100, max(0, (int) round(($gained / $span) * 100)));
        }

        return [
            'level' => $activeTier['level'],
            'title' => $activeTier['title'],
            'total_xp' => $totalXp,
            'current_min_xp' => $activeTier['min_xp'],
            'next_level_xp' => $nextXp,
            'progress_percent' => $progressPercent,
        ];
    }

    public function checkAndAwardBadges(Profile $profile): array
    {
        $completedLessonsCount = LearnerLessonProgress::where('user_id', $profile->id)
            ->where('status', 'completed')
            ->count();

        $passedQuizIds = QuizAttempt::where('user_id', $profile->id)
            ->where('status', AttemptStatus::Passed)
            ->pluck('quiz_id')
            ->unique();

        $unit1QuizId = Unit::where('order_number', 1)->first()?->quiz?->id;
        $totalUnits = Unit::count();
        $completedRemedialsCount = RemedialAssignment::where('user_id', $profile->id)
            ->where('status', RemedialStatus::Completed)
            ->count();
        $totalXp = $this->totalXp($profile);

        $eligibleCodes = [];
        if ($completedLessonsCount >= 1) {
            $eligibleCodes[] = 'first_lesson';
        }
        if ($unit1QuizId && $passedQuizIds->contains($unit1QuizId)) {
            $eligibleCodes[] = 'first_unit';
        }
        if ($completedRemedialsCount >= 1) {
            $eligibleCodes[] = 'comeback_learner';
        }
        if ($totalXp >= 100) {
            $eligibleCodes[] = 'xp_collector_100';
        }
        if ($totalUnits > 0 && $passedQuizIds->count() >= $totalUnits) {
            $eligibleCodes[] = 'curriculum_master';
        }

        if (empty($eligibleCodes)) {
            return [];
        }

        $awarded = [];
        $badges = Badge::whereIn('code', $eligibleCodes)->get();

        foreach ($badges as $badge) {
            $exists = UserBadge::where('user_id', $profile->id)
                ->where('badge_id', $badge->id)
                ->exists();

            if (! $exists) {
                UserBadge::create([
                    'user_id' => $profile->id,
                    'badge_id' => $badge->id,
                    'awarded_at' => now(),
                ]);

                $awarded[] = [
                    'code' => $badge->code,
                    'name' => $badge->name,
                    'description' => $badge->description,
                    'icon' => $badge->icon,
                ];
            }
        }

        return $awarded;
    }
}
```

2. Buat unit test pada `tests/Unit/GamificationServiceTest.php` untuk menguji pencegahan XP ganda, pemberian badge idempoten, serta perhitungan level.

```php
<?php

use App\Enums\UserRole;
use App\Enums\XpActivityType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\User;
use App\Services\GamificationService;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(Tests\TestCase::class, RefreshDatabase::class);

test('gamification service prevents duplicate xp and awards badges idempotently', function () {
    $this->seed([BadgeSeeder::class, InitialCurriculumSeeder::class]);

    $user = User::create(['email' => 'xp@example.com', 'password' => Hash::make('password123')]);
    $profile = Profile::create(['id' => $user->id, 'full_name' => 'XP Tester', 'role' => UserRole::Learner, 'is_active' => true]);

    $lesson = Lesson::firstOrFail();
    $service = new GamificationService();

    expect($service->awardXpOnce($profile, XpActivityType::Lesson, $lesson->id, 10))->toBe(10);
    expect($service->awardXpOnce($profile, XpActivityType::Lesson, $lesson->id, 10))->toBe(0);
    expect($service->totalXp($profile))->toBe(10);

    LearnerLessonProgress::create([
        'user_id' => $profile->id,
        'lesson_id' => $lesson->id,
        'completed_content_version' => 1,
        'best_score' => 90,
        'status' => 'completed',
        'completed_at' => now(),
    ]);

    $firstBadges = $service->checkAndAwardBadges($profile);
    expect(collect($firstBadges)->pluck('code'))->toContain('first_lesson');

    $secondBadges = $service->checkAndAwardBadges($profile);
    expect($secondBadges)->toBeEmpty();

    $levelInfo = $service->calculateLevelInfo(130);
    expect($levelInfo['level'])->toBe(3);
});
```

### Bedah Kode Penting

- **Idempotensi XP pada `awardXpOnce()`**: saat pelajaran diulang atau remedial di-submit ulang, query gabungan `(user_id, activity_type, reference_id)` memastikan tidak ada XP tambahan yang diberikan. Nilai kembali berupa `0` memudahkan controller atau UI mengetahui apakah XP baru benar-benar diperoleh pada percobaan tersebut.
- **Rentang level pada `calculateLevelInfo()`**: iterasi menaik terhadap `LEVEL_TIERS` mencari tier tertinggi dengan `$totalXp >= $tier['min_xp']`. Pada level 5 (`next_xp === null`), persentase langsung ditetapkan `100`, sedangkan pada level 1 sampai 4 nilai persentase dijepit di antara `0` dan `100` dengan `min(100, max(0, ...))`.
- **Return value `checkAndAwardBadges()`**: method ini hanya mengembalikan array badge yang *baru* saja diraih pada pemanggilan saat itu (`$awarded`). Jika dipanggil ulang saat kondisi Pelajar belum berubah, hasilnya adalah array kosong sehingga notifikasi "Badge Baru!" di UI tidak muncul berulang kali.

### Checkpoint Verifikasi

Jalankan unit test `GamificationServiceTest`:

```bash
php artisan test tests/Unit/GamificationServiceTest.php
```

---

## Task 4.3: Membangun `RecommendationService` (Algoritma Remedial Maksimal 3 Pelajaran) beserta Unit Test

### Tujuan dan Konsep

Saat Pelajar gagal pada Kuis Bagian (nilai di bawah 75), sistem tidak sekadar menyuruhnya mengulang kuis secara acak. `RecommendationService` menganalisis seluruh jawaban salah pada `QuizAttempt`, mengelompokkannya berdasarkan `primary_lesson_id` tiap soal kuis, lalu menghasilkan maksimal 3 rekomendasi pelajaran remedial (`RemedialAssignment`) dengan urutan prioritas:

1. Jumlah kesalahan terbanyak (`error_count DESC`).
2. Jika jumlah kesalahan sama, pelajaran dengan nomor urut lebih awal didahulukan (`order_number ASC`).
3. Dibatasi maksimal 3 pelajaran per percobaan kuis gagal.

### Berkas yang Dibuat atau Diubah

- `app/Services/RecommendationService.php` (baru)
- `tests/Unit/RecommendationServiceTest.php` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/RecommendationService.php` dengan isi lengkap berikut.

```php
<?php

namespace App\Services;

use App\Enums\RemedialStatus;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecommendationService
{
    public function generateFromFailedQuiz(QuizAttempt $quizAttempt): Collection
    {
        $wrongResponses = $quizAttempt->responses()
            ->with('question.primaryLesson:id,order_number,content_version,title')
            ->where('is_correct', false)
            ->get();

        if ($wrongResponses->isEmpty()) {
            return collect();
        }

        $grouped = $wrongResponses
            ->groupBy(fn ($response) => $response->question->primary_lesson_id)
            ->map(function (Collection $items, string $lessonId) {
                $lesson = $items->first()->question->primaryLesson;

                return [
                    'lesson_id' => $lessonId,
                    'lesson_order' => $lesson?->order_number ?? 999,
                    'content_version' => $lesson?->content_version ?? 1,
                    'error_count' => $items->count(),
                ];
            })
            ->sort(function (array $a, array $b) {
                if ($a['error_count'] !== $b['error_count']) {
                    return $b['error_count'] <=> $a['error_count'];
                }

                return $a['lesson_order'] <=> $b['lesson_order'];
            })
            ->take(3)
            ->values();

        return DB::transaction(function () use ($quizAttempt, $grouped) {
            $assignments = collect();

            foreach ($grouped as $index => $item) {
                $assignment = RemedialAssignment::create([
                    'user_id' => $quizAttempt->user_id,
                    'quiz_attempt_id' => $quizAttempt->id,
                    'lesson_id' => $item['lesson_id'],
                    'error_count' => $item['error_count'],
                    'priority_order' => $index + 1,
                    'content_version' => $item['content_version'],
                    'status' => RemedialStatus::Pending,
                    'created_at' => now(),
                ]);

                $assignments->push($assignment);
            }

            return $assignments;
        });
    }
}
```

2. Buat unit test pada `tests/Unit/RecommendationServiceTest.php` untuk menguji pengelompokan kesalahan, tie-breaker `order_number`, dan batas maksimal 3 pelajaran.

```php
<?php

use App\Enums\AttemptStatus;
use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\QuizResponse;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use App\Services\RecommendationService;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(Tests\TestCase::class, RefreshDatabase::class);

test('recommendation service groups errors by primary_lesson_id, breaks ties by order_number, and caps at 3', function () {
    $this->seed(InitialCurriculumSeeder::class);

    $user = User::create(['email' => 'rec@example.com', 'password' => Hash::make('password123')]);
    $profile = Profile::create(['id' => $user->id, 'full_name' => 'Learner Rec', 'role' => UserRole::Learner, 'is_active' => true]);

    $unit = Unit::where('order_number', 1)->firstOrFail();
    $lessons = Lesson::where('unit_id', $unit->id)->orderBy('order_number')->get()->keyBy('order_number');
    $quiz = UnitQuiz::where('unit_id', $unit->id)->firstOrFail();

    $attempt = QuizAttempt::create([
        'user_id' => $profile->id,
        'quiz_id' => $quiz->id,
        'attempt_number' => 1,
        'status' => AttemptStatus::Failed,
        'score' => 40,
        'content_version' => 1,
        'started_at' => now(),
        'completed_at' => now(),
    ]);

    // Errors: Lesson 4 (2 errors), Lesson 2 (2 errors -> tie-breaker puts Lesson 2 before Lesson 4),
    // Lesson 5 (3 errors -> highest priority #1), Lesson 1 (1 error -> dropped by cap of 3)
    $errorDistribution = [1 => 1, 2 => 2, 4 => 2, 5 => 3];
    $order = 1;
    foreach ($errorDistribution as $lessonOrder => $wrongCount) {
        for ($i = 0; $i < $wrongCount; $i++) {
            $q = QuizQuestion::create([
                'quiz_id' => $quiz->id,
                'primary_lesson_id' => $lessons[$lessonOrder]->id,
                'question_type' => QuestionType::MultipleChoice,
                'question_text' => "Soal {$order}",
                'question_data' => ['options' => [['id' => 'A', 'label' => 'A']]],
                'points' => 10,
                'order_number' => $order++,
            ]);
            QuizResponse::create([
                'attempt_id' => $attempt->id,
                'question_id' => $q->id,
                'response_data' => ['selected_option' => 'B'],
                'is_correct' => false,
                'earned_points' => 0,
                'submitted_at' => now(),
            ]);
        }
    }

    $recommendations = (new RecommendationService())->generateFromFailedQuiz($attempt);

    expect($recommendations)->toHaveCount(3);
    expect($recommendations[0]->lesson_id)->toBe($lessons[5]->id);
    expect($recommendations[0]->error_count)->toBe(3);
    expect($recommendations[1]->lesson_id)->toBe($lessons[2]->id);
    expect($recommendations[2]->lesson_id)->toBe($lessons[4]->id);
});
```

### Bedah Kode Penting

- **Proyeksi relasi yang hemat query**: `with('question.primaryLesson:id,order_number,content_version,title')` langsung memuat data pelajaran induk tanpa query N+1 ketika menghitung jumlah kesalahan tiap pelajaran.
- **Tie-breaker deterministik**: fungsi pembanding di `sort()` memakai operator spaceship (`<=>`) dua tingkat: pertama `error_count` secara menurun (`$b <=> $a`), lalu `lesson_order` secara menaik (`$a <=> $b`). Dengan demikian urutan rekomendasi selalu stabil.
- **Snapshot `content_version`**: setiap `RemedialAssignment` menyimpan `content_version` pelajaran pada saat rekomendasi dibuat, bersama `priority_order` (`1`, `2`, `3`) dan status awal `RemedialStatus::Pending` di dalam `DB::transaction()`.

### Checkpoint Verifikasi

Jalankan unit test `RecommendationServiceTest`:

```bash
php artisan test tests/Unit/RecommendationServiceTest.php
```

---

## Task 4.4: Membangun `AccessControlService` (Aturan Pembukaan Unit, Urutan Lesson, dan Blokir Kuis)

### Tujuan dan Konsep

`AccessControlService` menjadi satu sumber kebenaran untuk mengecek apakah seorang Pelajar boleh mengakses sebuah unit, pelajaran, atau memulai Kuis Bagian. Aturan yang ditegakkan oleh layanan ini meliputi:

1. Unit terbuka hanya jika terdapat catatan pada `unit_unlocks` (dan unit yang sudah terbuka tidak pernah dikunci kembali).
2. Pelajaran hanya dapat dibuka jika berstatus `published`, unit induknya terbuka, dan pelajaran sebelumnya di bagian yang sama sudah berstatus `completed` pada `content_version` yang berlaku.
3. Kuis Bagian hanya boleh dimulai jika kuis berstatus `published`, unit terbuka, seluruh 5 pelajaran dalam bagian telah selesai, dan tidak ada `RemedialAssignment` aktif dari percobaan kuis gagal terbaru yang belum berstatus `completed`.

### Berkas yang Dibuat atau Diubah

- `app/Services/AccessControlService.php` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/AccessControlService.php` dengan isi lengkap berikut.

```php
<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\ContentStatus;
use App\Enums\RemedialStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\UnitUnlock;

class AccessControlService
{
    public function isUnitUnlocked(Profile $profile, Unit $unit): bool
    {
        return UnitUnlock::where('user_id', $profile->id)
            ->where('unit_id', $unit->id)
            ->exists();
    }

    public function isLessonCompleted(Profile $profile, Lesson $lesson): bool
    {
        return LearnerLessonProgress::where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', 'completed')
            ->where('completed_content_version', $lesson->content_version)
            ->exists();
    }

    public function isLessonUnlocked(Profile $profile, Lesson $lesson): bool
    {
        if ($lesson->status !== ContentStatus::Published) {
            return false;
        }

        $unit = $lesson->unit;
        if (! $unit || ! $this->isUnitUnlocked($profile, $unit)) {
            return false;
        }

        if ($lesson->order_number <= 1) {
            return true;
        }

        $previousLesson = Lesson::where('unit_id', $unit->id)
            ->where('order_number', '<', $lesson->order_number)
            ->orderByDesc('order_number')
            ->first();

        if (! $previousLesson) {
            return true;
        }

        return $this->isLessonCompleted($profile, $previousLesson);
    }

    public function activeRemedialsForUnit(Profile $profile, Unit $unit)
    {
        $quiz = $unit->quiz;
        if (! $quiz) {
            return collect();
        }

        $latestAttempt = QuizAttempt::where('user_id', $profile->id)
            ->where('quiz_id', $quiz->id)
            ->whereIn('status', [AttemptStatus::Passed, AttemptStatus::Failed])
            ->orderByDesc('attempt_number')
            ->first();

        if (! $latestAttempt || $latestAttempt->status === AttemptStatus::Passed) {
            return collect();
        }

        return RemedialAssignment::with('lesson:id,title,order_number,unit_id')
            ->where('user_id', $profile->id)
            ->where('quiz_attempt_id', $latestAttempt->id)
            ->orderBy('priority_order')
            ->get();
    }

    public function canStartUnitQuiz(Profile $profile, Unit $unit): array
    {
        $quiz = $unit->quiz;
        if (! $quiz || $quiz->status !== ContentStatus::Published) {
            return ['allowed' => false, 'reason' => 'Kuis Bagian belum diterbitkan.'];
        }

        if (! $this->isUnitUnlocked($profile, $unit)) {
            return ['allowed' => false, 'reason' => 'Bagian ini masih terkunci.'];
        }

        $lessons = $unit->lessons()->orderBy('order_number')->get();
        if ($lessons->count() < 5) {
            return ['allowed' => false, 'reason' => 'Seluruh 5 pelajaran dalam bagian harus tersedia.'];
        }

        foreach ($lessons as $lesson) {
            if ($lesson->status !== ContentStatus::Published || ! $this->isLessonCompleted($profile, $lesson)) {
                return ['allowed' => false, 'reason' => 'Selesaikan seluruh 5 pelajaran pada bagian ini terlebih dahulu.'];
            }
        }

        $activeRemedials = $this->activeRemedialsForUnit($profile, $unit);
        $hasPendingRemedial = $activeRemedials->contains(fn (RemedialAssignment $r) => $r->status !== RemedialStatus::Completed);

        if ($hasPendingRemedial) {
            return ['allowed' => false, 'reason' => 'Selesaikan seluruh pelajaran remedial yang direkomendasikan sebelum mengulang Kuis Bagian.'];
        }

        return ['allowed' => true, 'reason' => null];
    }
}
```

### Bedah Kode Penting

- **Pengecekan `completed_content_version`**: pada `isLessonCompleted()`, kelulusan pelajaran dicocokkan dengan `$lesson->content_version` agar progres selalu konsisten dengan versi konten yang terakhir diterbitkan.
- **Pemblokiran Kuis Bagian berbasis remedial terbaru**: `activeRemedialsForUnit()` mengambil `QuizAttempt` terakhir yang sudah selesai (`Passed` atau `Failed`) berdasarkan `attempt_number DESC`. Jika attempt terbaru berstatus `Passed`, daftar remedial dianggap kosong sehingga Pelajar bebas mengulang kuis kapan saja; jika berstatus `Failed`, seluruh remedial dari attempt tersebut harus berstatus `Completed` sebelum `canStartUnitQuiz()` mengembalikan `allowed => true`.
- **Format kembalian terstruktur**: `canStartUnitQuiz()` mengembalikan `['allowed' => bool, 'reason' => ?string]` sehingga controller dapat langsung memblokir request HTTP sekaligus mengirim pesan alasan yang ramah ke UI Pelajar.

### Checkpoint Verifikasi

Pastikan kelas `AccessControlService` dapat di-resolve dengan benar oleh container Laravel:

```bash
php artisan tinker --execute="app(\App\Services\AccessControlService::class);"
```

---

## Task 4.5: Membangun 4 Komponen Soal Interaktif React dan `QuestionEditor` Admin

### Tujuan dan Konsep

Untuk menyambungkan payload soal dari server ke antarmuka pengguna tanpa pernah membocorkan kunci jawaban ke sisi Pelajar, kita membangun dua kelompok komponen React:

1. **Komponen soal Pelajar (`resources/js/Components/Questions/`)**: terdiri dari `MultipleChoice.jsx` (dipakai untuk `multiple_choice`), `WordOrder.jsx` (dipakai untuk `word_order` dengan interaksi ketuk balok kata berurutan beserta area susunan jawaban), `MatchingPairs.jsx` (dipakai untuk `matching` dengan interaksi ketuk kiri-lalu-kanan agar ramah sentuhan dan keyboard), dan `FillBlank.jsx` (dipakai untuk `fill_blank` dengan pemecah token `___`). Keempatnya bersifat controlled component (`value` dan `onChange`) sehingga dapat dipakai ulang di halaman pelajaran, halaman kuis bagian, maupun Mode Pratinjau.
2. **Komponen editor Admin (`resources/js/Components/Admin/QuestionEditor.jsx`)**: formulir terstruktur yang menyusun `question_data` dan `answer_key` sesuai jenis soal yang dipilih, mendukung 2 sampai 6 opsi pilihan ganda/rumpang, 2 sampai 12 balok kata untuk `word_order`, 2 sampai 8 pasangan matching, pratinjau langsung template `___`, serta pemilih `primary_lesson_id` ketika digunakan pada editor Kuis Bagian.

### Berkas yang Dibuat atau Diubah

- `resources/js/Components/Questions/MultipleChoice.jsx` (baru)
- `resources/js/Components/Questions/WordOrder.jsx` (baru)
- `resources/js/Components/Questions/MatchingPairs.jsx` (baru)
- `resources/js/Components/Questions/FillBlank.jsx` (baru)
- `resources/js/Components/Admin/QuestionEditor.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `resources/js/Components/Questions/MultipleChoice.jsx` dengan isi lengkap berikut.

```jsx
import React from 'react';
import { Check } from 'lucide-react';

export default function MultipleChoice({
    question,
    value = null,
    onChange,
    disabled = false,
}) {
    const selectedOption = value?.selected_option || '';
    const options = question.question_data?.options || [];

    return (
        <div className="space-y-3" role="radiogroup" aria-label={question.question_text}>
            {options.map((opt) => {
                const isSelected = selectedOption === opt.id;
                return (
                    <button
                        key={opt.id}
                        type="button"
                        role="radio"
                        aria-checked={isSelected}
                        disabled={disabled}
                        onClick={() => onChange({ selected_option: opt.id })}
                        className={`w-full min-h-12 px-4 py-3 rounded-[12px] border text-left flex items-center justify-between gap-3 transition-colors ${
                            isSelected
                                ? 'bg-surface-highlight border-2 border-brand text-ink font-semibold'
                                : 'bg-surface border-border-control text-ink hover:bg-surface-soft'
                        }`}
                    >
                        <div className="flex items-center gap-3">
                            <span
                                className={`w-8 h-8 rounded-[8px] flex items-center justify-center text-sm font-bold shrink-0 ${
                                    isSelected
                                        ? 'bg-brand text-white'
                                        : 'bg-surface-soft text-ink border border-border-subtle'
                                }`}
                            >
                                {opt.id}
                            </span>
                            <span className="text-[15px]">{opt.label}</span>
                        </div>
                        {isSelected && <Check className="w-5 h-5 text-brand shrink-0" aria-hidden="true" />}
                    </button>
                );
            })}
        </div>
    );
}
```

2. Buat berkas `resources/js/Components/Questions/MatchingPairs.jsx` dengan isi lengkap berikut.

```jsx
import React, { useState } from 'react';
import { Link2, RotateCcw } from 'lucide-react';

export default function MatchingPairs({
    question,
    value = null,
    onChange,
    disabled = false,
}) {
    const [selectedLeft, setSelectedLeft] = useState(null);
    const leftItems = question.question_data?.left_items || [];
    const rightItems = question.question_data?.right_items || [];
    const pairs = value?.pairs || {};

    const handleLeftClick = (leftId) => {
        if (disabled) return;
        setSelectedLeft(selectedLeft === leftId ? null : leftId);
    };

    const handleRightClick = (rightId) => {
        if (disabled || !selectedLeft) return;

        const nextPairs = { ...pairs };
        Object.keys(nextPairs).forEach((k) => {
            if (nextPairs[k] === rightId) {
                delete nextPairs[k];
            }
        });
        nextPairs[selectedLeft] = rightId;

        onChange({ pairs: nextPairs });
        setSelectedLeft(null);
    };

    const pairIndexForLeft = (leftId) => {
        const idx = leftItems.findIndex((i) => i.id === leftId);
        return pairs[leftId] ? idx + 1 : null;
    };

    const pairIndexForRight = (rightId) => {
        const matchedLeftId = Object.keys(pairs).find((k) => pairs[k] === rightId);
        if (!matchedLeftId) return null;
        const idx = leftItems.findIndex((i) => i.id === matchedLeftId);
        return idx >= 0 ? idx + 1 : null;
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-soft">
                <span>Pilih satu kata di kolom kiri, lalu ketuk pasangannya di kolom kanan.</span>
                {Object.keys(pairs).length > 0 && !disabled && (
                    <button
                        type="button"
                        onClick={() => {
                            setSelectedLeft(null);
                            onChange({ pairs: {} });
                        }}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[10px] border border-border-control bg-surface font-semibold text-ink"
                    >
                        <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Atur Ulang Pasangan</span>
                    </button>
                )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-2.5">
                    <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">Kata / Ungkapan</p>
                    {leftItems.map((item) => {
                        const isActive = selectedLeft === item.id;
                        const pairNum = pairIndexForLeft(item.id);

                        return (
                            <button
                                key={item.id}
                                type="button"
                                disabled={disabled}
                                onClick={() => handleLeftClick(item.id)}
                                className={`w-full min-h-12 px-4 py-2.5 rounded-[12px] border text-left flex items-center justify-between gap-2 ${
                                    isActive
                                        ? 'bg-accent text-ink border-2 border-accent-border font-bold'
                                        : pairNum
                                        ? 'bg-surface-highlight border-brand text-ink font-semibold'
                                        : 'bg-surface border-border-control text-ink hover:bg-surface-soft'
                                }`}
                            >
                                <span>{item.text}</span>
                                {pairNum && (
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-[8px] bg-brand text-white text-xs font-bold">
                                        <Link2 className="w-3 h-3" aria-hidden="true" />
                                        {pairNum}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                <div className="space-y-2.5">
                    <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">Pasangan Arti</p>
                    {rightItems.map((item) => {
                        const pairNum = pairIndexForRight(item.id);
                        return (
                            <button
                                key={item.id}
                                type="button"
                                disabled={disabled || !selectedLeft}
                                onClick={() => handleRightClick(item.id)}
                                className={`w-full min-h-12 px-4 py-2.5 rounded-[12px] border text-left flex items-center justify-between gap-2 ${
                                    pairNum
                                        ? 'bg-surface-highlight border-brand text-ink font-semibold'
                                        : selectedLeft
                                        ? 'bg-surface border-accent-border text-ink hover:bg-accent-tint'
                                        : 'bg-surface-soft border-border-subtle text-ink-soft'
                                }`}
                            >
                                <span>{item.text}</span>
                                {pairNum && (
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-[8px] bg-brand text-white text-xs font-bold">
                                        <Link2 className="w-3 h-3" aria-hidden="true" />
                                        {pairNum}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
```

3. Buat berkas `resources/js/Components/Questions/FillBlank.jsx` dengan isi lengkap berikut.

```jsx
import React from 'react';
import { Check } from 'lucide-react';

export default function FillBlank({
    question,
    value = null,
    onChange,
    disabled = false,
}) {
    const selectedChoiceId = value?.selected_choice || '';
    const template = question.question_data?.template || '___';
    const choices = question.question_data?.choices || [];
    const selectedLabel = choices.find((c) => c.id === selectedChoiceId)?.label;
    const parts = template.split('___');

    return (
        <div className="space-y-4">
            <div className="p-4 rounded-[16px] bg-surface-soft border border-border-subtle text-base sm:text-lg font-semibold text-ink leading-relaxed">
                {parts.map((part, idx) => (
                    <React.Fragment key={idx}>
                        <span>{part}</span>
                        {idx < parts.length - 1 && (
                            <span className="inline-flex items-center px-3 py-0.5 mx-1 rounded-[8px] border-2 border-dashed border-brand bg-surface text-brand font-bold min-w-[80px] justify-center">
                                {selectedLabel || '......'}
                            </span>
                        )}
                    </React.Fragment>
                ))}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3" role="radiogroup" aria-label={question.question_text}>
                {choices.map((ch) => {
                    const isSelected = selectedChoiceId === ch.id;
                    return (
                        <button
                            key={ch.id}
                            type="button"
                            role="radio"
                            aria-checked={isSelected}
                            disabled={disabled}
                            onClick={() => onChange({ selected_choice: ch.id })}
                            className={`min-h-12 px-4 py-2.5 rounded-[12px] border text-left flex items-center justify-between gap-2 ${
                                isSelected
                                    ? 'bg-surface-highlight border-2 border-brand text-ink font-semibold'
                                    : 'bg-surface border-border-control text-ink hover:bg-surface-soft'
                            }`}
                        >
                            <span>
                                <strong className="mr-2">{ch.id}.</strong>
                                {ch.label}
                            </span>
                            {isSelected && <Check className="w-4 h-4 text-brand shrink-0" aria-hidden="true" />}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
```

4. Buat berkas `resources/js/Components/Questions/WordOrder.jsx` dengan isi lengkap berikut.

```jsx
import React from 'react';
import { RotateCcw, X } from 'lucide-react';

export default function WordOrder({
    question,
    value = null,
    onChange,
    disabled = false,
}) {
    const words = question.question_data?.words || [];
    const orderedIds = Array.isArray(value?.ordered_words) ? value.ordered_words : [];
    const wordMap = Object.fromEntries(words.map((w) => [w.id, w]));

    const emitOrder = (nextOrder) => {
        onChange(nextOrder.length > 0 ? { ordered_words: nextOrder } : null);
    };

    const handleAddWord = (wordId) => {
        if (disabled || orderedIds.includes(wordId)) return;
        emitOrder([...orderedIds, wordId]);
    };

    const handleRemoveWord = (wordId) => {
        if (disabled) return;
        emitOrder(orderedIds.filter((id) => id !== wordId));
    };

    const handleReset = () => {
        if (disabled) return;
        onChange(null);
    };

    return (
        <div className="space-y-4">
            <div className="space-y-2">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                        Susunan Jawaban
                    </span>
                    {orderedIds.length > 0 && (
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={handleReset}
                            className="inline-flex items-center gap-1.5 min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink-soft hover:text-ink disabled:opacity-40"
                        >
                            <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Atur Ulang</span>
                        </button>
                    )}
                </div>

                <div
                    role="region"
                    aria-label="Area susunan jawaban"
                    className="min-h-[68px] p-3.5 rounded-[16px] border-2 border-dashed border-border-control bg-surface-soft flex flex-wrap items-center gap-2"
                >
                    {orderedIds.length === 0 ? (
                        <span className="text-sm text-ink-soft">
                            Pilih balok kata di bawah secara berurutan untuk menyusun jawaban.
                        </span>
                    ) : (
                        orderedIds.map((wordId, idx) => {
                            const word = wordMap[wordId];
                            if (!word) return null;
                            return (
                                <button
                                    key={wordId}
                                    type="button"
                                    disabled={disabled}
                                    onClick={() => handleRemoveWord(wordId)}
                                    aria-label={`Hapus kata ${word.text} dari posisi ${idx + 1}`}
                                    className="inline-flex items-center gap-2 min-h-11 px-3.5 py-2 rounded-[12px] border-2 border-brand bg-surface-highlight text-sm font-bold text-ink hover:bg-brand-tint disabled:opacity-60"
                                >
                                    <span className="w-5 h-5 rounded-full bg-brand text-white text-xs font-bold flex items-center justify-center shrink-0">
                                        {idx + 1}
                                    </span>
                                    <span>{word.text}</span>
                                    <X className="w-4 h-4 text-brand shrink-0" aria-hidden="true" />
                                </button>
                            );
                        })
                    )}
                </div>
            </div>

            <div className="space-y-2">
                <span className="block text-xs font-bold uppercase tracking-wider text-ink-soft">
                    Bank Balok Kata
                </span>
                <div className="flex flex-wrap gap-2.5" role="group" aria-label={question.question_text}>
                    {words.map((word) => {
                        const isUsed = orderedIds.includes(word.id);
                        return (
                            <button
                                key={word.id}
                                type="button"
                                disabled={disabled || isUsed}
                                aria-pressed={isUsed}
                                onClick={() => handleAddWord(word.id)}
                                className={`min-h-11 px-4 py-2 rounded-[12px] border text-sm font-bold transition-colors ${
                                    isUsed
                                        ? 'border-dashed border-border-control bg-surface-soft text-ink-soft opacity-45 cursor-not-allowed'
                                        : 'border-border-control border-b-[3px] bg-surface text-ink hover:bg-surface-highlight active:translate-y-0.5'
                                }`}
                            >
                                {word.text}
                            </button>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
```

5. Buat berkas `resources/js/Components/Admin/QuestionEditor.jsx` dengan isi lengkap berikut.

```jsx
import React, { useState } from 'react';
import { Plus, Trash2, AlertCircle, RotateCcw, X } from 'lucide-react';
import TactileButton from '../UI/TactileButton';

const QUESTION_TYPES = [
    { value: 'multiple_choice', label: 'Pilihan Ganda (Bahasa Pasan dan Indonesia)' },
    { value: 'word_order', label: 'Susun Kata' },
    { value: 'matching', label: 'Mencocokkan Pasangan' },
    { value: 'fill_blank', label: 'Melengkapi Ungkapan / Kalimat Rumpang' },
];

const OPTION_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

function nextNumericSuffix(items, prefix) {
    const maxNum = items.reduce((max, item) => {
        const match = String(item.id || '').match(new RegExp(`^${prefix}(\\d+)$`));
        const num = match ? Number(match[1]) : 0;
        return Math.max(max, num);
    }, 0);

    return maxNum + 1;
}

function buildInitialState(initialQuestion, unitLessons) {
    const qType = initialQuestion?.question_type || 'multiple_choice';
    const qData = initialQuestion?.question_data || {};
    const aKey = initialQuestion?.answer_key || {};

    return {
        primary_lesson_id: initialQuestion?.primary_lesson_id || unitLessons?.[0]?.id || '',
        question_type: qType,
        question_text: initialQuestion?.question_text || '',
        explanation: initialQuestion?.explanation || '',
        points: initialQuestion?.points ?? 10,
        options: qData.options || [
            { id: 'A', label: '' },
            { id: 'B', label: '' },
            { id: 'C', label: '' },
            { id: 'D', label: '' },
        ],
        correct_option: aKey.correct_option || 'A',
        words: qData.words || [
            { id: 'W1', text: '' },
            { id: 'W2', text: '' },
            { id: 'W3', text: '' },
        ],
        correct_order: aKey.correct_order || [],
        left_items: qData.left_items || [
            { id: 'L1', text: '' },
            { id: 'L2', text: '' },
            { id: 'L3', text: '' },
        ],
        right_items: qData.right_items || [
            { id: 'R1', text: '' },
            { id: 'R2', text: '' },
            { id: 'R3', text: '' },
        ],
        pairs: aKey.pairs || { L1: 'R1', L2: 'R2', L3: 'R3' },
        template: qData.template ?? (initialQuestion ? '___' : ''),
        choices: qData.choices || [
            { id: 'A', label: '' },
            { id: 'B', label: '' },
            { id: 'C', label: '' },
        ],
        correct_choice: aKey.correct_choice || 'A',
    };
}

function collectErrorMessages(errors) {
    if (!errors || typeof errors !== 'object') {
        return [];
    }

    return Object.entries(errors)
        .filter(([key, val]) => Boolean(val) && (
            key === 'question_type' ||
            key === 'question_text' ||
            key === 'points' ||
            key === 'primary_lesson_id' ||
            key.startsWith('question_data') ||
            key.startsWith('answer_key')
        ))
        .map(([, val]) => val);
}

export default function QuestionEditor({
    initialQuestion = null,
    unitLessons = null,
    disabled = false,
    processing = false,
    errors = {},
    onSubmit,
    onCancel = null,
    submitLabel = 'Simpan Soal',
}) {
    const [form, setForm] = useState(() => buildInitialState(initialQuestion, unitLessons));
    const errorMessages = collectErrorMessages(errors);

    const handleSubmit = (e) => {
        e.preventDefault();

        let question_data = {};
        let answer_key = {};

        if (form.question_type === 'multiple_choice') {
            question_data = { options: form.options };
            answer_key = { correct_option: form.correct_option };
        } else if (form.question_type === 'word_order') {
            question_data = { words: form.words };
            answer_key = { correct_order: form.correct_order };
        } else if (form.question_type === 'matching') {
            question_data = {
                left_items: form.left_items,
                right_items: form.right_items,
            };
            answer_key = { pairs: form.pairs };
        } else {
            question_data = {
                template: form.template,
                choices: form.choices,
            };
            answer_key = { correct_choice: form.correct_choice };
        }

        const payload = {
            question_type: form.question_type,
            question_text: form.question_text,
            question_data,
            answer_key,
            explanation: form.explanation,
            points: Number(form.points),
        };

        if (unitLessons) {
            payload.primary_lesson_id = form.primary_lesson_id;
        }

        onSubmit(payload);
    };

    const addOptionItem = (listKey, correctKey) => {
        const current = form[listKey];
        if (current.length >= 6) return;
        const nextLetter = OPTION_LETTERS[current.length];
        setForm({
            ...form,
            [listKey]: [...current, { id: nextLetter, label: '' }],
        });
    };

    const removeOptionItem = (listKey, correctKey, index) => {
        const current = form[listKey];
        if (current.length <= 2) return;
        const removedId = current[index].id;
        const reindexed = current
            .filter((_, i) => i !== index)
            .map((item, idx) => ({ ...item, id: OPTION_LETTERS[idx] }));

        let nextCorrect = form[correctKey];
        if (nextCorrect === removedId || !reindexed.some((item) => item.id === nextCorrect)) {
            nextCorrect = reindexed[0].id;
        } else {
            const oldIndex = current.findIndex((item) => item.id === nextCorrect);
            const mappedIndex = oldIndex > index ? oldIndex - 1 : oldIndex;
            nextCorrect = reindexed[mappedIndex]?.id || reindexed[0].id;
        }

        setForm({
            ...form,
            [listKey]: reindexed,
            [correctKey]: nextCorrect,
        });
    };

    const addMatchingPair = () => {
        if (form.left_items.length >= 8) return;
        const nextLeftNum = nextNumericSuffix(form.left_items, 'L');
        const nextRightNum = nextNumericSuffix(form.right_items, 'R');
        const leftId = `L${nextLeftNum}`;
        const rightId = `R${nextRightNum}`;
        setForm({
            ...form,
            left_items: [...form.left_items, { id: leftId, text: '' }],
            right_items: [...form.right_items, { id: rightId, text: '' }],
            pairs: { ...form.pairs, [leftId]: rightId },
        });
    };

    const removeMatchingPair = (index) => {
        if (form.left_items.length <= 2) return;
        const removedLeftId = form.left_items[index].id;
        const removedRightId = form.right_items[index]?.id;
        const nextLeft = form.left_items.filter((_, i) => i !== index);
        const nextRight = form.right_items.filter((_, i) => i !== index);

        const nextPairs = { ...form.pairs };
        delete nextPairs[removedLeftId];

        const validRightIds = new Set(nextRight.map((r) => r.id));
        const usedRightIds = new Set(
            Object.values(nextPairs).filter((rId) => rId !== removedRightId && validRightIds.has(rId))
        );

        nextLeft.forEach((leftItem) => {
            const currentRight = nextPairs[leftItem.id];
            if (!currentRight || currentRight === removedRightId || !validRightIds.has(currentRight)) {
                const fallbackRight = nextRight.find((r) => !usedRightIds.has(r.id))?.id || nextRight[0]?.id;
                if (fallbackRight) {
                    nextPairs[leftItem.id] = fallbackRight;
                    usedRightIds.add(fallbackRight);
                }
            }
        });

        setForm({
            ...form,
            left_items: nextLeft,
            right_items: nextRight,
            pairs: nextPairs,
        });
    };

    const addWordBlock = () => {
        if (form.words.length >= 12) return;
        const nextWordId = `W${nextNumericSuffix(form.words, 'W')}`;
        setForm({
            ...form,
            words: [...form.words, { id: nextWordId, text: '' }],
        });
    };

    const removeWordBlock = (index) => {
        if (form.words.length <= 2) return;
        const removedId = form.words[index].id;
        setForm({
            ...form,
            words: form.words.filter((_, i) => i !== index),
            correct_order: form.correct_order.filter((id) => id !== removedId),
        });
    };

    const wordMap = Object.fromEntries(form.words.map((w) => [w.id, w]));

    const templateParts = (form.template || '').split('___');

    return (
        <form onSubmit={handleSubmit} className="space-y-4 bg-surface-soft border border-border-subtle rounded-[16px] p-4 sm:p-5">
            {errorMessages.length > 0 && (
                <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand space-y-1">
                    {errorMessages.map((msg, idx) => (
                        <div key={idx} className="flex items-start gap-2">
                            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>{msg}</span>
                        </div>
                    ))}
                </div>
            )}

            {unitLessons && (
                <div>
                    <label htmlFor="primary_lesson_id" className="block text-sm font-semibold text-ink mb-1">
                        Pelajaran Sumber Utama (untuk Rekomendasi Remedial)
                    </label>
                    <select
                        id="primary_lesson_id"
                        value={form.primary_lesson_id}
                        disabled={disabled}
                        onChange={(e) => setForm({ ...form, primary_lesson_id: e.target.value })}
                        className="w-full h-12 px-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                        required
                    >
                        {unitLessons.map((lesson) => (
                            <option key={lesson.id} value={lesson.id}>
                                Pelajaran {lesson.order_number}: {lesson.title}
                            </option>
                        ))}
                    </select>
                </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div className="sm:col-span-2">
                    <label htmlFor="question_type" className="block text-sm font-semibold text-ink mb-1">
                        Jenis Soal
                    </label>
                    <select
                        id="question_type"
                        value={form.question_type}
                        disabled={disabled}
                        onChange={(e) => setForm({ ...form, question_type: e.target.value })}
                        className="w-full h-12 px-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                    >
                        {QUESTION_TYPES.map((t) => (
                            <option key={t.value} value={t.value}>
                                {t.label}
                            </option>
                        ))}
                    </select>
                </div>
                <div>
                    <label htmlFor="points" className="block text-sm font-semibold text-ink mb-1">
                        Bobot Poin
                    </label>
                    <input
                        id="points"
                        type="number"
                        min={1}
                        max={100}
                        value={form.points}
                        disabled={disabled}
                        onChange={(e) => setForm({ ...form, points: e.target.value })}
                        className="w-full h-12 px-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                        required
                    />
                </div>
            </div>

            <div>
                <label htmlFor="question_text" className="block text-sm font-semibold text-ink mb-1">
                    Teks Pertanyaan
                </label>
                <textarea
                    id="question_text"
                    rows={2}
                    value={form.question_text}
                    disabled={disabled}
                    onChange={(e) => setForm({ ...form, question_text: e.target.value })}
                    placeholder="Tulis pertanyaan dengan jelas"
                    className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                    required
                />
            </div>

            {form.question_type === 'multiple_choice' && (
                <div className="space-y-2.5">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-semibold text-ink">Opsi Jawaban & Kunci Benar (2 sampai 6 opsi)</p>
                        <button
                            type="button"
                            disabled={disabled || form.options.length >= 6}
                            onClick={() => addOptionItem('options', 'correct_option')}
                            className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                        >
                            <Plus className="w-4 h-4" aria-hidden="true" />
                            Tambah Opsi
                        </button>
                    </div>
                    {form.options.map((opt, idx) => (
                        <div key={opt.id} className="flex items-center gap-2">
                            <input
                                type="radio"
                                name="correct_option"
                                id={`opt_${opt.id}`}
                                checked={form.correct_option === opt.id}
                                disabled={disabled}
                                onChange={() => setForm({ ...form, correct_option: opt.id })}
                                className="w-4 h-4 accent-success shrink-0"
                                aria-label={`Jadikan opsi ${opt.id} sebagai kunci benar`}
                            />
                            <span className="w-7 text-sm font-bold text-ink">{opt.id}.</span>
                            <input
                                type="text"
                                value={opt.label}
                                disabled={disabled}
                                onChange={(e) => {
                                    const next = [...form.options];
                                    next[idx] = { ...opt, label: e.target.value };
                                    setForm({ ...form, options: next });
                                }}
                                placeholder={`Teks opsi ${opt.id}`}
                                className="flex-1 h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                                required
                            />
                            <button
                                type="button"
                                disabled={disabled || form.options.length <= 2}
                                onClick={() => removeOptionItem('options', 'correct_option', idx)}
                                aria-label={`Hapus opsi ${opt.id}`}
                                className="inline-flex items-center justify-center min-w-11 min-h-11 text-brand disabled:opacity-40"
                            >
                                <Trash2 className="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    ))}
                </div>
            )}

            {form.question_type === 'word_order' && (
                <div className="space-y-4">
                    <div className="space-y-2.5">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-semibold text-ink">
                                Daftar Balok Kata (2 sampai 12 kata, boleh termasuk kata pengecoh)
                            </p>
                            <button
                                type="button"
                                disabled={disabled || form.words.length >= 12}
                                onClick={addWordBlock}
                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                            >
                                <Plus className="w-4 h-4" aria-hidden="true" />
                                Tambah Balok Kata
                            </button>
                        </div>

                        {form.words.map((word, idx) => (
                            <div key={word.id} className="flex items-center gap-2">
                                <span className="px-2.5 py-1 rounded-[8px] bg-surface border border-border-subtle text-xs font-bold text-ink shrink-0">
                                    {word.id}
                                </span>
                                <input
                                    type="text"
                                    value={word.text}
                                    disabled={disabled}
                                    onChange={(e) => {
                                        const next = [...form.words];
                                        next[idx] = { ...word, text: e.target.value };
                                        setForm({ ...form, words: next });
                                    }}
                                    placeholder={`Kata / potongan ungkapan (${word.id})`}
                                    className="flex-1 h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                                    required
                                />
                                <button
                                    type="button"
                                    disabled={disabled || form.words.length <= 2}
                                    onClick={() => removeWordBlock(idx)}
                                    aria-label={`Hapus balok kata ${word.id}`}
                                    className="inline-flex items-center justify-center min-w-11 min-h-11 text-brand disabled:opacity-40"
                                >
                                    <Trash2 className="w-4 h-4" aria-hidden="true" />
                                </button>
                            </div>
                        ))}
                    </div>

                    <div className="space-y-2.5 p-3.5 rounded-[12px] bg-surface border border-border-subtle">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-semibold text-ink">
                                Kunci Urutan Benar (klik balok di bawah sesuai urutan)
                            </p>
                            {form.correct_order.length > 0 && (
                                <button
                                    type="button"
                                    disabled={disabled}
                                    onClick={() => setForm({ ...form, correct_order: [] })}
                                    className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[10px] border border-border-control bg-surface-soft text-xs font-bold text-ink-soft hover:text-ink"
                                >
                                    <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                                    Atur Ulang Urutan
                                </button>
                            )}
                        </div>

                        <div className="min-h-[54px] p-2.5 rounded-[10px] border border-dashed border-border-control bg-surface-soft flex flex-wrap items-center gap-2">
                            {form.correct_order.length === 0 ? (
                                <span className="text-xs text-ink-soft">
                                    Belum ada urutan terpilih. Pilih minimal 2 balok kata.
                                </span>
                            ) : (
                                form.correct_order.map((wordId, idx) => {
                                    const item = wordMap[wordId];
                                    return (
                                        <button
                                            key={wordId}
                                            type="button"
                                            disabled={disabled}
                                            onClick={() =>
                                                setForm({
                                                    ...form,
                                                    correct_order: form.correct_order.filter((id) => id !== wordId),
                                                })
                                            }
                                            className="inline-flex items-center gap-1.5 min-h-11 px-3 py-1.5 rounded-[10px] bg-success-tint border border-success text-xs font-bold text-ink"
                                        >
                                            <span>{idx + 1}.</span>
                                            <span>{item?.text || wordId}</span>
                                            <X className="w-3.5 h-3.5 text-success" aria-hidden="true" />
                                        </button>
                                    );
                                })
                            )}
                        </div>

                        <div className="flex flex-wrap gap-2">
                            {form.words.map((word) => {
                                const isPicked = form.correct_order.includes(word.id);
                                return (
                                    <button
                                        key={word.id}
                                        type="button"
                                        disabled={disabled || isPicked}
                                        onClick={() =>
                                            setForm({
                                                ...form,
                                                correct_order: [...form.correct_order, word.id],
                                            })
                                        }
                                        className={`min-h-11 px-3 py-1.5 rounded-[10px] border text-xs font-bold ${
                                            isPicked
                                                ? 'border-dashed border-border-control bg-surface-soft text-ink-soft opacity-45'
                                                : 'border-border-control bg-surface text-ink hover:bg-surface-highlight'
                                        }`}
                                    >
                                        {word.id}: {word.text || '(kosong)'}
                                    </button>
                                );
                            })}
                        </div>

                        {form.correct_order.length < 2 ? (
                            <p className="text-xs font-semibold text-brand">
                                Pilih minimal 2 balok kata untuk menentukan kunci urutan yang benar.
                            </p>
                        ) : (
                            <p className="text-xs text-ink-soft">
                                Pratinjau kunci:{' '}
                                <strong className="text-ink">
                                    {form.correct_order.map((id) => wordMap[id]?.text || id).join(' ')}
                                </strong>
                            </p>
                        )}
                    </div>
                </div>
            )}

            {form.question_type === 'matching' && (
                <div className="space-y-3">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-semibold text-ink">Pasangan Kiri, Kanan, & Kunci (2 sampai 8 pasangan)</p>
                        <button
                            type="button"
                            disabled={disabled || form.left_items.length >= 8}
                            onClick={addMatchingPair}
                            className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                        >
                            <Plus className="w-4 h-4" aria-hidden="true" />
                            Tambah Pasangan
                        </button>
                    </div>
                    {form.left_items.map((left, idx) => {
                        const rightItem = form.right_items[idx] || { id: `R${idx + 1}`, text: '' };
                        return (
                            <div key={left.id} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-surface p-2.5 rounded-[12px] border border-border-subtle">
                                <div className="sm:col-span-4 flex items-center gap-1.5">
                                    <span className="px-2 py-1 rounded-[8px] bg-surface-soft border border-border-subtle text-xs font-bold text-ink shrink-0">
                                        {left.id}
                                    </span>
                                    <input
                                        type="text"
                                        value={left.text}
                                        disabled={disabled}
                                        onChange={(e) => {
                                            const next = [...form.left_items];
                                            next[idx] = { ...left, text: e.target.value };
                                            setForm({ ...form, left_items: next });
                                        }}
                                        placeholder={`Kata kiri (${left.id})`}
                                        className="w-full h-11 px-3 rounded-[10px] border border-border-control text-sm"
                                        required
                                    />
                                </div>
                                <div className="sm:col-span-4 flex items-center gap-1.5">
                                    <span className="px-2 py-1 rounded-[8px] bg-surface-soft border border-border-subtle text-xs font-bold text-ink shrink-0">
                                        {rightItem.id}
                                    </span>
                                    <input
                                        type="text"
                                        value={rightItem.text}
                                        disabled={disabled}
                                        onChange={(e) => {
                                            const next = [...form.right_items];
                                            next[idx] = { id: rightItem.id, text: e.target.value };
                                            setForm({ ...form, right_items: next });
                                        }}
                                        placeholder={`Arti kanan (${rightItem.id})`}
                                        className="w-full h-11 px-3 rounded-[10px] border border-border-control text-sm"
                                        required
                                    />
                                </div>
                                <select
                                    value={form.pairs[left.id] || ''}
                                    disabled={disabled}
                                    onChange={(e) => setForm({ ...form, pairs: { ...form.pairs, [left.id]: e.target.value } })}
                                    aria-label={`Pasangan benar untuk ${left.id}`}
                                    className="sm:col-span-3 h-11 px-2 rounded-[10px] border border-border-control text-sm bg-success-tint text-ink font-semibold"
                                >
                                    {form.right_items.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            Kunci: {r.id}{r.text ? ` (${r.text})` : ''}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="button"
                                    disabled={disabled || form.left_items.length <= 2}
                                    onClick={() => removeMatchingPair(idx)}
                                    aria-label={`Hapus pasangan ${left.id}`}
                                    className="sm:col-span-1 inline-flex items-center justify-center min-h-11 text-brand disabled:opacity-40"
                                >
                                    <Trash2 className="w-4 h-4" aria-hidden="true" />
                                </button>
                            </div>
                        );
                    })}
                </div>
            )}

            {form.question_type === 'fill_blank' && (
                <div className="space-y-3">
                    <div>
                        <label htmlFor="template_text" className="block text-sm font-semibold text-ink mb-1">
                            Kalimat Rumpang (wajib menyertakan <code className="px-1 rounded bg-surface">___</code> untuk bagian kosong)
                        </label>
                        <input
                            id="template_text"
                            type="text"
                            value={form.template}
                            disabled={disabled}
                            placeholder="Contoh: ___ kabar?"
                            onChange={(e) => setForm({ ...form, template: e.target.value })}
                            className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                            required
                        />
                        {form.template && !form.template.includes('___') ? (
                            <p className="mt-1 text-xs font-semibold text-brand">
                                Tambahkan tanda tiga garis bawah (___) di posisi kata yang harus dilengkapi Pelajar.
                            </p>
                        ) : form.template.includes('___') ? (
                            <div className="mt-2 px-3 py-2 rounded-[10px] bg-surface border border-border-subtle text-xs text-ink">
                                <span className="font-semibold text-ink-soft mr-1.5">Pratinjau:</span>
                                {templateParts.map((part, idx) => (
                                    <React.Fragment key={idx}>
                                        <span>{part}</span>
                                        {idx < templateParts.length - 1 && (
                                            <span className="inline-block px-2 py-0.5 mx-1 rounded border border-dashed border-brand text-brand font-bold">
                                                ......
                                            </span>
                                        )}
                                    </React.Fragment>
                                ))}
                            </div>
                        ) : null}
                    </div>

                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-semibold text-ink">Pilihan Pengisi & Kunci Benar (2 sampai 6 pilihan)</p>
                        <button
                            type="button"
                            disabled={disabled || form.choices.length >= 6}
                            onClick={() => addOptionItem('choices', 'correct_choice')}
                            className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                        >
                            <Plus className="w-4 h-4" aria-hidden="true" />
                            Tambah Pilihan
                        </button>
                    </div>
                    {form.choices.map((ch, idx) => (
                        <div key={ch.id} className="flex items-center gap-2">
                            <input
                                type="radio"
                                name="correct_choice"
                                checked={form.correct_choice === ch.id}
                                disabled={disabled}
                                onChange={() => setForm({ ...form, correct_choice: ch.id })}
                                className="w-4 h-4 accent-success shrink-0"
                                aria-label={`Jadikan pilihan ${ch.id} sebagai kunci benar`}
                            />
                            <span className="w-7 text-sm font-bold text-ink">{ch.id}.</span>
                            <input
                                type="text"
                                value={ch.label}
                                disabled={disabled}
                                onChange={(e) => {
                                    const next = [...form.choices];
                                    next[idx] = { ...ch, label: e.target.value };
                                    setForm({ ...form, choices: next });
                                }}
                                placeholder={`Pilihan ${ch.id}`}
                                className="flex-1 h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                required
                            />
                            <button
                                type="button"
                                disabled={disabled || form.choices.length <= 2}
                                onClick={() => removeOptionItem('choices', 'correct_choice', idx)}
                                aria-label={`Hapus pilihan ${ch.id}`}
                                className="inline-flex items-center justify-center min-w-11 min-h-11 text-brand disabled:opacity-40"
                            >
                                <Trash2 className="w-4 h-4" aria-hidden="true" />
                            </button>
                        </div>
                    ))}
                </div>
            )}

            <div>
                <label htmlFor="explanation" className="block text-sm font-semibold text-ink mb-1">
                    Pembahasan Jawaban (opsional)
                </label>
                <textarea
                    id="explanation"
                    rows={2}
                    value={form.explanation}
                    disabled={disabled}
                    onChange={(e) => setForm({ ...form, explanation: e.target.value })}
                    placeholder="Ditampilkan setelah Pelajar menyelesaikan soal"
                    className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm text-ink"
                />
            </div>

            <div className="flex flex-wrap gap-2 justify-end">
                {onCancel && (
                    <TactileButton variant="neutral" onClick={onCancel}>
                        Batal
                    </TactileButton>
                )}
                <TactileButton type="submit" variant="brand" disabled={disabled || processing}>
                    {processing ? 'Menyimpan...' : submitLabel}
                </TactileButton>
            </div>
        </form>
    );
}
```

### Bedah Kode Penting

- **Aksesibilitas dan target sentuh**: `MultipleChoice.jsx`, `WordOrder.jsx`, `MatchingPairs.jsx`, dan `FillBlank.jsx` memakai tinggi minimum `min-h-11`/`min-h-12` (minimal 44px–48px), atribut `role="radiogroup"`, `role="radio"`, dan `aria-checked`, serta indikator ikon (`Check`, `X`, angka urutan, atau badge nomor `Link2`) sehingga status pilihan tidak hanya mengandalkan warna.
- **Kontras warna pada token aksen**: pada `MatchingPairs.jsx`, item kiri yang sedang aktif dipilih memakai `bg-accent text-ink` sesuai aturan desain bahwa teks di atas `--color-accent` wajib memakai `--color-ink`. Selain itu, memilih item kanan baru akan menimpa pasangan lama jika `rightId` tersebut sudah terpasang pada item kiri lain agar pemetaan selalu 1-lawan-1.
- **Integritas ID dan kunci saat mengedit di `QuestionEditor.jsx`**:
  - Fungsi `removeOptionItem()` mengindeks ulang huruf `A` sampai `F` serta menyesuaikan `correct_option` atau `correct_choice` agar tidak menunjuk ke ID yang terhapus.
  - Fungsi `nextNumericSuffix()` mencari akhiran angka terbesar agar penambahan pasangan matching baru (`L4`, `R4`, dan seterusnya) tidak bentrok dengan ID yang tersisa setelah penghapusan.
  - Fungsi `removeMatchingPair()` memastikan setiap `left_items` yang tersisa tetap terpetakan ke `right_items` yang valid dengan fallback otomatis.

### Checkpoint Verifikasi

Jalankan seluruh bagian test dan build aset frontend untuk memastikan semua service lolos uji dan seluruh komponen React terkompilasi tanpa error:

```bash
php artisan test --testsuite=Unit
npm run build
```

---

Sebelumnya [Modul 03](./03-autentikasi-middleware-dan-rbac.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | Selanjutnya [Modul 05](./05-alur-belajar-pelajaran-learner.md)

