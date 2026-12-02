[Sebelumnya: Modul 01](./01-inc1a-setup-auth-dan-rbac.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 03](./03-inc1c-jalur-belajar-dan-pelajaran-learner.md)

# Modul 02 (Increment 1B): Kurikulum, Soal Terstruktur, dan Seeder Awal

Pada modul ini, kita membangun lapisan data dan mesin penilaian inti **PASANKU** dalam pendekatan **3 Increment × True Vertical Slice**. Alih-alih membuat seluruh 26 tabel dan fitur kuis/gamifikasi sekaligus sebelum dipakai, kita fokus menyelesaikan potongan vertikal kurikulum, soal pelajaran, progres belajar reguler, serta mesin penilaian di server:

1. Empat **Backed String Enum** untuk siklus konten, aktivitas, 4 tipe soal final (`multiple_choice`, `word_order`, `matching`, `fill_blank`), dan status percobaan.
2. Tiga **berkas migrasi append-only** (`2026_01_01_000002` sampai `2026_01_01_000004`) khusus untuk 7 tabel kurikulum, 2 tabel soal pelajaran, dan 5 tabel progres pelajaran reguler v1 (tanpa tabel kuis, remedial, atau ulasan konten dulu).
3. Empat belas **Model Eloquent UUID** baru dan pembaruan relasi pada `Profile.php`.
4. **Seeder kurikulum awal (`InitialCurriculumSeeder` v1)** dan **konten awal Pelajaran 1.1 (`SectionOneContentSeeder` v1)** beserta pembaruan `DatabaseSeeder`, `RegisterController` (otomatis membuka Bagian 1 di `unit_unlocks`), dan `AuthAndRbacTest`.
5. **`ScoringService`** lengkap dengan unit test, **`AccessControlService` v1**, serta **4 komponen soal React** (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`).

Sebelum mulai menulis kode, buat branch Git baru dari branch Increment 1A sebelumnya:

```powershell
git checkout -b inc-1b-kurikulum-soal
```

**Penjelasan Kode — Branch Git Increment 1B**
- **Fungsi & Tujuan:** Mengisolasi seluruh pekerjaan Increment 1B (kurikulum, soal, seeder awal, serta engine penilaian) pada branch terpisah `inc-1b-kurikulum-soal`.
- **Penjelasan Kode:** Perintah `git checkout -b inc-1b-kurikulum-soal` membuat sekaligus berpindah ke branch baru di atas commit terakhir Increment 1A.
- **Breakdown Query & Skema/Transaksi:** Tidak ada interaksi database; perintah ini hanya beroperasi pada repositori Git lokal.

---

## Task 2.1: Enum Kurikulum & Soal `[BARU]`

### Tujuan dan Konsep

Seluruh kolom bertipe `enum` maupun status domain pada model Eloquent wajib memakai **PHP Backed String Enum** agar tidak ada string mentah (*magic strings*) yang rawan salah ketik. Pada Increment 1B ini, kita menyiapkan 4 enum yang langsung dipakai oleh migrasi, model, seeder, dan `ScoringService`:

- `ContentStatus`: siklus status konten berjenjang (`draft`, `pending_review`, `changes_requested`, `approved`, `published`).
- `ActivityType`: jenis aktivitas di dalam pelajaran (`material`, `exercise`).
- `QuestionType`: empat jenis soal terstruktur final (`multiple_choice`, `word_order`, `matching`, `fill_blank`).
- `AttemptStatus`: status percobaan belajar (`in_progress`, `passed`, `failed`).

### Berkas yang Dibuat atau Diubah

- `app/Enums/ContentStatus.php` `[BARU]`
- `app/Enums/ActivityType.php` `[BARU]`
- `app/Enums/QuestionType.php` `[BARU]`
- `app/Enums/AttemptStatus.php` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Enums/ContentStatus.php` `[BARU]`

```php
<?php

namespace App\Enums;

enum ContentStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Published = 'published';
}
```

**Penjelasan Kode — `app/Enums/ContentStatus.php`**
- **Fungsi & Tujuan:** Mendefinisikan lima status baku siklus hidup konten (`lessons`, `units`, dan `vocabularies`) secara *type-safe* di PHP.
- **Penjelasan Kode:** Setiap case memetakan nama PascalCase PHP ke string persis pada kolom database (`'draft'`, `'pending_review'`, `'changes_requested'`, `'approved'`, `'published'`).
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query langsung; Eloquent otomatis mengonversi nilai kolom `status` dan `validation_status` ke enum ini melalui `casts()`.

#### 2. `app/Enums/ActivityType.php` `[BARU]`

```php
<?php

namespace App\Enums;

enum ActivityType: string
{
    case Material = 'material';
    case Exercise = 'exercise';
}
```

**Penjelasan Kode — `app/Enums/ActivityType.php`**
- **Fungsi & Tujuan:** Membedakan aktivitas bacaan/kosakata (`material`) dan aktivitas latihan soal (`exercise`) di tabel `lesson_activities`.
- **Penjelasan Kode:** Dua case string `'material'` dan `'exercise'` mempermudah percabangan antara kartu materi dan daftar soal pada `LearningService`, controller, serta React.
- **Breakdown Query & Skema/Transaksi:** Dipakai pada *cast* model `LessonActivity` untuk kolom `lesson_activities.activity_type`.

#### 3. `app/Enums/QuestionType.php` `[BARU]`

```php
<?php

namespace App\Enums;

enum QuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case WordOrder = 'word_order';
    case Matching = 'matching';
    case FillBlank = 'fill_blank';
}
```

**Penjelasan Kode — `app/Enums/QuestionType.php`**
- **Fungsi & Tujuan:** Menstandarkan tepat empat tipe soal terstruktur yang didukung `ScoringService` dan empat komponen soal React.
- **Penjelasan Kode:** Mendefinisikan empat case final: `MultipleChoice` (`multiple_choice`), `WordOrder` (`word_order`), `Matching` (`matching`), dan `FillBlank` (`fill_blank`) tanpa tipe usang.
- **Breakdown Query & Skema/Transaksi:** Dipetakan langsung ke kolom `lesson_questions.question_type` oleh model `LessonQuestion`.

#### 4. `app/Enums/AttemptStatus.php` `[BARU]`

```php
<?php

namespace App\Enums;

enum AttemptStatus: string
{
    case InProgress = 'in_progress';
    case Passed = 'passed';
    case Failed = 'failed';
}
```

**Penjelasan Kode — `app/Enums/AttemptStatus.php`**
- **Fungsi & Tujuan:** Menyatakan status setiap sesi percobaan pelajaran pada tabel `lesson_attempts`.
- **Penjelasan Kode:** Mencakup status berjalan (`in_progress`) serta dua hasil evaluasi akhir (`passed` jika skor ≥ 75 dan `failed` jika < 75).
- **Breakdown Query & Skema/Transaksi:** Digunakan pada *cast* `LessonAttempt` dan query pencarian sesi aktif `where('status', AttemptStatus::InProgress)`.

### Checkpoint Verifikasi

Pastikan seluruh berkas Enum valid secara sintaks PHP:

```powershell
php -l app/Enums/ContentStatus.php
php -l app/Enums/ActivityType.php
php -l app/Enums/QuestionType.php
php -l app/Enums/AttemptStatus.php
```

**Penjelasan Kode — Verifikasi Sintaks Enum**
- **Fungsi & Tujuan:** Memastikan keempat berkas Enum baru bebas kesalahan sintaks PHP sebelum dirujuk oleh migrasi, model, dan seeder.
- **Penjelasan Kode:** `php -l` melakukan pemeriksaan *lint* statis per berkas tanpa mengeksekusi kode.
- **Breakdown Query & Skema/Transaksi:** Tidak ada akses database.

---

## Task 2.2: Migrasi Kurikulum, Soal Pelajaran & Progres Pelajaran (Append-Only) `[BARU]`

### Tujuan dan Konsep

Mengikuti prinsip **append-only migrations** dan **True Vertical Slice**, pada Increment 1B ini kita hanya membuat tabel yang benar-benar diperlukan untuk kurikulum, soal pelajaran, serta progres pelajaran reguler:

1. `2026_01_01_000002_create_curriculum_tables.php`: Persis 7 tabel kurikulum (`units`, `lessons`, `lesson_activities`, `lesson_materials`, `vocabularies`, `material_vocabularies`, `material_examples`).
2. `2026_01_01_000003_create_lesson_questions_tables.php`: Hanya 2 tabel (`lesson_questions` langsung dengan `enum('question_type', ['multiple_choice', 'word_order', 'matching', 'fill_blank'])` dan `lesson_question_answer_keys`). Tabel `unit_quizzes`, `quiz_questions`, `quiz_question_answer_keys`, dan `content_reviews` **belum dibuat di sini** (baru hadir di Increment berikutnya).
3. `2026_01_01_000004_create_lesson_progress_tables.php`: Hanya 5 tabel progres pelajaran reguler (`unit_unlocks`, `learner_lesson_progress`, `lesson_activity_progress` **v1** tanpa `progress_type`/`remedial_assignment_id`, `lesson_attempts` **v1** tanpa `attempt_type`/`remedial_assignment_id`, dan `lesson_responses`). Kolom dan tabel remedial serta gamifikasi akan ditambahkan lewat migrasi baru di Increment 2.

Seluruh kunci utama memakai `uuid('id')->primary()`, kecuali `lesson_question_answer_keys` yang memakai `question_id` sebagai primary key sekaligus foreign key 1-ke-1 yang terpisah agar tidak mudah ikut terekspos saat query soal Pelajar.

### Berkas yang Dibuat atau Diubah

- `database/migrations/2026_01_01_000002_create_curriculum_tables.php` `[BARU]`
- `database/migrations/2026_01_01_000003_create_lesson_questions_tables.php` `[BARU]`
- `database/migrations/2026_01_01_000004_create_lesson_progress_tables.php` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `database/migrations/2026_01_01_000002_create_curriculum_tables.php` `[BARU]`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->integer('order_number')->unique();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->text('objective')->nullable();
            $table->integer('order_number');
            $table->integer('content_version')->default(1);
            $table->enum('status', ['draft', 'pending_review', 'changes_requested', 'approved', 'published'])->default('draft');
            $table->timestamps();

            $table->unique(['unit_id', 'order_number']);
        });

        Schema::create('lesson_activities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->enum('activity_type', ['material', 'exercise']);
            $table->string('title', 200);
            $table->text('instruction')->nullable();
            $table->integer('order_number');
            $table->boolean('is_required')->default(true);
            $table->timestamps();
        });

        Schema::create('lesson_materials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('activity_id')->unique()->constrained('lesson_activities')->cascadeOnDelete();
            $table->text('content');
            $table->text('explanation')->nullable();
            $table->integer('estimated_duration')->nullable();
            $table->timestamps();
        });

        Schema::create('vocabularies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignUuid('first_lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            $table->string('pasan_word', 200);
            $table->string('indonesian_meaning', 255);
            $table->string('category', 100)->nullable();
            $table->text('source_note')->nullable();
            $table->enum('validation_status', ['draft', 'pending_review', 'approved', 'changes_requested'])->default('draft');
            $table->timestamps();
        });

        Schema::create('material_vocabularies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('material_id')->constrained('lesson_materials')->cascadeOnDelete();
            $table->foreignUuid('vocabulary_id')->constrained('vocabularies')->cascadeOnDelete();
            $table->integer('order_number')->default(1);
        });

        Schema::create('material_examples', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('material_id')->constrained('lesson_materials')->cascadeOnDelete();
            $table->text('pasan_text');
            $table->text('indonesian_translation');
            $table->integer('order_number')->default(1);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_examples');
        Schema::dropIfExists('material_vocabularies');
        Schema::dropIfExists('vocabularies');
        Schema::dropIfExists('lesson_materials');
        Schema::dropIfExists('lesson_activities');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('units');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000002_create_curriculum_tables.php`**
- **Fungsi & Tujuan:** Membuat tujuh tabel fondasi struktur kurikulum Bahasa Pasan mulai dari Bagian (`units`), Pelajaran (`lessons`), Aktivitas (`lesson_activities`), Materi (`lesson_materials`), hingga Kosakata dan Contoh Kalimat (`vocabularies`, `material_vocabularies`, `material_examples`).
- **Penjelasan Kode:**
  - `units` menggunakan `order_number` unik agar urutan Bagian 1 sampai 5 tidak pernah bertabrakan.
  - `lessons` menyertakan kolom `content_version` (default `1`) dan `unique(['unit_id', 'order_number'])` sehingga kelulusan Pelajar selalu terikat ke versi konten yang dikerjakan.
  - `lesson_materials` memakai `foreignUuid('activity_id')->unique()` untuk menjamin relasi 1-ke-1 dengan aktivitas bertipe `material`.
  - `vocabularies` memakai `nullOnDelete()` pada `unit_id` dan `first_lesson_id` agar entri kamus tetap aman bila relasi unit/pelajarannya dilepas, sedangkan `material_vocabularies` dan `material_examples` memakai `cascadeOnDelete()`.
- **Breakdown Query & Skema/Transaksi:**
  - Menjalankan 7 perintah `CREATE TABLE` DDL di dalam metode `up()` dengan urutan ketergantungan foreign key dari tabel induk ke tabel anak, dan urutan terbalik pada `down()` saat rollback.

#### 2. `database/migrations/2026_01_01_000003_create_lesson_questions_tables.php` `[BARU]`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('activity_id')->constrained('lesson_activities')->cascadeOnDelete();
            $table->enum('question_type', ['multiple_choice', 'word_order', 'matching', 'fill_blank']);
            $table->text('question_text');
            $table->json('question_data');
            $table->text('explanation')->nullable();
            $table->decimal('points', 6, 2)->default(10.00);
            $table->integer('order_number')->default(1);
        });

        Schema::create('lesson_question_answer_keys', function (Blueprint $table) {
            $table->foreignUuid('question_id')->primary()->constrained('lesson_questions')->cascadeOnDelete();
            $table->json('answer_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_question_answer_keys');
        Schema::dropIfExists('lesson_questions');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000003_create_lesson_questions_tables.php`**
- **Fungsi & Tujuan:** Membuat tabel soal latihan pelajaran (`lesson_questions`) dan tabel kunci jawabannya (`lesson_question_answer_keys`) secara terpisah untuk menjaga keamanan domain.
- **Penjelasan Kode:**
  - `lesson_questions` langsung mendefinisikan `enum('question_type', ['multiple_choice', 'word_order', 'matching', 'fill_blank'])` sesuai empat tipe soal final dan menyimpan struktur opsi/kata/pasangan di kolom `json('question_data')`.
  - `lesson_question_answer_keys` tidak memiliki kolom `id` terpisah; `question_id` bertindak sebagai `primary()` sekaligus `foreignUuid` ke `lesson_questions` dengan `cascadeOnDelete()`.
  - Tabel kuis bagian (`unit_quizzes`, `quiz_questions`, `quiz_question_answer_keys`) serta ulasan (`content_reviews`) sengaja belum dibuat pada file ini dan baru ditambahkan pada migrasi Increment berikutnya.
- **Breakdown Query & Skema/Transaksi:**
  - Menjalankan 2 perintah `CREATE TABLE` DDL (`lesson_questions` lalu `lesson_question_answer_keys`). Pemisahan tabel ini adalah fondasi aturan domain #1 agar query soal untuk browser Pelajar tidak pernah menarik kolom `answer_key`.

#### 3. `database/migrations/2026_01_01_000004_create_lesson_progress_tables.php` `[BARU]`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_unlocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->cascadeOnDelete();
            $table->timestamp('unlocked_at');

            $table->unique(['user_id', 'unit_id']);
        });

        Schema::create('learner_lesson_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->integer('completed_content_version')->nullable();
            $table->decimal('best_score', 5, 2)->nullable();
            $table->enum('status', ['in_progress', 'completed'])->default('in_progress');
            $table->timestamp('completed_at')->nullable();

            $table->unique(['user_id', 'lesson_id']);
        });

        Schema::create('lesson_activity_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->foreignUuid('activity_id')->constrained('lesson_activities')->cascadeOnDelete();
            $table->enum('status', ['not_started', 'completed'])->default('not_started');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::create('lesson_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->integer('attempt_number');
            $table->decimal('score', 5, 2)->nullable();
            $table->enum('status', ['in_progress', 'passed', 'failed'])->default('in_progress');
            $table->integer('content_version');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::create('lesson_responses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attempt_id')->constrained('lesson_attempts')->cascadeOnDelete();
            $table->foreignUuid('question_id')->constrained('lesson_questions')->cascadeOnDelete();
            $table->json('response_data');
            $table->boolean('is_correct');
            $table->decimal('earned_points', 6, 2);
            $table->timestamp('submitted_at');

            $table->unique(['attempt_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_responses');
        Schema::dropIfExists('lesson_attempts');
        Schema::dropIfExists('lesson_activity_progress');
        Schema::dropIfExists('learner_lesson_progress');
        Schema::dropIfExists('unit_unlocks');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000004_create_lesson_progress_tables.php`**
- **Fungsi & Tujuan:** Menyediakan lima tabel pencatatan progres pembukaan bagian, penyelesaian aktivitas, riwayat percobaan pelajaran reguler, dan jawaban per soal.
- **Penjelasan Kode:**
  - `unit_unlocks` memakai `unique(['user_id', 'unit_id'])` dan bersifat *append-only* di level aplikasi sehingga Bagian yang sudah terbuka tidak pernah terkunci kembali.
  - `learner_lesson_progress` memakai `unique(['user_id', 'lesson_id'])` untuk menyimpan status penyelesaian, skor terbaik (`best_score`), dan `completed_content_version`.
  - `lesson_activity_progress` dan `lesson_attempts` berada dalam versi awal (`v1`) khusus mode belajar reguler tanpa kolom `progress_type`, `attempt_type`, maupun `remedial_assignment_id` (ketiganya baru ditambahkan melalui migrasi terpisah pada Increment 2 ketika fitur remedial dibangun).
  - `lesson_responses` memakai `unique(['attempt_id', 'question_id'])` sehingga pengiriman ulang jawaban pada soal dan percobaan yang sama bersifat idempoten via `updateOrCreate`.
- **Breakdown Query & Skema/Transaksi:**
  - Menjalankan 5 perintah `CREATE TABLE` DDL yang terhubung via `foreignUuid` ke `profiles`, `units`, `lessons`, `lesson_activities`, `lesson_attempts`, dan `lesson_questions`.

### Checkpoint Verifikasi

Jalankan migrasi ke database untuk memastikan seluruh tabel Increment 1B terbentuk tanpa galat:

```powershell
php artisan migrate
```

**Penjelasan Kode — Verifikasi Migrasi Increment 1B**
- **Fungsi & Tujuan:** Mengeksekusi ketiga berkas migrasi baru (`000002`, `000003`, `000004`) pada database lokal.
- **Penjelasan Kode:** `php artisan migrate` hanya menerapkan migrasi yang belum tercatat di tabel `migrations`.
- **Breakdown Query & Skema/Transaksi:** Membentuk 14 tabel baru di MySQL lokal sesuai definisi DDL di atas.

---

## Task 2.3: 14 Model Kurikulum, Soal & Progres Pelajaran `[BARU]` & `[UBAH]`

### Tujuan dan Konsep

Setiap tabel pada Task 2.2 direpresentasikan dengan satu Model Eloquent ber-UUID (`HasUuids`) kecuali `LessonQuestionAnswerKey` yang memakai `question_id` bertipe `string` tanpa auto-increment. Sesuai prinsip **True Vertical Slice**:
- `Unit.php` (v1) dan `Lesson.php` (v1) hanya memuat relasi kurikulum dan aktivitas pelajaran (relasi `quiz()`, `quizQuestions()`, dan `contentReviews()` baru ditambahkan di Increment berikutnya).
- `LessonActivityProgress.php` (v1) dan `LessonAttempt.php` (v1) hanya mencantumkan kolom reguler (tanpa `progress_type`, `attempt_type`, `remedial_assignment_id`, maupun relasi `remedialAssignment()`).
- `Profile.php` diperluas lewat potongan berjangkar (`[UBAH]`) untuk menambahkan relasi `unitUnlocks()`, `lessonProgress()`, dan `lessonAttempts()`.

### Berkas yang Dibuat atau Diubah

- `app/Models/Unit.php` `[BARU]` *(v1)*
- `app/Models/Lesson.php` `[BARU]` *(v1)*
- `app/Models/LessonActivity.php` `[BARU]`
- `app/Models/LessonMaterial.php` `[BARU]`
- `app/Models/Vocabulary.php` `[BARU]`
- `app/Models/MaterialVocabulary.php` `[BARU]`
- `app/Models/MaterialExample.php` `[BARU]`
- `app/Models/LessonQuestion.php` `[BARU]`
- `app/Models/LessonQuestionAnswerKey.php` `[BARU]`
- `app/Models/UnitUnlock.php` `[BARU]`
- `app/Models/LearnerLessonProgress.php` `[BARU]`
- `app/Models/LessonActivityProgress.php` `[BARU]` *(v1)*
- `app/Models/LessonAttempt.php` `[BARU]` *(v1)*
- `app/Models/LessonResponse.php` `[BARU]`
- `app/Models/Profile.php` `[UBAH]`

### Langkah dan Kode Lengkap

#### 1. `app/Models/Unit.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    use HasUuids;

    protected $fillable = [
        'title',
        'description',
        'order_number',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'order_number' => 'integer',
            'status' => ContentStatus::class,
        ];
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('order_number');
    }

    public function vocabularies(): HasMany
    {
        return $this->hasMany(Vocabulary::class);
    }
}
```

**Penjelasan Kode — `app/Models/Unit.php` (v1)**
- **Fungsi & Tujuan:** Merepresentasikan Bagian kurikulum pada tabel `units` beserta relasi ke daftar pelajaran dan kosakata terkait.
- **Penjelasan Kode:** Menggunakan `HasUuids` untuk ID UUID otomatis, cast `status` ke `ContentStatus::class`, dan mengurutkan relasi `lessons()` secara bawaan berdasarkan `order_number`. Relasi `quiz()` sengaja belum ditambahkan hingga `UnitQuiz` hadir di Modul 04.
- **Breakdown Query & Skema/Transaksi:** Memetakan relasi `hasMany` ke `lessons.unit_id` dan `vocabularies.unit_id` dengan *eager ordering* `ORDER BY order_number`.

#### 2. `app/Models/Lesson.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    use HasUuids;

    protected $fillable = [
        'unit_id',
        'title',
        'description',
        'objective',
        'order_number',
        'content_version',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'order_number' => 'integer',
            'content_version' => 'integer',
            'status' => ContentStatus::class,
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LessonActivity::class)->orderBy('order_number');
    }
}
```

**Penjelasan Kode — `app/Models/Lesson.php` (v1)**
- **Fungsi & Tujuan:** Merepresentasikan satu pelajaran pada tabel `lessons` beserta relasi ke unit induk dan urutan aktivitasnya.
- **Penjelasan Kode:** Melakukan cast `order_number` dan `content_version` ke `integer` serta `status` ke `ContentStatus::class`. Relasi `quizQuestions()` dan `contentReviews()` baru ditambahkan saat fitur kuis dan validasi dibangun pada Increment berikutnya.
- **Breakdown Query & Skema/Transaksi:** Relasi `activities()` mengeksekusi `SELECT * FROM lesson_activities WHERE lesson_id = ? ORDER BY order_number ASC`.

#### 3. `app/Models/LessonActivity.php` `[BARU]`

```php
<?php

namespace App\Models;

use App\Enums\ActivityType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LessonActivity extends Model
{
    use HasUuids;

    protected $fillable = [
        'lesson_id',
        'activity_type',
        'title',
        'instruction',
        'order_number',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'order_number' => 'integer',
            'is_required' => 'boolean',
        ];
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function material(): HasOne
    {
        return $this->hasOne(LessonMaterial::class, 'activity_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(LessonQuestion::class, 'activity_id')->orderBy('order_number');
    }
}
```

**Penjelasan Kode — `app/Models/LessonActivity.php`**
- **Fungsi & Tujuan:** Menghubungkan satu langkah aktivitas pelajaran ke konten materi (`material()`) atau daftar soal latihan (`questions()`).
- **Penjelasan Kode:** Cast `activity_type` ke `ActivityType::class` dan `is_required` ke `boolean` agar `LearningService` dapat memfilter aktivitas materi wajib secara presisi.
- **Breakdown Query & Skema/Transaksi:** Mendefinisikan `hasOne` ke `lesson_materials.activity_id` dan `hasMany` terurut ke `lesson_questions.activity_id`.

#### 4. `app/Models/LessonMaterial.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LessonMaterial extends Model
{
    use HasUuids;

    protected $fillable = [
        'activity_id',
        'content',
        'explanation',
        'estimated_duration',
    ];

    protected function casts(): array
    {
        return [
            'estimated_duration' => 'integer',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LessonActivity::class, 'activity_id');
    }

    public function vocabularies(): BelongsToMany
    {
        return $this->belongsToMany(Vocabulary::class, 'material_vocabularies', 'material_id', 'vocabulary_id')
            ->withPivot(['id', 'order_number'])
            ->orderByPivot('order_number');
    }

    public function examples(): HasMany
    {
        return $this->hasMany(MaterialExample::class, 'material_id')->orderBy('order_number');
    }
}
```

**Penjelasan Kode — `app/Models/LessonMaterial.php`**
- **Fungsi & Tujuan:** Menyimpan konten teks kartu materi beserta daftar kosakata kunci dan contoh kalimat Bahasa Pasan.
- **Penjelasan Kode:** Relasi many-to-many `vocabularies()` melewati tabel pivot `material_vocabularies` dengan menyertakan `withPivot(['id', 'order_number'])` dan `orderByPivot('order_number')`.
- **Breakdown Query & Skema/Transaksi:** Eager-loading `material.vocabularies` melakukan join ke `material_vocabularies` terurut berdasarkan `order_number`.

#### 5. `app/Models/Vocabulary.php` `[BARU]`

```php
<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Vocabulary extends Model
{
    use HasUuids;

    protected $fillable = [
        'unit_id',
        'first_lesson_id',
        'pasan_word',
        'indonesian_meaning',
        'category',
        'source_note',
        'validation_status',
    ];

    protected function casts(): array
    {
        return [
            'validation_status' => ContentStatus::class,
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function firstLesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'first_lesson_id');
    }

    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(LessonMaterial::class, 'material_vocabularies', 'vocabulary_id', 'material_id');
    }

    /** Entri kamus mandiri: tidak dimiliki pelajaran mana pun (first_lesson_id kosong). */
    public function scopeDictionary($query)
    {
        return $query->whereNull('first_lesson_id');
    }
}
```

**Penjelasan Kode — `app/Models/Vocabulary.php`**
- **Fungsi & Tujuan:** Merepresentasikan entri kosakata Bahasa Pasan baik yang tertaut pada materi pelajaran maupun entri kamus mandiri.
- **Penjelasan Kode:** Menyediakan `scopeDictionary($query)` untuk menyaring entri kamus mandiri (`first_lesson_id IS NULL`) dan melakukan cast `validation_status` ke `ContentStatus::class`.
- **Breakdown Query & Skema/Transaksi:** Memetakan foreign key opsional ke `units` dan `lessons` serta relasi pivot ke `lesson_materials`.

#### 6. `app/Models/MaterialVocabulary.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialVocabulary extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'material_id',
        'vocabulary_id',
        'order_number',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(LessonMaterial::class, 'material_id');
    }

    public function vocabulary(): BelongsTo
    {
        return $this->belongsTo(Vocabulary::class);
    }
}
```

**Penjelasan Kode — `app/Models/MaterialVocabulary.php`**
- **Fungsi & Tujuan:** Model tabel pivot `material_vocabularies` yang mengaitkan materi pelajaran dengan daftar kosakata secara berurutan.
- **Penjelasan Kode:** Menonaktifkan timestamp (`$timestamps = false`) sesuai struktur migrasi `material_vocabularies`.
- **Breakdown Query & Skema/Transaksi:** Memetakan `belongsTo` ke `LessonMaterial` dan `Vocabulary`.

#### 7. `app/Models/MaterialExample.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialExample extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'material_id',
        'pasan_text',
        'indonesian_translation',
        'order_number',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(LessonMaterial::class, 'material_id');
    }
}
```

**Penjelasan Kode — `app/Models/MaterialExample.php`**
- **Fungsi & Tujuan:** Menyimpan pasangan contoh kalimat Bahasa Pasan (`pasan_text`) dan terjemahan Indonesianya pada satu kartu materi.
- **Penjelasan Kode:** Menggunakan `HasUuids` dengan `$timestamps = false` sesuai skema `material_examples`.
- **Breakdown Query & Skema/Transaksi:** Terhubung ke `lesson_materials.id` via `material_id`.

#### 8. `app/Models/LessonQuestion.php` `[BARU]`

```php
<?php

namespace App\Models;

use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LessonQuestion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'activity_id',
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

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LessonActivity::class, 'activity_id');
    }

    public function answerKey(): HasOne
    {
        return $this->hasOne(LessonQuestionAnswerKey::class, 'question_id');
    }
}
```

**Penjelasan Kode — `app/Models/LessonQuestion.php`**
- **Fungsi & Tujuan:** Merepresentasikan butir soal latihan di dalam aktivitas `exercise` beserta payload JSON opsi/kata/pasangan dan relasi 1-ke-1 ke kunci jawabannya.
- **Penjelasan Kode:** Cast `question_type` ke `QuestionType::class`, `question_data` ke `array`, `points` ke `float`, dan mendefinisikan relasi `answerKey()` yang **hanya boleh dimuat oleh server** (`ScoringService`, Admin/Validator), bukan controller Pelajar.
- **Breakdown Query & Skema/Transaksi:** Memisahkan `question_data` (aman dikirim ke browser Pelajar) dari relasi `answerKey()` pada tabel `lesson_question_answer_keys`.

#### 9. `app/Models/LessonQuestionAnswerKey.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonQuestionAnswerKey extends Model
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
        return $this->belongsTo(LessonQuestion::class, 'question_id');
    }
}
```

**Penjelasan Kode — `app/Models/LessonQuestionAnswerKey.php`**
- **Fungsi & Tujuan:** Menyimpan kunci jawaban terstruktur (`answer_key` JSON) milik sebuah `LessonQuestion` pada tabel terpisah.
- **Penjelasan Kode:** Tidak menggunakan `HasUuids` karena `$primaryKey = 'question_id'` bukan auto-increment (`$incrementing = false`, `$keyType = 'string'`) dan langsung memakai UUID dari `LessonQuestion` induknya.
- **Breakdown Query & Skema/Transaksi:** Memetakan primary/foreign key 1-ke-1 `lesson_question_answer_keys.question_id -> lesson_questions.id`.

#### 10. `app/Models/UnitUnlock.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitUnlock extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'unit_id',
        'unlocked_at',
    ];

    protected function casts(): array
    {
        return [
            'unlocked_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
```

**Penjelasan Kode — `app/Models/UnitUnlock.php`**
- **Fungsi & Tujuan:** Mencatat bagian kurikulum mana saja yang sudah terbuka permanen bagi seorang Pelajar.
- **Penjelasan Kode:** Melakukan cast `unlocked_at` ke `datetime` dan menautkan `user_id` ke `Profile` serta `unit_id` ke `Unit`.
- **Breakdown Query & Skema/Transaksi:** Bekerja bersama `UnitUnlock::firstOrCreate` saat registrasi (untuk Bagian 1) dan kelulusan kuis bagian berikutnya.

#### 11. `app/Models/LearnerLessonProgress.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearnerLessonProgress extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'learner_lesson_progress';

    protected $fillable = [
        'user_id',
        'lesson_id',
        'completed_content_version',
        'best_score',
        'status',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_content_version' => 'integer',
            'best_score' => 'float',
            'completed_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
```

**Penjelasan Kode — `app/Models/LearnerLessonProgress.php`**
- **Fungsi & Tujuan:** Mencatat status penyelesaian pelajaran seorang Pelajar beserta versi konten yang diselesaikan dan skor terbaiknya.
- **Penjelasan Kode:** Menetapkan `$table = 'learner_lesson_progress'` secara eksplisit karena nama tabel tidak jamak standar Eloquent, serta melakukan cast `completed_content_version` ke `integer` dan `best_score` ke `float`.
- **Breakdown Query & Skema/Transaksi:** Dipakai oleh `AccessControlService::isLessonCompleted()` untuk memverifikasi `status = 'completed'` pada `completed_content_version` terkini.

#### 12. `app/Models/LessonActivityProgress.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonActivityProgress extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'lesson_activity_progress';

    protected $fillable = [
        'user_id',
        'lesson_id',
        'activity_id',
        'status',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LessonActivity::class, 'activity_id');
    }
}
```

**Penjelasan Kode — `app/Models/LessonActivityProgress.php` (v1)**
- **Fungsi & Tujuan:** Melacak aktivitas materi dan latihan yang sudah ditandai selesai oleh Pelajar di dalam suatu pelajaran.
- **Penjelasan Kode:** Pada v1 ini `$fillable` dan relasinya bersih dari `progress_type`, `remedial_assignment_id`, dan `remedialAssignment()` mengikuti skema migrasi v1; ketiganya baru ditambahkan di Increment 2.
- **Breakdown Query & Skema/Transaksi:** Memetakan relasi `belongsTo` ke `Profile`, `Lesson`, dan `LessonActivity`.

#### 13. `app/Models/LessonAttempt.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LessonAttempt extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'lesson_id',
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

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(LessonResponse::class, 'attempt_id');
    }
}
```

**Penjelasan Kode — `app/Models/LessonAttempt.php` (v1)**
- **Fungsi & Tujuan:** Mencatat setiap sesi pengerjaan pelajaran oleh Pelajar (percobaan ke-1, ke-2, dst.) beserta nilai akhir dan status kelulusannya.
- **Penjelasan Kode:** Melakukan cast `status` ke `AttemptStatus::class` dan `score` ke `float`. Kolom `attempt_type` dan `remedial_assignment_id` baru ditambahkan pada Increment 2 saat mode remedial dibangun.
- **Breakdown Query & Skema/Transaksi:** Memiliki relasi `hasMany` ke `LessonResponse` (`attempt_id`) untuk mengumpulkan seluruh jawaban soal dalam satu percobaan.

#### 14. `app/Models/LessonResponse.php` `[BARU]`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonResponse extends Model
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
        return $this->belongsTo(LessonAttempt::class, 'attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(LessonQuestion::class, 'question_id');
    }
}
```

**Penjelasan Kode — `app/Models/LessonResponse.php`**
- **Fungsi & Tujuan:** Menyimpan jawaban Pelajar per butir soal pada satu `LessonAttempt` beserta hasil penilaian server (`is_correct`, `earned_points`).
- **Penjelasan Kode:** Cast `response_data` ke `array`, `is_correct` ke `boolean`, dan `earned_points` ke `float` agar akurat saat dijumlahkan di `LearningService::finishAttempt()`.
- **Breakdown Query & Skema/Transaksi:** Terikat unik pada pasangan `(attempt_id, question_id)` untuk mencegah duplikasi jawaban pada percobaan yang sama.

#### 15. `app/Models/Profile.php` `[UBAH]`

Tambahkan impor `HasMany` dan tiga relasi kurikulum/progres pelajaran ke `app/Models/Profile.php` menggunakan potongan berjangkar berikut:

```php
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// + TAMBAHKAN: relasi HasMany untuk unitUnlocks, lessonProgress, dan lessonAttempts
use Illuminate\Database\Eloquent\Relations\HasMany;
```

**Penjelasan Kode — Impor `HasMany` pada `app/Models/Profile.php`**
- **Fungsi & Tujuan:** Mengimpor tipe kembalian relasi `HasMany` agar tiga method relasi baru pada `Profile` terketik dengan rapi.
- **Penjelasan Kode:** Menambahkan satu baris `use` di bawah `BelongsTo` tanpa mengubah definisi kolom maupun cast `Profile` yang sudah dibuat di Modul 01.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; hanya deklarasi namespace PHP.

Selanjutnya tambahkan ketiga metode relasi tepat di bawah metode `user()` pada `app/Models/Profile.php`:

```php
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id', 'id');
    }

    // + TAMBAHKAN: relasi pembukaan unit, progres pelajaran, dan percobaan pelajaran
    public function unitUnlocks(): HasMany
    {
        return $this->hasMany(UnitUnlock::class, 'user_id');
    }

    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LearnerLessonProgress::class, 'user_id');
    }

    public function lessonAttempts(): HasMany
    {
        return $this->hasMany(LessonAttempt::class, 'user_id');
    }
}
```

**Penjelasan Kode — Relasi Progres Pelajar pada `app/Models/Profile.php`**
- **Fungsi & Tujuan:** Menghubungkan profil Pelajar ke tabel `unit_unlocks`, `learner_lesson_progress`, dan `lesson_attempts`.
- **Penjelasan Kode:** Ketiga metode memakai foreign key `'user_id'` karena di skema Pasanku seluruh kolom `user_id` pada tabel progres merujuk ke `profiles.id`.
- **Breakdown Query & Skema/Transaksi:** Menyediakan jalur relasi Eloquent `hasMany` yang dipakai untuk inspeksi progres per pengguna tanpa menyentuh tabel kuis maupun gamifikasi yang belum dibuat.

### Checkpoint Verifikasi

Periksa sintaks seluruh berkas model baru dan yang diperbarui:

```powershell
php -l app/Models/Unit.php
php -l app/Models/Lesson.php
php -l app/Models/LessonActivity.php
php -l app/Models/LessonMaterial.php
php -l app/Models/Vocabulary.php
php -l app/Models/MaterialVocabulary.php
php -l app/Models/MaterialExample.php
php -l app/Models/LessonQuestion.php
php -l app/Models/LessonQuestionAnswerKey.php
php -l app/Models/UnitUnlock.php
php -l app/Models/LearnerLessonProgress.php
php -l app/Models/LessonActivityProgress.php
php -l app/Models/LessonAttempt.php
php -l app/Models/LessonResponse.php
php -l app/Models/Profile.php
```

**Penjelasan Kode — Verifikasi Sintaks Model**
- **Fungsi & Tujuan:** Memastikan ke-14 model baru dan pembaruan `Profile.php` bebas dari typo maupun galat sintaks PHP.
- **Penjelasan Kode:** `php -l` memverifikasi setiap file model sebelum dipakai oleh seeder dan service layer.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query database.

---

## Task 2.4: Seeder Awal Bagian 1 (Pelajaran 1.1 Saja Dulu) & Integrasi Register

### Tujuan dan Konsep

Agar aplikasi dapat langsung diuji dan dimainkan secara nyata pada Increment 1C nanti, kita menyiapkan dua seeder awal:

1. **`InitialCurriculumSeeder` (v1):** Membentuk kerangka 5 Bagian (`published`) dan 25 Pelajaran (`draft`) Bahasa Pasan. Sesuai **True Vertical Slice**, `UnitQuiz` belum dibuat di sini karena tabel `unit_quizzes` baru dibangun di Modul 04.
2. **`SectionOneContentSeeder` (v1):** Mengisi konten lengkap **Pelajaran 1.1 saja** (`Kata Ganti Tunggal & Jamak Awal`) — terdiri dari 2 kartu materi, 5 kosakata, 4 contoh kalimat, 2 aktivitas latihan, dan 6 butir soal (`multiple_choice` dan `fill_blank`) beserta kunci jawabannya, lalu menerbitkannya (`ContentStatus::Published`). *(Pelajaran 1.2–1.5 beserta variasi `word_order`/`matching` dan 20 soal Kuis Bagian 1 akan diperluas di Modul 04.)*

Pada saat yang sama, kita menyambungkan `RegisterController` agar setiap Pelajar yang mendaftar langsung membuka Bagian 1 (`UnitUnlock::firstOrCreate`), serta memperbarui `AuthAndRbacTest` untuk membuktikan pembukaan Bagian 1 tersebut.

### Berkas yang Dibuat atau Diubah

- `database/seeders/InitialCurriculumSeeder.php` `[BARU]` *(v1)*
- `database/seeders/SectionOneContentSeeder.php` `[BARU]` *(v1: Pelajaran 1.1 saja)*
- `database/seeders/DatabaseSeeder.php` `[UBAH]`
- `app/Http/Controllers/Auth/RegisterController.php` `[UBAH]`
- `tests/Feature/AuthAndRbacTest.php` `[UBAH]`

### Langkah dan Kode Lengkap

#### 1. `database/seeders/InitialCurriculumSeeder.php` `[BARU]` *(v1)*

```php
<?php

namespace Database\Seeders;

use App\Enums\ContentStatus;
use App\Models\Lesson;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class InitialCurriculumSeeder extends Seeder
{
    public function run(): void
    {
        $curriculum = [
            1 => [
                'title' => 'Identitas, Sapaan & Kata Tanya',
                'description' => "Mengenal kata ganti orang, kata sandang 'i', salam harian, menanyakan kabar, keberadaan, perpisahan, kata tanya dasar, dan perkenalan diri.",
                'lessons' => [
                    1 => 'Kata Ganti Tunggal & Jamak Awal',
                    2 => "Kata Ganti Jamak & Sandang 'i'",
                    3 => 'Salam Harian & Respon Sopan',
                    4 => 'Tanya Kabar, Keberadaan & Pamit',
                    5 => 'Kata Tanya & Perkenalan Diri',
                ],
            ],
            2 => [
                'title' => 'Perkenalan Diri dan Identitas',
                'description' => 'Mempelajari kata ganti orang, menyebutkan nama, asal daerah, tempat tinggal, dan perkenalan diri.',
                'lessons' => [
                    1 => 'Kata Ganti Orang (Saya, Kamu, Dia)',
                    2 => 'Menyebutkan Nama',
                    3 => 'Menanyakan & Menyebutkan Asal',
                    4 => 'Menyebutkan Tempat Tinggal',
                    5 => 'Memperkenalkan Diri',
                ],
            ],
            3 => [
                'title' => 'Angka dan Benda di Sekitar',
                'description' => 'Mengenal angka 1 sampai 10, benda di sekitar, menyebutkan jumlah benda, dan penggunaannya dalam ungkapan.',
                'lessons' => [
                    1 => 'Angka 1 sampai 5',
                    2 => 'Angka 6 sampai 10',
                    3 => 'Benda-benda di Sekitar',
                    4 => 'Menyebutkan Jumlah Benda',
                    5 => 'Angka & Nama Benda dalam Ungkapan',
                ],
            ],
            4 => [
                'title' => 'Keluarga dan Kehidupan Sehari-hari',
                'description' => 'Mengenal anggota keluarga, orang di sekitar, makanan dan minuman, serta aktivitas sehari-hari.',
                'lessons' => [
                    1 => 'Anggota Keluarga',
                    2 => 'Orang-orang di Sekitar',
                    3 => 'Makanan dan Minuman',
                    4 => 'Aktivitas Sehari-hari',
                    5 => 'Kosakata dalam Ungkapan Sederhana',
                ],
            ],
            5 => [
                'title' => 'Ungkapan dan Percakapan Sederhana',
                'description' => 'Menyusun ungkapan sederhana serta mempraktikkan percakapan seputar sapaan, perkenalan, dan keluarga.',
                'lessons' => [
                    1 => 'Susunan Ungkapan Sederhana',
                    2 => 'Percakapan Sapaan',
                    3 => 'Percakapan Perkenalan Diri',
                    4 => 'Percakapan tentang Keluarga',
                    5 => 'Percakapan Sehari-hari',
                ],
            ],
        ];

        foreach ($curriculum as $unitOrder => $unitData) {
            $unit = Unit::updateOrCreate(
                ['order_number' => $unitOrder],
                [
                    'title' => $unitData['title'],
                    'description' => $unitData['description'],
                    'status' => ContentStatus::Published,
                ]
            );

            foreach ($unitData['lessons'] as $lessonOrder => $lessonTitle) {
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
        }
    }
}
```

**Penjelasan Kode — `database/seeders/InitialCurriculumSeeder.php` (v1)**
- **Fungsi & Tujuan:** Menyiapkan struktur lengkap 5 Bagian (`published`) dan 25 Pelajaran (`draft`) Bahasa Pasan sebagai kerangka kurikulum awal.
- **Penjelasan Kode:** Menggunakan `Unit::updateOrCreate` dan `Lesson::firstOrCreate` agar seeder bersifat idempoten jika dijalankan ulang. Pembuatan `UnitQuiz` sengaja belum disertakan hingga tabel `unit_quizzes` dibangun di Modul 04.
- **Breakdown Query & Skema/Transaksi:** Mengeksekusi `SELECT`/`INSERT`/`UPDATE` ke tabel `units` dan `lessons` berdasarkan kunci unik `order_number` dan `(unit_id, order_number)`.

#### 2. `database/seeders/SectionOneContentSeeder.php` `[BARU]` *(v1: Pelajaran 1.1 saja)*

```php
<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\MaterialExample;
use App\Models\Unit;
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

            foreach ($this->lessonDefinitions() as $orderNumber => $definition) {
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
                    }
                }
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
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
```

**Penjelasan Kode — `database/seeders/SectionOneContentSeeder.php` (v1)**
- **Fungsi & Tujuan:** Mengisi konten lengkap **Pelajaran 1.1** (`Kata Ganti Tunggal & Jamak Awal`) beserta materi, kosakata, contoh kalimat, latihan, dan kunci jawabannya lalu menerbitkannya (`ContentStatus::Published`) agar siap dimainkan pada Increment 1C.
- **Penjelasan Kode:**
  - `lessonDefinitions()` versi awal ini hanya memuat definisi Pelajaran `1` (2 segmen materi + 2 latihan berisi total 6 soal bertipe `multiple_choice` dan `fill_blank`). Nantinya pada **Modul 04**, seeder ini diperluas untuk mengisi Pelajaran 1.2–1.5 (termasuk variasi soal `word_order` dan `matching`) serta 20 soal Kuis Bagian 1.
  - `resetLessonContent(Lesson $lesson)` membersihkan aktivitas dan kosakata lama sebelum mengisi ulang sehingga seeder aman dijalankan berkali-kali.
  - Setiap `Vocabulary` yang berasal dari materi pelajaran ditandai `validation_status => ContentStatus::Approved` dan dihubungkan melalui pivot `material_vocabularies` dengan UUID eksplisit `Str::uuid()->toString()`.
- **Breakdown Query & Skema/Transaksi:**
  - Seluruh operasi dibungkus `DB::transaction(...)` agar pembaruan `lessons`, `lesson_activities`, `lesson_materials`, `vocabularies`, `material_vocabularies`, `material_examples`, `lesson_questions`, dan `lesson_question_answer_keys` tersimpan atomik.

#### 3. `database/seeders/DatabaseSeeder.php` `[UBAH]`

Perbarui `DatabaseSeeder.php` agar memanggil `InitialCurriculumSeeder` dan `SectionOneContentSeeder` tepat setelah `InitialAdminSeeder`:

```php
    public function run(): void
    {
        $this->call([
            InitialAdminSeeder::class,
            // + TAMBAHKAN: struktur kurikulum 5 Bagian dan konten awal Pelajaran 1.1
            InitialCurriculumSeeder::class,
            SectionOneContentSeeder::class,
        ]);
    }
```

**Penjelasan Kode — `database/seeders/DatabaseSeeder.php`**
- **Fungsi & Tujuan:** Mendaftarkan `InitialCurriculumSeeder` dan `SectionOneContentSeeder` ke alur seeding utama `php artisan db:seed`.
- **Penjelasan Kode:** Urutan pemanggilan penting: `InitialCurriculumSeeder` harus berjalan lebih dulu karena `SectionOneContentSeeder` melakukan `Unit::where('order_number', 1)->firstOrFail()`.
- **Breakdown Query & Skema/Transaksi:** Menjalankan ketiga seeder secara berurutan ketika `php artisan db:seed` dipanggil.

#### 4. `app/Http/Controllers/Auth/RegisterController.php` `[UBAH]`

Tambahkan impor `Unit` dan `UnitUnlock`, lalu sisipkan pembukaan otomatis Bagian 1 di dalam `DB::transaction(...)` pada `RegisterController.php`:

```php
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Profile;
// + TAMBAHKAN: model Unit dan UnitUnlock untuk membuka Bagian 1 otomatis saat registrasi
use App\Models\Unit;
use App\Models\UnitUnlock;
use App\Models\User;
```

**Penjelasan Kode — Impor `RegisterController.php`**
- **Fungsi & Tujuan:** Mengimpor `Unit` dan `UnitUnlock` ke controller pendaftaran publik.
- **Penjelasan Kode:** Menambahkan dua statement `use` tepat di bawah `Profile`.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query langsung.

Selanjutnya perbarui isi transaksi di method `store()` pada `RegisterController.php`:

```php
            $profile = Profile::create([
                'id' => $user->id,
                'full_name' => $request->string('full_name')->trim()->toString(),
                'role' => UserRole::Learner,
                'is_active' => true,
            ]);

            // + TAMBAHKAN: otomatis buka Bagian 1 pada unit_unlocks untuk Pelajar baru
            $unitOne = Unit::where('order_number', 1)->first();
            if ($unitOne) {
                UnitUnlock::firstOrCreate(
                    [
                        'user_id' => $profile->id,
                        'unit_id' => $unitOne->id,
                    ],
                    ['unlocked_at' => now()]
                );
            }

            return $user;
```

**Penjelasan Kode — Pembukaan Bagian 1 di `RegisterController::store()`**
- **Fungsi & Tujuan:** Memenuhi aturan domain bahwa setiap Pelajar yang mendaftar langsung memiliki akses ke Bagian 1.
- **Penjelasan Kode:** Mencari Bagian dengan `order_number = 1` dan memanggil `UnitUnlock::firstOrCreate` di dalam `DB::transaction` yang sama dengan pembuatan `User` dan `Profile`. Pengecekan `if ($unitOne)` menjaga registrasi tidak melempar error jika tabel `units` masih kosong pada test terisolasi.
- **Breakdown Query & Skema/Transaksi:** Menjalankan `SELECT * FROM units WHERE order_number = 1 LIMIT 1` diikuti `INSERT` idempoten ke `unit_unlocks` dalam satu transaksi atomik bersama `users` dan `profiles`.

#### 5. `tests/Feature/AuthAndRbacTest.php` `[UBAH]`

Perbarui `tests/Feature/AuthAndRbacTest.php` agar melakukan seeding `InitialCurriculumSeeder` dan memverifikasi bahwa pendaftaran Pelajar langsung membuka Bagian 1 di `unit_unlocks`:

```php
use App\Enums\UserRole;
use App\Models\Profile;
// + TAMBAHKAN: model Unit, UnitUnlock, dan InitialCurriculumSeeder
use App\Models\Unit;
use App\Models\UnitUnlock;
use App\Models\User;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
```

**Penjelasan Kode — Impor `tests/Feature/AuthAndRbacTest.php`**
- **Fungsi & Tujuan:** Mengimpor model `Unit`, `UnitUnlock`, dan seeder `InitialCurriculumSeeder` untuk pengujian pembukaan Bagian 1 saat registrasi.
- **Penjelasan Kode:** Disisipkan di blok `use` awal berkas test tanpa mengubah struktur tes lain.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung.

Lalu tambahkan seeding dan asersi `UnitUnlock` pada dua tes di `tests/Feature/AuthAndRbacTest.php`:

```php
test('public registration always assigns learner role, ignores forged role input, and unlocks unit 1', function () {
    // + TAMBAHKAN: seed kurikulum agar Bagian 1 tersedia saat registrasi
    $this->seed(InitialCurriculumSeeder::class);

    $response = $this->post('/register', [
```

**Penjelasan Kode — Seeding Kurikulum di Awal Test Registrasi (`tests/Feature/AuthAndRbacTest.php`)**
- **Fungsi & Tujuan:** Mengisi tabel `units` dan `lessons` di memori uji sebelum request `POST /register` dikirim agar `RegisterController` menemukan Bagian 1.
- **Penjelasan Kode:** Memanggil `$this->seed(InitialCurriculumSeeder::class)` tepat di baris pertama skenario pendaftaran.
- **Breakdown Query & Skema/Transaksi:** Menyisipkan 5 baris `units` dan 25 baris `lessons` ke database SQLite `:memory:` sebelum transaksi registrasi dijalankan.

Lalu tambahkan asersi `UnitUnlock` di bagian akhir test yang sama dan perbarui awal test login:

```php
    expect($profile->role)->toBe(UserRole::Learner);
    expect($profile->is_active)->toBeTrue();

    // + TAMBAHKAN: verifikasi Bagian 1 langsung tercatat terbuka di unit_unlocks
    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    expect(UnitUnlock::where('user_id', $profile->id)->where('unit_id', $unit1->id)->exists())->toBeTrue();
});

test('login accepts username for admin/validator and email for learner, redirecting per role and rejecting inactive accounts', function () {
    // ~ UBAH: jalankan InitialCurriculumSeeder bersama InitialAdminSeeder
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $this->post('/login', [
```

**Penjelasan Kode — Asersi `UnitUnlock` pada `tests/Feature/AuthAndRbacTest.php`**
- **Fungsi & Tujuan:** Memastikan integrasi registrasi Pelajar dan pembukaan Bagian 1 teruji otomatis di feature test.
- **Penjelasan Kode:** Menambahkan `$this->seed(InitialCurriculumSeeder::class)` sebelum request `/register` dan mengecek keberadaan baris `UnitUnlock` untuk `(profile->id, unit1->id)`.
- **Breakdown Query & Skema/Transaksi:** Menjalankan `SELECT EXISTS(...)` terhadap `unit_unlocks` pada database memori SQLite setelah `POST /register` selesai.

### Checkpoint Verifikasi

Jalankan seeder dan uji ulang `AuthAndRbacTest`:

```powershell
php artisan db:seed
php artisan test --filter=AuthAndRbacTest
```

**Penjelasan Kode — Verifikasi Seeder & `AuthAndRbacTest`**
- **Fungsi & Tujuan:** Memastikan seeder kurikulum dan Pelajaran 1.1 berjalan sukses ke database serta seluruh tes autentikasi dan pembukaan Bagian 1 lulus.
- **Penjelasan Kode:** `php artisan db:seed` mengeksekusi `DatabaseSeeder`, dan `php artisan test --filter=AuthAndRbacTest` memverifikasi 4 skenario RBAC & pembukaan Bagian 1.
- **Breakdown Query & Skema/Transaksi:** Mengisi 5 unit, 25 pelajaran (Pelajaran 1.1 `published`), 5 kosakata, 4 contoh, dan 6 soal beserta kunci jawabannya di database lokal.

---

## Task 2.5: `ScoringService`, `AccessControlService` v1 & 4 Komponen Soal Pelajar

### Tujuan dan Konsep

Sebelum halaman belajar Pelajar (`LearningPath` dan `LessonPlayer`) dibangun di Modul 03, kita menyiapkan mesin penilaian server, kontrol akses pelajaran v1, dan empat komponen soal interaktif React:

1. **`ScoringService`:** Satu-satunya mesin penilaian otomatis untuk keempat jenis soal (`multiple_choice`, `word_order`, `fill_blank`, dan `matching` dengan skor parsial proporsional) serta perhitungan persentase aman terhadap pembagian nol.
2. **`AccessControlService` (v1):** Sumber kebenaran aturan pembukaan unit dan urutan kelulusan pelajaran (`isUnitUnlocked`, `isLessonCompleted`, `isLessonUnlocked`). Metode lanjutan kuis dan remedial (`activeRemedialsForUnit`, `canStartUnitQuiz`) baru ditambahkan pada Modul 04.
3. **Empat komponen soal React (`resources/js/Components/Questions/`):** `MultipleChoice.jsx`, `WordOrder.jsx`, `MatchingPairs.jsx`, dan `FillBlank.jsx` — seluruhnya *controlled components* yang tidak pernah menerima maupun menyimpan kunci jawaban.

### Berkas yang Dibuat atau Diubah

- `app/Services/ScoringService.php` `[BARU]`
- `tests/Unit/ScoringServiceTest.php` `[BARU]`
- `app/Services/AccessControlService.php` `[BARU]` *(v1)*
- `resources/js/Components/Questions/MultipleChoice.jsx` `[BARU]`
- `resources/js/Components/Questions/WordOrder.jsx` `[BARU]`
- `resources/js/Components/Questions/MatchingPairs.jsx` `[BARU]`
- `resources/js/Components/Questions/FillBlank.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Services/ScoringService.php` `[BARU]`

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

**Penjelasan Kode — `app/Services/ScoringService.php`**
- **Fungsi & Tujuan:** Menilai jawaban Pelajar secara terpusat di sisi server untuk seluruh 4 jenis soal (`multiple_choice`, `word_order`, `fill_blank`, `matching`) serta menghitung persentase skor akhir yang aman terhadap pembagian nol.
- **Penjelasan Kode:**
  - `gradeQuestion(LessonQuestion|QuizQuestion $question, array $responseData)`: Union type `LessonQuestion|QuizQuestion` sudah disiapkan utuh sejak awal agar service ini tidak perlu diubah lagi ketika `QuizQuestion` hadir di Modul 04. Selama Increment 1B–1C, argumen yang masuk adalah `LessonQuestion` sehingga PHP mencocokkan tipe pertama tanpa memerlukan kelas `QuizQuestion` di runtime.
  - `gradeSingleChoice()`: Memeriksa kesamaan ketat string untuk `multiple_choice` (`selected_option` vs `correct_option`) dan `fill_blank` (`selected_choice` vs `correct_choice`).
  - `gradeWordOrder()`: Menormalkan array kata dengan `array_values(array_map('strval', ...))`; jawaban bernilai `true` hanya bila urutan dan jumlah elemen persis sama (kata pengecoh yang ikut terpilih otomatis gagal).
  - `gradeMatching()`: Menghitung skor parsial proporsional `round(($correctPairs / $totalPairs) * $maxPoints, 2)` sementara `is_correct` hanya `true` jika seluruh pasangan benar.
  - `calculatePercentage()`: Mengembalikan `0.0` saat `$maxPoints <= 0` agar terhindar dari *division by zero*.
- **Breakdown Query & Skema/Transaksi:**
  - `$question->load('answerKey')`: Hanya dipanggil di server ketika relasi `answerKey` belum terisi, mengeksekusi `SELECT * FROM lesson_question_answer_keys WHERE question_id = ? LIMIT 1` secara terpisah dari data yang dikirim ke browser.

#### 2. `tests/Unit/ScoringServiceTest.php` `[BARU]`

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

**Penjelasan Kode — `tests/Unit/ScoringServiceTest.php`**
- **Fungsi & Tujuan:** Menguji logika penilaian keempat tipe soal, skor parsial `matching`, penolakan kata pengecoh pada `word_order`, dan pengaman pembagian nol secara terisolasi.
- **Penjelasan Kode:**
  - Keempat kasus uji menggunakan objek `LessonQuestion` dan `LessonQuestionAnswerKey` *in-memory* melalui `setRelation('answerKey', ...)` sehingga seluruh skenario berjalan sangat cepat.
  - Memverifikasi skor parsial `6.0` dari `9` poin saat 2 dari 3 pasangan benar pada `matching` dengan `is_correct => false`.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query maupun transaksi DB karena `relationLoaded('answerKey')` sudah bernilai `true` di memori.

#### 3. `app/Services/AccessControlService.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Profile;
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
}
```

**Penjelasan Kode — `app/Services/AccessControlService.php` (v1)**
- **Fungsi & Tujuan:** Menegakkan aturan pembukaan bagian dan urutan kelulusan pelajaran di server (`LearningPathController` dan `LessonController`).
- **Penjelasan Kode:**
  - `isUnitUnlocked()`: Mengecek catatan pembukaan pada tabel `unit_unlocks`.
  - `isLessonCompleted()`: Memastikan pelajaran sudah berstatus `'completed'` **pada `content_version` pelajaran terkini**, sehingga revisi konten yang diterbitkan Admin mewajibkan pengerjaan ulang pada versi terbaru.
  - `isLessonUnlocked()`: Menolak pelajaran yang belum `ContentStatus::Published` atau unitnya masih terkunci, membuka pelajaran pertama (`order_number <= 1`) secara otomatis saat unit terbuka, dan mensyaratkan kelulusan pelajaran sebelumnya untuk pelajaran urutan berikutnya.
- **Breakdown Query & Skema/Transaksi:**
  - Menjalankan query baca ringan (`exists()` pada `unit_unlocks` dan `learner_lesson_progress`, serta `first()` berurut menurun pada `lessons`) tanpa mutasi database.

#### 4. `resources/js/Components/Questions/MultipleChoice.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Components/Questions/MultipleChoice.jsx`**
- **Fungsi & Tujuan:** Merender soal pilihan ganda (`multiple_choice`) sebagai *controlled component* tanpa menyimpan kunci jawaban.
- **Penjelasan Kode:** Membaca `question.question_data.options`, mengirim payload `{ selected_option: opt.id }` lewat `onChange`, menandai pilihan aktif dengan `role="radio"`, `aria-checked`, border `border-brand`, serta ikon `Check` dengan target sentuh `min-h-12` (48px ≥ 44px).
- **Breakdown Query & Skema/Transaksi:** Komponen UI murni di browser; tidak mengakses database atau API secara langsung.

#### 5. `resources/js/Components/Questions/WordOrder.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Components/Questions/WordOrder.jsx`**
- **Fungsi & Tujuan:** Menyediakan antarmuka soal susun kata (`word_order`) tempat Pelajar mengetuk balok kata dari bank kata ke area susunan jawaban.
- **Penjelasan Kode:** Memetakan `question.question_data.words` via `wordMap`, menambahkan atau menghapus ID kata ke `ordered_words`, memancarkan `null` saat susunan kosong agar tombol submit menonaktif, serta menyediakan tombol **Atur Ulang** dan badge angka posisi (`idx + 1`).
- **Breakdown Query & Skema/Transaksi:** Komponen UI murni; payload `{ ordered_words: [...] }` nantinya dinilai di server oleh `ScoringService::gradeWordOrder()`.

#### 6. `resources/js/Components/Questions/MatchingPairs.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Components/Questions/MatchingPairs.jsx`**
- **Fungsi & Tujuan:** Merender soal menjodohkan dua kolom (`matching`) yang mudah digunakan di desktop maupun layar sentuh ponsel tanpa bergantung pada *drag-and-drop*.
- **Penjelasan Kode:** State lokal `selectedLeft` menandai item kiri yang dipilih (`bg-accent text-ink`); saat item kanan diketuk, `handleRightClick` memastikan hubungan 1-ke-1 dengan menghapus tautan lama ke `rightId` yang sama, lalu menandai kedua sisi dengan nomor pasangan (`pairNum`) dan ikon `Link2`.
- **Breakdown Query & Skema/Transaksi:** Komponen UI murni; peta `{ pairs: { leftId: rightId } }` dievaluasi dengan skor parsial di `ScoringService::gradeMatching()`.

#### 7. `resources/js/Components/Questions/FillBlank.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Components/Questions/FillBlank.jsx`**
- **Fungsi & Tujuan:** Merender soal melengkapi kalimat rumpang (`fill_blank`) dengan pratinjau langsung kata yang dipilih ke dalam template kalimat.
- **Penjelasan Kode:** Memecah `question.question_data.template` pada token `___` dan menyisipkan `selectedLabel` (atau placeholder `'......'`) ke dalam kotak berbingkai putus-putus, lalu menampilkan pilihan `choices` dalam grid responsif dengan payload `{ selected_choice: ch.id }`.
- **Breakdown Query & Skema/Transaksi:** Komponen UI murni; tidak ada panggilan database atau jaringan langsung dari komponen ini.

### Checkpoint Verifikasi Akhir Modul 02 (Increment 1B)

Jalankan rangkaian perintah berikut secara berurutan untuk memverifikasi migrasi, seeder awal, seluruh tes yang relevan, dan kompilasi aset frontend:

```powershell
php artisan migrate
php artisan db:seed
php artisan test --filter=AuthAndRbacTest
php artisan test --filter=ScoringServiceTest
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Increment 1B**
- **Fungsi & Tujuan:** Memastikan seluruh lapisan Increment 1B (14 tabel baru, 14 model, seeder Pelajaran 1.1, pembukaan Bagian 1 saat register, `ScoringService`, dan 4 komponen soal React) terintegrasi tanpa error.
- **Penjelasan Kode:** `php artisan migrate` dan `php artisan db:seed` memverifikasi skema MySQL dan data awal; dua filter `php artisan test` memastikan seluruh test unit dan fitur lulus; `npm run build` memastikan keempat komponen JSX di `Components/Questions/` terkompilasi bersih oleh Vite.
- **Breakdown Query & Skema/Transaksi:** Pest menjalankan migrasi penuh di SQLite `:memory:` per test dan membersihkan database kembali, sedangkan `npm run build` menghasilkan bundel produksi di `public/build/`.

---

[Sebelumnya: Modul 01](./01-inc1a-setup-auth-dan-rbac.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 03](./03-inc1c-jalur-belajar-dan-pelajaran-learner.md)
