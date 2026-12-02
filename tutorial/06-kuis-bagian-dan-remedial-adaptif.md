[Sebelumnya: Modul 05](./05-alur-belajar-pelajaran-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 07](./07-profil-gamifikasi-dan-kamus-learner.md)

# Modul 06: Kuis Bagian dan Remedial Adaptif

Pada modul ini, kita membangun alur evaluasi akhir setiap bagian belajar berupa **Kuis Bagian** beserta mekanisme **Remedial Adaptif** saat pelajar belum mencapai ambang kelulusan (`75`). Anda akan menyusun `RecommendationService` untuk memilih maksimal 3 pelajaran remedial berdasarkan kesalahan terbanyak, memperluas `AccessControlService` untuk gerbang kuis dan pemblokiran remedial, membuat `QuizService` (v1, sebelum integrasi XP dan lencana pada Modul 07), mengintegrasikan mode remedial ke `LearningService`, `LessonController`, dan `LearningPath`, membangun `QuizController` beserta antarmuka fokus `QuizPlayer.jsx` tanpa membocorkan kunci jawaban ke browser, lalu mendaftarkan rute kuis dan memverifikasi seluruh siklusnya lewat `QuizAndRemedialTest`.

---

## Task 6.1: Membangun `RecommendationService` (Algoritma Remedial Maksimal 3 Pelajaran) beserta Unit Test

### Tujuan dan Konsep

Saat Pelajar gagal pada Kuis Bagian (nilai di bawah `75`), sistem tidak sekadar menyuruhnya mengulang kuis secara acak. `RecommendationService` menganalisis seluruh jawaban salah pada `QuizAttempt`, mengelompokkannya berdasarkan `primary_lesson_id` tiap soal kuis, lalu menghasilkan maksimal 3 rekomendasi pelajaran remedial (`RemedialAssignment`) dengan urutan prioritas:

1. Jumlah kesalahan terbanyak (`error_count DESC`).
2. Jika jumlah kesalahan sama, pelajaran dengan nomor urut lebih awal didahulukan (`order_number ASC`).
3. Dibatasi maksimal 3 pelajaran per percobaan kuis gagal.

### Berkas yang Dibuat atau Diubah

- `app/Services/RecommendationService.php` `[BARU]`
- `tests/Unit/RecommendationServiceTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/RecommendationService.php` dengan isi lengkap berikut:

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

**Penjelasan Kode — `app/Services/RecommendationService.php`**
- **Fungsi & Tujuan:** Mengimplementasikan algoritma rekomendasi remedial adaptif ketika Pelajar gagal pada Kuis Bagian (`score < 75`), dengan memilih maksimal 3 pelajaran sumber kesalahan terbanyak untuk dipelajari ulang sebelum kuis boleh diulang.
- **Penjelasan Kode:**
  - `generateFromFailedQuiz(QuizAttempt $quizAttempt): Collection`:
    1. Mengambil seluruh `QuizResponse` yang salah (`is_correct = false`) pada percobaan kuis terkait. Jika kosong, langsung mengembalikan `collect()`.
    2. Mengelompokkan jawaban salah berdasarkan `primary_lesson_id` soal menggunakan `groupBy(...)`, lalu memetakan tiap kelompok ke `lesson_id`, `lesson_order` (fallback `999`), `content_version` (fallback `1`), dan `error_count` (`$items->count()`).
    3. Mengurutkan hasil secara deterministik di `sort()` memakai operator spaceship (`<=>`) dua tingkat: pertama `error_count DESC` (`$b['error_count'] <=> $a['error_count']`), lalu *tie-breaker* `lesson_order ASC` (`$a['lesson_order'] <=> $b['lesson_order']`).
    4. Memotong daftar menjadi maksimal 3 pelajaran lewat `->take(3)->values()`.
    5. Menyimpan setiap item sebagai baris `RemedialAssignment` dengan `priority_order` (`$index + 1`, bernilai `1..3`), *snapshot* `content_version`, dan status awal `RemedialStatus::Pending`.
- **Breakdown Query & Transaksi:**
  - `$quizAttempt->responses()->with('question.primaryLesson:id,order_number,content_version,title')->where('is_correct', false)->get()`: Melakukan *eager-loading* bersarang dengan proyeksi kolom eksplisit pada `primaryLesson` untuk mencegah N+1 query sekaligus menghemat memori saat pengelompokan kesalahan.
  - `DB::transaction(...)` membungkus loop `RemedialAssignment::create([...])`: Menjamin seluruh 1–3 baris tugas remedial untuk satu percobaan kuis gagal tersimpan secara atomik (tidak pernah tersimpan sebagian bila terjadi kegagalan di tengah iterasi).

2. Buat unit test pada `tests/Unit/RecommendationServiceTest.php` dengan isi lengkap berikut:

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

**Penjelasan Kode — `tests/Unit/RecommendationServiceTest.php`**
- **Fungsi & Tujuan:** Memverifikasi secara presisi tiga aturan domain algoritma remedial: pengelompokan kesalahan per `primary_lesson_id`, *tie-breaker* `order_number ASC`, dan pembatasan maksimal 3 pelajaran rekomendasi.
- **Penjelasan Kode:**
  - Menyiapkan 1 Pelajar, Bagian 1 beserta 5 pelajarannya (`keyBy('order_number')`), kuis Bagian 1, dan 1 `QuizAttempt` berstatus `AttemptStatus::Failed` (skor `40`).
  - Menyusun distribusi kesalahan terkontrol `$errorDistribution = [1 => 1, 2 => 2, 4 => 2, 5 => 3]`:
    - Pelajaran 5 (`3` salah) wajib menjadi prioritas `#1` (`$recommendations[0]`).
    - Pelajaran 2 dan Pelajaran 4 (sama-sama `2` salah) diselesaikan dengan *tie-breaker* `order_number ASC`, menempatkan Pelajaran 2 di `#2` dan Pelajaran 4 di `#3`.
    - Pelajaran 1 (`1` salah) terpotong oleh batas maksimal 3 rekomendasi (`toHaveCount(3)`).
- **Breakdown Query & Transaksi:**
  - `Unit::where('order_number', 1)->firstOrFail()`, `Lesson::where('unit_id', $unit->id)->orderBy('order_number')->get()->keyBy('order_number')`, dan `UnitQuiz::where('unit_id', $unit->id)->firstOrFail()`: Mengambil data kurikulum hasil `InitialCurriculumSeeder`.
  - Loop `QuizQuestion::create(...)` dan `QuizResponse::create(...)` dengan `is_correct => false`: Menyisipkan 8 soal kuis beserta 8 jawaban salah ke database uji sehingga `RecommendationService::generateFromFailedQuiz($attempt)` mengeksekusi query relasi dan transaksi `INSERT` ke `remedial_assignments` secara nyata.

### Checkpoint Verifikasi

Pastikan sintaks `RecommendationService.php` bersih dan unit test lulus:

```powershell
php -l app/Services/RecommendationService.php
php artisan test --filter=RecommendationServiceTest
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.1**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks PHP pada `RecommendationService` dan seluruh skenario algoritma remedial lulus di unit test Pest.
- **Penjelasan Kode:** `php -l` memeriksa validitas parser PHP sebelum eksekusi, sedangkan `php artisan test --filter=RecommendationServiceTest` menjalankan kasus uji di `tests/Unit/RecommendationServiceTest.php` di atas database memori SQLite.

---

## Task 6.2: Memperluas `AccessControlService` dan Membangun `QuizService` (v1)

### Tujuan dan Konsep

Kuis Bagian merupakan gerbang evaluasi sebelum pelajar dapat melanjutkan ke bagian berikutnya. Karena Kuis Bagian menentukan perubahan status kelulusan, pembukaan `unit_unlocks`, serta pembuatan daftar remedial di `remedial_assignments`, seluruh aturan akses dan transaksinya dipusatkan di lapisan service:

1. **Perluasan `AccessControlService`:** Menambahkan `activeRemedialsForUnit()` (mengambil daftar tugas remedial dari percobaan kuis selesai terbaru apabila percobaan terakhir berstatus `failed`) dan `canStartUnitQuiz()` (memastikan kuis berstatus `published`, bagian sudah terbuka, seluruh 5 pelajaran bagian berstatus `published` dan telah diselesaikan, serta tidak ada tugas remedial terbaru yang masih belum `completed`).
2. **`QuizService` v1:** Mengelola `startOrResumeAttempt()` dan penilaian atomik `submitAttempt()` di dalam `DB::transaction()`. Saat lulus (`>= passing_score`, default `75`), sistem membuka unit dengan `order_number` berikutnya ke `unit_unlocks` memakai `UnitUnlock::firstOrCreate()`. Saat gagal (`< passing_score`), `QuizService` memanggil `RecommendationService::generateFromFailedQuiz()` untuk membuat maksimal 3 tugas remedial. Pada versi v1 ini, `$xpAwarded` masih bernilai `0` dan `$newBadges` berupa array kosong `[]`; integrasi `+25 XP` dan evaluasi lencana via `GamificationService` ditambahkan pada Modul 07.

### Berkas yang Dibuat atau Diubah

- `app/Services/AccessControlService.php` `[UBAH]`
- `app/Services/QuizService.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buka `app/Services/AccessControlService.php` (yang sudah dibuat pada Modul 04), lalu tambahkan impor Enum dan Model terkait kuis serta remedial di bagian atas berkas:

```php
<?php

namespace App\Services;

// + TAMBAHKAN import enum status kuis dan remedial
use App\Enums\AttemptStatus;
use App\Enums\ContentStatus;
// + TAMBAHKAN import enum RemedialStatus
use App\Enums\RemedialStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Profile;
// + TAMBAHKAN import model QuizAttempt dan RemedialAssignment
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\UnitUnlock;
```

**Penjelasan Kode — `app/Services/AccessControlService.php` (Impor Status & Model Kuis/Remedial)**
- **Fungsi & Tujuan:** Mengimpor Enum `AttemptStatus` dan `RemedialStatus` serta model `QuizAttempt` dan `RemedialAssignment` agar `AccessControlService` dapat memeriksa riwayat percobaan kuis dan status tugas remedial.
- **Penjelasan Kode:** Penambahan `use` diletakkan berurutan secara alfabetis di bagian header namespace tanpa mengubah impor yang sudah digunakan oleh `isUnitUnlocked()`, `isLessonCompleted()`, dan `isLessonUnlocked()` dari Modul 04.

2. Masih di `app/Services/AccessControlService.php`, tambahkan method `activeRemedialsForUnit()` dan `canStartUnitQuiz()` tepat setelah akhir `isLessonUnlocked()`:

```php
        if (! $previousLesson) {
            return true;
        }

        return $this->isLessonCompleted($profile, $previousLesson);
    }

    // + TAMBAHKAN method activeRemedialsForUnit() dan canStartUnitQuiz()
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

**Penjelasan Kode — `app/Services/AccessControlService.php` (`activeRemedialsForUnit` & `canStartUnitQuiz`)**
- **Fungsi & Tujuan:** Menyediakan satu sumber kebenaran otorisasi domain untuk menentukan daftar remedial aktif pada suatu bagian dan memvalidasi apakah Pelajar boleh memulai atau mengulang Kuis Bagian.
- **Penjelasan Kode:**
  - `activeRemedialsForUnit(Profile $profile, Unit $unit)`:
    - Memeriksa apakah bagian memiliki `$unit->quiz`. Jika belum ada, mengembalikan koleksi kosong.
    - Mengambil percobaan kuis selesai (`Passed` atau `Failed`) dengan `attempt_number` paling tinggi. Jika belum pernah selesai atau percobaan terakhir sudah `Passed`, tidak ada remedial aktif (`collect()`).
    - Jika percobaan terakhir `Failed`, mengembalikan daftar `RemedialAssignment` terkait terurut menurut `priority_order` (`1..3`).
  - `canStartUnitQuiz(Profile $profile, Unit $unit): array`:
    - Mengecek berurutan: (1) kuis ada dan berstatus `ContentStatus::Published`, (2) bagian sudah terbuka via `isUnitUnlocked()`, (3) bagian memiliki minimal 5 pelajaran, (4) seluruh pelajaran berstatus `Published` dan telah selesai pada `content_version` aktif via `isLessonCompleted()`, serta (5) tidak ada remedial aktif yang berstatus selain `RemedialStatus::Completed`.
    - Mengembalikan array terstruktur `['allowed' => bool, 'reason' => ?string]` agar bisa dipakai ulang oleh `QuizService`, `QuizController`, dan `LearningPathController`.
- **Breakdown Query & Transaksi:**
  - `QuizAttempt::where('user_id', $profile->id)->where('quiz_id', $quiz->id)->whereIn('status', [AttemptStatus::Passed, AttemptStatus::Failed])->orderByDesc('attempt_number')->first()`: Mengabaikan percobaan `InProgress` yang belum diselesaikan agar penentuan status remedial hanya bergantung pada hasil evaluasi terakhir.
  - `RemedialAssignment::with('lesson:id,title,order_number,unit_id')->where('user_id', $profile->id)->where('quiz_attempt_id', $latestAttempt->id)->orderBy('priority_order')->get()`: Melakukan proyeksi kolom minimal pada relasi `lesson` untuk menghindari N+1 query saat merender kartu remedial.
  - `$unit->lessons()->orderBy('order_number')->get()` dan `isLessonCompleted(...)`: Memverifikasi kelengkapan 5 pelajaran bagian terhadap status terbit dan versi konten terkini.

3. Buat berkas `app/Services/QuizService.php` (v1, tanpa `GamificationService`) dengan isi lengkap berikut:

```php
<?php

namespace App\Services;

use App\Enums\AttemptStatus;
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

**Penjelasan Kode — `app/Services/QuizService.php`**
- **Fungsi & Tujuan:** Menjadi pusat logika bisnis Kuis Bagian di layer `app/Services/` agar controller tetap tipis. Service ini mengoordinasikan validasi kelayakan kuis, pengelolaan percobaan aktif (*attempt*), penilaian jawaban di server, pembukaan bagian berikutnya saat lulus, serta pemicu remedial adaptif saat nilai di bawah ambang kelulusan.
- **Penjelasan Kode:**
  - `__construct(...)`: Pada versi v1 ini menyuntikkan tiga service kolaborator (`AccessControlService`, `ScoringService`, dan `RecommendationService`). Injeksi `GamificationService` untuk `+25 XP` dan lencana baru ditambahkan di Modul 07 sehingga pada tahap ini `$xpAwarded` tetap `0` dan `$newBadges` tetap `[]`.
  - `startOrResumeAttempt(Profile $profile, Unit $unit)`:
    - Memanggil `AccessControlService::canStartUnitQuiz($profile, $unit)` dan melempar `ValidationException` bila tidak memenuhi syarat.
    - Mencari percobaan `InProgress` yang sudah ada agar pelajar bisa melanjutkan kuis tanpa duplikat; bila belum ada, membuat `QuizAttempt` baru dengan `attempt_number` inkremental dan `content_version` kuis saat itu.
  - `submitAttempt(QuizAttempt $attempt, array $responsesInput)`:
    - Menolak pengiriman ulang bila `$attempt->status !== AttemptStatus::InProgress`.
    - Memetakan `$responsesInput` dengan `keyBy('question_id')` dan memastikan seluruh soal kuis memiliki `response_data` tidak kosong sebelum penilaian dimulai.
    - Menilai tiap soal lewat `ScoringService::gradeQuestion($question, $responseData)`, mengakumulasi poin, lalu membentuk `$reviewItems` tanpa menyertakan payload kunci jawaban.
    - Menghitung persentase nilai via `ScoringService::calculatePercentage()`, membandingkan dengan `(float) $quiz->passing_score` (default `75`), dan memperbarui status ke `AttemptStatus::Passed` atau `AttemptStatus::Failed`.
    - Cabang **lulus (`$passed === true`)**: membuka bagian berikutnya (`order_number + 1`) ke `unit_unlocks`.
    - Cabang **gagal (`$passed === false`)**: memanggil `RecommendationService::generateFromFailedQuiz($attempt)` dan memetakan hasilnya ke array `remedials` untuk UI.
- **Breakdown Query & Transaksi:**
  - `DB::transaction()` pada `startOrResumeAttempt`: Membungkus pencarian `QuizAttempt` berstatus `InProgress`, kalkulasi `max('attempt_number') + 1`, dan `QuizAttempt::create([...])` agar nomor percobaan selalu konsisten.
  - `DB::transaction()` pada `submitAttempt`:
    - `$attempt->quiz()->with(['unit', 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->firstOrFail()`: Memuat `answerKey` hanya di server untuk penilaian serta proyeksi minimal `primaryLesson`.
    - `QuizResponse::updateOrCreate(['attempt_id' => $attempt->id, 'question_id' => $question->id], [...])`: Menyimpan jawaban per soal beserta hasil `is_correct` dan `earned_points`.
    - `$attempt->update(['score' => $score, 'status' => $status, 'completed_at' => now()])`: Mengunci skor akhir dan status percobaan secara atomik.
    - `Unit::where('order_number', $quiz->unit->order_number + 1)->first()` dan `UnitUnlock::firstOrCreate(['user_id' => $profile->id, 'unit_id' => $nextUnit->id], ['unlocked_at' => now()])`: Membuka bagian berikutnya secara idempoten (bagian yang sudah terbuka tidak pernah terkunci kembali).
    - `$this->recommendationService->generateFromFailedQuiz($attempt)` diikuti `$r->loadMissing('lesson:id,title,order_number')`: Membentuk maksimal 3 `RemedialAssignment` dan memuat metadata pelajaran secara efisien.

### Checkpoint Verifikasi

Pastikan `AccessControlService.php` dan `QuizService.php` bebas galat sintaks PHP:

```powershell
php -l app/Services/AccessControlService.php
php -l app/Services/QuizService.php
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.2**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks PHP pada pembaruan `AccessControlService` maupun berkas baru `QuizService` v1.
- **Penjelasan Kode:** Kedua perintah `php -l` memverifikasi struktur kelas, tipe argumen, dan impor namespace sebelum kode dipakai oleh controller maupun test suite.

---

## Task 6.3: Integrasi Mode Remedial & Kuis ke Alur Pelajar

### Tujuan dan Konsep

Setelah mesin rekomendasi remedial dan aturan kuis siap, kita menghubungkannya ke alur belajar yang sudah dibangun di Modul 05 agar:
1. `LearningService` mengenali mode `remedial` beserta `RemedialAssignment`, mengubah status tugas dari `pending` ke `in_progress` saat pelajaran dibuka dalam mode remedial, dan menandainya `completed` saat Pelajar lulus (`>= 75`) tanpa menimpa `best_score` pelajaran reguler.
2. `LessonController@show` membaca parameter query `?mode=remedial&assignment=...` dan memverifikasi kepemilikan `RemedialAssignment` milik pengguna serta pelajaran terkait.
3. `LearningPathController@index` memuat status kuis tiap bagian (`unpublished`, `completed`, `active`, `remedial_blocked`, `locked`), skor kuis gagal terakhir, dan daftar `active_remedials`.
4. `LearningPath.jsx` menampilkan simpul evaluasi `<QuizNode unit={unit} />` di ujung jalur setiap bagian serta kartu **Rekomendasi Remedial** berisi tombol langsung menuju mode remedial.

### Berkas yang Dibuat atau Diubah

- `app/Services/LearningService.php` `[UBAH]`
- `app/Http/Controllers/Learner/LessonController.php` `[UBAH]`
- `app/Http/Controllers/Learner/LearningPathController.php` `[UBAH]`
- `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buka `app/Services/LearningService.php`, lalu tambahkan impor `RemedialStatus` dan `RemedialAssignment`:

```php
use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
// + TAMBAHKAN import enum dan model RemedialAssignment
use App\Enums\RemedialStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonActivityProgress;
use App\Models\LessonAttempt;
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
use App\Models\Profile;
// + TAMBAHKAN import RemedialAssignment
use App\Models\RemedialAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
```

**Penjelasan Kode — `app/Services/LearningService.php` (Impor Status & Model Remedial)**
- **Fungsi & Tujuan:** Mengimpor `RemedialStatus` dan `RemedialAssignment` agar `LearningService` dapat mengelola siklus hidup tugas remedial saat Pelajar membuka dan menyelesaikan pelajaran dalam mode remedial.
- **Penjelasan Kode:** Kedua `use` ditempatkan di bagian impor atas tanpa mengubah impor layanan atau model yang sudah ada sejak Modul 05.

2. Perluas `startOrResumeAttempt()` di `app/Services/LearningService.php` agar mendukung parameter `$mode` dan `?$remedial`:

```php
    // ~ UBAH signature dan tambahkan penanganan mode remedial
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

            // + TAMBAHKAN filter assignment dan transisi status Pending -> InProgress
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
                // ~ UBAH agar menyimpan ID tugas remedial bila mode === 'remedial'
                'remedial_assignment_id' => $mode === 'remedial' ? $remedial?->id : null,
                'attempt_number' => $nextAttemptNumber,
                'status' => AttemptStatus::InProgress,
                'content_version' => $lesson->content_version,
                'started_at' => now(),
            ]);
        });
    }
```

**Penjelasan Kode — `app/Services/LearningService.php` (`startOrResumeAttempt`)**
- **Fungsi & Tujuan:** Memisahkan percobaan belajar mode `regular` dan mode `remedial` sehingga progres dan riwayat percobaan remedial terikat ke `remedial_assignment_id` spesifik dan tidak menimpa percobaan reguler.
- **Penjelasan Kode:**
  - Menambahkan parameter default `$mode = 'regular'` dan `?RemedialAssignment $remedial = null` agar pemanggil mode reguler tetap kompatibel.
  - Saat `$mode === 'remedial' && $remedial`, query percobaan aktif disaring dengan `remedial_assignment_id`, dan jika status tugas remedial masih `RemedialStatus::Pending`, langsung diperbarui menjadi `RemedialStatus::InProgress`.
  - Saat membuat `LessonAttempt` baru, kolom `remedial_assignment_id` diisi `$remedial?->id` khusus untuk mode remedial (`null` untuk reguler).
- **Breakdown Query & Transaksi:**
  - Seluruh operasi berjalan di dalam `DB::transaction(...)`: query pencarian `LessonAttempt` berstatus `InProgress`, `$remedial->update(['status' => RemedialStatus::InProgress])`, perhitungan `max('attempt_number') + 1`, dan `LessonAttempt::create([...])` dieksekusi atomik.

3. Tambahkan blok penyelesaian `RemedialAssignment` di `finishAttempt()` pada `app/Services/LearningService.php` tepat setelah blok `if ($passed && $attempt->attempt_type === 'regular')`:

```php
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

            // + TAMBAHKAN blok penyelesaian tugas remedial
            if ($passed && $attempt->attempt_type === 'remedial' && $attempt->remedial_assignment_id) {
                RemedialAssignment::where('id', $attempt->remedial_assignment_id)->update([
                    'status' => RemedialStatus::Completed,
                    'completed_at' => now(),
                ]);
            }

            $newBadges = [];
```

**Penjelasan Kode — `app/Services/LearningService.php` (Penyelesaian Remedial di `finishAttempt`)**
- **Fungsi & Tujuan:** Menandai tugas remedial (`RemedialAssignment`) sebagai `completed` ketika Pelajar lulus pelajaran dalam mode remedial (`score >= 75.0`), tanpa menyentuh atau menurunkan `best_score` pada `LearnerLessonProgress` reguler.
- **Penjelasan Kode:**
  - Blok `if ($passed && $attempt->attempt_type === 'remedial' && $attempt->remedial_assignment_id)` berjalan paralel/terpisah dari cabang `regular`, sehingga catatan kelulusan reguler tetap utuh.
  - Pemberian `+5 XP` remedial dan pengecekan lencana baru (`comeback_learner`) akan disambungkan pada blok ini di Modul 07 saat `GamificationService` diintegrasikan.
- **Breakdown Query & Transaksi:**
  - `RemedialAssignment::where('id', $attempt->remedial_assignment_id)->update(['status' => RemedialStatus::Completed, 'completed_at' => now()])`: Berjalan di dalam `DB::transaction()` milik `finishAttempt()`, sehingga pembaruan status percobaan `LessonAttempt` menjadi `Passed` dan penutupan tugas remedial selalu atomik.

4. Buka `app/Http/Controllers/Learner/LessonController.php`, tambahkan impor `RemedialAssignment`:

```php
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
// + TAMBAHKAN import model RemedialAssignment
use App\Models\RemedialAssignment;
use App\Services\AccessControlService;
use App\Services\LearningService;
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (Impor `RemedialAssignment`)**
- **Fungsi & Tujuan:** Menyediakan referensi model `RemedialAssignment` agar `LessonController@show` dapat memverifikasi validitas parameter `?mode=remedial&assignment=...`.
- **Penjelasan Kode:** Ditempatkan bersama daftar impor model `App\Models\*` di bagian atas controller.

5. Masih di `app/Http/Controllers/Learner/LessonController.php`, ubah method `show()` agar memvalidasi mode remedial dan meneruskannya ke `startOrResumeAttempt()`:

```php
        if ($lesson->status !== ContentStatus::Published) {
            abort(404, 'Lesson ini belum diterbitkan.');
        }

        $profile = $request->user()->profile;
        // ~ UBAH penentuan mode dan validasi RemedialAssignment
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
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (Validasi Mode Remedial di `show`)**
- **Fungsi & Tujuan:** Membuka akses pelajaran dalam mode remedial berdasarkan kepemilikan `RemedialAssignment`, sementara mode reguler tetap memeriksa urutan pembukaan pelajaran lewat `AccessControlService::isLessonUnlocked()`.
- **Penjelasan Kode:**
  - Membaca `$request->query('mode')` (dikunci hanya `'remedial'` atau `'regular'`) dan `$request->query('assignment')`.
  - Pada mode `remedial`, controller memverifikasi bahwa `RemedialAssignment` memang milik `$profile->id` dan merujuk ke `$lesson->id`, lalu memanggil `startOrResumeAttempt($profile, $lesson, $mode, $remedial)`.
- **Breakdown Query & Transaksi:**
  - `RemedialAssignment::where('id', $assignmentId)->where('user_id', $profile->id)->where('lesson_id', $lesson->id)->firstOrFail()`: Mengembalikan HTTP `404` secara otomatis jika `assignment` tidak ditemukan, milik pengguna lain, atau bukan untuk pelajaran target.

6. Buka `app/Http/Controllers/Learner/LearningPathController.php`, tambahkan impor `AttemptStatus` dan `QuizAttempt`:

```php
namespace App\Http\Controllers\Learner;

// + TAMBAHKAN import AttemptStatus
use App\Enums\AttemptStatus;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
// + TAMBAHKAN import QuizAttempt
use App\Models\QuizAttempt;
use App\Models\Unit;
use App\Services\AccessControlService;
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Impor Status & Model Kuis)**
- **Fungsi & Tujuan:** Mengimpor `AttemptStatus` dan `QuizAttempt` agar controller jalur belajar dapat memeriksa riwayat kelulusan dan kegagalan Kuis Bagian setiap unit.
- **Penjelasan Kode:** Ditempatkan sesuai konvensi urutan alfabetis pada blok impor `App\Enums\*` dan `App\Models\*`.

7. Perbarui query awal di `index()` pada `app/Http/Controllers/Learner/LearningPathController.php` untuk memuat relasi `'quiz'` dan daftar `$passedQuizIds`:

```php
        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
            // + TAMBAHKAN eager-load relasi quiz tiap unit
            'quiz',
        ])
            ->where('status', ContentStatus::Published)
            ->orderBy('order_number')
            ->get();

        $completedProgress = LearnerLessonProgress::where('user_id', $profile->id)
            ->where('status', 'completed')
            ->get()
            ->keyBy('lesson_id');

        // + TAMBAHKAN daftar ID kuis yang sudah lulus
        $passedQuizIds = QuizAttempt::where('user_id', $profile->id)
            ->where('status', AttemptStatus::Passed)
            ->pluck('quiz_id')
            ->unique();

        $totalPublishedLessons = 0;
        $completedPublishedLessons = 0;

        $unitsPayload = $units->map(function (Unit $unit) use (
            $profile,
            $completedProgress,
            // + TAMBAHKAN $passedQuizIds ke closure unit
            $passedQuizIds,
            &$totalPublishedLessons,
            &$completedPublishedLessons
        ) {
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Eager-Load Kuis & Query Kuis Lulus)**
- **Fungsi & Tujuan:** Memuat metadata `unit_quizzes` per bagian dan mengumpulkan daftar ID kuis yang sudah pernah lulus oleh Pelajar dalam satu query agar pengecekan status simpul kuis berjalan efisien.
- **Penjelasan Kode:** Relasi `'quiz'` ditambahkan pada `Unit::with([...])` dan variabel `$passedQuizIds` diteruskan ke closure `$units->map(...)`.
- **Breakdown Query & Transaksi:**
  - `Unit::with(['lessons' => ..., 'quiz'])`: Memuat `quiz` tanpa menyentuh relasi `questions` atau `answerKey`, sehingga kunci jawaban tidak pernah ikut termuat di halaman jalur belajar.
  - `QuizAttempt::where('user_id', $profile->id)->where('status', AttemptStatus::Passed)->pluck('quiz_id')->unique()`: Mengambil koleksi ID kuis yang berstatus `Passed` satu kali sebelum iterasi bagian.

8. Masih di dalam closure `$units->map(...)` pada `app/Http/Controllers/Learner/LearningPathController.php`, tambahkan kalkulasi `$activeRemedials`, `$latestFailedQuizScore`, `$quizStatus`, serta kembalikan `quiz` dan `active_remedials` di payload unit:

```php
            })->values();

            // + TAMBAHKAN pengambilan remedial aktif, skor gagal terakhir, dan status kuis bagian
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
                // + TAMBAHKAN payload quiz dan active_remedials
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
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Status Kuis & Payload Remedial Unit)**
- **Fungsi & Tujuan:** Menentukan status visual simpul Kuis Bagian (`unpublished`, `completed`, `active`, `remedial_blocked`, atau `locked`) serta menyusun daftar kartu tugas remedial aktif di bawah jalur setiap bagian.
- **Penjelasan Kode:**
  - Jika `$activeRemedials` tidak kosong, controller mengambil `score` dari `QuizAttempt` sumber remedial tersebut untuk ditampilkan sebagai *Skor Kuis Terakhir*.
  - Status kuis bagian dipetakan deterministik dari `AccessControlService::canStartUnitQuiz()` dan status `activeRemedials`, lalu mengirim objek `quiz` dan array `active_remedials` pada tiap elemen `units`.
- **Breakdown Query & Transaksi:**
  - `$this->accessControlService->activeRemedialsForUnit($profile, $unit)` & `canStartUnitQuiz($profile, $unit)`: Memusatkan query pengecekan kelayakan dan remedial aktif di service.
  - `QuizAttempt::find($activeRemedials->first()->quiz_attempt_id)?->score`: Query kondisional yang hanya dijalankan ketika unit memiliki remedial aktif.

9. Buka `resources/js/Pages/Learner/LearningPath.jsx`, tambahkan ikon `Trophy` dan `AlertTriangle` pada impor `lucide-react`:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
// ~ UBAH impor ikon: tambahkan Trophy dan AlertTriangle
import { Play, Check, Lock, Clock, Trophy, Star, AlertTriangle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Impor Ikon Kuis & Remedial)**
- **Fungsi & Tujuan:** Mengimpor ikon `Trophy` (untuk simpul Kuis Bagian) dan `AlertTriangle` (untuk spanduk peringatan remedial wajib) dari `lucide-react`.
- **Penjelasan Kode:** Kedua ikon ditambahkan ke destructuring import `lucide-react` yang sudah ada.

10. Masih di `resources/js/Pages/Learner/LearningPath.jsx`, tambahkan sub-komponen `QuizNode` tepat setelah `LessonNode`:

```jsx
            {status === 'unpublished' && (
                <span className="mt-1 text-xs font-medium text-ink-soft">
                    Segera hadir (dalam validasi)
                </span>
            )}
        </div>
    );
}

// + TAMBAHKAN komponen QuizNode untuk simpul Kuis Bagian
function QuizNode({ unit }) {
    const quiz = unit.quiz;
    if (!quiz) return null;

    const status = quiz.status;

    return (
        <div className="flex flex-col items-center text-center max-w-[240px] pt-2">
            {status === 'active' ? (
                <div className="flex flex-col items-center gap-2">
                    <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                        KUIS BAGIAN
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
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Komponen `QuizNode`)**
- **Fungsi & Tujuan:** Merender simpul evaluasi akhir tiap bagian belajar dengan membedakan kondisi `active`, `completed`, `unpublished`, `remedial_blocked`, dan `locked` secara visual maupun tekstual.
- **Penjelasan Kode:**
  - Ketika `status === 'active'`, simpul menampilkan label `KUIS BAGIAN` dan lingkaran `84x84px` (`tactile-accent`, ikon `Trophy` dengan `text-ink`) yang menaut ke `/learner/quizzes/${unit.id}`.
  - Ketika `status === 'completed'`, lingkaran berubah menjadi `tactile-success` (`Trophy` putih), sedangkan status lainnya memakai `tactile-locked` dengan keterangan teks eksplisit (`Segera hadir (dalam validasi)` atau `Terkunci sementara hingga remedial selesai`) agar status tidak hanya mengandalkan warna.

11. Terakhir di `resources/js/Pages/Learner/LearningPath.jsx`, sisipkan `<QuizNode unit={unit} />` di akhir simpul pelajaran dan tambahkan blok kartu Rekomendasi Remedial di bawahnya:

```jsx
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

                                    {/* + TAMBAHKAN simpul Kuis Bagian di ujung jalur unit */}
                                    <QuizNode unit={unit} />
                                </div>

                                {/* + TAMBAHKAN Kartu Remedial jika Kuis Bagian gagal */}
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
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Rendering Simpul Kuis & Kartu Remedial)**
- **Fungsi & Tujuan:** Menampilkan simpul evaluasi `<QuizNode unit={unit} />` tepat setelah simpul pelajaran terakhir serta menghadirkan daftar rekomendasi remedial wajib beserta tombol akses langsung ke mode remedial.
- **Penjelasan Kode:**
  - `<QuizNode unit={unit} />` dirender di dalam container vertikal yang sama dengan `LessonNode`.
  - Kartu remedial hanya muncul saat `unit.active_remedials?.length > 0`, menampilkan skor kuis gagal terakhir, urutan prioritas (`#1..#3`), jumlah kesalahan per pelajaran, lencana `Selesai` untuk tugas yang sudah tuntas, serta `TactileButton` (`min-h-11`) menuju `/learner/lessons/${r.lesson_id}?mode=remedial&assignment=${r.id}` untuk tugas yang masih tertunda.

### Checkpoint Verifikasi

Periksa sintaks seluruh berkas PHP yang diubah dan pastikan kompilasi frontend berjalan mulus:

```powershell
php -l app/Services/LearningService.php
php -l app/Http/Controllers/Learner/LessonController.php
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.3**
- **Fungsi & Tujuan:** Memastikan tidak ada galat sintaks PHP pada layanan dan controller yang diperluas serta memastikan bundel JSX `LearningPath.jsx` terkompilasi tanpa error impor.
- **Penjelasan Kode:** Tiga perintah `php -l` mengaudit file PHP yang diubah, sedangkan `npm run build` menjalankan Vite untuk membundel ulang komponen React.

---

## Task 6.4: Membangun Pemutar Kuis Bagian Fokus (`QuizController` & `QuizPlayer.jsx`)

### Tujuan dan Konsep

Untuk menjaga prinsip **aturan domain nomor 1 (kunci jawaban tidak pernah dikirim ke browser pelajar)**, `QuizController@show` wajib melakukan proyeksi kolom eksplisit saat memuat `questions` dan tidak pernah memuat relasi `answerKey`. Selain itu, controller tetap tipis: pemeriksaan kelayakan ditangani `AccessControlService::canStartUnitQuiz()`, inisiasi percobaan didelegasikan ke `QuizService::startOrResumeAttempt()`, dan pengiriman jawaban pada `QuizController@submit` divalidasi lalu diteruskan ke `QuizService::submitAttempt()` sebelum mengembalikan hasil evaluasi melalui flash session `quiz_result`.

Di sisi antarmuka, halaman `Learner/QuizPlayer.jsx` berjalan di atas `FocusLayout` tanpa bilah navigasi penuh agar pelajar tetap fokus. Halaman ini mendukung keempat jenis soal terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`), menyediakan navigasi nomor soal cepat, memvalidasi bahwa seluruh soal sudah terisi sebelum dikirim, dan menampilkan layar hasil evaluasi (status lulus/belum lulus, skor, XP bila ada, bagian baru yang terbuka, daftar rekomendasi remedial wajib, serta pembahasan setiap butir soal).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/QuizController.php` `[BARU]`
- `resources/js/Pages/Learner/QuizPlayer.jsx` `[BARU]`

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

**Penjelasan Kode — `app/Http/Controllers/Learner/QuizController.php`**
- **Fungsi & Tujuan:** Menjadi *thin controller* untuk rute pemutar Kuis Bagian sisi Pelajar (`show` dan `submit`). Controller memverifikasi kelayakan akses, menjaga agar kunci jawaban tidak pernah bocor ke *props* Inertia, memvalidasi bentuk payload jawaban, dan mendelegasikan evaluasi ke `QuizService`.
- **Penjelasan Kode:**
  - `__construct(...)`: Menyuntikkan `AccessControlService` dan `QuizService`.
  - `show(Request $request, Unit $unit)`:
    - Mengambil profil pengguna aktif lalu memanggil `AccessControlService::canStartUnitQuiz($profile, $unit)`. Jika tidak layak (`! $eligibility['allowed']`), permintaan dihentikan dengan `abort(422, $eligibility['reason'])`.
    - Memulai atau melanjutkan percobaan aktif lewat `QuizService::startOrResumeAttempt($profile, $unit)`.
    - Memuat kuis beserta daftar soal terproyeksi, lalu merender `Learner/QuizPlayer` dengan *props* `unit`, `quiz`, `attempt`, dan `questions` (mengonversi enum `question_type` ke string via `->value`).
  - `submit(Request $request, Unit $unit)`:
    - Memvalidasi bentuk request (`attempt_id` UUID, `responses` array dengan tiap elemen memiliki `question_id` UUID dan `response_data` array).
    - Memastikan `QuizAttempt` milik profil login dan kuis unit terkait, lalu meneruskannya ke `QuizService::submitAttempt($attempt, $validated['responses'])`.
    - Mengembalikan `back()->with('quiz_result', $result)` agar halaman `QuizPlayer` menampilkan hasil evaluasi lewat flash session Inertia.
- **Breakdown Query & Transaksi:**
  - `$unit->quiz()->with(['questions' => fn ($q) => $q->select(['id', 'quiz_id', 'primary_lesson_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number'])->orderBy('order_number')])->firstOrFail()`: Menggunakan proyeksi `select()` eksplisit dan **tidak** melakukan *eager-load* `answerKey` maupun menyertakan kolom `explanation` agar kunci jawaban tidak pernah muncul di HTML (`data-page`) atau payload jaringan browser Pelajar.
  - `QuizAttempt::where('id', $validated['attempt_id'])->where('user_id', $profile->id)->where('quiz_id', $quiz->id)->firstOrFail()`: Validasi kepemilikan percobaan di level query agar Pelajar tidak dapat mengirim jawaban atas `attempt_id` milik pengguna atau bagian lain (`404` jika tidak cocok).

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

**Penjelasan Kode — `resources/js/Pages/Learner/QuizPlayer.jsx`**
- **Fungsi & Tujuan:** Menyediakan antarmuka pengerjaan Kuis Bagian bebas distraksi di atas `FocusLayout` yang mendukung keempat tipe soal terstruktur serta menampilkan layar hasil evaluasi, lencana XP (saat bernilai `> 0`), notifikasi pembukaan bagian baru, rekomendasi remedial wajib, dan pembahasan per soal.
- **Penjelasan Kode:**
  - **Props & State:** Menerima `unit`, `quiz`, `attempt`, dan `questions`, serta membaca `flash?.quiz_result` dan `errors` dari `usePage().props`. State lokal menyimpan `answers` (peta `{ [questionId]: responseData }`), `confirmError`, dan `submitting`.
  - **Kalkulasi Progres & Pengiriman (`handleSubmit`):** `answeredCount` menggerakkan bilah progres `FocusLayout`. Sebelum mengirim, `handleSubmit` memeriksa `answeredCount < questions.length`; jika lengkap, mengirim `router.post('/learner/quizzes/${unit.id}/submit', ...)` dengan `preserveScroll: true` dan mereset `submitting` di `onFinish`.
  - **Mode Hasil Evaluasi (`quizResult` terisi):**
    - Menampilkan `StatusBadge` (`Lulus Kuis Bagian` / `Belum Lulus Kuis Bagian`), skor akhir, lencana `+XP` dengan kontras aksesibel (`bg-accent text-ink`), serta pesan pembukaan `unlocked_next_unit`.
    - Jika `quizResult.remedials?.length > 0`, merender kartu **Rekomendasi Remedial Wajib** lengkap dengan `priority_order`, `error_count`, judul pelajaran, dan tombol `Mulai Remedial` menuju `/learner/lessons/${r.lesson_id}?mode=remedial&assignment=${r.id}`.
    - Menampilkan daftar **Pembahasan Jawaban** (`review_items`) berisi status benar/salah, poin, dan `explanation`, lalu tombol kembali ke `/learner`.
  - **Mode Pengerjaan Soal (`quizResult` kosong):**
    - Menampilkan header evaluasi dan navigasi cepat nomor soal (`#quiz-q-${idx + 1}`).
    - Memilih komponen soal berdasarkan `q.question_type`: `WordOrder`, `MatchingPairs`, `FillBlank`, atau `MultipleChoice`, serta menandai soal kosong dengan bingkai `border-brand` dan teks `Belum dijawab` saat gagal validasi lokal.

### Checkpoint Verifikasi

Pastikan controller bebas galat sintaks dan bundel frontend dapat dikompilasi tanpa galat impor komponen:

```powershell
php -l app/Http/Controllers/Learner/QuizController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.4**
- **Fungsi & Tujuan:** Memvalidasi sintaks `QuizController.php` dan memastikan `QuizPlayer.jsx` terkompilasi bersih oleh Vite bersama keempat komponen soal.
- **Penjelasan Kode:** `php -l` mengaudit sintaks controller, sementara `npm run build` mengompilasi aset produksi React dan Tailwind CSS v4.

---

## Task 6.5: Mendaftarkan Flash `quiz_result`, Rute Kuis, dan Menjalankan `QuizAndRemedialTest` (v1)

### Tujuan dan Konsep

Agar hasil evaluasi kuis dari `QuizController@submit` (`back()->with('quiz_result', $result)`) terbaca oleh `usePage().props.flash` di `QuizPlayer.jsx`, kunci `'quiz_result'` perlu dibagikan oleh middleware `HandleInertiaRequests`. Setelah itu, kita mendaftarkan rute `learner.quizzes.show` dan `learner.quizzes.submit` ke grup `learner` di `routes/web.php`, lalu menambahkan `tests/Feature/QuizAndRemedialTest.php` (v1) untuk memverifikasi prasyarat 5 pelajaran (`422`), pembuatan 3 remedial adaptif saat gagal, pemblokiran kuis ulang selama remedial belum tuntas (`422`), penyelesaian 3 remedial (`status === 'passed'`, `RemedialStatus::Completed`, dan `best_score` reguler tetap `100.0`), hingga kelulusan kuis ulang yang membuka Bagian 2 di `unit_unlocks`. *(Asersi XP `+5`, `+25`, dan total `40 XP` ditambahkan di Modul 07 setelah `GamificationService` diintegrasikan.)*

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`
- `routes/web.php` `[UBAH]`
- `tests/Feature/QuizAndRemedialTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buka `app/Http/Middleware/HandleInertiaRequests.php`, lalu tambahkan kunci `'quiz_result'` pada array `flash` di method `share()`:

```php
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'lesson_feedback' => fn () => $request->session()->get('lesson_feedback'),
                'lesson_result' => fn () => $request->session()->get('lesson_result'),
                // + TAMBAHKAN flash hasil evaluasi Kuis Bagian
                'quiz_result' => fn () => $request->session()->get('quiz_result'),
            ],
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (Flash `quiz_result`)**
- **Fungsi & Tujuan:** Membagikan payload hasil evaluasi Kuis Bagian (`quiz_result`) dari session flash Laravel ke `usePage().props.flash` pada halaman `QuizPlayer.jsx`.
- **Penjelasan Kode:** Dibungkus dalam closure `fn () => $request->session()->get('quiz_result')` agar dievaluasi secara *lazy* hanya ketika respons Inertia dirender.

2. Buka `routes/web.php`, tambahkan impor `LearnerQuizController` di bagian atas berkas (memakai alias agar tidak bertabrakan dengan `Admin\QuizController` di Modul 08):

```php
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
// + TAMBAHKAN import Learner\QuizController dengan alias LearnerQuizController
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
use Illuminate\Support\Facades\Route;
```

**Penjelasan Kode — `routes/web.php` (Impor Alias `LearnerQuizController`)**
- **Fungsi & Tujuan:** Mengimpor controller Kuis Bagian sisi Pelajar dengan alias `LearnerQuizController` untuk menghindari konflik nama kelas dengan `Admin\QuizController` yang akan ditambahkan pada Modul 08.
- **Penjelasan Kode:** Baris `use` diletakkan berurutan di antara controller `Learner\*` yang sudah terdaftar di Modul 05.

3. Masih di `routes/web.php`, daftarkan rute `learner.quizzes.show` dan `learner.quizzes.submit` di dalam grup rute `learner`:

```php
Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', [LearningPathController::class, 'index'])->name('home');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/activities/{activity}/complete', [LessonController::class, 'completeActivity'])->name('lessons.activities.complete');
    Route::post('/lessons/{lesson}/responses', [LessonController::class, 'storeResponse'])->name('lessons.responses.store');
    Route::post('/lessons/{lesson}/finish', [LessonController::class, 'finish'])->name('lessons.finish');

    // + TAMBAHKAN rute Kuis Bagian Pelajar
    Route::get('/quizzes/{unit}', [LearnerQuizController::class, 'show'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/submit', [LearnerQuizController::class, 'submit'])->name('quizzes.submit');
});
```

**Penjelasan Kode — `routes/web.php` (Rute Kuis Bagian Pelajar)**
- **Fungsi & Tujuan:** Menghubungkan endpoint Kuis Bagian Pelajar ke `LearnerQuizController` di bawah proteksi middleware `auth` dan `role:learner` (`EnsureUserHasRole`).
- **Penjelasan Kode:**
  - `GET /learner/quizzes/{unit}` (`learner.quizzes.show`) memuat halaman `QuizPlayer` melalui `show`.
  - `POST /learner/quizzes/{unit}/submit` (`learner.quizzes.submit`) memproses pengiriman seluruh jawaban kuis melalui `submit`. Pengguna non-pelajar otomatis mendapat HTTP `403` dari middleware RBAC.

4. Buat berkas `tests/Feature/QuizAndRemedialTest.php` (v1) dengan isi lengkap berikut:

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

    // Complete all 3 remedials (asersi xp_awarded === 5 ditambahkan di Modul 07)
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
        ])->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed');

        expect($remedial->fresh()->status)->toBe(RemedialStatus::Completed);
        expect(LearnerLessonProgress::where('user_id', $user->id)->where('lesson_id', $remedial->lesson_id)->first()->best_score)->toBe(100.0);
    }

    // Quiz retake unlocked & pass unlocks Unit 2 (asersi +25 XP dan total 40 XP ditambahkan di Modul 07)
    $this->get("/learner/quizzes/{$unit1->id}")->assertOk();
    $attempt2 = QuizAttempt::orderByDesc('attempt_number')->firstOrFail();

    $correctResponses = $quizQuestions->map(fn ($qq) => [
        'question_id' => $qq->id,
        'response_data' => ['selected_option' => 'A'],
    ])->toArray();

    $this->post("/learner/quizzes/{$unit1->id}/submit", [
        'attempt_id' => $attempt2->id,
        'responses' => $correctResponses,
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'passed');

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeTrue();
});
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php`**
- **Fungsi & Tujuan:** Pengujian fitur *end-to-end* berbasis Pest yang memverifikasi keseluruhan siklus Kuis Bagian dan Remedial Adaptif: prasyarat 5 pelajaran, kegagalan kuis yang membentuk maksimal 3 remedial, pemblokiran kuis ulang selama remedial masih tertunda, penyelesaian 3 remedial tanpa merusak `best_score` reguler, hingga kelulusan kuis ulang yang membuka Bagian 2. *(Asersi XP `+5`, `+25`, dan total `40 XP` ditambahkan di Modul 07 setelah `GamificationService` hadir.)*
- **Penjelasan Kode:**
  - **Persiapan Data:** Menjalankan `InitialCurriculumSeeder` dan `BadgeSeeder`, mendaftarkan akun pelajar baru via `POST /register`, lalu menerbitkan 5 pelajaran di Bagian 1 (masing-masing 1 aktivitas latihan + 1 soal PG + kunci `'A'`) serta 15 soal Kuis Bagian 1 (3 soal per `primary_lesson_id`) berstatus `Published`.
  - **Fase 1 — Gerbang 5 Pelajaran:** Mengakses `GET /learner/quizzes/{$unit1->id}` sebelum 5 pelajaran selesai ditolak `422`. Setelah 5 baris `LearnerLessonProgress` berstatus `completed` dibuat, akses kuis menjadi `200 OK`.
  - **Fase 2 — Gagal Kuis & Pemblokiran Ulang:** Mengirim 15 jawaban salah (`selected_option: 'B'`) menghasilkan flash `quiz_result` berstatus `'failed'`, membentuk tepat `3` `RemedialAssignment`, dan akses ulang kuis diblokir `422`.
  - **Fase 3 — Penyelesaian 3 Remedial:** Untuk setiap tugas remedial, membuka `/learner/lessons/{lesson_id}?mode=remedial&assignment={id}`, mengirim jawaban benar `'A'`, memanggil `/finish`, serta memverifikasi `status === 'passed'`, `RemedialStatus::Completed`, dan `best_score` reguler tetap `100.0`.
  - **Fase 4 — Lulus Kuis & Pembukaan Bagian 2:** Setelah semua remedial tuntas, akses kuis kembali `200 OK` (`attempt_number = 2`), mengirim 15 jawaban benar menghasilkan `status === 'passed'`, dan baris `UnitUnlock` untuk Bagian 2 dipastikan tercipta.
- **Breakdown Query & Transaksi:**
  - `Unit::where('order_number', 1/2)->firstOrFail()`, `Lesson::where('unit_id', $unit1->id)->orderBy('order_number')->get()`, dan `UnitQuiz::where('unit_id', $unit1->id)->firstOrFail()`: Mengambil entitas kurikulum hasil seeder.
  - `LearnerLessonProgress::create([...])`: Menyimulasikan penyelesaian 5 pelajaran reguler dengan `best_score = 100`.
  - `RemedialAssignment::where('user_id', $user->id)->get()` & `LessonAttempt::where('remedial_assignment_id', $remedial->id)->firstOrFail()`: Memastikan batas maksimal 3 remedial dan keterikatan percobaan mode remedial pada `remedial_assignment_id`.
  - `UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists()`: Memverifikasi efek samping transaksi pembukaan Bagian 2 di database.

### Checkpoint Verifikasi

Jalankan unit test `RecommendationServiceTest`, feature test `QuizAndRemedialTest`, dan build produksi frontend:

```powershell
php artisan test --filter=RecommendationServiceTest
php artisan test --filter=QuizAndRemedialTest
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.5**
- **Fungsi & Tujuan:** Memverifikasi seluruh logika Modul 06—mulai dari algoritma rekomendasi remedial, aturan gerbang kuis, alur remedial pada pelajaran, hingga kompilasi aset antarmuka `LearningPath.jsx` dan `QuizPlayer.jsx`.
- **Penjelasan Kode:** `RecommendationServiceTest` dan `QuizAndRemedialTest` harus berstatus lulus 100%, dan `npm run build` harus menghasilkan bundel Vite di `public/build/` tanpa galat.

---

[Sebelumnya: Modul 05](./05-alur-belajar-pelajaran-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 07](./07-profil-gamifikasi-dan-kamus-learner.md)
