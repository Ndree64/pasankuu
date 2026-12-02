[Sebelumnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 08](./08-panel-admin-kurikulum-dan-validator.md)

# Modul 07: Profil, Gamifikasi, Papan Skor, dan Kamus Pelajar

Pada modul ini kita melengkapi seluruh pengalaman sisi Pelajar sebelum masuk ke panel pengelola konten. Anda akan membangun `GamificationService` beserta unit test-nya (XP anti-duplikasi, 5 tingkatan level, dan 5 lencana pencapaian), mengintegrasikan perhitungan XP, level, dan lencana ke `HandleInertiaRequests`, `LearningService`, `QuizService`, serta `LearningPath`, membangun halaman **Profil Belajar** (`/learner/profil`) yang menyatukan Papan Skor Top 5, membangun halaman **Kamus Bahasa Pasan** *real-time* (`/learner/kamus`), mendaftarkan seluruh rute akhir Pelajar di `routes/web.php`, dan memverifikasinya dengan pembaruan asersi XP beserta `GamificationAndLearnerPagesTest`.

---

## Task 7.1: Membangun `GamificationService` (XP Anti-Duplikasi, 5 Level, dan Lencana) beserta Unit Test

### Tujuan dan Konsep

`GamificationService` mengelola seluruh mekanisme gamifikasi sisi server untuk Pelajar:

1. **Pemberian XP anti-duplikasi:** Nilai tetap diberikan sesuai aturan domain (`XP_LESSON = 10`, `XP_REMEDIAL = 5`, `XP_QUIZ = 25`). Satu aktivitas dengan `reference_id` dan `activity_type` yang sama hanya memberi XP satu kali saja, dijaga lewat pengecekan di dalam `DB::transaction()` dan diperkuat oleh *unique constraint* pada tabel `xp_transactions`.
2. **Perhitungan 5 tingkat level:** Memetakan total XP ke salah satu dari 5 tingkatan (`Pemula Pasan` mulai `0` XP, `Penjelajah Kata` `50` XP, `Perangkai Kalimat` `125` XP, `Penutur Muda` `225` XP, dan `Penjaga Warisan` `350` XP) lengkap dengan persentase progres menuju tingkat berikutnya.
3. **Pemberian lencana secara idempoten:** Mengevaluasi 5 kriteria lencana (`first_lesson`, `first_unit`, `comeback_learner`, `xp_collector_100`, `curriculum_master`) dan hanya menyisipkan baris baru pada `user_badges` jika Pelajar belum memilikinya.

### Berkas yang Dibuat atau Diubah

- `app/Services/GamificationService.php` `[BARU]`
- `tests/Unit/GamificationServiceTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/GamificationService.php` dengan isi lengkap berikut:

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

**Penjelasan Kode — `app/Services/GamificationService.php`**
- **Fungsi & Tujuan:** Mengelola seluruh mekanisme gamifikasi sisi server secara idempoten: pencatatan XP anti-duplikasi (`+10` pelajaran, `+5` remedial, `+25` kuis), pemetaan 5 tingkat level Bahasa Pasan, dan evaluasi pemberian 5 lencana pencapaian.
- **Penjelasan Kode:**
  - Konstanta `XP_LESSON = 10`, `XP_REMEDIAL = 5`, `XP_QUIZ = 25`, dan `LEVEL_TIERS` menjaga nilai aturan domain tetap terpusat di satu tempat.
  - `awardXpOnce(Profile $profile, XpActivityType $activityType, string $referenceId, int $xpAmount): int`: Mengembalikan `0` bila transaksi dengan kombinasi `(user_id, activity_type, reference_id)` sudah ada, atau menyisipkan baris baru dan mengembalikan `$xpAmount`.
  - `totalXp(Profile $profile): int`: Menjumlahkan seluruh `xp_amount` milik profil dari buku besar `xp_transactions`.
  - `calculateLevelInfo(int $totalXp): array`: Menentukan tingkat tertinggi yang `min_xp`-nya tercapai dan menghitung `progress_percent` menuju `next_level_xp` (`100` jika sudah di level 5 `Penjaga Warisan`).
  - `checkAndAwardBadges(Profile $profile): array`: Mengevaluasi 5 kondisi lencana (`first_lesson`, `first_unit`, `comeback_learner`, `xp_collector_100`, `curriculum_master`), menyisipkan baris baru hanya untuk lencana yang belum dimiliki, dan mengembalikan daftar lencana baru yang baru diraih pada momen tersebut.
- **Breakdown Query & Transaksi:**
  - `DB::transaction(...)` pada `awardXpOnce()`: Membungkus pengecekan `XpTransaction::where('user_id', $profile->id)->where('activity_type', $activityType)->where('reference_id', $referenceId)->first()` dan `XpTransaction::create([...])` yang diperkuat indeks unik pada skema tabel `xp_transactions`.
  - Query agregasi di `totalXp()` (`sum('xp_amount')`) serta `checkAndAwardBadges()` (`LearnerLessonProgress::...->count()`, `QuizAttempt::...->pluck('quiz_id')->unique()`, `RemedialAssignment::...->count()`, `Badge::whereIn(...)`, dan `UserBadge::where(...)->exists()`): Memastikan status lencana dan XP selalu dihitung dari data database aktual yang sudah di-commit di dalam transaksi pemanggil (`LearningService` / `QuizService`).

2. Buat unit test pada `tests/Unit/GamificationServiceTest.php` dengan isi lengkap berikut:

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

**Penjelasan Kode — `tests/Unit/GamificationServiceTest.php`**
- **Fungsi & Tujuan:** Memverifikasi anti-duplikasi XP, idempotensi pemberian lencana, dan kalkulasi tingkat level pada `GamificationService`.
- **Penjelasan Kode:**
  - Memanggil `awardXpOnce()` dua kali untuk `$lesson->id` yang sama: panggilan pertama harus mengembalikan `10`, panggilan kedua `0`, dan `totalXp()` tetap `10`.
  - Mencatat `LearnerLessonProgress` berstatus `completed`, lalu memanggil `checkAndAwardBadges()` dua kali: panggilan pertama harus mengandung kode `first_lesson`, sedangkan panggilan kedua harus kosong (`toBeEmpty()`).
  - Memverifikasi `calculateLevelInfo(130)` mengembalikan `level = 3` (`Perangkai Kalimat`, rentang `125–224 XP`).
- **Breakdown Query & Transaksi:**
  - `$this->seed([BadgeSeeder::class, InitialCurriculumSeeder::class])`, `User::create(...)`, `Profile::create(...)`, `Lesson::firstOrFail()`, dan `LearnerLessonProgress::create(...)`: Menyiapkan baris relasional nyata di database uji sehingga query `where`, `sum`, `count`, `pluck`, dan `exists` di `GamificationService` diuji langsung terhadap skema database.

### Checkpoint Verifikasi

Pastikan `GamificationService.php` lolos pemeriksaan sintaks dan unit test `GamificationServiceTest` lulus:

```powershell
php -l app/Services/GamificationService.php
php artisan test --filter=GamificationServiceTest
```

**Penjelasan Kode — Checkpoint Verifikasi Task 7.1**
- **Fungsi & Tujuan:** Memastikan tidak ada galat sintaks PHP pada `GamificationService` dan seluruh asersi idempotensi XP/lencana/level lulus.
- **Penjelasan Kode:** `php -l` mengaudit berkas layanan, sementara `php artisan test --filter=GamificationServiceTest` menjalankan unit test Pest di `tests/Unit/GamificationServiceTest.php`.

---

## Task 7.2: Integrasi XP, Level, dan Lencana ke Alur Belajar & Kuis

### Tujuan dan Konsep

Dengan `GamificationService` yang sudah siap dan teruji, sekarang kita menyambungkannya ke seluruh titik konsumen di alur belajar Pelajar:
1. **`HandleInertiaRequests`:** Mengirimkan `auth.user.total_xp` secara global ke seluruh halaman React dari jumlah transaksi di `xp_transactions`.
2. **`LearningService`:** Menyuntikkan `GamificationService` untuk memberikan `+10 XP` (mode `regular`) atau `+5 XP` (mode `remedial`) serta mengevaluasi lencana baru di dalam `DB::transaction()` milik `finishAttempt()`.
3. **`QuizService`:** Menyuntikkan `GamificationService` untuk memberikan `+25 XP` dan mengevaluasi lencana baru di dalam `DB::transaction()` milik `submitAttempt()` saat Pelajar lulus Kuis Bagian.
4. **`LearningPathController` & `LearningPath.jsx`:** Menyuntikkan `GamificationService`, menambahkan `total_xp` dan `level` ke prop `summary`, serta menampilkan kartu **Tingkat & XP** dan tombol pintasan **Buka Kamus Bahasa Pasan** di `rightRail`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`
- `app/Services/LearningService.php` `[UBAH]`
- `app/Services/QuizService.php` `[UBAH]`
- `app/Http/Controllers/Learner/LearningPathController.php` `[UBAH]`
- `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buka `app/Http/Middleware/HandleInertiaRequests.php`, tambahkan impor `XpTransaction` di bagian atas berkas:

```php
<?php

namespace App\Http\Middleware;

// + TAMBAHKAN import model XpTransaction
use App\Models\XpTransaction;
use Illuminate\Http\Request;
use Inertia\Middleware;
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (Impor `XpTransaction`)**
- **Fungsi & Tujuan:** Mengimpor model `XpTransaction` agar middleware shared props dapat menghitung total XP terkini pengguna yang sedang login.
- **Penjelasan Kode:** Ditambahkan di blok `use` teratas tepat sebelum `Illuminate\Http\Request`.

2. Masih di `app/Http/Middleware/HandleInertiaRequests.php`, tambahkan kunci `'total_xp'` di dalam array `auth.user` pada method `share()`:

```php
                'user' => $user && $profile ? [
                    'id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'full_name' => $profile->full_name,
                    'role' => $profile->role->value,
                    'is_active' => $profile->is_active,
                    // + TAMBAHKAN total_xp ke shared props auth.user
                    'total_xp' => (int) XpTransaction::where('user_id', $profile->id)->sum('xp_amount'),
                ] : null,
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (Shared Prop `total_xp`)**
- **Fungsi & Tujuan:** Menyediakan nilai `auth.user.total_xp` secara global bagi seluruh komponen React (`AppLayout`, navigasi, dan halaman lainnya) setiap kali halaman Inertia dimuat.
- **Penjelasan Kode:** Nilai hasil agregasi di-cast ke `(int)` sehingga tetap bernilai `0` ketika belum ada transaksi XP sama sekali.
- **Breakdown Query & Transaksi:**
  - `XpTransaction::where('user_id', $profile->id)->sum('xp_amount')`: Menghitung total XP langsung dari buku besar `xp_transactions` pada database agar angka XP selalu konsisten dengan sumber kebenaran transaksi.

3. Buka `app/Services/LearningService.php`, tambahkan impor `XpActivityType` dan suntikkan `GamificationService` di constructor:

```php
use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
use App\Enums\RemedialStatus;
// + TAMBAHKAN import enum XpActivityType
use App\Enums\XpActivityType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
```

**Penjelasan Kode — `app/Services/LearningService.php` (Impor `XpActivityType`)**
- **Fungsi & Tujuan:** Mengimpor Enum `XpActivityType` agar `LearningService` dapat mencatat jenis aktivitas `Lesson` dan `Remedial` secara type-safe ke `GamificationService`.
- **Penjelasan Kode:** Ditempatkan berurutan di blok impor `App\Enums\*` pada bagian atas berkas.

```php
class LearningService
{
    public function __construct(
        private ScoringService $scoringService,
        // + TAMBAHKAN injeksi GamificationService
        private GamificationService $gamificationService,
    ) {
    }
```

**Penjelasan Kode — `app/Services/LearningService.php` (Injeksi `GamificationService`)**
- **Fungsi & Tujuan:** Memungkinkan `LearningService` mencatat transaksi XP pelajaran (`XpActivityType::Lesson` dan `XpActivityType::Remedial`) serta mengevaluasi lencana baru setelah Pelajar menyelesaikan pelajaran.
- **Penjelasan Kode:** `GamificationService` disuntikkan melalui *constructor property promotion* Laravel service container agar tetap mudah diuji dan terpisah tanggung jawabnya.

4. Masih di `app/Services/LearningService.php`, perbarui `finishAttempt()` agar memanggil `awardXpOnce()` untuk mode `regular` (`+10 XP`) dan `remedial` (`+5 XP`), serta mengevaluasi `checkAndAwardBadges()` saat lulus:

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

                // + TAMBAHKAN pemberian +10 XP pelajaran satu kali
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

                // + TAMBAHKAN pemberian +5 XP remedial satu kali
                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Remedial,
                    $lesson->id,
                    GamificationService::XP_REMEDIAL
                );
            }

            // ~ UBAH evaluasi lencana baru saat lulus
            $newBadges = $passed ? $this->gamificationService->checkAndAwardBadges($profile) : [];
```

**Penjelasan Kode — `app/Services/LearningService.php` (Pemberian XP & Lencana di `finishAttempt`)**
- **Fungsi & Tujuan:** Menjamin kelulusan pelajaran reguler (`+10 XP`), kelulusan remedial (`+5 XP`), dan evaluasi lencana terjadi secara atomik bersama pencatatan kelulusan di dalam `DB::transaction()`.
- **Penjelasan Kode:**
  - Mode `regular` memanggil `awardXpOnce($profile, XpActivityType::Lesson, $lesson->id, GamificationService::XP_LESSON)`. Pengulangan pelajaran yang sama akan mengembalikan `0` XP.
  - Mode `remedial` memanggil `awardXpOnce($profile, XpActivityType::Remedial, $lesson->id, GamificationService::XP_REMEDIAL)`. Karena `activity_type` berbeda (`remedial` vs `lesson`), Pelajar tetap mendapat `+5 XP` remedial satu kali per pelajaran tanpa bentrok dengan XP pelajaran reguler.
  - `$newBadges` dievaluasi melalui `checkAndAwardBadges($profile)` hanya ketika `$passed === true`.
- **Breakdown Query & Transaksi:**
  - Seluruh panggilan `awardXpOnce(...)` dan `checkAndAwardBadges(...)` berada di dalam `DB::transaction()` milik `finishAttempt()`, sehingga menegakkan aturan domain bahwa tidak pernah terjadi status lulus tanpa XP maupun XP tanpa status lulus.

5. Buka `app/Services/QuizService.php`, tambahkan impor `XpActivityType` dan suntikkan `GamificationService` di constructor:

```php
use App\Enums\AttemptStatus;
// + TAMBAHKAN import enum XpActivityType
use App\Enums\XpActivityType;
use App\Models\Profile;
use App\Models\QuizAttempt;
```

**Penjelasan Kode — `app/Services/QuizService.php` (Impor `XpActivityType`)**
- **Fungsi & Tujuan:** Mengimpor Enum `XpActivityType` agar `QuizService` dapat memberikan `XpActivityType::Quiz` (`+25 XP`) saat Pelajar lulus Kuis Bagian.
- **Penjelasan Kode:** Ditambahkan di blok `use App\Enums\*` tepat di bawah `AttemptStatus`.

```php
class QuizService
{
    public function __construct(
        private AccessControlService $accessControlService,
        private ScoringService $scoringService,
        private RecommendationService $recommendationService,
        // + TAMBAHKAN injeksi GamificationService
        private GamificationService $gamificationService,
    ) {
    }
```

**Penjelasan Kode — `app/Services/QuizService.php` (Injeksi `GamificationService`)**
- **Fungsi & Tujuan:** Menghubungkan `QuizService` dengan `GamificationService` untuk pemberian `+25 XP` dan evaluasi lencana saat Pelajar lulus Kuis Bagian.
- **Penjelasan Kode:** Menambahkan impor `XpActivityType` serta properti `$gamificationService` di akhir daftar argumen constructor.

6. Masih di `app/Services/QuizService.php`, perbarui cabang `if ($passed)` di dalam `submitAttempt()` untuk memberikan `+25 XP` dan mengevaluasi lencana baru:

```php
                    $unlockedNextUnit = [
                        'id' => $nextUnit->id,
                        'title' => $nextUnit->title,
                        'order_number' => $nextUnit->order_number,
                    ];
                }

                // + TAMBAHKAN pemberian +25 XP Kuis Bagian dan evaluasi lencana baru
                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Quiz,
                    $quiz->id,
                    GamificationService::XP_QUIZ
                );
                $newBadges = $this->gamificationService->checkAndAwardBadges($profile);
            } else {
```

**Penjelasan Kode — `app/Services/QuizService.php` (Pemberian XP Kuis & Lencana di `submitAttempt`)**
- **Fungsi & Tujuan:** Memberikan hadiah `+25 XP` satu kali untuk setiap Kuis Bagian yang lulus dan langsung memeriksa pencapaian lencana baru (seperti `first_unit`, `xp_collector_100`, dan `curriculum_master`).
- **Penjelasan Kode:** Dipanggil tepat setelah pembukaan unit berikutnya (`UnitUnlock::firstOrCreate`) di dalam cabang `if ($passed)` dan mengembalikan `$xpAwarded` serta `$newBadges` ke payload flash `quiz_result`.
- **Breakdown Query & Transaksi:**
  - `awardXpOnce($profile, XpActivityType::Quiz, $quiz->id, GamificationService::XP_QUIZ)` dan `checkAndAwardBadges($profile)` berjalan di dalam `DB::transaction()` milik `submitAttempt()`, sehingga pencatatan skor kuis, pembukaan bagian baru, XP, dan lencana bersifat atomik.

7. Buka `app/Http/Controllers/Learner/LearningPathController.php`, tambahkan impor dan injeksi `GamificationService`:

```php
use App\Models\QuizAttempt;
use App\Models\Unit;
use App\Services\AccessControlService;
// + TAMBAHKAN import GamificationService
use App\Services\GamificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LearningPathController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
        // + TAMBAHKAN injeksi GamificationService
        private GamificationService $gamificationService,
    ) {
    }
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Injeksi `GamificationService`)**
- **Fungsi & Tujuan:** Memungkinkan controller beranda Pelajar (`/learner`) menghitung total XP dan detail level untuk ditampilkan di panel kanan (`rightRail`).
- **Penjelasan Kode:** Menyuntikkan `GamificationService` melalui constructor berdampingan dengan `AccessControlService`.

8. Masih di `app/Http/Controllers/Learner/LearningPathController.php`, perbarui akhir method `index()` untuk menghitung `$totalXp` dan menyertakan `'total_xp'` serta `'level'` pada prop `summary`:

```php
        })->values();

        // + TAMBAHKAN kalkulasi total XP dan informasi level Pelajar
        $totalXp = $this->gamificationService->totalXp($profile);

        return Inertia::render('Learner/LearningPath', [
            'units' => $unitsPayload,
            'summary' => [
                // + TAMBAHKAN total_xp dan level ke payload summary
                'total_xp' => $totalXp,
                'level' => $this->gamificationService->calculateLevelInfo($totalXp),
                'completed_lessons' => $completedPublishedLessons,
                'total_lessons' => $totalPublishedLessons,
            ],
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Payload `summary` Level & XP)**
- **Fungsi & Tujuan:** Mengirimkan total XP aktual beserta struktur informasi tingkat (`level`, `title`, `progress_percent`, `next_level_xp`) ke komponen `Learner/LearningPath`.
- **Penjelasan Kode:** Memanggil `totalXp($profile)` sekali lalu meneruskannya ke `calculateLevelInfo($totalXp)` agar tidak melakukan query berulang.
- **Breakdown Query & Transaksi:**
  - `$this->gamificationService->totalXp($profile)`: Menjalankan satu query `SUM(xp_amount)` pada tabel `xp_transactions` untuk profil Pelajar yang sedang login.

9. Buka `resources/js/Pages/Learner/LearningPath.jsx`, tambahkan ikon `Sparkles` dan `BookMarked` pada impor `lucide-react`:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
// ~ UBAH impor ikon: tambahkan Sparkles dan BookMarked
import { Play, Check, Lock, Clock, Trophy, Star, Sparkles, AlertTriangle, BookMarked } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Impor Ikon `Sparkles` & `BookMarked`)**
- **Fungsi & Tujuan:** Menyediakan ikon `Sparkles` untuk lencana XP pada kartu tingkat dan ikon `BookMarked` untuk tombol pintasan Kamus Bahasa Pasan.
- **Penjelasan Kode:** Ditambahkan langsung pada baris impor dari `lucide-react`.

10. Masih di `resources/js/Pages/Learner/LearningPath.jsx`, perbarui `rightRail` di dalam komponen `LearningPath` untuk menambahkan kartu Level/XP di bagian atas dan tombol `Buka Kamus Bahasa Pasan` di bagian bawah kartu `Progres Kurikulum`:

```jsx
export default function LearningPath({ units, summary }) {
    const rightRail = (
        <div className="space-y-4">
            {/* + TAMBAHKAN kartu Tingkat & Total XP Pelajar */}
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
                {/* + TAMBAHKAN tombol pintasan ke Kamus Bahasa Pasan */}
                <div className="pt-1">
                    <TactileButton variant="neutral" href="/learner/kamus" className="w-full min-h-11 text-sm">
                        <BookMarked className="w-4 h-4" aria-hidden="true" />
                        <span>Buka Kamus Bahasa Pasan</span>
                    </TactileButton>
                </div>
            </div>
        </div>
    );
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Kartu Level/XP & Pintasan Kamus di `rightRail`)**
- **Fungsi & Tujuan:** Menampilkan ringkasan progres gamifikasi Pelajar (level, gelar, total XP, dan progres ke level berikutnya) serta akses satu klik menuju `/learner/kamus` tepat di samping jalur belajar.
- **Penjelasan Kode:**
  - Badge XP memakai token `bg-accent text-ink` agar kontras teks di atas aksen emas tetap memenuhi standar aksesibilitas.
  - `ProgressBar` memakai `tone="accent"` untuk progres level dan `tone="success"` untuk progres pelajaran terbit.
  - Tombol `TactileButton` menuju `/learner/kamus` menggunakan `min-h-11` (`>= 44px`) untuk memenuhi standar target sentuh.

### Checkpoint Verifikasi

Pastikan seluruh berkas PHP lolos pemeriksaan sintaks dan aset frontend terkompilasi tanpa galat:

```powershell
php -l app/Http/Middleware/HandleInertiaRequests.php
php -l app/Services/LearningService.php
php -l app/Services/QuizService.php
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 7.2**
- **Fungsi & Tujuan:** Memvalidasi bahwa seluruh integrasi gamifikasi lintas middleware, service, controller, dan JSX bebas galat sintaks maupun kesalahan impor.
- **Penjelasan Kode:** Keempat perintah `php -l` memeriksa sintaks PHP, sedangkan `npm run build` mengompilasi perubahan di `LearningPath.jsx`.

---

## Task 7.3: Membangun Halaman Profil, Lencana, Riwayat, dan Papan Skor Top 5 Terintegrasi

### Tujuan dan Konsep

Di PASANKU, fitur Papan Skor tidak dipisahkan menjadi halaman terpisah yang rawan sepi informasi, melainkan disematkan langsung sebagai `rightRail` pada halaman **Profil Belajar** (`/learner/profil`), sementara rute lama `/learner/papan-skor` diarahkan (*redirect*) ke `/learner/profil`. Pendekatan ini memastikan Pelajar langsung melihat tingkat kemajuannya, daftar lencana pencapaian yang sudah diraih maupun yang masih terkunci, catatan riwayat kuis dan perolehan XP, sekaligus posisinya di papan peringkat.

Seluruh perhitungan XP dan tingkat dilayani oleh `GamificationService`:
- `totalXp()` menjumlahkan kolom `xp_amount` dari `xp_transactions` milik profil terkait.
- `calculateLevelInfo()` memetakan total XP ke salah satu dari 5 tingkatan (`Pemula Pasan`, `Penjelajah Kata`, `Perangkai Kalimat`, `Penutur Muda`, dan `Penjaga Warisan`) beserta persentase progres menuju tingkat berikutnya.
- Peringkat Papan Skor dihitung dari seluruh profil berstatus `learner` dan `is_active = true`, diurutkan dari `total_xp` tertinggi lalu alfabet `full_name`. Hanya 5 peringkat teratas (`take(5)`) yang dikirim ke daftar `leaderboard`, sedangkan posisi Pelajar yang berada di peringkat lebih dari 5 tetap ditampilkan melalui `current_user_rank`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/ProfileController.php` `[BARU]`
- `resources/js/Pages/Learner/Profile.jsx` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/ProfileController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Badge;
use App\Models\Profile;
use App\Models\QuizAttempt;
use App\Models\UserBadge;
use App\Models\XpTransaction;
use App\Services\GamificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private GamificationService $gamificationService)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->profile;
        $totalXp = $this->gamificationService->totalXp($profile);
        $levelInfo = $this->gamificationService->calculateLevelInfo($totalXp);

        $awardedBadges = UserBadge::where('user_id', $profile->id)
            ->get()
            ->keyBy('badge_id');

        $badges = Badge::all()->map(function (Badge $badge) use ($awardedBadges) {
            $userBadge = $awardedBadges->get($badge->id);

            return [
                'id' => $badge->id,
                'code' => $badge->code,
                'name' => $badge->name,
                'description' => $badge->description,
                'icon' => $badge->icon,
                'earned' => $userBadge !== null,
                'awarded_at' => $userBadge?->awarded_at?->toDateTimeString(),
            ];
        })->values();

        $quizHistory = QuizAttempt::with('quiz.unit:id,title,order_number')
            ->where('user_id', $profile->id)
            ->where('status', '!=', AttemptStatus::InProgress)
            ->orderByDesc('completed_at')
            ->limit(20)
            ->get()
            ->map(fn (QuizAttempt $attempt) => [
                'id' => $attempt->id,
                'quiz_title' => $attempt->quiz?->title,
                'unit_order' => $attempt->quiz?->unit?->order_number,
                'attempt_number' => $attempt->attempt_number,
                'score' => $attempt->score,
                'status' => $attempt->status->value,
                'completed_at' => $attempt->completed_at?->toDateTimeString(),
            ])->values();

        $xpHistory = XpTransaction::where('user_id', $profile->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get()
            ->map(fn (XpTransaction $tx) => [
                'id' => $tx->id,
                'activity_type' => $tx->activity_type->value,
                'xp_amount' => $tx->xp_amount,
                'created_at' => $tx->created_at?->toDateTimeString(),
            ])->values();

        $rankings = Profile::withSum('xpTransactions as total_xp', 'xp_amount')
            ->where('role', UserRole::Learner)
            ->where('is_active', true)
            ->get()
            ->sort(function (Profile $a, Profile $b) {
                $xpA = (int) ($a->total_xp ?? 0);
                $xpB = (int) ($b->total_xp ?? 0);
                if ($xpA !== $xpB) {
                    return $xpB <=> $xpA;
                }

                return strcmp($a->full_name, $b->full_name);
            })
            ->values()
            ->map(function (Profile $learnerProfile, int $index) use ($profile) {
                $learnerXp = (int) ($learnerProfile->total_xp ?? 0);
                $learnerLevel = $this->gamificationService->calculateLevelInfo($learnerXp);

                return [
                    'rank' => $index + 1,
                    'user_id' => $learnerProfile->id,
                    'full_name' => $learnerProfile->full_name,
                    'total_xp' => $learnerXp,
                    'level' => $learnerLevel['level'],
                    'level_title' => $learnerLevel['title'],
                    'is_current_user' => $learnerProfile->id === $profile->id,
                ];
            })
            ->values();

        return Inertia::render('Learner/Profile', [
            'profile' => [
                'id' => $profile->id,
                'full_name' => $profile->full_name,
                'email' => $user->email,
                'role' => $profile->role->value,
            ],
            'level_info' => $levelInfo,
            'badges' => $badges,
            'quiz_history' => $quizHistory,
            'xp_history' => $xpHistory,
            'leaderboard' => $rankings->take(5)->values(),
            'current_user_rank' => $rankings->firstWhere('is_current_user', true),
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/ProfileController.php`**
- **Fungsi & Tujuan:** Mengumpulkan seluruh data profil belajar, progres tingkat & XP, status kepemilikan 5 lencana, riwayat Kuis Bagian, riwayat transaksi XP, serta peringkat Papan Skor Top 5 untuk dikirim ke halaman React `Learner/Profile`.
- **Penjelasan Kode:**
  - `__construct(private GamificationService $gamificationService)`: Menyuntikkan `GamificationService` untuk menghitung total XP dan informasi tingkatan secara konsisten.
  - `index(Request $request)`:
    - Menghitung `$totalXp` dan `$levelInfo` milik pengguna login.
    - Mengambil daftar lencana yang sudah diraih lalu mencocokkannya ke seluruh master `Badge` sehingga setiap lencana memiliki flag boolean `earned` dan stempel waktu `awarded_at`.
    - Memetakan riwayat Kuis Bagian (maksimal 20 percobaan selesai) dan riwayat XP (maksimal 30 transaksi terbaru) ke array ringkas dengan enum yang sudah dikonversi (`->value`).
    - Menghitung papan peringkat seluruh pelajar aktif, menandai `is_current_user`, lalu memotong 5 teratas untuk `leaderboard` (`$rankings->take(5)->values()`) sambil tetap mengekstrak posisi pengguna melalui `current_user_rank`.
    - Merender `Inertia::render('Learner/Profile', [...])` dengan 7 *props* utama (`profile`, `level_info`, `badges`, `quiz_history`, `xp_history`, `leaderboard`, `current_user_rank`).
- **Breakdown Query & Transaksi:**
  - `UserBadge::where('user_id', $profile->id)->get()->keyBy('badge_id')` dan `Badge::all()`: Mengindeks lencana milik pengguna berdasarkan `badge_id` agar pencocokan dengan tabel master `badges` berjalan O(1) di memori tanpa query berulang.
  - `QuizAttempt::with('quiz.unit:id,title,order_number')->where('user_id', $profile->id)->where('status', '!=', AttemptStatus::InProgress)->orderByDesc('completed_at')->limit(20)->get()`: Mengambil 20 percobaan kuis yang sudah selesai (`passed`/`failed`) paling baru dengan proyeksi kolom minimal pada relasi `quiz.unit`.
  - `XpTransaction::where('user_id', $profile->id)->orderByDesc('created_at')->limit(30)->get()`: Mengambil 30 riwayat perolehan XP terakhir milik pengguna.
  - `Profile::withSum('xpTransactions as total_xp', 'xp_amount')->where('role', UserRole::Learner)->where('is_active', true)->get()`: Menjalankan agregasi `SUM(xp_amount)` via subquery SQL hanya untuk akun `learner` yang aktif (`is_active = true`). Hasilnya diurutkan deterministik secara *descending* menurut `total_xp` (`$xpB <=> $xpA`), dengan *tie-breaker* abjad `strcmp($a->full_name, $b->full_name)` apabila total XP sama, lalu dipotong Top 5 (`take(5)`).

2. Buat berkas `resources/js/Pages/Learner/Profile.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, router } from '@inertiajs/react';
import { Award, LogOut, Sparkles, Lock, Trophy } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import ProgressBar from '../../Components/UI/ProgressBar';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';

const ACTIVITY_TYPE_LABELS = {
    lesson: 'Pelajaran',
    remedial: 'Remedial',
    quiz: 'Kuis',
};

function getRankBadgeClass(rank) {
    if (rank === 1) {
        return 'bg-accent text-ink border border-accent-border';
    }
    if (rank <= 3) {
        return 'bg-accent-tint text-ink border border-accent-border';
    }

    return 'bg-surface-soft text-ink-soft border border-border-subtle';
}

export default function Profile({
    profile,
    level_info,
    badges,
    quiz_history,
    xp_history,
    leaderboard = [],
    current_user_rank = null,
}) {
    const leaderboardRail = (
        <aside className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4">
            <div className="flex items-start gap-3">
                <div className="w-10 h-10 rounded-[12px] bg-accent-tint border border-accent-border flex items-center justify-center shrink-0">
                    <Trophy className="w-5 h-5 text-ink" aria-hidden="true" />
                </div>
                <div>
                    <h2 className="font-display text-lg font-bold text-ink leading-tight">
                        Papan Skor
                    </h2>
                    <p className="text-xs text-ink-soft mt-0.5">
                        5 teratas berdasarkan Total XP
                    </p>
                </div>
            </div>

            {leaderboard.length === 0 ? (
                <p className="text-sm text-ink-soft">
                    Belum ada peserta di papan skor.
                </p>
            ) : (
                <div className="space-y-2">
                    {leaderboard.map((entry) => (
                        <div
                            key={entry.user_id}
                            className={`px-3 py-2.5 rounded-[12px] flex items-center justify-between gap-2.5 ${
                                entry.is_current_user
                                    ? 'bg-surface-highlight border border-border-subtle'
                                    : 'bg-surface-soft border border-border-subtle/70'
                            }`}
                        >
                            <div className="flex items-center gap-2.5 min-w-0">
                                <span
                                    className={`w-7 h-7 rounded-[8px] flex items-center justify-center text-xs font-bold shrink-0 ${getRankBadgeClass(entry.rank)}`}
                                >
                                    #{entry.rank}
                                </span>
                                <div className="min-w-0">
                                    <p className="text-sm font-semibold text-ink truncate">
                                        {entry.full_name} {entry.is_current_user ? '(Kamu)' : ''}
                                    </p>
                                    <p className="text-[11px] text-ink-soft truncate">
                                        Tingkat {entry.level}: {entry.level_title}
                                    </p>
                                </div>
                            </div>
                            <span className="inline-flex items-center gap-1 px-2 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold shrink-0">
                                {entry.total_xp} XP
                            </span>
                        </div>
                    ))}
                </div>
            )}

            {current_user_rank && current_user_rank.rank > 5 && (
                <div className="pt-3 border-t border-border-subtle flex items-center justify-between gap-2 text-xs">
                    <span className="font-semibold text-ink-soft">
                        Peringkat kamu
                    </span>
                    <div className="flex items-center gap-2">
                        <span className="font-bold text-ink">#{current_user_rank.rank}</span>
                        <span className="px-2 py-0.5 rounded-[8px] bg-accent text-ink font-bold">
                            {current_user_rank.total_xp} XP
                        </span>
                    </div>
                </div>
            )}
        </aside>
    );

    return (
        <AppLayout rightRail={leaderboardRail}>
            <Head title="Profil Belajar" />

            <div className="space-y-6">
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold text-ink">{profile.full_name}</h1>
                        <p className="text-sm text-ink-soft">{profile.email}</p>
                    </div>
                    <TactileButton variant="neutral" onClick={() => router.post('/logout')}>
                        <LogOut className="w-4 h-4" aria-hidden="true" />
                        <span>Keluar</span>
                    </TactileButton>
                </div>

                {/* Tingkat & XP */}
                <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                                Tingkat {level_info.level}
                            </p>
                            <h2 className="font-display text-xl font-bold text-ink">{level_info.title}</h2>
                        </div>
                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] bg-accent text-ink text-sm font-bold">
                            <Sparkles className="w-4 h-4" aria-hidden="true" />
                            {level_info.total_xp} XP
                        </span>
                    </div>
                    <ProgressBar value={level_info.progress_percent} max={100} tone="accent" label="Progres XP tingkat" />
                    <p className="text-xs text-ink-soft">
                        {level_info.next_level_xp
                            ? `${level_info.total_xp} / ${level_info.next_level_xp} XP menuju tingkat berikutnya`
                            : 'Selamat, kamu berada di tingkat tertinggi!'}
                    </p>
                </div>

                {/* Lencana */}
                <section className="space-y-3">
                    <h2 className="font-display text-lg font-bold text-ink">Lencana Pencapaian</h2>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        {badges.map((badge) => (
                            <div
                                key={badge.id}
                                className={`rounded-[16px] border p-4 space-y-1.5 ${
                                    badge.earned
                                        ? 'bg-accent-tint border-accent-border'
                                        : 'bg-surface-soft border-border-subtle opacity-75'
                                }`}
                            >
                                <div className="flex items-center gap-2 font-bold text-ink">
                                    {badge.earned ? (
                                        <Award className="w-5 h-5 text-accent-lip shrink-0" aria-hidden="true" />
                                    ) : (
                                        <Lock className="w-4 h-4 text-ink-soft shrink-0" aria-hidden="true" />
                                    )}
                                    <span>{badge.name}</span>
                                </div>
                                <p className="text-xs text-ink-soft">{badge.description}</p>
                            </div>
                        ))}
                    </div>
                </section>

                {/* Riwayat Kuis & XP */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <section className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                        <h2 className="font-display text-lg font-bold text-ink">Riwayat Kuis Bagian</h2>
                        {quiz_history.length === 0 ? (
                            <p className="text-sm text-ink-soft">Belum ada percobaan Kuis Bagian.</p>
                        ) : (
                            <div className="divide-y divide-border-subtle">
                                {quiz_history.map((item) => (
                                    <div key={item.id} className="py-2.5 flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-ink">{item.quiz_title}</p>
                                            <p className="text-xs text-ink-soft">
                                                Percobaan #{item.attempt_number} | Nilai: {item.score}
                                            </p>
                                        </div>
                                        <StatusBadge status={item.status} />
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                        <h2 className="font-display text-lg font-bold text-ink">Riwayat XP</h2>
                        {xp_history.length === 0 ? (
                            <p className="text-sm text-ink-soft">Belum ada transaksi XP.</p>
                        ) : (
                            <div className="divide-y divide-border-subtle">
                                {xp_history.map((tx) => (
                                    <div key={tx.id} className="py-2.5 flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-ink">
                                                {ACTIVITY_TYPE_LABELS[tx.activity_type] ?? tx.activity_type}
                                            </p>
                                            <p className="text-xs text-ink-soft">{tx.created_at}</p>
                                        </div>
                                        <span className="px-2.5 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                            +{tx.xp_amount} XP
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Learner/Profile.jsx`**
- **Fungsi & Tujuan:** Menampilkan halaman **Profil Belajar** yang menyatukan identitas akun, progres tingkat & XP, koleksi lencana, riwayat kuis & XP, serta panel **Papan Skor Top 5** di sisi kanan (`rightRail`) `AppLayout`.
- **Penjelasan Kode:**
  - `ACTIVITY_TYPE_LABELS`: Peta terjemahan tipe aktivitas XP (`lesson` → `Pelajaran`, `remedial` → `Remedial`, `quiz` → `Kuis`) agar label UI berbahasa Indonesia yang jelas.
  - `getRankBadgeClass(rank)`: Helper penentu gaya lencana peringkat (`#1` memakai `bg-accent text-ink`, `#2`–`#3` memakai `bg-accent-tint text-ink`, lainnya `bg-surface-soft text-ink-soft`).
  - `leaderboardRail`: Elemen `<aside>` yang diteruskan ke prop `rightRail` pada `AppLayout`. Merender daftar `leaderboard` Top 5 dengan sorotan `bg-surface-highlight` dan penanda `(Kamu)` untuk `entry.is_current_user`. Jika `current_user_rank && current_user_rank.rank > 5`, blok ringkasan **Peringkat kamu** ditampilkan di bagian bawah kartu.
  - **Kartu Utama:**
    - Header profil berisi nama lengkap, email, dan tombol **Keluar** (`TactileButton` memanggil `router.post('/logout')`).
    - Kartu **Tingkat & XP** menampilkan `level_info.level`, `level_info.title`, lencana XP aksesibel (`bg-accent text-ink`), komponen `<ProgressBar />`, dan sisa XP menuju tingkat berikutnya.
    - Bagian **Lencana Pencapaian** merender grid responsif 1–3 kolom; lencana yang diraih menampilkan ikon `Award` dan latar `bg-accent-tint`, sedangkan yang belum diraih menampilkan ikon `Lock` dan opasitas redup (status tidak hanya mengandalkan warna).
    - Grid 2 kolom bagian bawah menampilkan **Riwayat Kuis Bagian** (`<StatusBadge />`) dan **Riwayat XP** dengan *empty state* tekstual masing-masing.

### Checkpoint Verifikasi

Pastikan controller bebas galat sintaks PHP dan bundel React terkompilasi:

```powershell
php -l app/Http/Controllers/Learner/ProfileController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 7.3**
- **Fungsi & Tujuan:** Memvalidasi sintaks `ProfileController.php` dan memastikan halaman `Profile.jsx` terkompilasi bersih oleh Vite.
- **Penjelasan Kode:** `php -l` memeriksa parser PHP pada controller, sementara `npm run build` mengompilasi bundel React dan Tailwind CSS v4.

---

## Task 7.4: Membangun Halaman Kamus Pelajar (`/learner/kamus`)

### Tujuan dan Konsep

Tabel `vocabularies` di PASANKU menampung dua jenis kosakata yang memiliki siklus hidup berbeda:

1. **Kosakata materi pelajaran (`first_lesson_id` terisi UUID pelajaran):** Kosakata yang muncul saat Admin menyusun materi pelajaran melalui `LessonBuilder`.
2. **Kosakata kamus mandiri (`first_lesson_id = null`):** Entri kamus yang dikelola Admin melalui menu Kelola Kamus dan disetujui Validator. Model `Vocabulary` menyediakan *query scope* `scopeDictionary()` yang menyaring `whereNull('first_lesson_id')`.

Pada sisi Pelajar (`/learner/kamus`), `Learner\DictionaryController` bersifat baca-saja (*read-only*) dan hanya menampilkan entri kamus mandiri yang sudah berstatus `ContentStatus::Approved`, lengkap dengan daftar indeks huruf awal yang tersedia dan pencarian *real-time* di `Learner/Dictionary.jsx`. *(Layanan pengelolaan entri kamus `DictionaryService` untuk Admin dan Validator baru dibuat khusus di Modul 08–09.)*

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/DictionaryController.php` `[BARU]`
- `resources/js/Pages/Learner/Dictionary.jsx` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/DictionaryController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Vocabulary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DictionaryController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $letter = mb_strtoupper(trim((string) $request->query('letter', '')));

        $approved = Vocabulary::dictionary()
            ->where('validation_status', ContentStatus::Approved)
            ->get();

        $letters = $approved
            ->map(fn (Vocabulary $v) => mb_strtoupper(mb_substr($v->pasan_word, 0, 1)))
            ->unique()
            ->sort()
            ->values();

        $vocabularies = $approved
            ->filter(function (Vocabulary $v) use ($q, $letter) {
                if ($letter !== '' && mb_strtoupper(mb_substr($v->pasan_word, 0, 1)) !== $letter) {
                    return false;
                }

                return $q === ''
                    || mb_stripos($v->pasan_word, $q) !== false
                    || mb_stripos($v->indonesian_meaning, $q) !== false;
            })
            ->sortBy(fn (Vocabulary $v) => mb_strtolower($v->pasan_word))
            ->map(fn (Vocabulary $v) => [
                'id' => $v->id,
                'pasan_word' => $v->pasan_word,
                'indonesian_meaning' => $v->indonesian_meaning,
                'source_note' => $v->source_note,
            ])
            ->values();

        return Inertia::render('Learner/Dictionary', [
            'vocabularies' => $vocabularies,
            'letters' => $letters,
            'filters' => [
                'q' => $q,
                'letter' => $letter,
            ],
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/DictionaryController.php`**
- **Fungsi & Tujuan:** Melayani halaman **Kamus Bahasa Pasan** sisi Pelajar (`/learner/kamus`) dengan memastikan hanya kosakata kamus mandiri berstatus `approved` yang pernah tampil, lengkap dengan daftar indeks huruf awal dan pencarian kata.
- **Penjelasan Kode:**
  - `index(Request $request)`:
    - Membersihkan parameter query `q` (`trim`) dan `letter` (`mb_strtoupper(trim(...))`).
    - Membentuk daftar huruf awal unik `$letters` dari seluruh kosakata `approved` **sebelum** filter `q` dan `letter` diterapkan, sehingga chip abjad di antarmuka tetap lengkap saat pengguna menyaring huruf tertentu.
    - Menyaring koleksi `$approved` berdasarkan kecocokan huruf pertama (`mb_substr(..., 0, 1)`) dan pencarian substring *case-insensitive* multibyte (`mb_stripos`) pada `pasan_word` maupun `indonesian_meaning`.
    - Mengurutkan hasil secara abjad (`sortBy(fn ($v) => mb_strtolower($v->pasan_word))`) dan memetakan hanya 4 kolom publik (`id`, `pasan_word`, `indonesian_meaning`, `source_note`) ke `Inertia::render('Learner/Dictionary', ...)`.
- **Breakdown Query & Transaksi:**
  - `Vocabulary::dictionary()->where('validation_status', ContentStatus::Approved)->get()`: Memanfaatkan *local scope* `dictionary()` (`whereNull('first_lesson_id')`) dan filter eksplisit `validation_status = Approved` di level SQL sehingga entri `draft`, `pending_review`, `changes_requested`, maupun kosakata materi pelajaran tidak pernah terbaca ke halaman Pelajar. Pencarian substring dan filter huruf dilakukan pada koleksi hasil query dengan `mb_stripos` agar konsisten dengan daftar `$letters` yang utuh dan aman untuk karakter multibyte tanpa query `LIKE` berulang.

2. Buat berkas `resources/js/Pages/Learner/Dictionary.jsx` dengan isi lengkap berikut:

```jsx
import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Search, CheckCircle2 } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import EmptyState from '../../Components/UI/EmptyState';

export default function Dictionary({ vocabularies, letters, filters }) {
    const [q, setQ] = useState(filters.q || '');

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get(
                    '/learner/kamus',
                    { q, letter: filters.letter },
                    { preserveState: true, replace: true }
                );
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const chips = [{ key: '', label: 'Semua' }, ...letters.map((l) => ({ key: l, label: l }))];

    return (
        <AppLayout>
            <Head title="Kamus Bahasa Pasan" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Kamus Bahasa Pasan
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Cari kosakata Bahasa Pasan yang sudah divalidasi oleh penutur, diurutkan sesuai abjad.
                    </p>
                </div>

                <div className="space-y-3">
                    <div className="relative">
                        <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <label htmlFor="dict_search" className="sr-only">
                            Cari kosakata Bahasa Pasan atau arti Indonesia
                        </label>
                        <input
                            id="dict_search"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari kata Bahasa Pasan atau arti Indonesia..."
                            className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2" role="group" aria-label="Filter huruf awal">
                        {chips.map((chip) => (
                            <button
                                key={chip.key || 'semua'}
                                type="button"
                                onClick={() =>
                                    router.get(
                                        '/learner/kamus',
                                        { q, letter: chip.key },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className={`min-h-11 min-w-11 px-4 rounded-[10px] text-sm font-bold border ${
                                    (filters.letter || '') === chip.key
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
                        title="Belum ada kosakata ditemukan"
                        description="Kosakata akan muncul di sini setelah ditambahkan Admin dan disetujui Validator."
                    />
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        {vocabularies.map((v) => (
                            <article key={v.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-2">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h2 className="font-bold text-lg text-ink">{v.pasan_word}</h2>
                                        <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                    </div>
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-[8px] bg-success-tint border border-success text-success text-xs font-semibold shrink-0">
                                        <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                        <span>Tervalidasi</span>
                                    </span>
                                </div>
                                {v.source_note && <p className="text-xs text-ink-soft">{v.source_note}</p>}
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Learner/Dictionary.jsx`**
- **Fungsi & Tujuan:** Menyediakan antarmuka pencarian kosakata *real-time* dan filter chip abjad untuk Pelajar di dalam `AppLayout`.
- **Penjelasan Kode:**
  - **State & Debounce Pencarian:** State lokal `q` diinisialisasi dari `filters.q`. Hook `useEffect` memasang `setTimeout` 300ms yang memanggil `router.get('/learner/kamus', { q, letter: filters.letter }, { preserveState: true, replace: true })` hanya ketika `q` berubah dari `filters.q`, serta membersihkan timer lewat `clearTimeout` agar tidak memicu permintaan jaringan pada setiap ketukan tombol.
  - **Chip Filter Huruf Awal:** Array `chips` menggabungkan `{ key: '', label: 'Semua' }` dengan seluruh `letters` dari server. Setiap tombol chip memenuhi target sentuh minimal 44px (`min-h-11 min-w-11`), berada di dalam `<div role="group" aria-label="Filter huruf awal">`, dan memicu `router.get` dengan `preserveState: true, replace: true` agar riwayat browser tidak penuh.
  - **Input Aksesibel & Tampilan Hasil:** Kotak pencarian memakai `<label htmlFor="dict_search" className="sr-only">` dan `type="search"`. Jika `vocabularies.length === 0`, komponen merender `<EmptyState />`; jika ada data, merender grid 1–2 kolom berisi `<article>` untuk setiap kosakata dengan `pasan_word`, `indonesian_meaning`, lencana `Tervalidasi` (ikon `CheckCircle2` + teks), dan `source_note` opsional.

### Checkpoint Verifikasi

Pastikan controller tersimpan tanpa error sintaks PHP dan bundel React terkompilasi:

```powershell
php -l app/Http/Controllers/Learner/DictionaryController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 7.4**
- **Fungsi & Tujuan:** Memastikan tidak ada galat sintaks pada `DictionaryController.php` serta memastikan komponen `Dictionary.jsx` terkompilasi bersih oleh Vite.
- **Penjelasan Kode:** `php -l` memeriksa sintaks PHP, sedangkan `npm run build` membundel halaman React baru ke `public/build/`.

---

## Task 7.5: Mendaftarkan Rute Kamus & Profil, Memperbarui Asersi XP, dan Menjalankan `GamificationAndLearnerPagesTest`

### Tujuan dan Konsep

Seluruh fitur sisi Pelajar kini lengkap: jalur belajar, pemutar pelajaran, kuis bagian, remedial adaptif, halaman profil/gamifikasi, dan kamus Bahasa Pasan. Pada task terakhir Modul 07 ini kita:
1. Mendaftarkan `/learner/kamus`, `/learner/papan-skor` (*redirect* ke profil), dan `/learner/profil` ke grup rute `learner` di `routes/web.php`.
2. Memperbarui `tests/Feature/LessonLearningAndSecurityTest.php` dan `tests/Feature/QuizAndRemedialTest.php` untuk menguji pemberian XP anti-duplikasi (`+10 XP` pelajaran, `+0 XP` saat diulang, `+5 XP` per remedial, `+25 XP` kuis bagian, total `40 XP`).
3. Menulis `tests/Feature/GamificationAndLearnerPagesTest.php` untuk menguji isolasi kamus tervalidasi, redirect `/learner/papan-skor`, perhitungan XP/lencana di profil, serta pembatasan Papan Skor Top 5.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` `[UBAH]`
- `tests/Feature/LessonLearningAndSecurityTest.php` `[UBAH]`
- `tests/Feature/QuizAndRemedialTest.php` `[UBAH]`
- `tests/Feature/GamificationAndLearnerPagesTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buka `routes/web.php`, tambahkan impor `DictionaryController` dan `ProfileController` di bagian atas berkas:

```php
// + TAMBAHKAN import DictionaryController
use App\Http\Controllers\Learner\DictionaryController;
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
// + TAMBAHKAN import ProfileController
use App\Http\Controllers\Learner\ProfileController;
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
```

**Penjelasan Kode — `routes/web.php` (Impor `DictionaryController` & `ProfileController`)**
- **Fungsi & Tujuan:** Mengimpor controller halaman Kamus Pelajar dan Profil Belajar ke berkas peta rute utama.
- **Penjelasan Kode:** Diletakkan berurutan secara alfabetis di antara daftar controller namespace `App\Http\Controllers\Learner\*`.

2. Masih di `routes/web.php`, lengkapi grup rute `learner` dengan menambahkan rute `learner.dictionary`, `learner.leaderboard`, dan `learner.profile`:

```php
    Route::get('/quizzes/{unit}', [LearnerQuizController::class, 'show'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/submit', [LearnerQuizController::class, 'submit'])->name('quizzes.submit');

    // + TAMBAHKAN rute kamus, pengalihan papan skor, dan profil Pelajar
    Route::get('/kamus', [DictionaryController::class, 'index'])->name('dictionary');
    Route::redirect('/papan-skor', '/learner/profil')->name('leaderboard');
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile');
});
```

**Penjelasan Kode — `routes/web.php` (Rute Kamus, Papan Skor, dan Profil Pelajar)**
- **Fungsi & Tujuan:** Melengkapi grup rute `learner` (yang dilindungi middleware `auth` dan `role:learner`) dengan tiga titik masuk terakhir sisi Pelajar.
- **Penjelasan Kode:**
  - `GET /learner/kamus` (`learner.dictionary`) menuju `DictionaryController@index`.
  - `Route::redirect('/papan-skor', '/learner/profil')` (`learner.leaderboard`) menjaga tautan lama `/learner/papan-skor` tetap berfungsi dengan mengalihkannya otomatis ke `/learner/profil` tempat Papan Skor Top 5 terintegrasi.
  - `GET /learner/profil` (`learner.profile`) menuju `ProfileController@index`.

3. Buka `tests/Feature/LessonLearningAndSecurityTest.php`, tambahkan impor `XpTransaction` dan perbarui asersi XP pada tiga percobaan belajar (gagal `0 XP`, lulus pertama `+10 XP`, ulang lulus `+0 XP`, dan total `XpTransaction::sum('xp_amount') === 10`):

```php
use App\Models\LessonAttempt;
use App\Models\Unit;
use App\Models\User;
// + TAMBAHKAN import model XpTransaction
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (Impor `XpTransaction`)**
- **Fungsi & Tujuan:** Mengimpor model `XpTransaction` agar feature test dapat memeriksa saldo XP total langsung dari tabel `xp_transactions`.
- **Penjelasan Kode:** Ditambahkan di blok `use App\Models\*` tepat sebelum `Database\Seeders\BadgeSeeder`.

```php
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attemptId])
        // ~ UBAH tambahkan asersi xp_awarded === 0 saat gagal
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'failed' && $res['xp_awarded'] === 0);

    // Attempt 2: pass (>= 75) -> +10 XP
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
        // ~ UBAH tambahkan asersi xp_awarded === 10 saat lulus pertama
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 10);

    // Attempt 3: repeat pass -> +0 XP
    $this->get("/learner/lessons/{$lesson1->id}")->assertOk();
    $attempt3Id = LessonAttempt::orderByDesc('attempt_number')->firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt3Id,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'B'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt3Id,
        'question_id' => $wordOrderQuestion->id,
        'response_data' => ['ordered_words' => ['W2', 'W1']],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attempt3Id])
        // ~ UBAH tambahkan asersi xp_awarded === 0 saat ulang lulus
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 0);

    // + TAMBAHKAN asersi total XP tetap 10 di tabel xp_transactions
    expect(XpTransaction::where('user_id', $learner->id)->sum('xp_amount'))->toBe(10);
});
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (Asersi Anti-Duplikasi XP Pelajaran)**
- **Fungsi & Tujuan:** Memastikan aturan domain anti-duplikasi XP pelajaran berjalan utuh saat request HTTP nyata dijalankan: `0 XP` saat gagal, `+10 XP` saat lulus pertama kali, dan `+0 XP` saat pelajaran yang sama diulang.
- **Penjelasan Kode:** Memperbarui ketiga assertion `assertSessionHas('lesson_result', ...)` untuk memeriksa `$res['xp_awarded']` sekaligus memeriksa total saldo XP di database.
- **Breakdown Query & Transaksi:**
  - `XpTransaction::where('user_id', $learner->id)->sum('xp_amount')`: Memverifikasi langsung di tabel `xp_transactions` bahwa tidak ada baris transaksi XP ganda yang tercipta meskipun Pelajar lulus ulang pada pelajaran yang sama.

4. Buka `tests/Feature/QuizAndRemedialTest.php`, tambahkan impor `XpTransaction` dan perbarui asersi XP remedial (`+5 XP`) serta Kuis Bagian (`+25 XP`, total `40 XP`):

```php
use App\Models\UnitQuiz;
use App\Models\UnitUnlock;
use App\Models\User;
// + TAMBAHKAN import model XpTransaction
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (Impor `XpTransaction`)**
- **Fungsi & Tujuan:** Mengimpor model `XpTransaction` agar pengujian Kuis Bagian dan Remedial dapat memverifikasi total perolehan XP di database.
- **Penjelasan Kode:** Ditambahkan di blok impor model pada bagian atas berkas tes.

```php
        $this->post("/learner/lessons/{$remedial->lesson_id}/finish", [
            'attempt_id' => $remAttempt->id,
        // ~ UBAH tambahkan asersi xp_awarded === 5 per remedial
        ])->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 5);

        expect($remedial->fresh()->status)->toBe(RemedialStatus::Completed);
        expect(LearnerLessonProgress::where('user_id', $user->id)->where('lesson_id', $remedial->lesson_id)->first()->best_score)->toBe(100.0);
    }

    // Quiz retake unlocked & pass unlocks Unit 2 + 25 XP
    $this->get("/learner/quizzes/{$unit1->id}")->assertOk();
    $attempt2 = QuizAttempt::orderByDesc('attempt_number')->firstOrFail();

    $correctResponses = $quizQuestions->map(fn ($qq) => [
        'question_id' => $qq->id,
        'response_data' => ['selected_option' => 'A'],
    ])->toArray();

    $this->post("/learner/quizzes/{$unit1->id}/submit", [
        'attempt_id' => $attempt2->id,
        'responses' => $correctResponses,
    // ~ UBAH tambahkan asersi xp_awarded === 25 saat lulus kuis
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 25);

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeTrue();
    // + TAMBAHKAN asersi total XP = 40 (3x5 remedial + 25 kuis)
    expect(XpTransaction::where('user_id', $user->id)->sum('xp_amount'))->toBe(40); // 3*5 remedial + 25 quiz
});
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (Asersi XP Remedial & Kuis Bagian)**
- **Fungsi & Tujuan:** Mengonfirmasi bahwa penyelesaian setiap remedial adaptif memberi `+5 XP`, kelulusan Kuis Bagian memberi `+25 XP`, dan total transaksi XP di database berjumlah tepat `40`.
- **Penjelasan Kode:** Menambahkan pengecekan `$res['xp_awarded'] === 5` di dalam loop remedial, `$res['xp_awarded'] === 25` saat lulus kuis ulang, serta `expect(...)->toBe(40)` di akhir skenario.
- **Breakdown Query & Transaksi:**
  - `XpTransaction::where('user_id', $user->id)->sum('xp_amount')`: Mengagregasi seluruh baris XP milik Pelajar uji (`3 × 5` dari `XpActivityType::Remedial` + `25` dari `XpActivityType::Quiz` = `40`) setelah seluruh transaksi selesai.

5. Buat berkas `tests/Feature/GamificationAndLearnerPagesTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Enums\XpActivityType;
use App\Models\Profile;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vocabulary;
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('dictionary only exposes approved vocabularies to learner and leaderboard/profile render xp accurately', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();

    Vocabulary::create([
        'unit_id' => $unit1->id,
        'pasan_word' => 'KataTervalidasi',
        'indonesian_meaning' => 'Arti tervalidasi',
        'validation_status' => ContentStatus::Approved,
    ]);
    Vocabulary::create([
        'unit_id' => $unit1->id,
        'pasan_word' => 'KataDrafRahasia',
        'indonesian_meaning' => 'Belum tervalidasi',
        'validation_status' => ContentStatus::Draft,
    ]);

    $user1 = User::create(['email' => 'top@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $user1->id, 'full_name' => 'Juara Satu', 'role' => UserRole::Learner, 'is_active' => true]);
    XpTransaction::create([
        'user_id' => $user1->id,
        'activity_type' => XpActivityType::Quiz,
        'reference_id' => Str::uuid()->toString(),
        'xp_amount' => 25,
        'created_at' => now(),
    ]);

    $user2 = User::create(['email' => 'me@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $user2->id, 'full_name' => 'Saya Belajar', 'role' => UserRole::Learner, 'is_active' => true]);
    XpTransaction::create([
        'user_id' => $user2->id,
        'activity_type' => XpActivityType::Lesson,
        'reference_id' => Str::uuid()->toString(),
        'xp_amount' => 10,
        'created_at' => now(),
    ]);

    $this->actingAs($user2);

    $this->get('/learner/kamus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Dictionary')
        ->has('vocabularies', 1)
        ->where('vocabularies.0.pasan_word', 'KataTervalidasi')
    );

    $this->get('/learner/papan-skor')->assertRedirect('/learner/profil');

    $this->get('/learner/profil')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Profile')
        ->where('level_info.total_xp', 10)
        ->has('badges', 5)
        ->has('leaderboard', 2)
        ->where('leaderboard.0.full_name', 'Juara Satu')
        ->where('leaderboard.1.is_current_user', true)
        ->where('current_user_rank.rank', 2)
    );
});

test('profile leaderboard is capped at top 5 while exposing current user rank outside top 5', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);

    $learners = [];
    for ($i = 1; $i <= 7; $i++) {
        $user = User::create([
            'email' => "learner{$i}@example.com",
            'password' => Hash::make('password123'),
        ]);
        Profile::create([
            'id' => $user->id,
            'full_name' => "Learner {$i}",
            'role' => UserRole::Learner,
            'is_active' => true,
        ]);
        XpTransaction::create([
            'user_id' => $user->id,
            'activity_type' => XpActivityType::Lesson,
            'reference_id' => Str::uuid()->toString(),
            'xp_amount' => (8 - $i) * 10,
            'created_at' => now(),
        ]);
        $learners[$i] = $user;
    }

    $this->actingAs($learners[7]);

    $this->get('/learner/profil')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Profile')
        ->has('leaderboard', 5)
        ->where('leaderboard.0.full_name', 'Learner 1')
        ->where('leaderboard.4.full_name', 'Learner 5')
        ->where('current_user_rank.rank', 7)
        ->where('current_user_rank.total_xp', 10)
    );
});
```

**Penjelasan Kode — `tests/Feature/GamificationAndLearnerPagesTest.php`**
- **Fungsi & Tujuan:** Memverifikasi integrasi fitur kamus, pengalihan papan skor, perhitungan XP/lencana, serta pembatasan Papan Skor Top 5 menggunakan Pest dan `AssertableInertia`.
- **Penjelasan Kode:**
  - **Tes 1 (`dictionary only exposes approved vocabularies to learner and leaderboard/profile render xp accurately`):**
    - Menyiapkan 1 kosakata `Approved` (`KataTervalidasi`), 1 kosakata `Draft` (`KataDrafRahasia`), serta 2 pengguna `learner` aktif (`Juara Satu` dengan `25 XP` dan `Saya Belajar` dengan `10 XP`).
    - Memverifikasi `GET /learner/kamus` hanya mengirim tepat 1 entri (`KataTervalidasi`), `GET /learner/papan-skor` mengembalikan redirect ke `/learner/profil`, dan `GET /learner/profil` merender `Learner/Profile` dengan `level_info.total_xp = 10`, 5 `badges`, 2 entri `leaderboard` berurutan, serta `current_user_rank.rank = 2`.
  - **Tes 2 (`profile leaderboard is capped at top 5 while exposing current user rank outside top 5`):**
    - Membuat 7 akun `learner` aktif dengan XP menurun dari `70` (`Learner 1`) hingga `10` (`Learner 7`), lalu login sebagai `Learner 7`.
    - Memverifikasi `GET /learner/profil` membatasi array `leaderboard` tepat 5 entri (`Learner 1` s.d. `Learner 5`), sementara `current_user_rank` tetap menampilkan `rank = 7` dan `total_xp = 10`.
- **Breakdown Query & Transaksi:**
  - `Unit::where('order_number', 1)->firstOrFail()`, `Vocabulary::create([...])`, `User::create([...])`, `Profile::create([...])`, dan `XpTransaction::create([...])`: Membentuk data uji langsung di database tes agar query agregasi `withSum` di `ProfileController` dan filter `Vocabulary::dictionary()->where('validation_status', ContentStatus::Approved)` di `DictionaryController` teruji secara nyata.

### Checkpoint Verifikasi

Jalankan seluruh suite pengujian yang menyentuh gamifikasi, pelajaran, kuis/remedial, dan halaman Pelajar, lalu kompilasi bundel frontend:

```powershell
php artisan test --filter=GamificationServiceTest
php artisan test --filter=LessonLearningAndSecurityTest
php artisan test --filter=QuizAndRemedialTest
php artisan test --filter=GamificationAndLearnerPagesTest
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 7.5**
- **Fungsi & Tujuan:** Memastikan integrasi gamifikasi, profil, papan skor, dan kamus Pelajar bekerja konsisten bersama alur belajar pelajaran dan kuis bagian yang telah dibangun di Modul 05–06.
- **Penjelasan Kode:** Keempat perintah `php artisan test --filter=...` memverifikasi unit test `GamificationService` dan seluruh feature test sisi Pelajar, sementara `npm run build` memastikan seluruh halaman React Pelajar terkompilasi bersih ke `public/build/`.

---

[Sebelumnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 08](./08-panel-admin-kurikulum-dan-validator.md)
