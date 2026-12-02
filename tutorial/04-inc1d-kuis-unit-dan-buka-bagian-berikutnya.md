[Sebelumnya: Modul 03](./03-inc1c-jalur-belajar-dan-pelajaran-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 05](./05-inc1e-gamifikasi-profil-dan-kamus-digital.md)

# Modul 04 (Increment 1D): Kuis Unit dan Pembukaan Bagian Berikutnya

Pada modul ini kita melengkapi siklus belajar satu bagian (*unit*) untuk Pelajar: setelah menyelesaikan seluruh 5 pelajaran pada Bagian 1 (Increment 1C), Pelajar kini dapat mengerjakan **Kuis Bagian** sebagai evaluasi akhir. Jika memperoleh skor minimal **75**, sistem mencatat kelulusan dan **otomatis membuka Bagian 2** secara permanen di tabel `unit_unlocks`.

> **Cakupan Increment 1D (Zero Forward-Reference Error):**
> - Fitur **Rekomendasi Remedial Adaptif** (`RecommendationService`, `RemedialAssignment`, serta pemblokiran kuis ulang `422` saat remedial belum tuntas) akan ditambahkan pada **Increment 2 (Modul 06)**.
> - Pemberian **+25 XP Kuis**, Level, dan Lencana (`GamificationService`) akan ditambahkan pada **Increment 1E (Modul 05)**.
> - Relasi `contentReviews()` untuk alur validasi konten akan ditambahkan pada **Increment 3**.

Sebelum mulai menulis kode, buat branch Git khusus Increment 1D dari branch sebelumnya:

```powershell
git checkout -b inc-1d-unit-quiz
```

**Penjelasan Kode — Persiapan Branch Git Increment 1D**
- **Fungsi & Tujuan:** Mengisolasi seluruh perubahan fitur Kuis Unit dan pembukaan Bagian berikutnya pada branch `inc-1d-unit-quiz` agar riwayat pengembangan per increment tetap bersih.
- **Penjelasan Kode:** Perintah `git checkout -b inc-1d-unit-quiz` membuat sekaligus memindahkan *working tree* ke branch baru berbasis state terakhir Increment 1C.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database; seluruh perubahan di modul ini hanya menyentuh file kode, migrasi *append-only*, seeder, dan pengujian.

---

## Task 4.1: Migrasi & Model Kuis Unit (*Append-Only*)

### Tujuan dan Konsep

Untuk mendukung Kuis Bagian tanpa mengubah atau menghapus tabel yang sudah berjalan pada Increment 1A–1C, kita menambahkan satu berkas migrasi *append-only* (`2026_01_01_000005_create_unit_quizzes_tables.php`) yang membuat 5 tabel baru:

1. `unit_quizzes`: metadata kuis untuk tiap `unit` (relasi 1-ke-1 lewat constraint `unique` pada `unit_id`, `passing_score` default `75.00`, `content_version`, dan `status`).
2. `quiz_questions`: daftar soal kuis dengan `primary_lesson_id` wajib (memetakan setiap soal ke satu pelajaran asal) dan langsung memakai ENUM 4 tipe soal final `['multiple_choice', 'word_order', 'matching', 'fill_blank']`.
3. `quiz_question_answer_keys`: tabel terpisah penyimpan kunci jawaban (`question_id` sebagai primary key sekaligus foreign key) agar kunci tidak pernah terbawa ke query Pelajar.
4. `quiz_attempts`: riwayat percobaan kuis Pelajar (`attempt_number`, `score`, `status` [`in_progress`, `passed`, `failed`], `content_version`).
5. `quiz_responses`: jawaban per soal dalam sebuah `quiz_attempt` dengan constraint `unique(['attempt_id', 'question_id'])`.

Di lapisan model, kita membuat 5 model baru (`UnitQuiz` v1, `QuizQuestion`, `QuizQuestionAnswerKey`, `QuizAttempt` v1, `QuizResponse`) serta memperluas 3 model yang sudah ada (`Unit`, `Lesson`, `Profile`).

### Berkas yang Dibuat atau Diubah

- `database/migrations/2026_01_01_000005_create_unit_quizzes_tables.php` `[BARU]`
- `app/Models/UnitQuiz.php` `[BARU]` *(v1: tanpa `contentReviews()`)*
- `app/Models/QuizQuestion.php` `[BARU]`
- `app/Models/QuizQuestionAnswerKey.php` `[BARU]`
- `app/Models/QuizAttempt.php` `[BARU]` *(v1: tanpa `remedialAssignments()`)*
- `app/Models/QuizResponse.php` `[BARU]`
- `app/Models/Unit.php` `[UBAH]`
- `app/Models/Lesson.php` `[UBAH]`
- `app/Models/Profile.php` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buat berkas migrasi `database/migrations/2026_01_01_000005_create_unit_quizzes_tables.php` dengan isi lengkap berikut:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_quizzes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->unique()->constrained('units')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('passing_score', 5, 2)->default(75.00);
            $table->integer('content_version')->default(1);
            $table->enum('status', ['draft', 'pending_review', 'changes_requested', 'approved', 'published'])->default('draft');
            $table->timestamps();
        });

        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('quiz_id')->constrained('unit_quizzes')->cascadeOnDelete();
            $table->foreignUuid('primary_lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->enum('question_type', ['multiple_choice', 'word_order', 'matching', 'fill_blank']);
            $table->text('question_text');
            $table->json('question_data');
            $table->text('explanation')->nullable();
            $table->decimal('points', 6, 2)->default(10.00);
            $table->integer('order_number')->default(1);
        });

        Schema::create('quiz_question_answer_keys', function (Blueprint $table) {
            $table->foreignUuid('question_id')->primary()->constrained('quiz_questions')->cascadeOnDelete();
            $table->json('answer_key');
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('quiz_id')->constrained('unit_quizzes')->cascadeOnDelete();
            $table->integer('attempt_number');
            $table->decimal('score', 5, 2)->nullable();
            $table->enum('status', ['in_progress', 'passed', 'failed'])->default('in_progress');
            $table->integer('content_version');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::create('quiz_responses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attempt_id')->constrained('quiz_attempts')->cascadeOnDelete();
            $table->foreignUuid('question_id')->constrained('quiz_questions')->cascadeOnDelete();
            $table->json('response_data');
            $table->boolean('is_correct');
            $table->decimal('earned_points', 6, 2);
            $table->timestamp('submitted_at');

            $table->unique(['attempt_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_responses');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_question_answer_keys');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('unit_quizzes');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000005_create_unit_quizzes_tables.php`**
- **Fungsi & Tujuan:** Menambahkan skema database untuk Kuis Bagian, bank soal kuis, kunci jawaban terisolasi, percobaan pengerjaan kuis, serta jawaban per soal dalam migrasi *append-only*.
- **Penjelasan Kode:**
  - `unit_quizzes`: menyetel `passing_score` default `75.00`, `content_version` default `1`, dan `status` enum 5 tahap sesuai alur konten.
  - `quiz_questions`: mengikat setiap soal ke `quiz_id` dan tepat satu `primary_lesson_id`, serta langsung memakai ENUM 4 tipe soal final `['multiple_choice', 'word_order', 'matching', 'fill_blank']`.
  - `quiz_question_answer_keys`: memisahkan kolom JSON `answer_key` ke tabel terpisah dengan `question_id` sebagai primary key 1-ke-1.
  - `quiz_attempts` & `quiz_responses`: mencatat setiap percobaan (`attempt_number`, `score`, `status`) dan hasil penilaian tiap butir soal.
  - `down()`: menghapus kelima tabel dalam urutan terbalik ketergantungan foreign key agar `migrate:rollback` berjalan aman.
- **Breakdown Query & Skema/Transaksi:**
  - Constraint `unique` pada `unit_quizzes.unit_id` menjamin satu bagian hanya memiliki satu kuis bagian.
  - Constraint `unique(['attempt_id', 'question_id'])` pada `quiz_responses` mencegah duplikasi jawaban untuk soal yang sama di dalam satu percobaan.
  - Seluruh foreign key memakai `cascadeOnDelete()` agar penghapusan kuis, soal, atau percobaan membersihkan baris anak secara otomatis.

2. Buat model `app/Models/UnitQuiz.php` (v1) dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UnitQuiz extends Model
{
    use HasUuids;

    protected $fillable = [
        'unit_id',
        'title',
        'description',
        'passing_score',
        'content_version',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'passing_score' => 'float',
            'content_version' => 'integer',
            'status' => ContentStatus::class,
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class, 'quiz_id')->orderBy('order_number');
    }
}
```

**Penjelasan Kode — `app/Models/UnitQuiz.php` (v1)**
- **Fungsi & Tujuan:** Merepresentasikan entitas `unit_quizzes` dengan primary key UUID (`HasUuids`) dan relasi ke `Unit` serta `QuizQuestion`.
- **Penjelasan Kode:**
  - `casts()` mengonversi `passing_score` ke `float`, `content_version` ke `integer`, dan `status` ke enum `ContentStatus`.
  - `questions()` otomatis mengurutkan daftar soal kuis berdasarkan `order_number`. *(Relasi `contentReviews()` belum ditambahkan di v1 karena tabel `content_reviews` baru dibuat pada Increment 3.)*
- **Breakdown Query & Skema/Transaksi:** Memetakan relasi `BelongsTo` ke `units` dan `HasMany` terurut (`ORDER BY order_number ASC`) ke `quiz_questions`.

3. Buat model `app/Models/QuizQuestion.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuizQuestion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'quiz_id',
        'primary_lesson_id',
        'question_type',
        'question_text',
        'question_data',
        'explanation',
        'points',
        'order_number',
    ];

    protected function casts(): array
    {
        return [
            'question_type' => QuestionType::class,
            'question_data' => 'array',
            'points' => 'float',
            'order_number' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(UnitQuiz::class, 'quiz_id');
    }

    public function primaryLesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'primary_lesson_id');
    }

    public function answerKey(): HasOne
    {
        return $this->hasOne(QuizQuestionAnswerKey::class, 'question_id');
    }
}
```

**Penjelasan Kode — `app/Models/QuizQuestion.php`**
- **Fungsi & Tujuan:** Merepresentasikan butir soal di `quiz_questions`, mengikatnya ke `UnitQuiz`, pelajaran sumber `primaryLesson`, dan kunci jawaban `QuizQuestionAnswerKey`.
- **Penjelasan Kode:**
  - `$timestamps = false` sesuai skema tabel `quiz_questions` yang tidak memakai `created_at`/`updated_at`.
  - `casts()` memetakan `question_type` ke enum `QuestionType` dan `question_data` dari JSON ke array PHP.
- **Breakdown Query & Skema/Transaksi:** Menyediakan relasi `BelongsTo` (`quiz`, `primaryLesson`) dan `HasOne` (`answerKey`) dengan foreign key `question_id` yang hanya boleh dimuat di server (`ScoringService`).

4. Buat model `app/Models/QuizQuestionAnswerKey.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizQuestionAnswerKey extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'question_id';

    protected $keyType = 'string';

    protected $fillable = [
        'question_id',
        'answer_key',
    ];

    protected function casts(): array
    {
        return [
            'answer_key' => 'array',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class, 'question_id');
    }
}
```

**Penjelasan Kode — `app/Models/QuizQuestionAnswerKey.php`**
- **Fungsi & Tujuan:** Menyimpan kunci jawaban kuis pada tabel terpisah `quiz_question_answer_keys`.
- **Penjelasan Kode:**
  - Karena primary key adalah UUID `question_id` (bukan `id` auto-increment), model menetapkan `$primaryKey = 'question_id'`, `$incrementing = false`, dan `$keyType = 'string'`.
  - Tidak memakai `HasUuids` karena nilai `question_id` diwarisi langsung dari `QuizQuestion`.
- **Breakdown Query & Skema/Transaksi:** Mengonversi kolom JSON `answer_key` ke array PHP saat diakses oleh `ScoringService` di server.

5. Buat model `app/Models/QuizAttempt.php` (v1) dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'quiz_id',
        'attempt_number',
        'score',
        'status',
        'content_version',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'score' => 'float',
            'status' => AttemptStatus::class,
            'content_version' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(UnitQuiz::class, 'quiz_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(QuizResponse::class, 'attempt_id');
    }
}
```

**Penjelasan Kode — `app/Models/QuizAttempt.php` (v1)**
- **Fungsi & Tujuan:** Mencatat setiap sesi percobaan Kuis Bagian milik Pelajar pada tabel `quiz_attempts`.
- **Penjelasan Kode:**
  - Mengonversi `status` ke enum `AttemptStatus` dan stempel waktu `started_at`/`completed_at` ke objek `Carbon`.
  - *(Relasi `remedialAssignments()` belum ditambahkan di v1 dan akan disambungkan pada Increment 2 / Modul 06 bersama model `RemedialAssignment`.)*
- **Breakdown Query & Skema/Transaksi:** Memetakan relasi `BelongsTo` ke `Profile` (`user_id`), `UnitQuiz` (`quiz_id`), dan `HasMany` ke `QuizResponse` (`attempt_id`).

6. Buat model `app/Models/QuizResponse.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizResponse extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'attempt_id',
        'question_id',
        'response_data',
        'is_correct',
        'earned_points',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'response_data' => 'array',
            'is_correct' => 'boolean',
            'earned_points' => 'float',
            'submitted_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class, 'question_id');
    }
}
```

**Penjelasan Kode — `app/Models/QuizResponse.php`**
- **Fungsi & Tujuan:** Menyimpan jawaban Pelajar beserta status benar/salah (`is_correct`) dan poin perolehan (`earned_points`) untuk satu soal dalam sebuah percobaan kuis.
- **Penjelasan Kode:** Menetapkan `$timestamps = false`, serta meng-cast `response_data` ke `array`, `is_correct` ke `boolean`, dan `earned_points` ke `float`.
- **Breakdown Query & Skema/Transaksi:** Memetakan foreign key `attempt_id` (`QuizAttempt`) dan `question_id` (`QuizQuestion`).

7. Buka `app/Models/Unit.php`, lalu tambahkan impor `HasOne` dan relasi `quiz()`:

```php
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
// + TAMBAHKAN import relasi HasOne
use Illuminate\Database\Eloquent\Relations\HasOne;
```

**Penjelasan Kode — `app/Models/Unit.php` (Impor `HasOne`)**
- **Fungsi & Tujuan:** Mengimpor tipe kembalian relasi `HasOne` agar method `quiz()` memiliki type hint yang valid.
- **Penjelasan Kode:** Ditambahkan di blok `use` tepat di bawah `HasMany`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor ini.

```php
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('order_number');
    }

    // + TAMBAHKAN relasi 1-ke-1 ke UnitQuiz
    public function quiz(): HasOne
    {
        return $this->hasOne(UnitQuiz::class, 'unit_id');
    }

    public function vocabularies(): HasMany
```

**Penjelasan Kode — `app/Models/Unit.php` (Relasi `quiz()`)**
- **Fungsi & Tujuan:** Menghubungkan setiap `Unit` ke satu `UnitQuiz` miliknya.
- **Penjelasan Kode:** Disisipkan tepat setelah `lessons()` dengan relasi `hasOne(UnitQuiz::class, 'unit_id')`.
- **Breakdown Query & Skema/Transaksi:** Memungkinkan pemanggilan `$unit->quiz` maupun *eager-loading* `Unit::with('quiz')` dengan foreign key `unit_quizzes.unit_id`.

8. Buka `app/Models/Lesson.php`, lalu tambahkan relasi `quizQuestions()`:

```php
    public function activities(): HasMany
    {
        return $this->hasMany(LessonActivity::class)->orderBy('order_number');
    }

    // + TAMBAHKAN relasi ke soal kuis yang bersumber dari pelajaran ini
    public function quizQuestions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class, 'primary_lesson_id');
    }
}
```

**Penjelasan Kode — `app/Models/Lesson.php` (Relasi `quizQuestions()`)**
- **Fungsi & Tujuan:** Mengakses seluruh soal Kuis Bagian yang memetakan `primary_lesson_id` ke pelajaran ini.
- **Penjelasan Kode:** Memakai `HasMany` yang sudah diimpor sebelumnya di `Lesson.php`, menunjuk foreign key `primary_lesson_id` pada `quiz_questions`.
- **Breakdown Query & Skema/Transaksi:** Mendukung query balik dari pelajaran ke soal kuis (`$lesson->quizQuestions`) maupun penghitungan dependensi soal.

9. Buka `app/Models/Profile.php`, lalu tambahkan relasi `quizAttempts()`:

```php
    public function lessonAttempts(): HasMany
    {
        return $this->hasMany(LessonAttempt::class, 'user_id');
    }

    // + TAMBAHKAN relasi percobaan Kuis Bagian milik profil
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'user_id');
    }
}
```

**Penjelasan Kode — `app/Models/Profile.php` (Relasi `quizAttempts()`)**
- **Fungsi & Tujuan:** Menghubungkan profil pengguna ke seluruh percobaan `QuizAttempt` miliknya.
- **Penjelasan Kode:** Disisipkan tepat setelah `lessonAttempts()` menggunakan foreign key `user_id`.
- **Breakdown Query & Skema/Transaksi:** Menyediakan relasi `$profile->quizAttempts()` pada tabel `quiz_attempts` (`user_id -> profiles.id`).

### Checkpoint Verifikasi

Periksa sintaks seluruh berkas PHP yang baru dibuat/diubah lalu jalankan migrasi database:

```powershell
php -l database/migrations/2026_01_01_000005_create_unit_quizzes_tables.php
php -l app/Models/UnitQuiz.php
php -l app/Models/QuizQuestion.php
php -l app/Models/QuizQuestionAnswerKey.php
php -l app/Models/QuizAttempt.php
php -l app/Models/QuizResponse.php
php -l app/Models/Unit.php
php -l app/Models/Lesson.php
php -l app/Models/Profile.php
php artisan migrate
```

**Penjelasan Kode — Checkpoint Verifikasi Task 4.1**
- **Fungsi & Tujuan:** Memastikan tidak ada galat sintaks pada migrasi maupun 8 model yang dibuat/diperbarui, serta mengeksekusi pembuatan 5 tabel kuis di MySQL lokal.
- **Penjelasan Kode:** `php -l` melakukan pemeriksaan parser PHP, sedangkan `php artisan migrate` hanya mengeksekusi migrasi baru `2026_01_01_000005_create_unit_quizzes_tables.php` tanpa merusak data Increment 1A–1C.
- **Breakdown Query & Skema/Transaksi:** `php artisan migrate` mencatat satu baris baru di tabel `migrations` dan membuat `unit_quizzes`, `quiz_questions`, `quiz_question_answer_keys`, `quiz_attempts`, serta `quiz_responses`.

---
## Task 4.2: Melengkapi Seeder Bagian 1 (Pelajaran 1.1–1.5 = 30 Soal & 20 Soal Kuis Bagian 1)

### Tujuan dan Konsep

Pada Increment 1C, `InitialCurriculumSeeder` baru menyiapkan kerangka 5 Bagian dan 25 Pelajaran, sementara `SectionOneContentSeeder` baru mengisi Pelajaran 1.1 agar cepat diuji. Di Increment 1D ini kita melengkapinya menjadi kurikulum Bagian 1 yang utuh:

1. **`InitialCurriculumSeeder.php`:** Membuat kerangka `UnitQuiz` (berstatus `draft` dengan `passing_score = 75.00`) untuk seluruh 5 Bagian secara idempoten lewat `UnitQuiz::firstOrCreate`.
2. **`SectionOneContentSeeder.php` (v2):** Melengkapi `lessonDefinitions()` menjadi 5 pelajaran penuh (**Pelajaran 1.1 sampai 1.5**), masing-masing terdiri atas `Kartu Materi 1 -> 3 Soal -> Kartu Materi 2 -> 3 Soal` (total **10 Kartu Materi**, **25 kosakata materi** dengan `first_lesson_id` terisi agar tidak mencemari kamus mandiri, dan **30 soal latihan**), lalu menyusun **20 soal Kuis Bagian 1** (4 soal berlabel `in_quiz => true` dari tiap pelajaran, masing-masing bernilai `5.00` poin) dan menerbitkan Kuis Bagian 1 (`status = Published`).
3. **`tests/Feature/SectionOneContentSeederTest.php` (v1):** Menguji idempotensi seeder (dijalankan 2 kali jumlah baris tetap sama), verifikasi distribusi tipe soal, akurasi `ScoringService` (termasuk *partial matching*), serta anti-bocor kunci jawaban pada `/learner/lessons/{lesson}`. *(Impor `BadgeSeeder::class` baru ditambahkan di Modul 05 setelah tabel `badges` dibuat.)*

### Berkas yang Dibuat atau Diubah

- `database/seeders/InitialCurriculumSeeder.php` `[UBAH]`
- `database/seeders/SectionOneContentSeeder.php` `[UBAH]` *(versi lengkap v2 dengan Pelajaran 1.1–1.5 + 20 soal Kuis Bagian 1)*
- `tests/Feature/SectionOneContentSeederTest.php` `[BARU]` *(v1: tanpa `BadgeSeeder`)*

### Langkah dan Kode Lengkap

1. Buka `database/seeders/InitialCurriculumSeeder.php`, tambahkan impor `UnitQuiz` dan pemanggilan `UnitQuiz::firstOrCreate(...)` di akhir loop `$curriculum`:

```php
use App\Enums\ContentStatus;
use App\Models\Lesson;
use App\Models\Unit;
// + TAMBAHKAN import model UnitQuiz
use App\Models\UnitQuiz;
use Illuminate\Database\Seeder;
```

**Penjelasan Kode — `database/seeders/InitialCurriculumSeeder.php` (Impor `UnitQuiz`)**
- **Fungsi & Tujuan:** Mengimpor model `UnitQuiz` agar seeder kerangka kurikulum dapat menyiapkan kuis untuk setiap bagian.
- **Penjelasan Kode:** Ditambahkan di blok `use App\Models\*` tepat setelah `Unit`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor ini.

```php
                Lesson::firstOrCreate(
                    [
                        'unit_id' => $unit->id,
                        'order_number' => $lessonOrder,
                    ],
                    [
                        'title' => $lessonTitle,
                        'description' => null,
                        'objective' => null,
                        'content_version' => 1,
                        'status' => ContentStatus::Draft,
                    ]
                );
            }

            // + TAMBAHKAN pembuatan kerangka UnitQuiz untuk tiap Bagian
            UnitQuiz::firstOrCreate(
                ['unit_id' => $unit->id],
                [
                    'title' => "Kuis Bagian {$unitOrder}: {$unitData['title']}",
                    'description' => "Evaluasi pemahaman seluruh materi pada Bagian {$unitOrder}.",
                    'passing_score' => 75.00,
                    'content_version' => 1,
                    'status' => ContentStatus::Draft,
                ]
            );
        }
    }
}
```

**Penjelasan Kode — `database/seeders/InitialCurriculumSeeder.php` (`UnitQuiz::firstOrCreate`)**
- **Fungsi & Tujuan:** Memastikan setiap Bagian (1 sampai 5) otomatis memiliki satu baris `unit_quizzes` awal berstatus `draft` dan ambang lulus `75.00`.
- **Penjelasan Kode:** Memakai `UnitQuiz::firstOrCreate(['unit_id' => $unit->id], [...])` sehingga aman dijalankan ulang tanpa melanggar constraint unik `unit_id` dan tidak menimpa kuis Bagian 1 yang sudah diterbitkan oleh `SectionOneContentSeeder`.
- **Breakdown Query & Skema/Transaksi:** Mengeksekusi `SELECT ... WHERE unit_id = ? LIMIT 1` dan hanya melakukan `INSERT` ke `unit_quizzes` apabila baris belum ada.

2. Perbarui `database/seeders/SectionOneContentSeeder.php` ke **versi lengkap v2** (menambahkan `UnitQuiz`, pengumpulan `$quizQuestions`, loop `$quiz->questions()`, serta definisi penuh Pelajaran 1.2–1.5 sehingga seluruh 30 soal pelajaran dan 20 soal Kuis Bagian 1 terisi). Agar bebas kesalahan penyisipan array bertingkat, salin utuh kode `database/seeders/SectionOneContentSeeder.php` berikut (bagian yang baru dibanding Increment 1C ditandai komentar `// + TAMBAHKAN`):

```php
<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\MaterialExample;
use App\Models\Unit;
// + TAMBAHKAN import model UnitQuiz
use App\Models\UnitQuiz;
use App\Models\Vocabulary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SectionOneContentSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $unit1 = Unit::where('order_number', 1)->firstOrFail();
            $unit1->update([
                'title' => 'Identitas, Sapaan & Kata Tanya',
                'description' => "Mengenal kata ganti orang, kata sandang 'i', salam harian, menanyakan kabar, keberadaan, perpisahan, kata tanya dasar, dan perkenalan diri.",
                'status' => ContentStatus::Published,
            ]);

            // + TAMBAHKAN pengambilan kerangka kuis Bagian 1 dan penampung soal kuis
            $quiz = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();

            $lessonDefinitions = $this->lessonDefinitions();
            $quizQuestions = [];

            foreach ($lessonDefinitions as $orderNumber => $definition) {
                $lesson = Lesson::updateOrCreate(
                    [
                        'unit_id' => $unit1->id,
                        'order_number' => $orderNumber,
                    ],
                    [
                        'title' => $definition['title'],
                        'description' => $definition['description'],
                        'objective' => $definition['objective'],
                        'content_version' => 1,
                        'status' => ContentStatus::Published,
                    ]
                );

                $this->resetLessonContent($lesson);

                $activityOrder = 1;
                foreach ($definition['segments'] as $segment) {
                    $materialActivity = $lesson->activities()->create([
                        'activity_type' => ActivityType::Material,
                        'title' => $segment['material_title'],
                        'instruction' => 'Pelajari kosakata dan catatan baca berikut sebelum melanjutkan ke latihan.',
                        'order_number' => $activityOrder++,
                        'is_required' => true,
                    ]);

                    $material = $materialActivity->material()->create([
                        'content' => $segment['material_content'],
                        'explanation' => $segment['material_explanation'],
                        'estimated_duration' => 3,
                    ]);

                    foreach ($segment['vocabularies'] as $vocabIndex => $vocabData) {
                        $vocab = Vocabulary::create([
                            'unit_id' => $unit1->id,
                            'first_lesson_id' => $lesson->id,
                            'pasan_word' => $vocabData['pasan_word'],
                            'indonesian_meaning' => $vocabData['indonesian_meaning'],
                            'category' => $vocabData['category'],
                            'source_note' => 'Materi Modul 1 Bahasa Pasan (Ratahan)',
                            'validation_status' => ContentStatus::Approved,
                        ]);

                        $material->vocabularies()->attach($vocab->id, [
                            'id' => Str::uuid()->toString(),
                            'order_number' => $vocabIndex + 1,
                        ]);
                    }

                    foreach ($segment['examples'] as $exampleIndex => $exampleData) {
                        MaterialExample::create([
                            'material_id' => $material->id,
                            'pasan_text' => $exampleData['pasan_text'],
                            'indonesian_translation' => $exampleData['indonesian_translation'],
                            'order_number' => $exampleIndex + 1,
                        ]);
                    }

                    $exerciseActivity = $lesson->activities()->create([
                        'activity_type' => ActivityType::Exercise,
                        'title' => $segment['exercise_title'],
                        'instruction' => 'Jawab seluruh 3 soal latihan berikut sebelum melanjutkan.',
                        'order_number' => $activityOrder++,
                        'is_required' => true,
                    ]);

                    foreach ($segment['questions'] as $questionIndex => $questionData) {
                        $question = $exerciseActivity->questions()->create([
                            'question_type' => $questionData['question_type'],
                            'question_text' => $questionData['question_text'],
                            'question_data' => $questionData['question_data'],
                            'explanation' => $questionData['explanation'],
                            'points' => 10.00,
                            'order_number' => $questionIndex + 1,
                        ]);

                        $question->answerKey()->create([
                            'answer_key' => $questionData['answer_key'],
                        ]);

                        // + TAMBAHKAN pengumpulan soal bertanda in_quiz untuk Kuis Bagian 1
                        if ($questionData['in_quiz'] ?? false) {
                            $quizQuestions[] = [
                                'primary_lesson_id' => $lesson->id,
                                'question_type' => $questionData['question_type'],
                                'question_text' => $questionData['question_text'],
                                'question_data' => $questionData['question_data'],
                                'explanation' => $questionData['explanation'],
                                'answer_key' => $questionData['answer_key'],
                            ];
                        }
                    }
                }
            }

            // + TAMBAHKAN penerbitan Kuis Bagian 1 beserta 20 soal dan kunci jawabannya
            $quiz->update([
                'title' => "Kuis Bagian 1: {$unit1->title}",
                'description' => 'Evaluasi pemahaman seluruh materi pada Bagian 1.',
                'passing_score' => 75.00,
                'content_version' => 1,
                'status' => ContentStatus::Published,
            ]);

            $quiz->questions()->delete();

            foreach ($quizQuestions as $quizIndex => $quizItem) {
                $quizQuestion = $quiz->questions()->create([
                    'primary_lesson_id' => $quizItem['primary_lesson_id'],
                    'question_type' => $quizItem['question_type'],
                    'question_text' => $quizItem['question_text'],
                    'question_data' => $quizItem['question_data'],
                    'explanation' => $quizItem['explanation'],
                    'points' => 5.00,
                    'order_number' => $quizIndex + 1,
                ]);

                $quizQuestion->answerKey()->create([
                    'answer_key' => $quizItem['answer_key'],
                ]);
            }
        });
    }

    private function resetLessonContent(Lesson $lesson): void
    {
        $lesson->activities()->delete();
        Vocabulary::where('first_lesson_id', $lesson->id)->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lessonDefinitions(): array
    {
        return [
            1 => [
                'title' => 'Kata Ganti Tunggal & Jamak Awal',
                'description' => "Mengenal kata ganti orang tunggal ('i ya'', 'i kau', 'i se') serta perbedaan bentuk jamak 'i kami' dan 'i kite'.",
                'objective' => "Pelajar mampu membedakan kata ganti tunggal dan kata ganti jamak orang pertama ('i kami' vs 'i kite').",
                'segments' => [
                    [
                        'material_title' => "Kartu Materi 1: Kata Ganti Tunggal & Sandang 'i'",
                        'material_content' => "Dalam bahasa Ratahan, kata ganti orang selalu diawali kata sandang 'i'. Khusus 'i ya'' (aku), huruf 'i' sering luluh menjadi ya'.",
                        'material_explanation' => "Catatan Baca: Tanda petik (') pada ya' dibaca sebagai henti singkat (glotal).",
                        'vocabularies' => [
                            ['pasan_word' => "i ya'", 'indonesian_meaning' => 'aku / saya', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i kau', 'indonesian_meaning' => 'engkau', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i se', 'indonesian_meaning' => 'ia / dia', 'category' => 'Kata Ganti'],
                        ],
                        'examples' => [
                            ['pasan_text' => "i ya'", 'indonesian_translation' => 'aku / saya'],
                            ['pasan_text' => 'i se', 'indonesian_translation' => 'ia / dia'],
                        ],
                        'exercise_title' => 'Latihan 1.1A: Kata Ganti Tunggal',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti kata ganti 'i kau'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Aku'],
                                        ['id' => 'B', 'label' => 'Engkau'],
                                        ['id' => 'C', 'label' => 'Ia'],
                                        ['id' => 'D', 'label' => 'Mereka'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'i kau' berarti Engkau.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Bagaimana mengatakan 'ia / dia' dalam bahasa Ratahan?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => "i ya'"],
                                        ['id' => 'B', 'label' => 'i kau'],
                                        ['id' => 'C', 'label' => 'i se'],
                                        ['id' => 'D', 'label' => "ya'"],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'C'],
                                'explanation' => "Kata ganti untuk 'ia / dia' dalam bahasa Ratahan adalah 'i se'.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi kata ganti untuk 'aku / saya':",
                                'question_data' => [
                                    'template' => 'i ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => "ya'"],
                                        ['id' => 'B', 'label' => 'kau'],
                                        ['id' => 'C', 'label' => 'se'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Aku / saya dalam bahasa Ratahan adalah i ya'.",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Kata Ganti 'i kami' & 'i kite'",
                        'material_content' => "Bedakan dua bentuk jamak orang pertama: 'i kami' (tidak menyertakan lawan bicara) dan 'i kite' (menyertakan lawan bicara).",
                        'material_explanation' => "Catatan Baca: Keduanya tetap memakai kata sandang 'i' di depan.",
                        'vocabularies' => [
                            ['pasan_word' => 'i kami', 'indonesian_meaning' => 'kami', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i kite', 'indonesian_meaning' => 'kita', 'category' => 'Kata Ganti'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'i kami', 'indonesian_translation' => 'kami (tidak menyertakan lawan bicara)'],
                            ['pasan_text' => 'i kite', 'indonesian_translation' => 'kita (menyertakan lawan bicara)'],
                        ],
                        'exercise_title' => "Latihan 1.1B: Kata Ganti 'i kami' & 'i kite'",
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti kata ganti 'i kami'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Aku / saya'],
                                        ['id' => 'B', 'label' => 'Engkau'],
                                        ['id' => 'C', 'label' => 'Kami'],
                                        ['id' => 'D', 'label' => 'Kita'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'C'],
                                'explanation' => "'i kami' berarti Kami (tidak menyertakan lawan bicara).",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi kata ganti untuk 'kita' (termasuk lawan bicara):",
                                'question_data' => [
                                    'template' => 'i ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'kite'],
                                        ['id' => 'B', 'label' => 'kami'],
                                        ['id' => 'C', 'label' => 'kau'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Bentuk 'kita' yang menyertakan lawan bicara adalah i kite.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Manakah kata ganti untuk 'kita' (termasuk lawan bicara)?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'i kami'],
                                        ['id' => 'B', 'label' => 'i kite'],
                                        ['id' => 'C', 'label' => 'i kau'],
                                        ['id' => 'D', 'label' => 'i se'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'i kite' berarti kita (menyertakan lawan bicara).",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                ],
            ],
            // + TAMBAHKAN definisi Pelajaran 1.2 sampai 1.5
            2 => [
                'title' => "Kata Ganti Jamak & Sandang 'i'",
                'description' => "Mempelajari kata ganti jamak 'i kumu' dan 'i mangase', serta penggunaan kata sandang 'i' pada nama pribadi, jabatan, dan partikel 'ren'.",
                'objective' => "Pelajar mampu menggunakan 'i kumu', 'i mangase', sandang nama/jabatan dengan 'i', dan ungkapan 'ya'' ren'.",
                'segments' => [
                    [
                        'material_title' => "Kartu Materi 1: Kata Ganti 'i kumu' & 'i mangase'",
                        'material_content' => "Lengkapi kata ganti jamak untuk orang kedua ('i kumu') dan orang ketiga ('i mangase').",
                        'material_explanation' => "Catatan Baca: Semua kata ganti orang dalam bahasa Ratahan diawali sandang 'i'.",
                        'vocabularies' => [
                            ['pasan_word' => 'i kumu', 'indonesian_meaning' => 'kamu sekalian', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i mangase', 'indonesian_meaning' => 'mereka', 'category' => 'Kata Ganti'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'i kumu', 'indonesian_translation' => 'kamu sekalian'],
                            ['pasan_text' => 'i mangase', 'indonesian_translation' => 'mereka'],
                        ],
                        'exercise_title' => 'Latihan 1.2A: Kata Ganti Jamak',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Terjemahan yang tepat untuk 'mereka' adalah...",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'i kami'],
                                        ['id' => 'B', 'label' => 'i kite'],
                                        ['id' => 'C', 'label' => 'i kumu'],
                                        ['id' => 'D', 'label' => 'i mangase'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'D'],
                                'explanation' => "'i mangase' berarti mereka.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::Matching,
                                'question_text' => 'Cocokkan kata ganti dengan artinya:',
                                'question_data' => [
                                    'left_items' => [
                                        ['id' => 'L1', 'text' => 'i kami'],
                                        ['id' => 'L2', 'text' => 'i kite'],
                                        ['id' => 'L3', 'text' => 'i kumu'],
                                        ['id' => 'L4', 'text' => "i ya'"],
                                    ],
                                    'right_items' => [
                                        ['id' => 'R1', 'text' => 'Kita'],
                                        ['id' => 'R2', 'text' => 'Aku / saya'],
                                        ['id' => 'R3', 'text' => 'Kami'],
                                        ['id' => 'R4', 'text' => 'Kamu sekalian'],
                                    ],
                                ],
                                'answer_key' => [
                                    'pairs' => [
                                        'L1' => 'R3',
                                        'L2' => 'R1',
                                        'L3' => 'R4',
                                        'L4' => 'R2',
                                    ],
                                ],
                                'explanation' => "i kami = Kami, i kite = Kita, i kumu = Kamu sekalian, i ya' = Aku / saya.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti kata ganti 'i kumu'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Kami'],
                                        ['id' => 'B', 'label' => 'Kita'],
                                        ['id' => 'C', 'label' => 'Kamu sekalian'],
                                        ['id' => 'D', 'label' => 'Mereka'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'C'],
                                'explanation' => "'i kumu' berarti Kamu (sekalian).",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Kata Sandang Nama, Jabatan & 'ren'",
                        'material_content' => "Kata sandang 'i' juga dipakai di depan nama pribadi dan jabatan. Tambahkan 'ren' untuk menyatakan 'juga'.",
                        'material_explanation' => 'Catatan Baca: Contoh jabatan lain: i kapala skola (kepala sekolah).',
                        'vocabularies' => [
                            ['pasan_word' => 'i Alek', 'indonesian_meaning' => 'si Alek', 'category' => 'Kata Sandang'],
                            ['pasan_word' => 'i kuntua', 'indonesian_meaning' => 'hukum tua / kepala desa', 'category' => 'Jabatan'],
                            ['pasan_word' => 'ren', 'indonesian_meaning' => 'juga', 'category' => 'Partikel'],
                            ['pasan_word' => "ya' ren", 'indonesian_meaning' => 'saya juga', 'category' => 'Ungkapan'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'i Alek', 'indonesian_translation' => 'si Alek'],
                            ['pasan_text' => "ya' ren", 'indonesian_translation' => 'saya juga'],
                        ],
                        'exercise_title' => "Latihan 1.2B: Kata Sandang Nama, Jabatan & 'ren'",
                        'questions' => [
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi kata sandang yang tepat untuk menyebut nama 'si Wulan':",
                                'question_data' => [
                                    'template' => '___ Wulan',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'i'],
                                        ['id' => 'B', 'label' => 'su'],
                                        ['id' => 'C', 'label' => 'si'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Kata sandang di depan nama pribadi adalah 'i' (i Wulan).",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti ungkapan 'i kuntua'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Si guru'],
                                        ['id' => 'B', 'label' => 'Hukum tua / kepala desa'],
                                        ['id' => 'C', 'label' => 'Anak-anak'],
                                        ['id' => 'D', 'label' => 'Mereka sekalian'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'i kuntua' berarti Hukum tua / kepala desa.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::WordOrder,
                                'question_text' => "Susun balok kata berikut untuk arti 'saya juga':",
                                'question_data' => [
                                    'words' => [
                                        ['id' => 'W1', 'text' => 'ren'],
                                        ['id' => 'W2', 'text' => "ya'"],
                                        ['id' => 'W3', 'text' => 'kumu'],
                                        ['id' => 'W4', 'text' => 'se'],
                                    ],
                                ],
                                'answer_key' => ['correct_order' => ['W2', 'W1']],
                                'explanation' => "Susunan yang benar untuk 'saya juga' adalah ya' ren.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
            3 => [
                'title' => 'Salam Harian & Respon Sopan',
                'description' => "Mempelajari salam pagi 'Siambae', salam siang 'Tabea', serta respon sopan 'Oo'' dan 'Tirima kase'.",
                'objective' => 'Pelajar mampu menyapa sesuai waktu dan membalas percakapan dengan santun.',
                'segments' => [
                    [
                        'material_title' => 'Kartu Materi 1: Salam Pagi & Siang',
                        'material_content' => "Gunakan salam sesuai waktu: 'Siambae' untuk pagi hari dan 'Tabea' untuk siang atau tengah hari.",
                        'material_explanation' => "Catatan Baca: 'Tabea' (tabik) adalah salam sopan yang dibalas kembali dengan 'Tabea'.",
                        'vocabularies' => [
                            ['pasan_word' => 'Siambae', 'indonesian_meaning' => 'selamat pagi', 'category' => 'Salam'],
                            ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'selamat siang / tengah hari', 'category' => 'Salam'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'Siambae, i Alek.', 'indonesian_translation' => 'Selamat pagi, si Alek.'],
                            ['pasan_text' => 'Tabea, ses Mari.', 'indonesian_translation' => 'Selamat siang, zus Mari.'],
                        ],
                        'exercise_title' => 'Latihan 1.3A: Salam Pagi & Siang',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti salam 'Tabea'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Selamat pagi'],
                                        ['id' => 'B', 'label' => 'Selamat siang / tengah hari'],
                                        ['id' => 'C', 'label' => 'Terima kasih'],
                                        ['id' => 'D', 'label' => 'Ya'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Tabea' berarti Selamat siang / tengah hari.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => 'Lengkapi sapaan pagi berikut:',
                                'question_data' => [
                                    'template' => '___, i Alek.',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'Siambae'],
                                        ['id' => 'B', 'label' => 'Tabea'],
                                        ['id' => 'C', 'label' => "Ya' ren"],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Salam pagi hari dalam bahasa Ratahan adalah 'Siambae'.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => 'Lengkapi balasan salam tengah hari berikut:',
                                'question_data' => [
                                    'template' => '___, ses Mari. (Selamat siang, zus Mari.)',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'Tabea'],
                                        ['id' => 'B', 'label' => 'Siambae'],
                                        ['id' => 'C', 'label' => "Ya' ren"],
                                        ['id' => 'D', 'label' => 'I kau'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Salam siang 'Tabea' dibalas kembali dengan 'Tabea'.",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Respon Sopan: 'Oo'' & 'Tirima kase'",
                        'material_content' => "Biasakan membalas dengan santun menggunakan 'Oo'' (ya) dan 'Tirima kase' (terima kasih).",
                        'material_explanation' => "Catatan Baca: 'Tirima kase' juga sering disingkat menjadi 'Makase'.",
                        'vocabularies' => [
                            ['pasan_word' => "Oo'", 'indonesian_meaning' => 'ya', 'category' => 'Respon Sopan'],
                            ['pasan_word' => 'Tirima kase', 'indonesian_meaning' => 'terima kasih', 'category' => 'Respon Sopan'],
                        ],
                        'examples' => [
                            ['pasan_text' => "Oo'", 'indonesian_translation' => 'ya'],
                            ['pasan_text' => 'Tirima kase', 'indonesian_translation' => 'terima kasih'],
                        ],
                        'exercise_title' => 'Latihan 1.3B: Respon Sopan',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => 'Salam yang digunakan untuk menyapa pada pagi hari adalah...',
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Tabea'],
                                        ['id' => 'B', 'label' => 'Siambae'],
                                        ['id' => 'C', 'label' => 'Tirima kase'],
                                        ['id' => 'D', 'label' => "Oo'"],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Siambae' digunakan untuk menyapa pada pagi hari.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Bagaimana mengucapkan 'terima kasih' dalam bahasa Ratahan?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Siambae'],
                                        ['id' => 'B', 'label' => 'Tabea'],
                                        ['id' => 'C', 'label' => "Oo'"],
                                        ['id' => 'D', 'label' => 'Tirima kase'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'D'],
                                'explanation' => "'Tirima kase' berarti terima kasih.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::Matching,
                                'question_text' => 'Cocokkan salam dan respon sopan:',
                                'question_data' => [
                                    'left_items' => [
                                        ['id' => 'L1', 'text' => 'Siambae'],
                                        ['id' => 'L2', 'text' => 'Tabea'],
                                        ['id' => 'L3', 'text' => "Oo'"],
                                        ['id' => 'L4', 'text' => 'Tirima kase'],
                                    ],
                                    'right_items' => [
                                        ['id' => 'R1', 'text' => 'Terima kasih'],
                                        ['id' => 'R2', 'text' => 'Selamat pagi'],
                                        ['id' => 'R3', 'text' => 'Ya'],
                                        ['id' => 'R4', 'text' => 'Selamat siang'],
                                    ],
                                ],
                                'answer_key' => [
                                    'pairs' => [
                                        'L1' => 'R2',
                                        'L2' => 'R4',
                                        'L3' => 'R3',
                                        'L4' => 'R1',
                                    ],
                                ],
                                'explanation' => "Siambae = Selamat pagi, Tabea = Selamat siang, Oo' = Ya, Tirima kase = Terima kasih.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
            4 => [
                'title' => 'Tanya Kabar, Keberadaan & Pamit',
                'description' => "Menanyakan kabar ('Kuntan pakura?', 'Mapiho-piho'?'), menanyakan keberadaan ('one'), serta berpamitan ('Men musoma').",
                'objective' => "Pelajar mampu menanyakan kabar, memakai ungkapan 'one' saat bertamu, dan berpamitan dengan 'Men musoma'.",
                'segments' => [
                    [
                        'material_title' => 'Kartu Materi 1: Menanyakan Kabar',
                        'material_content' => 'Dua ungkapan hangat untuk menanyakan kabar keluarga atau kenalan.',
                        'material_explanation' => "Catatan Baca: 'Mapiho-piho'?' berasal dari pengulangan kata 'mapiho'' (baik).",
                        'vocabularies' => [
                            ['pasan_word' => 'Kuntan pakura?', 'indonesian_meaning' => 'apa kabar?', 'category' => 'Tanya Kabar'],
                            ['pasan_word' => "Mapiho-piho'?", 'indonesian_meaning' => 'baik-baik?', 'category' => 'Tanya Kabar'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'Tabea, kuntan pakura?', 'indonesian_translation' => 'Selamat siang, apa kabar?'],
                            ['pasan_text' => "Mapiho-piho'?", 'indonesian_translation' => 'Baik-baik?'],
                        ],
                        'exercise_title' => 'Latihan 1.4A: Menanyakan Kabar',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti pertanyaan 'Kuntan pakura?'",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Terima kasih'],
                                        ['id' => 'B', 'label' => 'Apa kabar?'],
                                        ['id' => 'C', 'label' => 'Selamat pagi'],
                                        ['id' => 'D', 'label' => 'Baik-baik?'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Kuntan pakura?' berarti Apa kabar?.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti pertanyaan 'Mapiho-piho'?'",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Apa kabar?'],
                                        ['id' => 'B', 'label' => 'Baik-baik?'],
                                        ['id' => 'C', 'label' => 'Ada?'],
                                        ['id' => 'D', 'label' => 'Sampai ketemu lagi'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Mapiho-piho'?' berarti Baik-baik?.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::WordOrder,
                                'question_text' => "Susun sapaan siang 'Selamat siang, apa kabar?':",
                                'question_data' => [
                                    'words' => [
                                        ['id' => 'W1', 'text' => 'kuntan pakura?'],
                                        ['id' => 'W2', 'text' => 'Tabea,'],
                                        ['id' => 'W3', 'text' => 'Siambae,'],
                                        ['id' => 'W4', 'text' => "Oo'"],
                                    ],
                                ],
                                'answer_key' => ['correct_order' => ['W2', 'W1']],
                                'explanation' => "Susunan yang benar adalah Tabea, kuntan pakura?.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Keberadaan ('one') & Berpamitan",
                        'material_content' => "Kata 'one' (ada) bisa dipakai untuk bertanya ('one?') sekaligus menjawab ('one!'). Akhiri percakapan dengan 'Men musoma'.",
                        'material_explanation' => "Catatan Baca: Intonasi naik saat bertanya 'one?', intonasi tegas saat menjawab 'one!'.",
                        'vocabularies' => [
                            ['pasan_word' => 'one', 'indonesian_meaning' => 'ada', 'category' => 'Keberadaan'],
                            ['pasan_word' => 'Men musoma', 'indonesian_meaning' => 'sampai ketemu lagi / nanti ketemu', 'category' => 'Pamit'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'One? / One!', 'indonesian_translation' => 'Ada? / Ada!'],
                            ['pasan_text' => 'Tirima kase. Men musoma.', 'indonesian_translation' => 'Terima kasih. Sampai ketemu lagi.'],
                        ],
                        'exercise_title' => 'Latihan 1.4B: Keberadaan & Berpamitan',
                        'questions' => [
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi ungkapan untuk bertanya maupun menjawab 'Ada':",
                                'question_data' => [
                                    'template' => '___? / ___! (Ada? / Ada!)',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'One'],
                                        ['id' => 'B', 'label' => "Oo'"],
                                        ['id' => 'C', 'label' => 'Siambae'],
                                        ['id' => 'D', 'label' => 'Tabea'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Kata 'One' dipakai baik untuk bertanya 'One?' maupun menjawab 'One!'.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi jawaban 'Ya, terima kasih' berikut:",
                                'question_data' => [
                                    'template' => '___, tirima kase.',
                                    'choices' => [
                                        ['id' => 'A', 'label' => "Oo'"],
                                        ['id' => 'B', 'label' => 'One'],
                                        ['id' => 'C', 'label' => 'Apa'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "'Ya' dalam bahasa Ratahan adalah Oo'.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi ungkapan berpamitan 'Terima kasih. Sampai ketemu lagi':",
                                'question_data' => [
                                    'template' => 'Tirima kase. ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'Men musoma'],
                                        ['id' => 'B', 'label' => 'Siambae'],
                                        ['id' => 'C', 'label' => 'Tabea'],
                                        ['id' => 'D', 'label' => "Mapiho-piho'"],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "'Sampai ketemu lagi' adalah Men musoma.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
            5 => [
                'title' => 'Kata Tanya & Perkenalan Diri',
                'description' => "Mengenal 4 kata tanya dasar ('isai?', 'apa tii?', 'apa tee?', 'makura?') serta pola kalimat perkenalan diri.",
                'objective' => "Pelajar mampu menanyakan identitas dengan 'Ikau isai?' dan memperkenalkan diri dengan pola 'Ya'' i [Nama]'.",
                'segments' => [
                    [
                        'material_title' => 'Kartu Materi 1: Kata Tanya Dasar',
                        'material_content' => "Kenali 4 kata tanya penting dan bedakan kata tunjuk 'tii' (ini) dengan 'tee' (itu).",
                        'material_explanation' => 'Catatan Baca: Ingat pasangan pendeknya: tii = ini, tee = itu.',
                        'vocabularies' => [
                            ['pasan_word' => 'isai?', 'indonesian_meaning' => 'siapa?', 'category' => 'Kata Tanya'],
                            ['pasan_word' => 'apa tii?', 'indonesian_meaning' => 'apa ini?', 'category' => 'Kata Tanya'],
                            ['pasan_word' => 'apa tee?', 'indonesian_meaning' => 'apa itu?', 'category' => 'Kata Tanya'],
                            ['pasan_word' => 'makura?', 'indonesian_meaning' => 'kenapa? / mengapa?', 'category' => 'Kata Tanya'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'apa tii?', 'indonesian_translation' => 'apa ini?'],
                            ['pasan_text' => 'apa tee?', 'indonesian_translation' => 'apa itu?'],
                        ],
                        'exercise_title' => 'Latihan 1.5A: Kata Tanya Dasar',
                        'questions' => [
                            [
                                'question_type' => QuestionType::Matching,
                                'question_text' => 'Pasangkan kata tanya dengan artinya:',
                                'question_data' => [
                                    'left_items' => [
                                        ['id' => 'L1', 'text' => 'isai?'],
                                        ['id' => 'L2', 'text' => 'apa tii?'],
                                        ['id' => 'L3', 'text' => 'apa tee?'],
                                        ['id' => 'L4', 'text' => 'makura?'],
                                    ],
                                    'right_items' => [
                                        ['id' => 'R1', 'text' => 'Apa itu?'],
                                        ['id' => 'R2', 'text' => 'Kenapa?'],
                                        ['id' => 'R3', 'text' => 'Siapa?'],
                                        ['id' => 'R4', 'text' => 'Apa ini?'],
                                    ],
                                ],
                                'answer_key' => [
                                    'pairs' => [
                                        'L1' => 'R3',
                                        'L2' => 'R4',
                                        'L3' => 'R1',
                                        'L4' => 'R2',
                                    ],
                                ],
                                'explanation' => 'isai? = Siapa?, apa tii? = Apa ini?, apa tee? = Apa itu?, makura? = Kenapa?.',
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti pertanyaan 'apa tii?'",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Siapa?'],
                                        ['id' => 'B', 'label' => 'Apa ini?'],
                                        ['id' => 'C', 'label' => 'Apa itu?'],
                                        ['id' => 'D', 'label' => 'Kenapa?'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'apa tii?' berarti Apa ini?.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi pertanyaan 'Apa itu?' (ingat tee = itu):",
                                'question_data' => [
                                    'template' => 'apa ___?',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'tee'],
                                        ['id' => 'B', 'label' => 'tii'],
                                        ['id' => 'C', 'label' => 'isai'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "'Apa itu?' dalam bahasa Ratahan adalah apa tee?.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                    [
                        'material_title' => 'Kartu Materi 2: Perkenalan Diri',
                        'material_content' => "Tanyakan nama dengan 'Ikau isai?' dan perkenalkan diri dengan pola 'Ya' i [Nama]'.",
                        'material_explanation' => "Catatan Baca: Jangan lupa kata sandang 'i' di depan nama pribadi: Ya' i Joni.",
                        'vocabularies' => [
                            ['pasan_word' => 'Ikau isai?', 'indonesian_meaning' => 'siapa engkau?', 'category' => 'Perkenalan'],
                            ['pasan_word' => "Ya' i Joni", 'indonesian_meaning' => 'saya Joni', 'category' => 'Perkenalan'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'Ikau isai?', 'indonesian_translation' => 'Siapa engkau?'],
                            ['pasan_text' => "Siambae. Ya' i Joni.", 'indonesian_translation' => 'Selamat pagi. Saya Joni.'],
                        ],
                        'exercise_title' => 'Latihan 1.5B: Perkenalan Diri',
                        'questions' => [
                            [
                                'question_type' => QuestionType::WordOrder,
                                'question_text' => "Susun kalimat perkenalan 'Saya Joni':",
                                'question_data' => [
                                    'words' => [
                                        ['id' => 'W1', 'text' => 'i'],
                                        ['id' => 'W2', 'text' => "Ya'"],
                                        ['id' => 'W3', 'text' => 'Joni'],
                                        ['id' => 'W4', 'text' => 'isai'],
                                    ],
                                ],
                                'answer_key' => ['correct_order' => ['W2', 'W1', 'W3']],
                                'explanation' => "Susunan yang benar adalah Ya' i Joni.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Bagaimana menanyakan 'Siapa engkau?' dalam bahasa Ratahan?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Ikau isai?'],
                                        ['id' => 'B', 'label' => "Ya' i Joni"],
                                        ['id' => 'C', 'label' => 'Makura?'],
                                        ['id' => 'D', 'label' => 'Kuntan pakura?'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'A'],
                                'explanation' => "'Siapa engkau?' diucapkan Ikau isai?.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi ungkapan perkenalan 'Selamat pagi. Saya Joni':",
                                'question_data' => [
                                    'template' => 'Siambae. ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => "Ya' i Joni"],
                                        ['id' => 'B', 'label' => 'Men musoma'],
                                        ['id' => 'C', 'label' => 'Apa tii'],
                                        ['id' => 'D', 'label' => 'Kuntan pakura'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Untuk melengkapi perkenalan 'Saya Joni', gunakan Ya' i Joni.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
```

**Penjelasan Kode — `database/seeders/SectionOneContentSeeder.php` (v2)**
- **Fungsi & Tujuan:** Mengisi penuh seluruh 5 pelajaran Bagian 1 (`1.1` s.d. `1.5`, total 30 soal latihan dan 25 kosakata materi) beserta 20 soal evaluasi Kuis Bagian 1 (`status = Published`) secara idempoten.
- **Penjelasan Kode:**
  - `run()` mengambil `UnitQuiz` milik Bagian 1 lalu melakukan iterasi pada 5 pelajaran di `lessonDefinitions()`.
  - Setiap segmen membuat 1 aktivitas `Material` (beserta 1 `LessonMaterial`, kosakata berelasi `first_lesson_id`, dan contoh kalimat) diikuti 1 aktivitas `Exercise` berisi 3 soal dan kunci jawabannya.
  - Soal yang ditandai `'in_quiz' => true` (4 soal dari tiap pelajaran = 20 soal) ditampung ke `$quizQuestions`, lalu setelah loop pelajaran selesai, seluruh soal lama kuis dihapus dan diisi ulang dengan `points = 5.00` (total `100.00` poin) bersama `QuizQuestionAnswerKey` masing-masing.
- **Breakdown Query & Skema/Transaksi:**
  - Seluruh seeder dibungkus `DB::transaction(...)`: menjamin `Unit`, `Lesson`, `LessonActivity`, `Vocabulary`, `LessonQuestion`, `UnitQuiz`, dan `QuizQuestion` tersimpan atomik.
  - `$this->resetLessonContent($lesson)` dan `$quiz->questions()->delete()` mengandalkan `cascadeOnDelete()` di skema database untuk membersihkan soal dan kunci jawaban lama sebelum menyisipkan ulang, sehingga `SectionOneContentSeeder` aman dijalankan berkali-kali tanpa duplikasi data.
  - `Vocabulary::create([... 'first_lesson_id' => $lesson->id])` memastikan kosakata materi pelajaran tidak pernah terbaca oleh `Vocabulary::dictionary()` (`whereNull('first_lesson_id')`).

3. Buat berkas pengujian `tests/Feature/SectionOneContentSeederTest.php` (v1, tanpa `BadgeSeeder`) dengan isi lengkap berikut:

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\LessonQuestionAnswerKey;
use App\Models\QuizQuestion;
use App\Models\QuizQuestionAnswerKey;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use App\Models\Vocabulary;
use App\Services\ScoringService;
use Database\Seeders\InitialCurriculumSeeder;
use Database\Seeders\SectionOneContentSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('section one content seeder populates lessons 1.1-1.5 and quiz idempotently without leaking dictionary entries', function () {
    $this->seed([InitialCurriculumSeeder::class, SectionOneContentSeeder::class]);
    $this->seed([SectionOneContentSeeder::class]);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    expect($unit1->title)->toBe('Identitas, Sapaan & Kata Tanya');

    $lessons = Lesson::where('unit_id', $unit1->id)->orderBy('order_number')->get();

    expect($lessons)->toHaveCount(5);
    expect($lessons->every(fn (Lesson $l) => $l->status === ContentStatus::Published))->toBeTrue();

    expect(LessonActivity::where('activity_type', ActivityType::Material)->count())->toBe(10);
    expect(LessonActivity::where('activity_type', ActivityType::Exercise)->count())->toBe(10);
    expect(Vocabulary::whereNotNull('first_lesson_id')->count())->toBe(25);

    expect(LessonQuestion::count())->toBe(30);
    expect(LessonQuestionAnswerKey::count())->toBe(30);
    expect(LessonQuestion::where('question_type', QuestionType::MultipleChoice)->count())->toBe(14);
    expect(LessonQuestion::where('question_type', QuestionType::WordOrder)->count())->toBe(3);
    expect(LessonQuestion::where('question_type', QuestionType::Matching)->count())->toBe(3);
    expect(LessonQuestion::where('question_type', QuestionType::FillBlank)->count())->toBe(10);

    $quiz = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();
    expect($quiz->status)->toBe(ContentStatus::Published);
    expect(QuizQuestion::where('quiz_id', $quiz->id)->count())->toBe(20);
    expect(QuizQuestion::where('quiz_id', $quiz->id)->where('question_type', QuestionType::WordOrder)->count())->toBe(2);
    expect(QuizQuestionAnswerKey::count())->toBe(20);

    foreach ($lessons as $lesson) {
        $activities = $lesson->activities()->orderBy('order_number')->get();
        expect($activities)->toHaveCount(4);
        expect($activities[0]->activity_type)->toBe(ActivityType::Material);
        expect($activities[1]->activity_type)->toBe(ActivityType::Exercise);
        expect($activities[2]->activity_type)->toBe(ActivityType::Material);
        expect($activities[3]->activity_type)->toBe(ActivityType::Exercise);
        expect(QuizQuestion::where('quiz_id', $quiz->id)->where('primary_lesson_id', $lesson->id)->count())->toBe(4);
    }

    expect(Vocabulary::dictionary()->count())->toBe(0);
});

test('all seeded lesson and quiz questions grade accurately including partial matching', function () {
    $this->seed([InitialCurriculumSeeder::class, SectionOneContentSeeder::class]);

    $scoring = app(ScoringService::class);

    foreach (LessonQuestion::with('answerKey')->get() as $question) {
        $key = $question->answerKey->answer_key;
        $response = match ($question->question_type) {
            QuestionType::MultipleChoice => ['selected_option' => $key['correct_option']],
            QuestionType::WordOrder => ['ordered_words' => $key['correct_order']],
            QuestionType::FillBlank => ['selected_choice' => $key['correct_choice']],
            QuestionType::Matching => ['pairs' => $key['pairs']],
        };

        $graded = $scoring->gradeQuestion($question, $response);
        expect($graded['is_correct'])->toBeTrue();
        expect($graded['earned_points'])->toBe((float) $question->points);

        if ($question->question_type === QuestionType::WordOrder) {
            $wrongOrder = $scoring->gradeQuestion($question, [
                'ordered_words' => array_reverse($key['correct_order']),
            ]);
            expect($wrongOrder['is_correct'])->toBeFalse();
            expect($wrongOrder['earned_points'])->toBe(0.0);
        }

        if ($question->question_type === QuestionType::Matching) {
            $halfPairs = array_slice($key['pairs'], 0, 2, true);
            $partial = $scoring->gradeQuestion($question, ['pairs' => $halfPairs]);
            expect($partial['is_correct'])->toBeFalse();
            expect($partial['earned_points'])->toBe(5.0);
        }
    }

    foreach (QuizQuestion::with('answerKey')->get() as $quizQuestion) {
        $key = $quizQuestion->answerKey->answer_key;
        $response = match ($quizQuestion->question_type) {
            QuestionType::MultipleChoice => ['selected_option' => $key['correct_option']],
            QuestionType::WordOrder => ['ordered_words' => $key['correct_order']],
            QuestionType::FillBlank => ['selected_choice' => $key['correct_choice']],
            QuestionType::Matching => ['pairs' => $key['pairs']],
        };

        $graded = $scoring->gradeQuestion($quizQuestion, $response);
        expect($graded['is_correct'])->toBeTrue();
        expect($graded['earned_points'])->toBe((float) $quizQuestion->points);
    }
});

test('learner can open seeded lesson 1.1 without answer keys in inertia props', function () {
    $this->seed([InitialCurriculumSeeder::class, SectionOneContentSeeder::class]);

    $this->post('/register', [
        'full_name' => 'Pelajar Bagian 1',
        'email' => 'pelajar.bagian1@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect('/learner');

    $user = User::where('email', 'pelajar.bagian1@example.com')->firstOrFail();
    $this->actingAs($user);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $lesson1 = Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail();

    $response = $this->get("/learner/lessons/{$lesson1->id}");
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/LessonPlayer')
        ->has('activities', 4)
        ->has('activities.1.questions', 3)
        ->has('activities.3.questions', 3)
        ->missing('activities.1.questions.0.answer_key')
        ->missing('activities.1.questions.0.explanation')
        ->missing('activities.3.questions.0.answer_key')
        ->missing('activities.3.questions.0.explanation')
    );

    expect($response->getContent())->not->toContain('correct_option');
    expect($response->getContent())->not->toContain('correct_choice');
    expect($response->getContent())->not->toContain('correct_order');
});
```

**Penjelasan Kode — `tests/Feature/SectionOneContentSeederTest.php` (v1)**
- **Fungsi & Tujuan:** Menguji secara otomatis bahwa seeder Bagian 1 bersifat idempoten, menghasilkan tepat 5 pelajaran (30 soal) dan 20 soal kuis dengan distribusi tipe yang akurat, lolos penilaian `ScoringService`, dan aman terhadap kebocoran kunci jawaban. *(Catatan: `BadgeSeeder::class` ditambahkan pada Modul 05 setelah fitur gamifikasi dibuat.)*
- **Penjelasan Kode:**
  - **Tes 1:** Menjalankan `SectionOneContentSeeder` dua kali lalu memverifikasi `10` aktivitas materi, `10` aktivitas latihan, `25` kosakata materi, `30` soal pelajaran (`14` PG, `3` Susun Kata, `3` Mencocokkan, `10` Isian), `20` soal kuis (4 soal per `primary_lesson_id`), dan `0` entri kamus mandiri.
  - **Tes 2:** Menguji seluruh `LessonQuestion` dan `QuizQuestion` terhadap `ScoringService::gradeQuestion()`—termasuk penolakan urutan salah pada `WordOrder` dan penilaian parsial `5.0` poin pada `Matching` saat hanya 2 dari 4 pasangan benar.
  - **Tes 3:** Mendaftarkan learner, membuka `/learner/lessons/{lesson}`, lalu memeriksa `assertInertia` dan HTML mentah (`getContent()`) agar tidak memuat `answer_key`, `explanation`, maupun string kunci.
- **Breakdown Query & Skema/Transaksi:** Memverifikasi langsung jumlah baris hasil seeder pada tabel `units`, `lessons`, `lesson_activities`, `vocabularies`, `lesson_questions`, `lesson_question_answer_keys`, `unit_quizzes`, `quiz_questions`, dan `quiz_question_answer_keys`.

### Checkpoint Verifikasi

Jalankan ulang seeder ke database lokal lalu jalankan `SectionOneContentSeederTest`:

```powershell
php -l database/seeders/InitialCurriculumSeeder.php
php -l database/seeders/SectionOneContentSeeder.php
php artisan db:seed
php artisan test --filter=SectionOneContentSeederTest
```

**Penjelasan Kode — Checkpoint Verifikasi Task 4.2**
- **Fungsi & Tujuan:** Memastikan seeder bebas error sintaks, sukses mengisi seluruh konten Bagian 1 ke MySQL lokal, dan seluruh asersi di `SectionOneContentSeederTest` lulus 100%.
- **Penjelasan Kode:** `php artisan db:seed` mengeksekusi `DatabaseSeeder` (yang memanggil `InitialCurriculumSeeder` dan `SectionOneContentSeeder`), sedangkan `php artisan test --filter=SectionOneContentSeederTest` menjalankan 3 test suite Pest pada SQLite `:memory:`.
- **Breakdown Query & Skema/Transaksi:** `php artisan db:seed` menjalankan transaksi penyisipan 5 pelajaran, 30 soal pelajaran, dan 20 soal kuis ke database lokal secara idempoten.

---
## Task 4.3: Memperluas `AccessControlService` & Membangun `QuizService` v1 (Lulus ≥ 75 Buka Unit Berikutnya)

### Tujuan dan Konsep

Seluruh gerbang kelayakan Kuis Bagian dan evaluasi nilainya diletakkan di lapisan service (`app/Services/`) agar controller tetap tipis dan transaksi database berjalan atomik:

1. **`AccessControlService::canStartUnitQuiz()` (v1):** Memastikan kuis sudah `published`, Bagian sudah terbuka di `unit_unlocks`, dan seluruh 5 pelajaran pada Bagian tersebut berstatus `published` serta telah diselesaikan pada `content_version` terkini. *(Pengecekan pemblokiran remedial aktif akan ditambahkan ke method ini pada Increment 2 / Modul 06.)*
2. **`QuizService` (v1):** Pada Increment 1D ini `QuizService` baru menyuntikkan `AccessControlService` dan `ScoringService` (belum ada `RecommendationService` maupun `GamificationService`):
   - `startOrResumeAttempt()` memvalidasi `canStartUnitQuiz()` dan melanjutkan percobaan `in_progress` jika sudah ada, atau membuat `QuizAttempt` baru dengan `attempt_number` inkremental.
   - `submitAttempt()` mewajibkan seluruh soal terisi, menilai setiap jawaban memakai `ScoringService::gradeQuestion()` (yang memuat `answerKey` hanya di server), menghitung skor persentase, lalu menyimpannya ke `quiz_responses` dan `quiz_attempts` di dalam `DB::transaction()`.
   - Jika skor `>= passing_score` (`75`), sistem otomatis membuka Bagian berikutnya (`order_number + 1`) melalui `UnitUnlock::firstOrCreate(...)`. Jika `< 75`, percobaan dicatat berstatus `failed` dengan `remedials => []`, `xp_awarded => 0`, dan `new_badges => []`.

### Berkas yang Dibuat atau Diubah

- `app/Services/AccessControlService.php` `[UBAH]`
- `app/Services/QuizService.php` `[BARU]` *(v1: tanpa `RecommendationService` dan `GamificationService`)*

### Langkah dan Kode Lengkap

1. Buka `app/Services/AccessControlService.php`, lalu tambahkan method `canStartUnitQuiz(Profile $profile, Unit $unit): array` (versi Increment 1) tepat setelah `isLessonUnlocked()`:

```php
        if (! $previousLesson) {
            return true;
        }

        return $this->isLessonCompleted($profile, $previousLesson);
    }

    // + TAMBAHKAN method canStartUnitQuiz() versi Increment 1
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

        return ['allowed' => true, 'reason' => null];
    }
}
```

**Penjelasan Kode — `app/Services/AccessControlService.php` (`canStartUnitQuiz` v1)**
- **Fungsi & Tujuan:** Menjadi sumber kebenaran tunggal di server untuk memeriksa apakah Pelajar sudah memenuhi seluruh prasyarat sebelum membuka atau memulai Kuis Bagian.
- **Penjelasan Kode:**
  - Mengecek empat kondisi berurutan: (1) kuis eksis dan berstatus `ContentStatus::Published`, (2) unit sudah terbuka lewat `isUnitUnlocked()`, (3) unit memiliki minimal 5 pelajaran, dan (4) seluruh 5 pelajaran berstatus `Published` dan telah diselesaikan (`isLessonCompleted()`).
  - Mengembalikan struktur `['allowed' => bool, 'reason' => ?string]` agar pesan penolakan yang sama dapat dipakai oleh `QuizController` (`422`), `QuizService` (`ValidationException`), dan `LearningPathController`.
- **Breakdown Query & Skema/Transaksi:** Memanggil `$unit->quiz` (tabel `unit_quizzes`), `isUnitUnlocked()` (tabel `unit_unlocks`), `$unit->lessons()->orderBy('order_number')->get()` (tabel `lessons`), dan `isLessonCompleted()` (tabel `learner_lesson_progress` termasuk pemeriksaan `completed_content_version`).

2. Buat berkas `app/Services/QuizService.php` (v1) dengan isi lengkap berikut:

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

**Penjelasan Kode — `app/Services/QuizService.php` (v1)**
- **Fungsi & Tujuan:** Mengelola siklus hidup percobaan Kuis Bagian di sisi server (memulai/melanjutkan percobaan, menilai seluruh jawaban, menentukan status kelulusan `>= 75`, serta membuka Bagian berikutnya secara otomatis ketika lulus).
- **Penjelasan Kode:**
  - `__construct(...)`: Pada v1 hanya menerima `AccessControlService` dan `ScoringService`. Pemberian `+25 XP` (`GamificationService`) ditambahkan pada Modul 05, dan pembuatan 3 rekomendasi remedial (`RecommendationService`) ditambahkan pada Modul 06.
  - `startOrResumeAttempt()`: Memeriksa kelayakan lewat `canStartUnitQuiz()`, mencari percobaan `AttemptStatus::InProgress` yang belum diselesaikan, atau membuat baris baru dengan `attempt_number` berurutan.
  - `submitAttempt()`: Memastikan percobaan masih `InProgress` dan seluruh soal memiliki `response_data`, menilai tiap soal lewat `ScoringService::gradeQuestion()`, menghitung skor akhir dengan `calculatePercentage()`, lalu jika `$passed === true`, membuka unit berurutan berikutnya (`order_number + 1`) dan mengembalikan ringkasan evaluasi (`xp_awarded => 0`, `new_badges => []`, `remedials => []`).
- **Breakdown Query & Skema/Transaksi:**
  - `DB::transaction()` pada `startOrResumeAttempt`: Membungkus `QuizAttempt::where(...)->first()`, `max('attempt_number') + 1`, dan `QuizAttempt::create([...])` secara atomik.
  - `DB::transaction()` pada `submitAttempt`: Membungkus `$attempt->quiz()->with(['unit', 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->firstOrFail()` (kunci jawaban hanya dimuat di sini di server), `QuizResponse::updateOrCreate(...)`, `$attempt->update(...)`, serta `UnitUnlock::firstOrCreate(['user_id' => $profile->id, 'unit_id' => $nextUnit->id], ...)` yang menjamin unit terbuka bersifat idempoten dan tidak pernah terkunci kembali.

### Checkpoint Verifikasi

Periksa validitas sintaks PHP kedua berkas service:

```powershell
php -l app/Services/AccessControlService.php
php -l app/Services/QuizService.php
```

**Penjelasan Kode — Checkpoint Verifikasi Task 4.3**
- **Fungsi & Tujuan:** Memastikan tidak ada galat sintaks PHP pada pembaruan `AccessControlService` dan `QuizService` v1 sebelum dihubungkan ke controller.
- **Penjelasan Kode:** `php -l` memeriksa parse tree kedua file tanpa mengeksekusi kode runtime.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query dijalankan saat linting.

---

## Task 4.4: Integrasi Kuis ke `LearningPath` & Pemutar `QuizPlayer`

### Tujuan dan Konsep

Sekarang kita menampilkan simpul **Kuis Bagian** di ujung setiap bagian pada halaman jalur belajar (`LearningPath`), sekaligus membangun controller (`QuizController`) dan halaman fokus pemutar kuis (`QuizPlayer.jsx`). Sesuai aturan domain nomor 1, `QuizController@show` wajib menggunakan proyeksi kolom eksplisit pada `questions` dan **dilarang** melakukan *eager-load* relasi `answerKey` ataupun mengirim kolom `explanation` sebelum kuis dikirim.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LearningPathController.php` `[UBAH]`
- `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`
- `app/Http/Controllers/Learner/QuizController.php` `[BARU]`
- `resources/js/Pages/Learner/QuizPlayer.jsx` `[BARU]`

### Langkah dan Kode Lengkap

1. Buka `app/Http/Controllers/Learner/LearningPathController.php`, tambahkan impor `AttemptStatus` dan `QuizAttempt`:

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

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Impor Kuis)**
- **Fungsi & Tujuan:** Mengimpor enum `AttemptStatus` dan model `QuizAttempt` untuk mengecek kuis mana saja yang sudah lulus oleh Pelajar.
- **Penjelasan Kode:** Kedua baris `use` disisipkan berurutan di bagian impor atas.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

2. Masih di `app/Http/Controllers/Learner/LearningPathController.php`, muat relasi `'quiz'` pada `Unit::with([...])`, ambil daftar `$passedQuizIds`, lalu hitung `$quizStatus` dan isi kunci `'quiz'` pada tiap elemen unit:

```php
        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
            // + TAMBAHKAN eager-load metadata quiz per unit
            'quiz',
        ])
            ->where('status', ContentStatus::Published)
            ->orderBy('order_number')
            ->get();

        $completedProgress = LearnerLessonProgress::where('user_id', $profile->id)
            ->where('status', 'completed')
            ->get()
            ->keyBy('lesson_id');

        // + TAMBAHKAN daftar ID kuis yang sudah berstatus Passed
        $passedQuizIds = QuizAttempt::where('user_id', $profile->id)
            ->where('status', AttemptStatus::Passed)
            ->pluck('quiz_id')
            ->unique();

        $totalPublishedLessons = 0;
        $completedPublishedLessons = 0;

        $unitsPayload = $units->map(function (Unit $unit) use (
            $profile,
            $completedProgress,
            // + TAMBAHKAN $passedQuizIds ke closure
            $passedQuizIds,
            &$totalPublishedLessons,
            &$completedPublishedLessons
        ) {
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Eager-Load `quiz` & `$passedQuizIds`)**
- **Fungsi & Tujuan:** Memuat metadata `unit_quizzes` setiap unit dan mengumpulkan daftar ID kuis yang sudah pernah lulus dalam satu query sebelum iterasi.
- **Penjelasan Kode:** Hanya relasi `'quiz'` yang dimuat (tanpa `'quiz.questions'` maupun `'answerKey'`) sehingga kunci jawaban tidak pernah menyentuh halaman jalur belajar.
- **Breakdown Query & Skema/Transaksi:**
  - `Unit::with(['lessons' => ..., 'quiz'])`: Mencegah N+1 query saat membaca metadata kuis untuk seluruh bagian terbit.
  - `QuizAttempt::where('user_id', $profile->id)->where('status', AttemptStatus::Passed)->pluck('quiz_id')->unique()`: Mengambil ID kuis yang telah lulus dalam satu query.

```php
            })->values();

            // + TAMBAHKAN kalkulasi status Kuis Bagian untuk unit terkait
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
                }
            }

            return [
                'id' => $unit->id,
                'title' => $unit->title,
                'description' => $unit->description,
                'order_number' => $unit->order_number,
                'is_unlocked' => $unitUnlocked,
                'lessons' => $lessonsPayload,
                // ~ UBAH payload quiz dengan status hasil evaluasi server
                'quiz' => $quiz ? [
                    'id' => $quiz->id,
                    'title' => $quiz->title,
                    'status' => $quizStatus,
                    'latest_failed_score' => null,
                ] : null,
                'active_remedials' => [],
            ];
        })->values();
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (Payload `quiz` Unit)**
- **Fungsi & Tujuan:** Menentukan status simpul Kuis Bagian (`unpublished`, `completed`, `active`, atau `locked`) di server dan meneruskannya ke komponen `LearningPath`.
- **Penjelasan Kode:**
  - Jika kuis belum ada atau belum `Published`, status menjadi `'unpublished'`.
  - Jika ID kuis terdapat di `$passedQuizIds`, status menjadi `'completed'`.
  - Jika belum lulus, controller memanggil `AccessControlService::canStartUnitQuiz($profile, $unit)` untuk menentukan apakah simpul siap dibuka (`'active'`) atau masih `'locked'`. *(Status `'remedial_blocked'` dan `'active_remedials'` ditambahkan pada Modul 06.)*
- **Breakdown Query & Skema/Transaksi:** Memanfaatkan koleksi `$passedQuizIds` di memori dan mendelegasikan pengecekan 5 pelajaran selesai ke `AccessControlService::canStartUnitQuiz()`.

3. Buka `resources/js/Pages/Learner/LearningPath.jsx`, tambahkan ikon `Trophy` pada impor `lucide-react`, tambahkan sub-komponen `QuizNode`, dan sisipkan `<QuizNode unit={unit} />` di bawah daftar `LessonNode`:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
// ~ UBAH impor ikon: tambahkan Trophy
import { Play, Check, Lock, Clock, Trophy, Star } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Impor `Trophy`)**
- **Fungsi & Tujuan:** Mengimpor ikon `Trophy` dari `lucide-react` untuk merender simpul Kuis Bagian di ujung setiap unit.
- **Penjelasan Kode:** Menambahkan `Trophy` ke destructuring import `lucide-react`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database; perubahan hanya mengimpor komponen ikon SVG di sisi klien.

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
        </div>
    );
}

export default function LearningPath({ units, summary }) {
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Komponen `QuizNode`)**
- **Fungsi & Tujuan:** Menampilkan simpul evaluasi akhir bagian dengan pembedaan status `active`, `completed`, `unpublished`, dan `locked` secara visual maupun tekstual.
- **Penjelasan Kode:**
  - Ketika `status === 'active'`, simpul menampilkan tag `KUIS BAGIAN` dan tombol lingkaran `84×84px` (`tactile-accent`, teks/ikon `text-ink` di atas aksen emas sesuai kontras aksesibilitas) yang mengarah ke `/learner/quizzes/${unit.id}`.
  - Ketika `status === 'completed'`, lingkaran memakai `tactile-success` dengan ikon `Trophy` putih, sedangkan status terkunci/belum terbit memakai `tactile-locked` dengan label aksesibel dan teks keterangan.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung di komponen UI; status `quiz.status` dibaca dari prop Inertia `units` yang dihitung di server oleh `LearningPathController`.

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
                            </section>
                        ))}
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Render `<QuizNode />`)**
- **Fungsi & Tujuan:** Menempatkan simpul `QuizNode` tepat setelah simpul pelajaran ke-5 di dalam kolom vertikal setiap bagian.
- **Penjelasan Kode:** Disisipkan di akhir blok `<div className="flex flex-col items-center gap-7 py-2">` di dalam map `units`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database; setiap `<QuizNode unit={unit} />` mengonsumsi objek `unit.quiz` dari prop Inertia.

4. Buat controller `app/Http/Controllers/Learner/QuizController.php` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Menjadi *thin controller* untuk endpoint Kuis Bagian Pelajar (`show` dan `submit`), menegakkan gerbang kelayakan akses, menjaga kerahasiaan kunci jawaban, dan mengembalikan hasil evaluasi melalui flash `quiz_result`.
- **Penjelasan Kode:**
  - `show()`: memanggil `AccessControlService::canStartUnitQuiz($profile, $unit)` (`abort(422)` jika tidak diizinkan), memulai/melanjutkan percobaan lewat `QuizService::startOrResumeAttempt()`, memuat soal kuis terproyeksi, lalu merender `Learner/QuizPlayer`.
  - `submit()`: memvalidasi `attempt_id` dan array `responses` (`question_id` UUID, `response_data` array), memverifikasi kepemilikan percobaan, memanggil `QuizService::submitAttempt()`, dan mengembalikan `back()->with('quiz_result', $result)`.
- **Breakdown Query & Skema/Transaksi:**
  - `$unit->quiz()->with(['questions' => fn ($q) => $q->select(['id', 'quiz_id', 'primary_lesson_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number'])->orderBy('order_number')])->firstOrFail()`: Menggunakan proyeksi kolom eksplisit dan **tidak** memuat `answerKey` maupun kolom `explanation`, sehingga kunci jawaban tidak pernah bocor ke props Inertia (`data-page`).
  - `QuizAttempt::where('id', $validated['attempt_id'])->where('user_id', $profile->id)->where('quiz_id', $quiz->id)->firstOrFail()`: Memastikan Pelajar hanya bisa mengirimkan jawaban untuk `attempt_id` miliknya pada kuis unit terkait (`404` jika dimanipulasi).

5. Buat halaman React `resources/js/Pages/Learner/QuizPlayer.jsx` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Menyediakan halaman fokus pengerjaan Kuis Bagian di atas `FocusLayout` yang mendukung keempat jenis soal terstruktur, navigasi nomor soal cepat, validasi kelengkapan sebelum kirim, dan layar hasil evaluasi.
- **Penjelasan Kode:**
  - Membaca `flash?.quiz_result` dari `usePage().props` setelah `router.post('/learner/quizzes/${unit.id}/submit', ...)`.
  - Ketika `quizResult` masih kosong, merender daftar soal dengan komponen `WordOrder`, `MatchingPairs`, `FillBlank`, atau `MultipleChoice` sesuai `q.question_type`, serta sorotan `border-brand` bila masih ada soal kosong saat dikirim.
  - Ketika `quizResult` terisi, menampilkan skor, status `StatusBadge`, notifikasi pembukaan unit baru (`quizResult.unlocked_next_unit`), serta pembahasan setiap soal (`review_items`). Blok `quizResult.xp_awarded > 0` dan `quizResult.remedials?.length > 0` sudah siap dan tetap tersembunyi rapi selama nilainya `0` dan `[]` hingga Modul 05–06.
- **Breakdown Query & Skema/Transaksi:** Seluruh pengiriman jawaban dikirim dalam satu payload array `responses` ke endpoint `POST /learner/quizzes/{unit}/submit` untuk dinilai atomik oleh `QuizService`.

### Checkpoint Verifikasi

Pastikan sintaks controller bersih dan aset React terkompilasi tanpa galat:

```powershell
php -l app/Http/Controllers/Learner/LearningPathController.php
php -l app/Http/Controllers/Learner/QuizController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 4.4**
- **Fungsi & Tujuan:** Memvalidasi sintaks PHP kedua controller serta memastikan `LearningPath.jsx` dan `QuizPlayer.jsx` terkompilasi mulus oleh Vite.
- **Penjelasan Kode:** `php -l` memeriksa parser PHP, dan `npm run build` membangun bundel JavaScript/CSS ke `public/build/`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database saat linting dan build aset.

---
## Task 4.5: Rute Kuis, Flash `quiz_result` & Test Kuis Dasar

### Tujuan dan Konsep

Pada task penutup Increment 1D ini kita menyambungkan flash `quiz_result` di `HandleInertiaRequests`, mendaftarkan rute `learner.quizzes.show` dan `learner.quizzes.submit` di `routes/web.php`, lalu menulis feature test `tests/Feature/QuizAndRemedialTest.php` (v1) untuk memastikan gerbang 5 pelajaran (`422`), pencatatan kegagalan kuis (`< 75`), serta pembukaan otomatis Bagian 2 di `unit_unlocks` saat lulus (`>= 75`). *(Asersi `+25 XP` ditambahkan di Modul 05, sedangkan pemblokiran retake dan alur 3 remedial ditambahkan di Increment 2 / Modul 06.)*

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`
- `routes/web.php` `[UBAH]`
- `tests/Feature/QuizAndRemedialTest.php` `[BARU]` *(v1)*

### Langkah dan Kode Lengkap

1. Buka `app/Http/Middleware/HandleInertiaRequests.php`, lalu tambahkan kunci `'quiz_result'` pada array `'flash'` di method `share()`:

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

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (`quiz_result`)**
- **Fungsi & Tujuan:** Mengalirkan payload hasil evaluasi Kuis Bagian dari flash session Laravel ke `usePage().props.flash` di `QuizPlayer.jsx`.
- **Penjelasan Kode:** Memakai closure `fn () => $request->session()->get('quiz_result')` agar dievaluasi secara *lazy* saat respons Inertia dirender.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query database; data dibaca langsung dari session HTTP.

2. Buka `routes/web.php`, impor `Learner\QuizController` dengan alias `LearnerQuizController`, lalu daftarkan rute kuis di dalam grup `learner`:

```php
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
// + TAMBAHKAN import Learner\QuizController dengan alias LearnerQuizController
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
```

**Penjelasan Kode — `routes/web.php` (Impor `LearnerQuizController`)**
- **Fungsi & Tujuan:** Mengimpor controller Kuis Bagian sisi Pelajar dengan alias agar tidak bertabrakan dengan `Admin\QuizController` yang akan dibuat pada Increment 3.
- **Penjelasan Kode:** Ditempatkan berurutan di kelompok impor `App\Http\Controllers\Learner\*`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query pada blok impor.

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
- **Fungsi & Tujuan:** Mengaitkan endpoint `GET /learner/quizzes/{unit}` dan `POST /learner/quizzes/{unit}/submit` ke `LearnerQuizController` di bawah proteksi RBAC `auth` + `role:learner`.
- **Penjelasan Kode:**
  - Route model binding `{unit}` otomatis mengambil model `Unit` berdasarkan UUID.
  - Pengguna selain `learner` (atau akun nonaktif) langsung ditolak dengan HTTP `403` oleh middleware `EnsureUserHasRole`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung pada definisi rute; resolution model `{unit}` dijalankan Laravel sebelum masuk ke `QuizController`.

3. Buat berkas pengujian `tests/Feature/QuizAndRemedialTest.php` (v1) dengan isi lengkap berikut:

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\UnitUnlock;
use App\Models\User;
use Database\Seeders\InitialCurriculumSeeder;

test('unit quiz requires all 5 lessons and unlocks next unit on pass', function () {
    $this->seed(InitialCurriculumSeeder::class);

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

    foreach ($lessons as $lesson) {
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

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeFalse();

    // Retake & pass unlocks Unit 2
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

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (v1)**
- **Fungsi & Tujuan:** Feature test Pest yang memverifikasi kontrak Kuis Bagian pada Increment 1D: prasyarat 5 pelajaran (`422`), kegagalan kuis (`< 75`) tidak membuka Bagian 2, serta kelulusan kuis (`>= 75`) otomatis membuka Bagian 2 di `unit_unlocks`. *(Catatan: Asersi `+25 XP` ditambahkan di Modul 05, sedangkan pemblokiran kuis ulang `422` dan alur 3 remedial adaptif ditambahkan di Increment 2 / Modul 06.)*
- **Penjelasan Kode:**
  - Menyiapkan 5 pelajaran `Published` dan 15 soal kuis `Published` (3 soal per pelajaran, masing-masing ber-kunci `'A'`).
  - Memverifikasi `GET /learner/quizzes/{$unit1->id}` mengembalikan `422` sebelum 5 pelajaran berstatus `completed`.
  - Setelah 5 baris `LearnerLessonProgress` berstatus `completed` dibuat, percobaan ke-1 mengirim 15 jawaban `'B'` (`failed`) dan memastikan Bagian 2 belum terbuka.
  - Percobaan ke-2 mengirim 15 jawaban `'A'` (`passed`) dan memastikan baris `UnitUnlock` untuk `$unit2->id` tercipta.
- **Breakdown Query & Skema/Transaksi:** Menguji interaksi nyata terhadap tabel `unit_quizzes`, `quiz_questions`, `quiz_question_answer_keys`, `learner_lesson_progress`, `quiz_attempts`, `quiz_responses`, dan `unit_unlocks`.

### Checkpoint Verifikasi Akhir Increment 1D

Jalankan migrasi, seeder, seluruh tes terkait Increment 1D, build frontend, dan uji alur lengkap langsung di browser:

```powershell
php -l app/Http/Middleware/HandleInertiaRequests.php
php -l routes/web.php
php artisan migrate
php artisan db:seed
php artisan test --filter=SectionOneContentSeederTest
php artisan test --filter=QuizAndRemedialTest
npm run build
php artisan serve
```

**Penjelasan Kode — Checkpoint Verifikasi Akhir Modul 04**
- **Fungsi & Tujuan:** Memastikan seluruh kode Increment 1D berjalan bersih pada database lokal, lulus uji otomatis Pest, dan siap dicoba secara interaktif di browser.
- **Penjelasan Kode:**
  - `php artisan migrate` dan `php artisan db:seed` memastikan database lokal memuat 5 pelajaran dan 20 soal Kuis Bagian 1.
  - `SectionOneContentSeederTest` dan `QuizAndRemedialTest` memverifikasi kontrak data, keamanan kunci jawaban, gerbang 5 pelajaran, dan pembukaan Bagian 2.
  - `npm run build` mengompilasi aset produksi, lalu `php artisan serve` menyalakan server lokal untuk uji manual di browser (`http://127.0.0.1:8000`): daftar/login sebagai Pelajar, selesaikan Pelajaran `1.1` s.d. `1.5`, amati simpul **KUIS BAGIAN** berubah aktif, klik untuk membuka `QuizPlayer`, jawab seluruh 20 soal, lalu pastikan **Bagian 2** pada halaman `/learner` berubah dari *Terkunci* menjadi *Aktif*.
- **Breakdown Query & Skema/Transaksi:** Seluruh verifikasi database dijalankan langsung pada MySQL lokal (untuk `migrate`, `db:seed`, dan `serve`) serta SQLite `:memory:` (untuk `php artisan test`).

---

[Sebelumnya: Modul 03](./03-inc1c-jalur-belajar-dan-pelajaran-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 05](./05-inc1e-gamifikasi-profil-dan-kamus-digital.md)
