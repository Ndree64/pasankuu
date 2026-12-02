[Sebelumnya: Modul 04](./04-inc1d-kuis-unit-dan-buka-bagian-berikutnya.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 06](./06-inc2-rekomendasi-adaptif-dan-remedial.md)

# Modul 05 (Increment 1E): Gamifikasi, Profil Belajar, dan Kamus Digital

Modul ini adalah **penutup Increment 1**: kita melengkapi seluruh pengalaman utama Pelajar dengan sistem **Gamifikasi** (`+10 XP` per pelajaran reguler, `+25 XP` per kuis bagian, 5 tingkatan level Bahasa Pasan, dan 5 lencana pencapaian), halaman **Profil Belajar** yang menyatukan Papan Skor Top 5, serta **Kamus Digital Bahasa Pasan** *real-time* yang hanya menampilkan kosakata tervalidasi (`approved`).

> **Catatan Arsitektur Increment 1E:**
> - Seluruh pemberian XP dan pengecekan lencana dijalankan secara atomik di dalam `DB::transaction()` milik `LearningService` dan `QuizService`, serta dilindungi *unique constraint* pada tabel `xp_transactions` (`user_id`, `activity_type`, `reference_id`) sehingga XP tidak pernah ganda meskipun aktivitas diulang.
> - Pada `GamificationService::checkAndAwardBadges()`, pengecekan lencana `comeback_learner` otomatis aktif ketika model `RemedialAssignment` tersedia pada **Increment 2 (Modul 06)**.

Buat branch Git khusus Increment 1E dari branch `inc-1d-unit-quiz`:

```powershell
git checkout -b inc-1e-gamifikasi-kamus
```

**Penjelasan Kode — Persiapan Branch Git Increment 1E**
- **Fungsi & Tujuan:** Mengisolasi pembangunan fitur gamifikasi, halaman profil + papan skor, dan kamus Pelajar pada branch `inc-1e-gamifikasi-kamus`.
- **Penjelasan Kode:** `git checkout -b` membuat branch baru di atas state akhir Increment 1D.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database pada pembuatan branch Git.

---

## Task 5.1: Enum, Migrasi, Model, dan Seeder Gamifikasi (`XpTransaction`, `Badge`, `UserBadge`)

### Tujuan dan Konsep

Untuk mencatat perolehan XP dan koleksi lencana tanpa mengubah tabel yang sudah ada, kita menambahkan satu migrasi *append-only* (`2026_01_01_000006_create_gamification_tables.php`) beserta enum `XpActivityType`, tiga model (`XpTransaction`, `Badge`, `UserBadge`), perluasan relasi pada `Profile`, dan `BadgeSeeder` berisi 5 lencana resmi Pasanku.

### Berkas yang Dibuat atau Diubah

- `app/Enums/XpActivityType.php` `[BARU]`
- `database/migrations/2026_01_01_000006_create_gamification_tables.php` `[BARU]`
- `app/Models/XpTransaction.php` `[BARU]`
- `app/Models/Badge.php` `[BARU]`
- `app/Models/UserBadge.php` `[BARU]`
- `app/Models/Profile.php` `[UBAH]`
- `database/seeders/BadgeSeeder.php` `[BARU]`
- `database/seeders/DatabaseSeeder.php` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buat enum `app/Enums/XpActivityType.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Enums;

enum XpActivityType: string
{
    case Lesson = 'lesson';
    case Remedial = 'remedial';
    case Quiz = 'quiz';
}
```

**Penjelasan Kode — `app/Enums/XpActivityType.php`**
- **Fungsi & Tujuan:** Mendefinisikan Backed String Enum untuk jenis aktivitas sumber XP agar seluruh service, model, dan pengujian bebas dari string mentah.
- **Penjelasan Kode:** Tiga kasus enum (`lesson`, `remedial`, `quiz`) sesuai dengan kolom `activity_type` di tabel `xp_transactions`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; nilai string enum dipetakan oleh Eloquent cast pada `XpTransaction`.

2. Buat berkas migrasi `database/migrations/2026_01_01_000006_create_gamification_tables.php` dengan isi lengkap berikut:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xp_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->enum('activity_type', ['lesson', 'remedial', 'quiz']);
            $table->uuid('reference_id');
            $table->integer('xp_amount');
            $table->timestamp('created_at');

            $table->unique(['user_id', 'activity_type', 'reference_id']);
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 100)->unique();
            $table->string('name', 150);
            $table->text('description');
            $table->string('icon', 100);
        });

        Schema::create('user_badges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('badge_id')->constrained('badges')->cascadeOnDelete();
            $table->timestamp('awarded_at');

            $table->unique(['user_id', 'badge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('badges');
        Schema::dropIfExists('xp_transactions');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000006_create_gamification_tables.php`**
- **Fungsi & Tujuan:** Menambahkan tabel buku besar transaksi XP (`xp_transactions`), master lencana (`badges`), dan kepemilikan lencana pengguna (`user_badges`) secara *append-only*.
- **Penjelasan Kode:**
  - `xp_transactions`: mencatat setiap perolehan XP dengan `activity_type` (`lesson`, `remedial`, `quiz`) dan `reference_id` (UUID pelajaran atau kuis).
  - `badges`: menyimpan kode unik, nama tampilan, deskripsi, dan nama ikon Lucide tiap lencana.
  - `user_badges`: mencatat stempel waktu `awarded_at` ketika Pelajar meraih sebuah lencana.
- **Breakdown Query & Skema/Transaksi:**
  - `$table->unique(['user_id', 'activity_type', 'reference_id'])`: Penjaga tingkat skema database terhadap aturan domain anti-duplikasi XP (satu pelajaran/kuis hanya memberi XP satu kali per user per tipe aktivitas).
  - `$table->unique(['user_id', 'badge_id'])`: Menjamin satu pengguna tidak pernah menerima lencana yang sama lebih dari satu kali.

3. Buat model `app/Models/XpTransaction.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use App\Enums\XpActivityType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XpTransaction extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'activity_type',
        'reference_id',
        'xp_amount',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'activity_type' => XpActivityType::class,
            'xp_amount' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }
}
```

**Penjelasan Kode — `app/Models/XpTransaction.php`**
- **Fungsi & Tujuan:** Merepresentasikan satu baris transaksi XP di buku besar `xp_transactions`.
- **Penjelasan Kode:** Mengonversi `activity_type` ke enum `XpActivityType`, `xp_amount` ke `integer`, dan `created_at` ke `datetime`, serta menonaktifkan timestamps otomatis (`$timestamps = false`).
- **Breakdown Query & Skema/Transaksi:** Memetakan relasi `BelongsTo` ke `Profile` (`user_id`).

4. Buat model `app/Models/Badge.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Badge extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'description',
        'icon',
    ];

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class, 'badge_id');
    }
}
```

**Penjelasan Kode — `app/Models/Badge.php`**
- **Fungsi & Tujuan:** Merepresentasikan data master lencana pada tabel `badges`.
- **Penjelasan Kode:** Memakai `HasUuids`, `$timestamps = false`, serta menyediakan relasi `userBadges()`.
- **Breakdown Query & Skema/Transaksi:** Relasi `HasMany` menunjuk foreign key `badge_id` pada tabel `user_badges`.

5. Buat model `app/Models/UserBadge.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBadge extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'badge_id',
        'awarded_at',
    ];

    protected function casts(): array
    {
        return [
            'awarded_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }
}
```

**Penjelasan Kode — `app/Models/UserBadge.php`**
- **Fungsi & Tujuan:** Merepresentasikan kepemilikan lencana oleh seorang Pelajar pada tabel `user_badges`.
- **Penjelasan Kode:** Meng-cast `awarded_at` ke `datetime` dan menghubungkan relasi `profile()` serta `badge()`.
- **Breakdown Query & Skema/Transaksi:** Menghubungkan `user_id` ke `profiles.id` dan `badge_id` ke `badges.id`.

6. Buka `app/Models/Profile.php`, lalu tambahkan relasi `xpTransactions()` dan `userBadges()` setelah `quizAttempts()`:

```php
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'user_id');
    }

    // + TAMBAHKAN relasi transaksi XP dan kepemilikan lencana
    public function xpTransactions(): HasMany
    {
        return $this->hasMany(XpTransaction::class, 'user_id');
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class, 'user_id');
    }
}
```

**Penjelasan Kode — `app/Models/Profile.php` (`xpTransactions` & `userBadges`)**
- **Fungsi & Tujuan:** Memungkinkan agregasi `withSum('xpTransactions as total_xp', 'xp_amount')` pada Papan Skor dan akses koleksi lencana profil.
- **Penjelasan Kode:** Kedua relasi memakai `HasMany` yang sudah diimpor di `Profile.php` dengan foreign key `user_id`.
- **Breakdown Query & Skema/Transaksi:** Mengaitkan `profiles.id` ke `xp_transactions.user_id` dan `user_badges.user_id`.

7. Buat seeder `database/seeders/BadgeSeeder.php` dengan isi lengkap berikut:

```php
<?php

namespace Database\Seeders;

use App\Models\Badge;
use Illuminate\Database\Seeder;

class BadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = [
            [
                'code' => 'first_lesson',
                'name' => 'Langkah Pertama',
                'description' => 'Menyelesaikan lesson Bahasa Pasan pertama dengan nilai lulus.',
                'icon' => 'sparkles',
            ],
            [
                'code' => 'first_unit',
                'name' => 'Penakluk Bagian Pertama',
                'description' => 'Lulus Kuis Bagian 1 dengan skor minimal 75.',
                'icon' => 'trophy',
            ],
            [
                'code' => 'comeback_learner',
                'name' => 'Pantang Menyerah',
                'description' => 'Menyelesaikan lesson remedial pertama setelah evaluasi kuis.',
                'icon' => 'flame',
            ],
            [
                'code' => 'xp_collector_100',
                'name' => 'Pengumpul 100 XP',
                'description' => 'Mengumpulkan minimal 100 XP dari seluruh aktivitas belajar.',
                'icon' => 'award',
            ],
            [
                'code' => 'curriculum_master',
                'name' => 'Penjelajah Bahasa Pasan',
                'description' => 'Menyelesaikan seluruh 5 Kuis Bagian pada kurikulum Pasanku.',
                'icon' => 'crown',
            ],
        ];

        foreach ($badges as $badge) {
            Badge::updateOrCreate(
                ['code' => $badge['code']],
                $badge
            );
        }
    }
}
```

**Penjelasan Kode — `database/seeders/BadgeSeeder.php`**
- **Fungsi & Tujuan:** Mengisi 5 lencana pencapaian resmi PASANKU ke tabel `badges` secara idempoten.
- **Penjelasan Kode:** Memakai `Badge::updateOrCreate(['code' => $badge['code']], $badge)` sehingga seeder aman dijalankan ulang tanpa melanggar constraint unik `code`.
- **Breakdown Query & Skema/Transaksi:** Mengeksekusi `SELECT`/`INSERT` atau `UPDATE` per kode lencana (`first_lesson`, `first_unit`, `comeback_learner`, `xp_collector_100`, `curriculum_master`).

8. Buka `database/seeders/DatabaseSeeder.php`, lalu tambahkan `BadgeSeeder::class` sebelum `SectionOneContentSeeder::class`:

```php
    public function run(): void
    {
        $this->call([
            InitialAdminSeeder::class,
            InitialCurriculumSeeder::class,
            // + TAMBAHKAN seeder lencana
            BadgeSeeder::class,
            SectionOneContentSeeder::class,
        ]);
    }
```

**Penjelasan Kode — `database/seeders/DatabaseSeeder.php` (`BadgeSeeder`)**
- **Fungsi & Tujuan:** Memastikan `php artisan db:seed` selalu mengisi tabel `badges` bersama akun awal dan kurikulum Bagian 1.
- **Penjelasan Kode:** `BadgeSeeder::class` disisipkan di antara `InitialCurriculumSeeder::class` dan `SectionOneContentSeeder::class`.
- **Breakdown Query & Skema/Transaksi:** Menjalankan `BadgeSeeder::run()` saat `DatabaseSeeder` dieksekusi.

### Checkpoint Verifikasi

Periksa sintaks seluruh berkas baru/diubah, jalankan migrasi, lalu jalankan seeder:

```powershell
php -l app/Enums/XpActivityType.php
php -l database/migrations/2026_01_01_000006_create_gamification_tables.php
php -l app/Models/XpTransaction.php
php -l app/Models/Badge.php
php -l app/Models/UserBadge.php
php -l app/Models/Profile.php
php -l database/seeders/BadgeSeeder.php
php -l database/seeders/DatabaseSeeder.php
php artisan migrate
php artisan db:seed
```

**Penjelasan Kode — Checkpoint Verifikasi Task 5.1**
- **Fungsi & Tujuan:** Memvalidasi sintaks PHP seluruh komponen gamifikasi, membuat 3 tabel baru di MySQL lokal, dan mengisi 5 lencana awal.
- **Penjelasan Kode:** `php -l` memeriksa sintaks file, `php artisan migrate` menjalankan migrasi `000006`, dan `php artisan db:seed` mengisi tabel `badges`.
- **Breakdown Query & Skema/Transaksi:** Menghasilkan tabel `xp_transactions`, `badges` (5 baris), dan `user_badges` di database lokal.

---

## Task 5.2: Membangun `GamificationService` & Unit Test

### Tujuan dan Konsep

`App\Services\GamificationService` memusatkan seluruh aturan gamifikasi di sisi server:

1. **Anti-duplikasi XP (`awardXpOnce`):** Menentukan nilai tetap (`XP_LESSON = 10`, `XP_REMEDIAL = 5`, `XP_QUIZ = 25`) dan hanya menyisipkan baris ke `xp_transactions` bila kombinasi `(user_id, activity_type, reference_id)` belum pernah tercatat.
2. **Perhitungan 5 tingkat level (`calculateLevelInfo`):** Memetakan `total_xp` ke tingkatan `Pemula Pasan` (`0+`), `Penjelajah Kata` (`50+`), `Perangkai Kalimat` (`125+`), `Penutur Muda` (`225+`), dan `Penjaga Warisan` (`350+`) beserta persentase progresnya.
3. **Evaluasi lencana idempoten (`checkAndAwardBadges`):** Memeriksa pencapaian 5 lencana resmi dan hanya mencatat baris baru di `user_badges` untuk lencana yang belum dimiliki. Pengecekan `comeback_learner` dijaga dengan `class_exists(RemedialAssignment::class)` agar tetap berjalan mulus di Increment 1E sebelum model remedial dibuat pada Increment 2 (Modul 06).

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
        $completedRemedialsCount = class_exists(RemedialAssignment::class)
            ? RemedialAssignment::where('user_id', $profile->id)
                ->where('status', RemedialStatus::Completed)
                ->count()
            : 0;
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
- **Fungsi & Tujuan:** Mengelola pencatatan XP anti-duplikasi, pemetaan 5 tingkatan level, dan pemberian 5 lencana pencapaian secara idempoten di server.
- **Penjelasan Kode:**
  - `awardXpOnce()` mengembalikan `0` apabila transaksi `(user_id, activity_type, reference_id)` sudah tercatat, atau menyisipkan baris baru dan mengembalikan `$xpAmount`.
  - `calculateLevelInfo()` memetakan total XP ke tingkatan tertinggi yang memenuhi `min_xp` dan menghitung persentase progres menuju `next_level_xp`.
  - `checkAndAwardBadges()` mengevaluasi 5 kondisi kelayakan; penjagaan `class_exists(RemedialAssignment::class)` memastikan layanan ini tidak error pada Increment 1E sebelum modul remedial dibuat pada Increment 2 (Modul 06), lalu aktif otomatis begitu `RemedialAssignment` hadir.
- **Breakdown Query & Skema/Transaksi:**
  - `DB::transaction()` pada `awardXpOnce()` membungkus query pencarian duplikat dan `XpTransaction::create([...])` yang diperkuat oleh unique index database.
  - `totalXp()` mengeksekusi `SUM(xp_amount)` pada `xp_transactions`, sedangkan `checkAndAwardBadges()` memeriksa `learner_lesson_progress`, `quiz_attempts`, `units`, `badges`, dan `user_badges`.

2. Buat unit test `tests/Unit/GamificationServiceTest.php` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Menguji anti-duplikasi XP, idempotensi pemberian lencana, dan kalkulasi tingkat level pada `GamificationService`.
- **Penjelasan Kode:**
  - Memanggil `awardXpOnce()` dua kali untuk `$lesson->id` yang sama (`10`, lalu `0`, total tetap `10`).
  - Mencatat kelulusan pelajaran lalu memanggil `checkAndAwardBadges()` dua kali: panggilan pertama mengembalikan `first_lesson`, panggilan kedua kosong (`toBeEmpty()`).
  - Memastikan `calculateLevelInfo(130)` mengembalikan `level = 3` (`Perangkai Kalimat`).
- **Breakdown Query & Skema/Transaksi:** Menjalankan seeder `BadgeSeeder` dan `InitialCurriculumSeeder` serta menyisipkan `User`, `Profile`, dan `LearnerLessonProgress` nyata ke database uji SQLite `:memory:`.

### Checkpoint Verifikasi

Periksa sintaks layanan baru dan jalankan unit test `GamificationServiceTest`:

```powershell
php -l app/Services/GamificationService.php
php artisan test --filter=GamificationServiceTest
```

**Penjelasan Kode — Checkpoint Verifikasi Task 5.2**
- **Fungsi & Tujuan:** Memastikan `GamificationService` bebas galat sintaks dan lulus unit test idempotensi XP, level, serta lencana.
- **Penjelasan Kode:** `php -l` melakukan pemeriksaan parser PHP dan `php artisan test --filter=GamificationServiceTest` mengeksekusi unit test Pest.
- **Breakdown Query & Skema/Transaksi:** Menguji query `xp_transactions`, `badges`, `user_badges`, `learner_lesson_progress`, `quiz_attempts`, dan `units` pada SQLite `:memory:`.

---
## Task 5.3: Integrasi XP, Level, dan Lencana ke Middleware, Layanan & Navigasi

### Tujuan dan Konsep

Sekarang kita menyambungkan `GamificationService` ke seluruh alur belajar dan navigasi Pelajar:

1. **`HandleInertiaRequests`:** Mengirimkan `auth.user.total_xp` di setiap respons Inertia agar saldo XP selalu mutakhir di bilah navigasi.
2. **`LearningService`:** Menyuntikkan `GamificationService` untuk memberikan `+10 XP` (satu kali per pelajaran) dan mengevaluasi lencana baru ketika Pelajar lulus pelajaran reguler (`>= 75`). *(Pemberian `+5 XP` mode remedial ditambahkan di Increment 2 / Modul 06.)*
3. **`QuizService`:** Menyuntikkan `GamificationService` untuk memberikan `+25 XP` (satu kali per kuis) dan mengevaluasi lencana baru ketika Pelajar lulus Kuis Bagian (`>= passing_score`).
4. **`LearningPathController` & `LearningPath.jsx`:** Mengirimkan `total_xp` dan `level` pada prop `summary`, lalu menampilkan kartu **Tingkat & XP** serta tombol **Buka Kamus Bahasa Pasan** pada `rightRail`.
5. **`AppLayout.jsx`:** Menambahkan tautan navigasi **Kamus** (`/learner/kamus`) dan **Profil** (`/learner/profil`), serta pill `{user?.total_xp ?? 0} XP` di sidebar desktop maupun topbar mobile untuk peran `learner`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`
- `app/Services/LearningService.php` `[UBAH]`
- `app/Services/QuizService.php` `[UBAH]`
- `app/Http/Controllers/Learner/LearningPathController.php` `[UBAH]`
- `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`
- `resources/js/Layouts/AppLayout.jsx` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buka `app/Http/Middleware/HandleInertiaRequests.php`, tambahkan impor `XpTransaction` dan properti `'total_xp'` pada `auth.user`:

```php
namespace App\Http\Middleware;

// + TAMBAHKAN import model XpTransaction
use App\Models\XpTransaction;
use Illuminate\Http\Request;
use Inertia\Middleware;
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (Impor `XpTransaction`)**
- **Fungsi & Tujuan:** Mengimpor model `XpTransaction` agar middleware shared props dapat menghitung saldo XP pengguna aktif.
- **Penjelasan Kode:** Ditambahkan pada blok impor teratas sebelum `Illuminate\Http\Request`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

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

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (`total_xp`)**
- **Fungsi & Tujuan:** Menyediakan `auth.user.total_xp` secara global ke seluruh komponen React (termasuk `AppLayout`).
- **Penjelasan Kode:** Nilai hasil agregasi di-cast ke `(int)` agar bernilai `0` jika belum ada transaksi XP.
- **Breakdown Query & Skema/Transaksi:** `XpTransaction::where('user_id', $profile->id)->sum('xp_amount')` menjumlahkan kolom `xp_amount` langsung dari tabel `xp_transactions`.

2. Buka `app/Services/LearningService.php`, impor `XpActivityType`, suntikkan `GamificationService`, dan perbarui `finishAttempt()` untuk memberikan `+10 XP` dan lencana baru saat lulus:

```php
use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
// + TAMBAHKAN import enum XpActivityType
use App\Enums\XpActivityType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
```

**Penjelasan Kode — `app/Services/LearningService.php` (Impor `XpActivityType`)**
- **Fungsi & Tujuan:** Mengimpor enum `XpActivityType` agar pemberian XP pelajaran memakai tipe enum yang aman.
- **Penjelasan Kode:** Disisipkan berurutan di kelompok `use App\Enums\*`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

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
- **Fungsi & Tujuan:** Menghubungkan `LearningService` ke `GamificationService` melalui dependency injection Laravel.
- **Penjelasan Kode:** Menambahkan `private GamificationService $gamificationService` di constructor.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada deklarasi constructor.

```php
            $attempt->update([
                'score' => $score,
                'status' => $status,
                'completed_at' => now(),
            ]);

            // + TAMBAHKAN inisialisasi variabel XP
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

                // + TAMBAHKAN pemberian +10 XP pelajaran satu kali
                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Lesson,
                    $lesson->id,
                    GamificationService::XP_LESSON
                );
            }

            // ~ UBAH evaluasi lencana baru dan teruskan $xpAwarded ke respons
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
                // ~ UBAH kirim nilai $xpAwarded aktual
                'xp_awarded' => $xpAwarded,
                'new_badges' => $newBadges,
                'review_items' => $reviewItems,
            ];
```

**Penjelasan Kode — `app/Services/LearningService.php` (Pemberian `+10 XP` & Lencana di `finishAttempt`)**
- **Fungsi & Tujuan:** Menjamin pencatatan kelulusan pelajaran reguler, `+10 XP` anti-duplikasi, dan evaluasi lencana baru (seperti `first_lesson`) berjalan atomik dalam satu transaksi.
- **Penjelasan Kode:**
  - `awardXpOnce($profile, XpActivityType::Lesson, $lesson->id, GamificationService::XP_LESSON)` mengembalikan `10` pada kelulusan pertama dan `0` pada pengulangan pelajaran yang sama.
  - `checkAndAwardBadges($profile)` hanya dieksekusi jika `$passed === true`.
- **Breakdown Query & Skema/Transaksi:** Seluruh operasi dijalankan di dalam `DB::transaction()` milik `finishAttempt()`, sehingga tidak pernah ada status lulus tanpa XP maupun XP tanpa status lulus.

3. Buka `app/Services/QuizService.php`, tambahkan impor `XpActivityType`, suntikkan `GamificationService`, dan perbarui cabang `if ($passed)` pada `submitAttempt()`:

```php
use App\Enums\AttemptStatus;
// + TAMBAHKAN import enum XpActivityType
use App\Enums\XpActivityType;
use App\Models\Profile;
use App\Models\QuizAttempt;
```

**Penjelasan Kode — `app/Services/QuizService.php` (Impor `XpActivityType`)**
- **Fungsi & Tujuan:** Mengimpor `XpActivityType` agar `QuizService` dapat mencatat jenis aktivitas `XpActivityType::Quiz`.
- **Penjelasan Kode:** Ditambahkan di blok `use App\Enums\*` tepat di bawah `AttemptStatus`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

```php
class QuizService
{
    public function __construct(
        private AccessControlService $accessControlService,
        private ScoringService $scoringService,
        // + TAMBAHKAN injeksi GamificationService
        private GamificationService $gamificationService,
    ) {
    }
```

**Penjelasan Kode — `app/Services/QuizService.php` (Injeksi `GamificationService`)**
- **Fungsi & Tujuan:** Menyuntikkan `GamificationService` ke `QuizService` untuk pemberian `+25 XP` dan lencana saat lulus Kuis Bagian.
- **Penjelasan Kode:** Menambahkan `private GamificationService $gamificationService` setelah `ScoringService`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada deklarasi constructor.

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
            }
```

**Penjelasan Kode — `app/Services/QuizService.php` (`+25 XP` Kuis & Lencana di `submitAttempt`)**
- **Fungsi & Tujuan:** Memberikan hadiah `+25 XP` satu kali untuk Kuis Bagian yang lulus dan memeriksa pencapaian lencana baru (seperti `first_unit`, `xp_collector_100`, dan `curriculum_master`).
- **Penjelasan Kode:** Dipanggil tepat setelah pembukaan unit berikutnya (`UnitUnlock::firstOrCreate`) di dalam cabang `if ($passed)`.
- **Breakdown Query & Skema/Transaksi:** Berjalan di dalam `DB::transaction()` milik `submitAttempt()`, sehingga pencatatan `QuizAttempt`, `UnitUnlock`, `XpTransaction`, dan `UserBadge` selalu atomik.

4. Buka `app/Http/Controllers/Learner/LearningPathController.php`, suntikkan `GamificationService`, lalu tambahkan `'total_xp'` dan `'level'` ke prop `summary`:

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
- **Fungsi & Tujuan:** Memungkinkan controller beranda Pelajar menghitung total XP dan informasi tingkat level.
- **Penjelasan Kode:** Menambahkan impor dan argumen constructor `private GamificationService $gamificationService`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada constructor.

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
- **Fungsi & Tujuan:** Mengirimkan `total_xp` dan objek `level` (`level`, `title`, `progress_percent`, `next_level_xp`) ke halaman `Learner/LearningPath`.
- **Penjelasan Kode:** Menghitung `$totalXp` satu kali lalu meneruskannya ke `calculateLevelInfo($totalXp)`.
- **Breakdown Query & Skema/Transaksi:** `totalXp($profile)` menjalankan satu query `SUM(xp_amount)` pada tabel `xp_transactions`.

5. Buka `resources/js/Pages/Learner/LearningPath.jsx`, tambahkan ikon `Sparkles` & `BookMarked`, lalu perbarui `rightRail` untuk menampilkan kartu Level/XP dan tombol pintasan Kamus Bahasa Pasan:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
// ~ UBAH impor ikon: tambahkan Sparkles dan BookMarked
import { Play, Check, Lock, Clock, Trophy, Star, Sparkles, BookMarked } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import ProgressBar from '../../Components/UI/ProgressBar';
// + TAMBAHKAN import TactileButton untuk tombol pintasan Kamus
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Impor Ikon & `TactileButton`)**
- **Fungsi & Tujuan:** Menyiapkan ikon `Sparkles` untuk pill XP, ikon `BookMarked`, serta komponen `TactileButton` untuk pintasan menuju `/learner/kamus`.
- **Penjelasan Kode:** Memperbarui impor `lucide-react` dan menambahkan `TactileButton`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database; perubahan hanya mengimpor komponen UI dan ikon di sisi klien.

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

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Kartu Level/XP & Pintasan Kamus)**
- **Fungsi & Tujuan:** Menampilkan status level dan progres XP Pelajar bersama akses cepat ke Kamus Bahasa Pasan di panel kanan `LearningPath`.
- **Penjelasan Kode:**
  - Pill XP memakai token `bg-accent text-ink` agar teks hitam selalu kontras di atas aksen emas.
  - `ProgressBar` memakai `tone="accent"` untuk progres level dan `tone="success"` untuk progres pelajaran terbit.
  - Tombol `/learner/kamus` memakai `min-h-11` (`>= 44px`) untuk target sentuh aksesibel.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung di komponen React; data `summary.level` dan `summary.total_xp` dikirim oleh `LearningPathController` melalui Inertia props.

6. Buka `resources/js/Layouts/AppLayout.jsx`, lalu tambahkan ikon `BookMarked`, `User`, `Sparkles`, menu **Kamus** (`/learner/kamus`) & **Profil** (`/learner/profil`), serta pill `{user?.total_xp ?? 0} XP` pada sidebar desktop dan topbar mobile:

```jsx
import {
    BookOpen,
    // + TAMBAHKAN import ikon BookMarked, User, dan Sparkles
    BookMarked,
    User,
    LogOut,
    CheckCircle2,
    AlertCircle,
    Sparkles,
} from 'lucide-react';
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (Impor Ikon Navigasi & XP)**
- **Fungsi & Tujuan:** Mengimpor ikon `BookMarked` (menu Kamus), `User` (menu Profil), dan `Sparkles` (pill total XP) untuk navigasi Pelajar.
- **Penjelasan Kode:** Ditambahkan ke daftar impor dari `lucide-react`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database; hanya impor ikon Lucide di sisi klien.

```jsx
    return {
        sectionLabel: 'BELAJAR PASAN',
        mobileTabs: [
            { label: 'Belajar', href: '/learner', match: '/learner', exact: true, Icon: BookOpen },
            // + TAMBAHKAN tab mobile Kamus dan Profil
            { label: 'Kamus', href: '/learner/kamus', match: '/learner/kamus', Icon: BookMarked },
            { label: 'Profil', href: '/learner/profil', match: '/learner/profil', Icon: User },
        ],
        sidebarItems: [
            { label: 'Belajar', href: '/learner', match: '/learner', exact: true, Icon: BookOpen },
            // + TAMBAHKAN menu sidebar Kamus dan Profil
            { label: 'Kamus', href: '/learner/kamus', match: '/learner/kamus', Icon: BookMarked },
            { label: 'Profil', href: '/learner/profil', match: '/learner/profil', Icon: User },
        ],
    };
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (Menu Kamus & Profil Pelajar)**
- **Fungsi & Tujuan:** Memperluas navigasi sisi Pelajar di sidebar desktop dan bottom nav mobile agar memiliki 3 tab utama (`Belajar`, `Kamus`, `Profil`).
- **Penjelasan Kode:** `isRouteActive` otomatis menandai item aktif saat URL berada di `/learner/kamus` maupun `/learner/profil`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database; tautan navigasi memicu kunjungan Inertia GET ke rute `learner.dictionary` dan `learner.profile`.

```jsx
                <div className="p-3 border-t border-border-subtle space-y-2">
                    <div className="px-3 py-2 rounded-[12px] bg-surface-soft border border-border-subtle">
                        <p className="text-sm font-semibold text-ink truncate">{user?.full_name}</p>
                        <div className="flex items-center justify-between gap-2 mt-1">
                            <span className="text-xs uppercase font-semibold text-ink-soft">{ROLE_LABELS[role] ?? role}</span>
                            {/* + TAMBAHKAN pill total XP di sidebar khusus learner */}
                            {role === 'learner' && (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                    <Sparkles className="w-3 h-3" aria-hidden="true" />
                                    {user?.total_xp ?? 0} XP
                                </span>
                            )}
                        </div>
                    </div>
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (Pill XP Sidebar)**
- **Fungsi & Tujuan:** Menampilkan total XP terkini Pelajar di panel identitas bagian bawah sidebar desktop.
- **Penjelasan Kode:** Membaca `user?.total_xp ?? 0` dari shared props `auth.user` dan merender pill kontras `bg-accent text-ink`.
- **Breakdown Query & Skema/Transaksi:** Nilai `total_xp` berasal dari agregasi `SUM(xp_amount)` di `HandleInertiaRequests`.

```jsx
                    <div className="flex items-center gap-2">
                        {/* + TAMBAHKAN pill total XP di topbar mobile khusus learner */}
                        {role === 'learner' && (
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                <Sparkles className="w-3.5 h-3.5" aria-hidden="true" />
                                {user?.total_xp ?? 0} XP
                            </span>
                        )}
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (Pill XP Topbar Mobile)**
- **Fungsi & Tujuan:** Memastikan Pelajar pada layar ponsel (`< 768px`) tetap melihat jumlah XP terbarunya di header atas.
- **Penjelasan Kode:** Disisipkan di dalam kontainer kanan `<header className="md:hidden ...">` dengan kondisi `role === 'learner'`.
- **Breakdown Query & Skema/Transaksi:** Nilai `total_xp` berasal dari shared props `auth.user` yang disuntikkan oleh `HandleInertiaRequests`.

### Checkpoint Verifikasi

Periksa sintaks seluruh berkas PHP yang diubah dan pastikan kompilasi Vite berhasil:

```powershell
php -l app/Http/Middleware/HandleInertiaRequests.php
php -l app/Services/LearningService.php
php -l app/Services/QuizService.php
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 5.3**
- **Fungsi & Tujuan:** Memastikan integrasi XP, level, dan lencana di middleware, service, controller, dan layout React bebas galat sintaks maupun impor.
- **Penjelasan Kode:** Keempat perintah `php -l` memeriksa parser PHP, dan `npm run build` membundel ulang komponen `LearningPath.jsx` dan `AppLayout.jsx`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database saat linting dan build aset.

---
## Task 5.4: Halaman Profil, Lencana, Papan Skor Top 5 & Kamus Digital Pelajar

### Tujuan dan Konsep

Pada task ini kita membangun dua halaman tujuan utama di navigasi Pelajar:

1. **Profil Belajar & Papan Skor Top 5 (`/learner/profil`):**
   - `Learner\ProfileController` mengambil total XP dan level dari `GamificationService`, memetakan status kepemilikan seluruh 5 lencana (`earned`), mengambil riwayat 20 percobaan kuis terakhir serta 30 transaksi XP terakhir, lalu menghitung peringkat seluruh akun `learner` aktif (`is_active = true`) menggunakan `withSum('xpTransactions as total_xp', 'xp_amount')`. Daftar papan skor dibatasi Top 5 (`take(5)`), sementara posisi Pelajar di luar Top 5 tetap dikirim melalui `current_user_rank`.
   - `Pages/Learner/Profile.jsx` merender Papan Skor Top 5 pada `rightRail` milik `AppLayout`, lengkap dengan identitas akun, tingkat & progres XP, grid lencana (ikon `Award` vs `Lock`), serta riwayat kuis dan transaksi XP.
2. **Kamus Digital Pelajar (`/learner/kamus`):**
   - `Learner\DictionaryController` bersifat baca-saja (*read-only*) dan hanya mengambil entri kamus mandiri (`Vocabulary::dictionary()` yaitu `first_lesson_id = null`) yang sudah berstatus `ContentStatus::Approved`. Daftar chip abjad awal (`letters`) dihitung sebelum filter pencarian diterapkan agar navigasi abjad tetap utuh.
   - `Pages/Learner/Dictionary.jsx` menyediakan pencarian *real-time* dengan *debounce* 300ms dan chip filter huruf awal (`min-h-11 min-w-11`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/ProfileController.php` `[BARU]`
- `resources/js/Pages/Learner/Profile.jsx` `[BARU]`
- `app/Http/Controllers/Learner/DictionaryController.php` `[BARU]`
- `resources/js/Pages/Learner/Dictionary.jsx` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat controller `app/Http/Controllers/Learner/ProfileController.php` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Mengumpulkan data profil belajar, level & XP, status kepemilikan 5 lencana, riwayat kuis & XP, serta Papan Skor Top 5 untuk dikirim ke halaman `Learner/Profile`.
- **Penjelasan Kode:**
  - Menghitung `$totalXp` dan `$levelInfo` lewat `GamificationService`.
  - Mencocokkan seluruh master `Badge` dengan `UserBadge` milik pengguna untuk menghasilkan flag `earned` dan `awarded_at`.
  - Mengurutkan seluruh akun `learner` aktif berdasarkan `total_xp` tertinggi lalu abjad `full_name`, membatasi `leaderboard` ke 5 teratas (`take(5)`), dan mengirim posisi pengguna aktif melalui `current_user_rank`.
- **Breakdown Query & Skema/Transaksi:**
  - `UserBadge::where('user_id', $profile->id)->get()->keyBy('badge_id')` & `Badge::all()`: Mencocokkan lencana tanpa query berulang di dalam loop.
  - `QuizAttempt::with('quiz.unit:id,title,order_number')->...->limit(20)->get()` & `XpTransaction::where(...)->limit(30)->get()`: Membatasi riwayat kuis dan transaksi XP agar payload tetap ringan.
  - `Profile::withSum('xpTransactions as total_xp', 'xp_amount')->where('role', UserRole::Learner)->where('is_active', true)->get()`: Menghitung total XP tiap Pelajar aktif via agregasi subquery SQL.

2. Buat halaman React `resources/js/Pages/Learner/Profile.jsx` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Merender halaman **Profil Belajar** beserta panel **Papan Skor Top 5** di `rightRail`, kartu Tingkat & XP, koleksi Lencana Pencapaian, serta daftar Riwayat Kuis dan Riwayat XP.
- **Penjelasan Kode:**
  - `leaderboardRail` menyorot baris pengguna saat ini dengan `(Kamu)` dan menampilkan blok `Peringkat kamu` di bawah jika `current_user_rank.rank > 5`.
  - Lencana yang diraih memakai latar `bg-accent-tint` + ikon `Award`, sementara yang terkunci memakai ikon `Lock` sehingga status tidak hanya bergantung pada warna.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung dari JSX; seluruh data (`profile`, `level_info`, `badges`, `quiz_history`, `xp_history`, `leaderboard`, `current_user_rank`) dikirim melalui Inertia props oleh `ProfileController`, sedangkan tombol Keluar mengirim `POST /logout`.

3. Buat controller `app/Http/Controllers/Learner/DictionaryController.php` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Melayani halaman **Kamus Bahasa Pasan** Pelajar dengan memastikan hanya kosakata kamus mandiri berstatus `approved` yang pernah dikirim ke browser.
- **Penjelasan Kode:**
  - Menghitung daftar huruf awal `$letters` sebelum filter `q` dan `letter` diterapkan agar chip abjad tetap utuh.
  - Menyaring dengan `mb_stripos` pada `pasan_word` dan `indonesian_meaning`, lalu mengurutkan sesuai abjad (`mb_strtolower($v->pasan_word)`).
- **Breakdown Query & Skema/Transaksi:** `Vocabulary::dictionary()->where('validation_status', ContentStatus::Approved)->get()` mengeksekusi query `WHERE first_lesson_id IS NULL AND validation_status = 'approved'` sehingga entri `draft`, `pending_review`, `changes_requested`, serta kosakata materi pelajaran tidak pernah bocor ke halaman kamus.

4. Buat halaman React `resources/js/Pages/Learner/Dictionary.jsx` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Menyediakan antarmuka pencarian kata Bahasa Pasan *real-time* beserta filter chip abjad dan state kosong yang informatif.
- **Penjelasan Kode:**
  - `useEffect` memasang *debounce* 300ms sebelum memanggil `router.get('/learner/kamus', { q, letter: filters.letter }, { preserveState: true, replace: true })`.
  - Seluruh chip abjad memakai `min-h-11 min-w-11` (`>= 44px`), dan bila kosong merender `<EmptyState />`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database langsung dari React; setiap perubahan kata kunci `q` atau chip huruf mengirim permintaan Inertia GET ke `/learner/kamus` yang disaring oleh `DictionaryController` hanya dari entri `approved`.

### Checkpoint Verifikasi

Periksa sintaks kedua controller dan kompilasi ulang aset frontend:

```powershell
php -l app/Http/Controllers/Learner/ProfileController.php
php -l app/Http/Controllers/Learner/DictionaryController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 5.4**
- **Fungsi & Tujuan:** Memastikan `ProfileController` dan `DictionaryController` bebas galat sintaks PHP serta halaman `Profile.jsx` dan `Dictionary.jsx` terkompilasi bersih oleh Vite.
- **Penjelasan Kode:** `php -l` mengaudit berkas PHP, sementara `npm run build` membundel JSX dan CSS ke `public/build/`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database saat linting dan build aset.

---
## Task 5.5: Rute Profil & Kamus serta Melengkapi Test Suite Increment 1

### Tujuan dan Konsep

Pada task penutup Increment 1 ini kita:

1. Mendaftarkan rute `/learner/kamus`, `/learner/papan-skor` (*redirect* ke `/learner/profil`), dan `/learner/profil` pada grup `learner` di `routes/web.php`.
2. Membuat `tests/Feature/FoundationSmokeTest.php` untuk memverifikasi seeder akun awal, kurikulum 5 bagian, dan 5 lencana.
3. Memperbarui `SectionOneContentSeederTest.php`, `LessonLearningAndSecurityTest.php`, dan `QuizAndRemedialTest.php` dengan `BadgeSeeder::class` serta asersi anti-duplikasi XP (`+10 XP` pelajaran, `+0 XP` ulang, `+25 XP` kuis).
4. Membuat `tests/Feature/GamificationAndLearnerPagesTest.php` untuk menguji isolasi kamus `approved`, redirect `/learner/papan-skor`, perhitungan XP/lencana di profil, dan batas Top 5 papan skor.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` `[UBAH]`
- `tests/Feature/FoundationSmokeTest.php` `[BARU]`
- `tests/Feature/SectionOneContentSeederTest.php` `[UBAH]`
- `tests/Feature/LessonLearningAndSecurityTest.php` `[UBAH]`
- `tests/Feature/QuizAndRemedialTest.php` `[UBAH]`
- `tests/Feature/GamificationAndLearnerPagesTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buka `routes/web.php`, tambahkan impor `DictionaryController` & `ProfileController`, lalu daftarkan ketiga rute di grup `learner`:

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
- **Fungsi & Tujuan:** Mengimpor controller Kamus Pelajar dan Profil Belajar ke berkas rute web.
- **Penjelasan Kode:** Ditempatkan alfabetis bersama controller `App\Http\Controllers\Learner\*` lainnya.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

```php
    Route::get('/quizzes/{unit}', [LearnerQuizController::class, 'show'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/submit', [LearnerQuizController::class, 'submit'])->name('quizzes.submit');

    // + TAMBAHKAN rute kamus, pengalihan papan skor, dan profil Pelajar
    Route::get('/kamus', [DictionaryController::class, 'index'])->name('dictionary');
    Route::redirect('/papan-skor', '/learner/profil')->name('leaderboard');
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile');
});
```

**Penjelasan Kode — `routes/web.php` (Rute Kamus, Papan Skor, dan Profil)**
- **Fungsi & Tujuan:** Membuka endpoint `learner.dictionary` (`/learner/kamus`), `learner.leaderboard` (*redirect* `/learner/papan-skor` -> `/learner/profil`), dan `learner.profile` (`/learner/profil`) di bawah middleware `auth` dan `role:learner`.
- **Penjelasan Kode:** `Route::redirect` menjaga kompatibilitas tautan papan skor lama tanpa harus memelihara halaman terpisah.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada definisi rute; seluruh rute terlindungi `EnsureUserHasRole`.

2. Buat smoke test `tests/Feature/FoundationSmokeTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Models\Badge;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\Unit;
use App\Models\UnitQuiz;
use Database\Seeders\DatabaseSeeder;

test('migrations and seeders populate initial accounts, curriculum shells, and badges', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Profile::where('role', UserRole::Admin)->count())->toBe(1);
    expect(Profile::where('role', UserRole::Validator)->count())->toBe(1);
    expect(Unit::where('status', ContentStatus::Published)->count())->toBe(5);
    expect(Lesson::where('status', ContentStatus::Published)->count())->toBe(5);
    expect(Lesson::where('status', ContentStatus::Draft)->count())->toBe(20);
    expect(UnitQuiz::where('status', ContentStatus::Published)->count())->toBe(1);
    expect(UnitQuiz::where('status', ContentStatus::Draft)->count())->toBe(4);
    expect(Badge::count())->toBe(5);
});
```

**Penjelasan Kode — `tests/Feature/FoundationSmokeTest.php`**
- **Fungsi & Tujuan:** Smoke test untuk memastikan seluruh migrasi dan `DatabaseSeeder` membentuk struktur data fondasi Increment 1 secara utuh.
- **Penjelasan Kode:** Memeriksa `1` Admin, `1` Validator, `5` Unit `Published`, `5` Lesson `Published` + `20` Lesson `Draft`, `1` UnitQuiz `Published` + `4` UnitQuiz `Draft`, serta `5` Badge.
- **Breakdown Query & Skema/Transaksi:** Menjalankan `DatabaseSeeder::class` penuh pada database uji dan memverifikasi hitungan baris di `profiles`, `units`, `lessons`, `unit_quizzes`, dan `badges`.

3. Buka `tests/Feature/SectionOneContentSeederTest.php`, lalu tambahkan `BadgeSeeder::class` agar konsisten dengan struktur seeder penuh Increment 1:

```php
use App\Services\ScoringService;
// + TAMBAHKAN import BadgeSeeder
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Database\Seeders\SectionOneContentSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('section one content seeder populates lessons 1.1-1.5 and quiz idempotently without leaking dictionary entries', function () {
    // ~ UBAH sertakan BadgeSeeder::class
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class, SectionOneContentSeeder::class]);
    $this->seed([SectionOneContentSeeder::class]);
```

**Penjelasan Kode — `tests/Feature/SectionOneContentSeederTest.php` (Impor & Tes Pertama `BadgeSeeder`)**
- **Fungsi & Tujuan:** Mengimpor `BadgeSeeder` dan menjalankannya bersama `InitialCurriculumSeeder` serta `SectionOneContentSeeder` pada tes idempotensi pertama.
- **Penjelasan Kode:** Menambahkan `use Database\Seeders\BadgeSeeder;` dan menyisipkan `BadgeSeeder::class` pada `$this->seed([...])`.
- **Breakdown Query & Skema/Transaksi:** Mengisi tabel `badges` bersama `units`, `lessons`, dan `unit_quizzes` pada SQLite `:memory:`.

```php
test('learner can open seeded lesson 1.1 without answer keys in inertia props', function () {
    // ~ UBAH sertakan BadgeSeeder::class
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class, SectionOneContentSeeder::class]);
```

**Penjelasan Kode — `tests/Feature/SectionOneContentSeederTest.php` (`BadgeSeeder` di Tes Pelajaran 1.1)**
- **Fungsi & Tujuan:** Memastikan pengujian akses Pelajaran 1.1 menggunakan kombinasi seeder Increment 1 yang lengkap.
- **Penjelasan Kode:** Memasukkan `BadgeSeeder::class` ke `$this->seed([...])` pada awal tes ketiga.
- **Breakdown Query & Skema/Transaksi:** Mengisi tabel `badges`, `units`, `lessons`, dan `unit_quizzes` di database uji.

4. Buka `tests/Feature/LessonLearningAndSecurityTest.php`, tambahkan `BadgeSeeder::class` & `XpTransaction`, lalu perbarui asersi XP pada percobaan gagal (`0 XP`), lulus pertama (`+10 XP`), dan lulus ulang (`+0 XP`, total `10`):

```php
use App\Models\LessonAttempt;
use App\Models\Unit;
use App\Models\User;
// + TAMBAHKAN import model XpTransaction dan BadgeSeeder
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Inertia\Testing\AssertableInertia as Assert;
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (Impor `XpTransaction` & `BadgeSeeder`)**
- **Fungsi & Tujuan:** Mengimpor model `XpTransaction` dan `BadgeSeeder` agar feature test dapat memeriksa saldo XP di database.
- **Penjelasan Kode:** Menambahkan `use App\Models\XpTransaction;` dan `use Database\Seeders\BadgeSeeder;` di header impor berkas tes.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

```php
test('unpublished lessons are hidden from learner and answer keys never appear in learner inertia props', function () {
    // ~ UBAH jalankan InitialCurriculumSeeder bersama BadgeSeeder
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);
    $learner = registerLearner($this);
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (Seeder Awal dengan `BadgeSeeder`)**
- **Fungsi & Tujuan:** Mengisi tabel `badges` sebelum percobaan pelajaran dijalankan agar `GamificationService::checkAndAwardBadges()` dapat mengevaluasi lencana `first_lesson`.
- **Penjelasan Kode:** Mengubah `$this->seed(InitialCurriculumSeeder::class)` menjadi `$this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class])`.
- **Breakdown Query & Skema/Transaksi:** Mengisi 5 unit, 25 kerangka pelajaran, 5 kerangka kuis, dan 5 baris `badges` ke SQLite `:memory:`.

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

    // + TAMBAHKAN Attempt 3: repeat pass -> +0 XP dan total saldo XP tetap 10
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
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 0);

    expect(XpTransaction::where('user_id', $learner->id)->sum('xp_amount'))->toBe(10);
});
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (Asersi Anti-Duplikasi XP)**
- **Fungsi & Tujuan:** Menguji aturan domain anti-duplikasi XP pada pelajaran reguler melalui alur HTTP penuh (`0 XP` saat gagal, `+10 XP` saat lulus pertama, `+0 XP` saat diulang).
- **Penjelasan Kode:** Memastikan setiap percobaan selesai mengembalikan nilai `xp_awarded` yang benar dan saldo akhir di `xp_transactions` tetap tepat `10`.
- **Breakdown Query & Skema/Transaksi:** `XpTransaction::where('user_id', $learner->id)->sum('xp_amount')` mengaudit langsung tabel `xp_transactions` setelah tiga percobaan.

5. Buka `tests/Feature/QuizAndRemedialTest.php`, tambahkan `BadgeSeeder::class`, `XpTransaction`, serta asersi `xp_awarded === 0` saat gagal kuis dan `xp_awarded === 25` saat lulus kuis:

```php
use App\Models\UnitUnlock;
use App\Models\User;
// + TAMBAHKAN import model XpTransaction dan BadgeSeeder
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;

test('unit quiz requires all 5 lessons and unlocks next unit on pass', function () {
    // ~ UBAH jalankan InitialCurriculumSeeder bersama BadgeSeeder
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (Impor & Seeder `BadgeSeeder`)**
- **Fungsi & Tujuan:** Mengimpor `XpTransaction` dan `BadgeSeeder`, serta mengisi tabel `badges` sebelum simulasi Kuis Bagian dimulai.
- **Penjelasan Kode:** Menambahkan `use App\Models\XpTransaction;`, `use Database\Seeders\BadgeSeeder;`, dan menyertakan `BadgeSeeder::class` pada `$this->seed([...])`.
- **Breakdown Query & Skema/Transaksi:** Mengisi tabel `badges` di database uji agar evaluasi lencana `first_unit` saat lulus Kuis Bagian 1 dapat berjalan.

```php
    $this->post("/learner/quizzes/{$unit1->id}/submit", [
        'attempt_id' => $attempt1->id,
        'responses' => $wrongResponses,
    // ~ UBAH verifikasi gagal kuis tidak memberi XP
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'failed' && $res['xp_awarded'] === 0);

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeFalse();

    // Retake & pass unlocks Unit 2 + 25 XP
    $this->get("/learner/quizzes/{$unit1->id}")->assertOk();
    $attempt2 = QuizAttempt::orderByDesc('attempt_number')->firstOrFail();

    $correctResponses = $quizQuestions->map(fn ($qq) => [
        'question_id' => $qq->id,
        'response_data' => ['selected_option' => 'A'],
    ])->toArray();

    $this->post("/learner/quizzes/{$unit1->id}/submit", [
        'attempt_id' => $attempt2->id,
        'responses' => $correctResponses,
    // ~ UBAH verifikasi lulus kuis memberi +25 XP
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 25);

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeTrue();
    // + TAMBAHKAN asersi total XP kuis = 25
    expect(XpTransaction::where('user_id', $user->id)->sum('xp_amount'))->toBe(25);
});
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (Asersi `+25 XP` Kuis)**
- **Fungsi & Tujuan:** Memastikan kegagalan Kuis Bagian tidak memberi XP (`0`), sedangkan kelulusan Kuis Bagian memberi tepat `+25 XP` sekaligus membuka Bagian 2. *(Alur pemblokiran retake dan `+5 XP` per remedial ditambahkan pada Increment 2 / Modul 06.)*
- **Penjelasan Kode:** Memperbarui asersi `assertSessionHas('quiz_result', ...)` pada kedua submit dan memeriksa saldo `xp_transactions`.
- **Breakdown Query & Skema/Transaksi:** Memverifikasi `XpTransaction::where('user_id', $user->id)->sum('xp_amount')` bernilai `25` di database uji.

6. Buat feature test `tests/Feature/GamificationAndLearnerPagesTest.php` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Menguji isolasi kosakata `approved` pada Kamus Pelajar, redirect `/learner/papan-skor`, akurasi props `Learner/Profile`, dan pembatasan Papan Skor Top 5 sambil tetap menampilkan peringkat pengguna di luar Top 5.
- **Penjelasan Kode:**
  - **Tes 1:** Memastikan `KataDrafRahasia` tidak bocor ke `/learner/kamus`, `/learner/papan-skor` mengarah ke `/learner/profil`, dan urutan peringkat menempatkan `Juara Satu` (`25 XP`) di atas `Saya Belajar` (`10 XP`).
  - **Tes 2:** Membuat 7 Pelajar aktif dengan XP `70..10`, login sebagai `Learner 7`, dan memastikan `leaderboard` berisi tepat 5 item (`Learner 1`–`Learner 5`) sedangkan `current_user_rank` bernilai `rank = 7`, `total_xp = 10`.
- **Breakdown Query & Skema/Transaksi:** Menguji langsung query `Vocabulary::dictionary()->where('validation_status', ContentStatus::Approved)` dan agregasi `Profile::withSum('xpTransactions as total_xp', 'xp_amount')` pada SQLite `:memory:`.

### Checkpoint Verifikasi Penutup Increment 1

Jalankan migrasi, seeder, seluruh test suite Increment 1, build aset produksi, lalu periksa halaman utama Pelajar di browser:

```powershell
php -l routes/web.php
php artisan migrate
php artisan db:seed
php artisan test --filter=FoundationSmokeTest
php artisan test --filter=GamificationServiceTest
php artisan test --filter=SectionOneContentSeederTest
php artisan test --filter=LessonLearningAndSecurityTest
php artisan test --filter=QuizAndRemedialTest
php artisan test --filter=GamificationAndLearnerPagesTest
npm run build
php artisan serve
```

**Penjelasan Kode — Checkpoint Verifikasi Akhir Modul 05 (Penutup Increment 1)**
- **Fungsi & Tujuan:** Memvalidasi bahwa seluruh fitur vertikal Increment 1 (autentikasi, RBAC, jalur belajar, pelajaran, kuis unit, pembukaan bagian berikutnya, gamifikasi, profil/papan skor, dan kamus digital) berjalan utuh dan lulus semua tes otomatis maupun uji browser.
- **Penjelasan Kode:**
  - Enam perintah `php artisan test --filter=...` memverifikasi fondasi, gamifikasi, seeder Bagian 1, keamanan kunci jawaban pelajaran, kuis & pembukaan bagian, serta halaman Profil dan Kamus.
  - `npm run build` mengompilasi seluruh komponen React/Tailwind v4, lalu `php artisan serve` menyalakan server lokal untuk memeriksa `/learner` (kartu Level/XP, pill XP di sidebar & topbar), `/learner/profil` (lencana, riwayat XP/kuis, Papan Skor Top 5), dan `/learner/kamus` (pencarian & chip huruf) secara langsung di browser.
- **Breakdown Query & Skema/Transaksi:** Seluruh test suite dijalankan bersih di atas SQLite `:memory:` sedangkan `migrate`, `db:seed`, dan `serve` berjalan pada MySQL lokal.

---

[Sebelumnya: Modul 04](./04-inc1d-kuis-unit-dan-buka-bagian-berikutnya.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 06](./06-inc2-rekomendasi-adaptif-dan-remedial.md)
