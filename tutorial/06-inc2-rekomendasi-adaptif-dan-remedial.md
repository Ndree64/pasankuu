[Sebelumnya: Modul 05](./05-inc1e-gamifikasi-profil-dan-kamus-digital.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 07](./07-inc3a-panel-admin-kurikulum-dan-lesson-builder.md)

# Modul 06 (Increment 2): Rekomendasi Adaptif Rule-Based dan Remedial

Pada **Increment 1** (Modul 01–05), Pelajar sudah dapat menelusuri jalur belajar, menyelesaikan pelajaran reguler (`+10 XP`), menaklukkan Kuis Bagian (`+25 XP`) untuk membuka Bagian berikutnya, serta memantau Level, Lencana, Papan Skor, dan Kamus Bahasa Pasan. Namun pada Increment 1, jika Pelajar gagal pada Kuis Bagian (`skor < 75`), sistem belum membentuk rencana pemulihan terarah.

Pada **Increment 2** ini, kita membangun irisan vertikal utuh untuk **Rekomendasi Adaptif Rule-Based & Remedial**:
1. Menambahkan Enum `RemedialStatus`, migrasi *append-only* (`remedial_assignments` serta perluasan `lesson_activity_progress` dan `lesson_attempts`), dan model `RemedialAssignment`.
2. Membangun `RecommendationService` (mengelompokkan kesalahan kuis per `primary_lesson_id`, mengurutkan `error_count DESC` lalu `order_number ASC`, dan membatasi maksimal **3 pelajaran**) beserta `RecommendationServiceTest`.
3. Memperluas `AccessControlService` untuk memblokir pengulangan kuis selama remedial belum selesai, serta menyambungkan `RecommendationService` ke cabang gagal pada `QuizService`.
4. Mengaktifkan mode `?mode=remedial&assignment={id}` pada `LearningService` (memberi `+5 XP` per remedial tanpa menimpa `best_score` reguler), `LessonController`, `LearningPathController`, dan kartu **Rekomendasi Remedial** di `LearningPath.jsx`.
5. Melengkapi `QuizAndRemedialTest` dan menguji siklus penuh di browser hingga Kuis Bagian 1 dapat diulang dan Bagian 2 terbuka.

```mermaid
flowchart TD
    Q["Kuis Bagian Selesai (Skor < 75)"] --> R["RecommendationService::generateFromFailedQuiz()"]
    R -->|"error_count DESC, order_number ASC, maks. 3"| RA["Simpan 1-3 RemedialAssignment (pending)"]
    RA --> B["AccessControlService memblokir retake kuis (422 / remedial_blocked)"]
    B --> LP["LearningPath & QuizPlayer tampilkan kartu Rekomendasi Remedial"]
    LP -->|"Buka ?mode=remedial&assignment={id}"| L["LearningService::startOrResumeAttempt() -> in_progress"]
    L --> F["Selesai & Lulus (>= 75): status = completed, +5 XP, best_score reguler utuh"]
    F -->|"Semua remedial selesai?"| C{"Cek activeRemedialsForUnit"}
    C -->|"Belum"| LP
    C -->|"Sudah semua"| U["Kuis Bagian terbuka kembali untuk retake"]
```

**Penjelasan Kode — Diagram Alur Remedial Adaptif**
- **Fungsi & Tujuan:** Memvisualisasikan siklus tertutup Increment 2 dari kegagalan kuis (`skor < 75`) hingga pembukaan kembali Kuis Bagian setelah seluruh tugas remedial tuntas.
- **Penjelasan Kode:** Diagram memetakan alur antar-lapisan: `RecommendationService` membuat maksimal 3 `RemedialAssignment`, `AccessControlService` memblokir pengulangan kuis, `LearningService` menjalankan mode `?mode=remedial&assignment={id}` (`+5 XP`, tanpa menimpa `best_score` reguler), dan akses kuis terbuka kembali setelah seluruh tugas berstatus `completed`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung pada diagram; representasi alur transaksi `QuizService::submitAttempt()`, `LearningService::startOrResumeAttempt()`, dan `LearningService::finishAttempt()`.

---

## Persiapan Branch Git

Sebelum memulai perubahan Increment 2, pastikan seluruh pekerjaan Increment 1 sudah bersih, lalu buat branch baru khusus untuk fitur ini:

```powershell
git checkout -b inc-2-remedial-adaptif
```

**Penjelasan Kode — Pembuatan Branch Git Increment 2**
- **Fungsi & Tujuan:** Mengisolasi seluruh perubahan skema, layanan remedial, antarmuka, dan pengujian Increment 2 pada branch `inc-2-remedial-adaptif`.
- **Penjelasan Kode:** `git checkout -b inc-2-remedial-adaptif` membuat sekaligus mengaktifkan branch baru dari posisi commit terakhir Increment 1.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query SQL maupun transaksi database; perintah ini hanya mengoperasikan HEAD repositori Git lokal.

---

## Task 6.1: Enum, Migrasi Append-Only, dan Model Remedial (`RemedialAssignment`)

### Tujuan dan Konsep

Agar pembaca yang sudah menjalankan `php artisan migrate` pada Increment 1 tidak perlu mereset database (`migrate:fresh`), seluruh tabel dan kolom baru untuk fitur remedial ditambahkan melalui **migrasi *append-only*** baru (`2026_01_01_000007_create_remedial_tables.php`). Migrasi ini:
1. Membuat tabel `remedial_assignments` dengan *foreign key* ke `profiles`, `quiz_attempts`, dan `lessons`.
2. Menambahkan kolom `progress_type` (`regular` | `remedial`) dan `remedial_assignment_id` ke `lesson_activity_progress`.
3. Menambahkan kolom `attempt_type` (`regular` | `remedial`) dan `remedial_assignment_id` ke `lesson_attempts`.

Dengan pemisahan `progress_type`/`attempt_type` dan `remedial_assignment_id`, riwayat pengerjaan remedial terisolasi penuh dari progres reguler Pelajar.

### Berkas yang Dibuat atau Diubah

- `app/Enums/RemedialStatus.php` `[BARU]`
- `database/migrations/2026_01_01_000007_create_remedial_tables.php` `[BARU]`
- `app/Models/RemedialAssignment.php` `[BARU]`
- `app/Models/LessonActivityProgress.php` `[UBAH]`
- `app/Models/LessonAttempt.php` `[UBAH]`
- `app/Models/QuizAttempt.php` `[UBAH]`
- `app/Models/Profile.php` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Enums/RemedialStatus.php` `[BARU]` secara utuh:

```php
<?php

namespace App\Enums;

enum RemedialStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
}
```

**Penjelasan Kode — `app/Enums/RemedialStatus.php`**
- **Fungsi & Tujuan:** Mendefinisikan *backed string enum* untuk siklus status tugas remedial (`pending` -> `in_progress` -> `completed`) agar seluruh kode layanan, controller, dan tes tidak memakai string mentah.
- **Penjelasan Kode:** Nilai enum (`'pending'`, `'in_progress'`, `'completed'`) dipetakan persis ke definisi kolom `enum('status', ...)` di tabel `remedial_assignments`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; enum ini dipakai oleh Eloquent casting pada `RemedialAssignment::$casts` serta query builder `where('status', RemedialStatus::Completed)`.

2. Buat berkas migrasi *append-only* `database/migrations/2026_01_01_000007_create_remedial_tables.php` `[BARU]` secara utuh:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remedial_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('quiz_attempt_id')->constrained('quiz_attempts')->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->integer('error_count');
            $table->integer('priority_order');
            $table->integer('content_version');
            $table->enum('status', ['pending', 'in_progress', 'completed'])->default('pending');
            $table->timestamp('created_at');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::table('lesson_activity_progress', function (Blueprint $table) {
            $table->enum('progress_type', ['regular', 'remedial'])->default('regular')->after('activity_id');
            $table->foreignUuid('remedial_assignment_id')->nullable()->after('progress_type')->constrained('remedial_assignments')->cascadeOnDelete();
        });

        Schema::table('lesson_attempts', function (Blueprint $table) {
            $table->enum('attempt_type', ['regular', 'remedial'])->default('regular')->after('lesson_id');
            $table->foreignUuid('remedial_assignment_id')->nullable()->after('attempt_type')->constrained('remedial_assignments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lesson_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remedial_assignment_id');
            $table->dropColumn('attempt_type');
        });

        Schema::table('lesson_activity_progress', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remedial_assignment_id');
            $table->dropColumn('progress_type');
        });

        Schema::dropIfExists('remedial_assignments');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000007_create_remedial_tables.php`**
- **Fungsi & Tujuan:** Menambahkan struktur tabel `remedial_assignments` dan kolom pembeda mode pada tabel progres aktivitas serta percobaan pelajaran tanpa mengubah migrasi Increment 1.
- **Penjelasan Kode:**
  - `remedial_assignments` menyimpan target pelajaran remedial, jumlah kesalahan (`error_count`), urutan prioritas (`priority_order` `1..3`), *snapshot* `content_version`, status, dan stempel waktu.
  - `lesson_activity_progress` mendapat kolom `progress_type` (default `'regular'`) dan `remedial_assignment_id` nullable agar data lama otomatis berstatus `'regular'`.
  - `lesson_attempts` mendapat kolom `attempt_type` (default `'regular'`) dan `remedial_assignment_id` nullable.
  - Method `down()` menghapus *foreign key* dan kolom tambahan terlebih dahulu sebelum `dropIfExists('remedial_assignments')` agar urutan *rollback* aman terhadap constraint relasi.
- **Breakdown Query & Skema/Transaksi:**
  - `Schema::create('remedial_assignments', ...)`: Membuat tabel UUID dengan 3 *foreign key* `cascadeOnDelete()` ke `profiles(id)`, `quiz_attempts(id)`, dan `lessons(id)`.
  - `Schema::table('lesson_activity_progress', ...)` & `Schema::table('lesson_attempts', ...)`: Menjalankan `ALTER TABLE` untuk menambah kolom `enum` dan `foreignUuid(...)->nullable()->constrained('remedial_assignments')->cascadeOnDelete()`.

3. Buat model `app/Models/RemedialAssignment.php` `[BARU]` secara utuh:

```php
<?php

namespace App\Models;

use App\Enums\RemedialStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemedialAssignment extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'quiz_attempt_id',
        'lesson_id',
        'error_count',
        'priority_order',
        'content_version',
        'status',
        'created_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'error_count' => 'integer',
            'priority_order' => 'integer',
            'content_version' => 'integer',
            'status' => RemedialStatus::class,
            'created_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function quizAttempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
```

**Penjelasan Kode — `app/Models/RemedialAssignment.php`**
- **Fungsi & Tujuan:** Merepresentasikan satu tugas pelajaran remedial yang lahir dari percobaan kuis yang gagal, lengkap dengan konversi tipe data dan relasi Eloquent.
- **Penjelasan Kode:**
  - Menggunakan trait `HasUuids` untuk ID UUID dan menonaktifkan `$timestamps` otomatis karena tabel hanya memakai `created_at` dan `completed_at`.
  - `casts()` mengonversi `status` ke enum `RemedialStatus::class`, angka ke `integer`, dan stempel waktu ke `datetime`.
  - Menyediakan relasi `profile()`, `quizAttempt()`, dan `lesson()`.
- **Breakdown Query & Skema/Transaksi:** Memetakan tabel `remedial_assignments` dengan kunci asing `user_id` (`profiles`), `quiz_attempt_id` (`quiz_attempts`), dan `lesson_id` (`lessons`).

4. Buka `app/Models/LessonActivityProgress.php` `[UBAH]`, tambahkan kolom `'progress_type'` dan `'remedial_assignment_id'` pada `$fillable` serta relasi `remedialAssignment()`:

```php
    protected $fillable = [
        'user_id',
        'lesson_id',
        'activity_id',
        // + TAMBAHKAN field mode progres dan referensi remedial
        'progress_type',
        'remedial_assignment_id',
        'status',
        'completed_at',
    ];
```

**Penjelasan Kode — `app/Models/LessonActivityProgress.php` (`$fillable`)**
- **Fungsi & Tujuan:** Mengizinkan *mass assignment* untuk `progress_type` dan `remedial_assignment_id` saat `LearningService::completeActivity()` memanggil `updateOrCreate()`.
- **Penjelasan Kode:** Kedua kolom disisipkan tepat setelah `'activity_id'` mengikuti urutan kolom di migrasi.
- **Breakdown Query & Skema/Transaksi:** Kolom tambahan ini akan dipakai pada klausa `WHERE` dan `INSERT/UPDATE` milik `LessonActivityProgress::updateOrCreate(...)`.

5. Masih di `app/Models/LessonActivityProgress.php` `[UBAH]`, tambahkan relasi `remedialAssignment()` tepat setelah `activity()`:

```php
    public function activity(): BelongsTo
    {
        return $this->belongsTo(LessonActivity::class, 'activity_id');
    }

    // + TAMBAHKAN relasi belongsTo ke RemedialAssignment
    public function remedialAssignment(): BelongsTo
    {
        return $this->belongsTo(RemedialAssignment::class, 'remedial_assignment_id');
    }
}
```

**Penjelasan Kode — `app/Models/LessonActivityProgress.php` (`remedialAssignment`)**
- **Fungsi & Tujuan:** Menghubungkan baris progres aktivitas mode remedial ke induk `RemedialAssignment`.
- **Penjelasan Kode:** Mengembalikan relasi `belongsTo` dengan foreign key eksplisit `'remedial_assignment_id'`.
- **Breakdown Query & Skema/Transaksi:** Memetakan `lesson_activity_progress.remedial_assignment_id` ke `remedial_assignments.id`.

6. Buka `app/Models/LessonAttempt.php` `[UBAH]`, tambahkan `'attempt_type'` dan `'remedial_assignment_id'` pada `$fillable` serta relasi `remedialAssignment()`:

```php
    protected $fillable = [
        'user_id',
        'lesson_id',
        // + TAMBAHKAN field jenis percobaan dan referensi tugas remedial
        'attempt_type',
        'remedial_assignment_id',
        'attempt_number',
        'score',
        'status',
        'content_version',
        'started_at',
        'completed_at',
    ];
```

**Penjelasan Kode — `app/Models/LessonAttempt.php` (`$fillable`)**
- **Fungsi & Tujuan:** Mengizinkan `LearningService::startOrResumeAttempt()` mengisi `attempt_type` dan `remedial_assignment_id` saat membuat percobaan pelajaran baru.
- **Penjelasan Kode:** Disisipkan tepat setelah `'lesson_id'` sesuai urutan skema tabel `lesson_attempts`.
- **Breakdown Query & Skema/Transaksi:** Mendukung penyimpanan dan pemfilteran percobaan mode `'regular'` vs `'remedial'` pada tabel `lesson_attempts`.

7. Masih di `app/Models/LessonAttempt.php` `[UBAH]`, tambahkan relasi `remedialAssignment()` di antara `lesson()` dan `responses()`:

```php
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    // + TAMBAHKAN relasi belongsTo ke RemedialAssignment
    public function remedialAssignment(): BelongsTo
    {
        return $this->belongsTo(RemedialAssignment::class, 'remedial_assignment_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(LessonResponse::class, 'attempt_id');
    }
```

**Penjelasan Kode — `app/Models/LessonAttempt.php` (`remedialAssignment`)**
- **Fungsi & Tujuan:** Menghubungkan percobaan pelajaran mode remedial ke baris tugas `RemedialAssignment` yang memicunya.
- **Penjelasan Kode:** Mendefinisikan `belongsTo(RemedialAssignment::class, 'remedial_assignment_id')`.
- **Breakdown Query & Skema/Transaksi:** Memetakan *foreign key* `lesson_attempts.remedial_assignment_id` ke `remedial_assignments.id`.

8. Buka `app/Models/QuizAttempt.php` `[UBAH]`, tambahkan relasi `remedialAssignments()` tepat setelah `responses()`:

```php
    public function responses(): HasMany
    {
        return $this->hasMany(QuizResponse::class, 'attempt_id');
    }

    // + TAMBAHKAN relasi hasMany ke RemedialAssignment terurut prioritas
    public function remedialAssignments(): HasMany
    {
        return $this->hasMany(RemedialAssignment::class, 'quiz_attempt_id')->orderBy('priority_order');
    }
}
```

**Penjelasan Kode — `app/Models/QuizAttempt.php` (`remedialAssignments`)**
- **Fungsi & Tujuan:** Memudahkan pengambilan seluruh tugas remedial yang dihasilkan dari satu percobaan kuis yang gagal dalam urutan prioritas `1..3`.
- **Penjelasan Kode:** Menggunakan `hasMany(RemedialAssignment::class, 'quiz_attempt_id')` dengan `->orderBy('priority_order')` sebagai urutan baku.
- **Breakdown Query & Skema/Transaksi:** Menghasilkan query `SELECT * FROM remedial_assignments WHERE quiz_attempt_id = ? ORDER BY priority_order ASC`.

9. Buka `app/Models/Profile.php` `[UBAH]`, tambahkan relasi `remedialAssignments()` tepat setelah `quizAttempts()`:

```php
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'user_id');
    }

    // + TAMBAHKAN relasi hasMany ke RemedialAssignment milik pelajar
    public function remedialAssignments(): HasMany
    {
        return $this->hasMany(RemedialAssignment::class, 'user_id');
    }

    public function xpTransactions(): HasMany
```

**Penjelasan Kode — `app/Models/Profile.php` (`remedialAssignments`)**
- **Fungsi & Tujuan:** Melengkapi relasi Eloquent sisi pengguna pada model `Profile` terhadap daftar tugas remedial miliknya.
- **Penjelasan Kode:** Menggunakan `hasMany(RemedialAssignment::class, 'user_id')` karena `remedial_assignments.user_id` merujuk ke `profiles.id`.
- **Breakdown Query & Skema/Transaksi:** Memetakan relasi satu-ke-banyak `profiles.id -> remedial_assignments.user_id`.

### Checkpoint Verifikasi Task 6.1

Jalankan migrasi *append-only* dan periksa sintaks seluruh berkas PHP yang baru dibuat atau diubah:

```powershell
php artisan migrate
php -l app/Enums/RemedialStatus.php
php -l app/Models/RemedialAssignment.php
php -l app/Models/LessonActivityProgress.php
php -l app/Models/LessonAttempt.php
php -l app/Models/QuizAttempt.php
php -l app/Models/Profile.php
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.1**
- **Fungsi & Tujuan:** Menerapkan migrasi tabel serta kolom remedial ke database MySQL lokal tanpa menghapus data Increment 1, sekaligus memastikan tidak ada kesalahan sintaks PHP pada Enum dan 5 Model.
- **Penjelasan Kode:** `php artisan migrate` hanya mengeksekusi berkas `2026_01_01_000007_create_remedial_tables.php` yang belum tercatat di tabel `migrations`; keenam perintah `php -l` memverifikasi parser PHP.
- **Breakdown Query & Skema/Transaksi:** Menjalankan DDL `CREATE TABLE remedial_assignments` dan `ALTER TABLE` untuk `lesson_activity_progress` dan `lesson_attempts` serta mencatat batch baru pada tabel `migrations`.

---

## Task 6.2: `RecommendationService` (Rule-Based Maks. 3 Pelajaran) & Unit Test

### Tujuan dan Konsep

Ketika Pelajar gagal pada Kuis Bagian (`score < passing_score`), sistem tidak menyuruh Pelajar mengulang seluruh 5 pelajaran secara acak. `RecommendationService` menerapkan aturan adaptif berbasis aturan (*rule-based*):
1. Ambil seluruh jawaban salah (`is_correct = false`) dari `QuizAttempt`.
2. Kelompokkan berdasarkan `primary_lesson_id` tiap soal kuis (setiap soal kuis memetakan tepat satu pelajaran sumber).
3. Urutkan kelompok berdasarkan:
   - `error_count DESC` (pelajaran dengan kesalahan terbanyak menjadi prioritas utama), lalu
   - *tie-breaker* `order_number ASC` (jika jumlah kesalahan sama, pelajaran yang muncul lebih awal di bagian didahulukan).
4. Ambil maksimal **3 pelajaran** teratas (`->take(3)`) dan simpan sebagai `RemedialAssignment` berstatus awal `Pending`.

### Berkas yang Dibuat atau Diubah

- `app/Services/RecommendationService.php` `[BARU]`
- `tests/Unit/RecommendationServiceTest.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/RecommendationService.php` `[BARU]` secara utuh:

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
- **Fungsi & Tujuan:** Mengimplementasikan algoritma rekomendasi remedial adaptif berbasis aturan ketika Pelajar gagal pada Kuis Bagian, memilih maksimal 3 pelajaran sumber kesalahan terbanyak untuk dipelajari ulang.
- **Penjelasan Kode:**
  - `generateFromFailedQuiz(QuizAttempt $quizAttempt): Collection`:
    1. Mengambil seluruh `QuizResponse` salah (`is_correct = false`). Jika kosong, langsung mengembalikan `collect()`.
    2. Mengelompokkan jawaban salah berdasarkan `primary_lesson_id`, lalu memetakan `lesson_id`, `lesson_order` (fallback `999`), `content_version` (fallback `1`), dan `error_count` (`$items->count()`).
    3. Mengurutkan dengan operator *spaceship* (`<=>`) dua tingkat: pertama `error_count DESC` (`$b['error_count'] <=> $a['error_count']`), lalu `lesson_order ASC` (`$a['lesson_order'] <=> $b['lesson_order']`).
    4. Membatasi hasil ke maksimal 3 item lewat `->take(3)->values()`, kemudian menyimpannya dengan `priority_order` `1..3` dan status `RemedialStatus::Pending`.
- **Breakdown Query & Skema/Transaksi:**
  - `$quizAttempt->responses()->with('question.primaryLesson:id,order_number,content_version,title')->where('is_correct', false)->get()`: Melakukan *eager-loading* bersarang dengan proyeksi kolom eksplisit pada `primaryLesson` untuk mencegah N+1 query.
  - `DB::transaction(...)` membungkus loop `RemedialAssignment::create([...])`: Menjamin seluruh 1–3 tugas remedial tersimpan secara atomik ke tabel `remedial_assignments`.

2. Buat unit test `tests/Unit/RecommendationServiceTest.php` `[BARU]` secara utuh:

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
- **Fungsi & Tujuan:** Memverifikasi tiga kontrak domain algoritma remedial secara terisolasi: pengelompokan per `primary_lesson_id`, *tie-breaker* `order_number ASC`, dan pembatasan maksimal 3 pelajaran.
- **Penjelasan Kode:**
  - Menyusun distribusi kesalahan terkontrol `$errorDistribution = [1 => 1, 2 => 2, 4 => 2, 5 => 3]`:
    - Pelajaran 5 (`3` salah) wajib menempati urutan `#1` (`$recommendations[0]`).
    - Pelajaran 2 dan 4 sama-sama `2` salah; *tie-breaker* `order_number ASC` menempatkan Pelajaran 2 di `#2` dan Pelajaran 4 di `#3`.
    - Pelajaran 1 (`1` salah) dipangkas karena batas maksimal 3 (`toHaveCount(3)`).
- **Breakdown Query & Skema/Transaksi:**
  - Mengambil `Unit`, `Lesson` (`keyBy('order_number')`), dan `UnitQuiz` hasil `InitialCurriculumSeeder`, lalu menyisipkan `QuizAttempt` (`Failed`), 8 `QuizQuestion`, dan 8 `QuizResponse` (`is_correct => false`) ke SQLite `:memory:` agar `RecommendationService::generateFromFailedQuiz()` menjalankan query relasi dan transaksi `INSERT` ke `remedial_assignments` secara nyata.

### Checkpoint Verifikasi Task 6.2

Pastikan sintaks `RecommendationService.php` valid dan unit test lulus:

```powershell
php -l app/Services/RecommendationService.php
php artisan test --filter=RecommendationServiceTest
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.2**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks pada `RecommendationService` dan seluruh skenario algoritma remedial lulus sebelum diintegrasikan ke kuis.
- **Penjelasan Kode:** `php -l` memeriksa sintaks PHP dan `php artisan test --filter=RecommendationServiceTest` mengeksekusi Pest di database memori SQLite.
- **Breakdown Query & Skema/Transaksi:** Pengujian memakai trait `RefreshDatabase` sehingga seluruh migrasi (termasuk `2026_01_01_000007_create_remedial_tables.php`) otomatis dijalankan di SQLite `:memory:`.

---

## Task 6.3: Blokir Retake Kuis & Pemicu Rekomendasi saat Gagal Kuis

### Tujuan dan Konsep

Setelah `RecommendationService` teruji, kita menyambungkannya ke dua layanan kuis yang sudah hadir sejak Increment 1:
1. **`AccessControlService`:** Menambahkan `activeRemedialsForUnit()` untuk mengambil daftar remedial milik percobaan kuis selesai terbaru (bila berstatus `Failed`), lalu memperluas `canStartUnitQuiz()` agar mengembalikan `['allowed' => false, ...]` selama masih ada tugas remedial berstatus selain `Completed`.
2. **`QuizService`:** Menyuntikkan `RecommendationService` di constructor (bersama `AccessControlService`, `ScoringService`, dan `GamificationService` yang sudah ada dari Increment 1), lalu mengisi cabang `else` pada `submitAttempt()` saat `score < passing_score` untuk memanggil `generateFromFailedQuiz($attempt)` dan memetakan array `remedials` ke flash hasil kuis. *(Catatan: `QuizPlayer.jsx` dari Increment 1 sudah menyiapkan blok tampilan `quizResult.remedials`, sehingga daftar rekomendasi remedial akan langsung muncul di layar hasil kuis begitu array ini terisi.)*

### Berkas yang Dibuat atau Diubah

- `app/Services/AccessControlService.php` `[UBAH]`
- `app/Services/QuizService.php` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buka `app/Services/AccessControlService.php` `[UBAH]`, tambahkan impor Enum dan Model terkait kuis serta remedial pada blok `use`:

```php
namespace App\Services;

// + TAMBAHKAN import AttemptStatus dan RemedialStatus
use App\Enums\AttemptStatus;
use App\Enums\ContentStatus;
use App\Enums\RemedialStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Profile;
// + TAMBAHKAN import QuizAttempt dan RemedialAssignment
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\UnitUnlock;
```

**Penjelasan Kode — `app/Services/AccessControlService.php` (Impor Status & Model Remedial)**
- **Fungsi & Tujuan:** Mengimpor Enum `AttemptStatus` dan `RemedialStatus` serta model `QuizAttempt` dan `RemedialAssignment` agar `AccessControlService` dapat memeriksa riwayat hasil kuis terbaru dan status ketuntasan tugas remedial.
- **Penjelasan Kode:** Penambahan `use` disusun alfabetis bersama impor yang sudah ada sejak Increment 1.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; impor ini menyediakan referensi kelas bagi `activeRemedialsForUnit()` dan `canStartUnitQuiz()`.

2. Masih di `app/Services/AccessControlService.php` `[UBAH]`, tambahkan method `activeRemedialsForUnit()` tepat sebelum `canStartUnitQuiz()`, lalu tambahkan pemeriksaan remedial tertunda di bagian akhir `canStartUnitQuiz()`:

```php
        return $this->isLessonCompleted($profile, $previousLesson);
    }

    // + TAMBAHKAN method activeRemedialsForUnit()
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

        // + TAMBAHKAN pemblokiran kuis ulang selama ada remedial yang belum selesai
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
- **Fungsi & Tujuan:** Menjadi sumber kebenaran tunggal untuk mengambil remedial aktif milik suatu unit dan menegakkan aturan bahwa Kuis Bagian tidak boleh diulang sebelum seluruh tugas remedial terbaru selesai.
- **Penjelasan Kode:**
  - `activeRemedialsForUnit()`: Mengambil percobaan kuis selesai (`Passed` atau `Failed`) dengan `attempt_number` terbesar. Jika belum ada atau sudah `Passed`, mengembalikan `collect()`; jika `Failed`, mengembalikan daftar `RemedialAssignment` terkait terurut `priority_order`.
  - `canStartUnitQuiz()`: Setelah memastikan kuis terbit, bagian terbuka, dan 5 pelajaran sudah selesai, method mengecek apakah ada item di `$activeRemedials` yang statusnya belum `RemedialStatus::Completed`. Jika ada, akses ditolak (`allowed => false`) beserta pesan instruksi.
- **Breakdown Query & Skema/Transaksi:**
  - `QuizAttempt::where(...)->whereIn('status', [AttemptStatus::Passed, AttemptStatus::Failed])->orderByDesc('attempt_number')->first()`: Mengabaikan percobaan `InProgress` agar penentuan status blokir selalu mengacu pada hasil evaluasi kuis terakhir.
  - `RemedialAssignment::with('lesson:id,title,order_number,unit_id')->where('user_id', $profile->id)->where('quiz_attempt_id', $latestAttempt->id)->orderBy('priority_order')->get()`: Menggunakan proyeksi kolom eksplisit pada `lesson` untuk menghindari N+1 query di `LearningPathController`.

3. Buka `app/Services/QuizService.php` `[UBAH]`, tambahkan `RecommendationService` ke dalam constructor:

```php
class QuizService
{
    public function __construct(
        private AccessControlService $accessControlService,
        private ScoringService $scoringService,
        // + TAMBAHKAN injeksi RecommendationService
        private RecommendationService $recommendationService,
        private GamificationService $gamificationService,
    ) {
    }
```

**Penjelasan Kode — `app/Services/QuizService.php` (Constructor)**
- **Fungsi & Tujuan:** Menyuntikkan `RecommendationService` via dependency injection Laravel ke `QuizService` sambil mempertahankan ketiga kolaborator Increment 1 (`AccessControlService`, `ScoringService`, `GamificationService`).
- **Penjelasan Kode:** Properti `private RecommendationService $recommendationService` tersedia di seluruh method `QuizService`, khususnya saat kuis gagal di `submitAttempt()`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query DB; container IoC Laravel otomatis me-resolve instance `RecommendationService`.

4. Masih di `app/Services/QuizService.php` `[UBAH]`, tambahkan cabang `else` pada `if ($passed)` di dalam `submitAttempt()` untuk membentuk dan memetakan tugas remedial saat kuis gagal:

```php
                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Quiz,
                    $quiz->id,
                    GamificationService::XP_QUIZ
                );
                $newBadges = $this->gamificationService->checkAndAwardBadges($profile);
            // + TAMBAHKAN cabang gagal untuk memicu RecommendationService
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
```

**Penjelasan Kode — `app/Services/QuizService.php` (Cabang Gagal di `submitAttempt`)**
- **Fungsi & Tujuan:** Otomatis menghasilkan maksimal 3 `RemedialAssignment` ketika Pelajar memperoleh skor di bawah `passing_score` (`75`), lalu mengembalikan daftar terstrukturnya ke flash `quiz_result` untuk ditampilkan di `QuizPlayer.jsx`.
- **Penjelasan Kode:**
  - Cabang `if ($passed)` tetap membuka unit berikutnya dan memberi `+25 XP` beserta lencana baru.
  - Cabang `else` memanggil `$this->recommendationService->generateFromFailedQuiz($attempt)` lalu memetakan tiap tugas ke `id`, `lesson_id`, `lesson_title`, `lesson_order`, `error_count`, dan `priority_order`.
- **Breakdown Query & Skema/Transaksi:**
  - Seluruh cabang `else` berjalan di dalam `DB::transaction()` milik `submitAttempt()`, sehingga pembaruan status `QuizAttempt` menjadi `Failed`, penyimpanan `QuizResponse`, dan pembuatan baris `remedial_assignments` berlangsung atomik.
  - `$r->loadMissing('lesson:id,title,order_number')`: Memuat judul dan nomor urut pelajaran dengan proyeksi kolom minimal untuk kebutuhan tampilan.

### Checkpoint Verifikasi Task 6.3

Periksa sintaks kedua service yang diubah:

```powershell
php -l app/Services/AccessControlService.php
php -l app/Services/QuizService.php
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.3**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks PHP pada `AccessControlService` dan `QuizService` setelah penambahan logika blokir remedial dan pemicu rekomendasi.
- **Penjelasan Kode:** Kedua perintah `php -l` melakukan pemeriksaan parser statis sebelum controller dan alur pelajaran disambungkan.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query atau transaksi database; hanya validasi sintaks file PHP.

---

## Task 6.4: Mode Remedial di Alur Pelajaran & Jalur Belajar

### Tujuan dan Konsep

Sekarang kita menyambungkan mode remedial ke alur pengerjaan pelajaran dan beranda jalur belajar Pelajar:
1. **`LearningService`:** Memperluas `startOrResumeAttempt()` untuk menerima `$mode = 'regular'` dan `?RemedialAssignment $remedial = null` (serta mengubah status `Pending -> InProgress`), memisahkan `LessonActivityProgress` berdasarkan `progress_type` dan `remedial_assignment_id` di `completeActivity()`, `submitResponse()`, dan `finishAttempt()`, lalu pada kelulusan mode `remedial` (`score >= 75`) menandai `RemedialAssignment` sebagai `Completed` dan memberi `+5 XP` (`XpActivityType::Remedial`) **tanpa** menimpa `LearnerLessonProgress::best_score` milik mode reguler.
2. **`LessonController`:** Mendukung query string `?mode=remedial&assignment={id}` pada `show()`, memvalidasi kepemilikan `RemedialAssignment` milik `$profile->id` dan `$lesson->id`, serta memuat `LessonActivityProgress` sesuai `progress_type` dan `remedial_assignment_id`.
3. **`LearningPathController` & `LearningPath.jsx`:** Menghitung `$activeRemedials`, `$latestFailedQuizScore`, dan status kuis `'remedial_blocked'`, lalu merender pesan *Terkunci sementara hingga remedial selesai* di `QuizNode` serta kartu **Rekomendasi Remedial Bagian** beserta tombol `Mulai Remedial`.

### Berkas yang Dibuat atau Diubah

- `app/Services/LearningService.php` `[UBAH]`
- `app/Http/Controllers/Learner/LessonController.php` `[UBAH]`
- `app/Http/Controllers/Learner/LearningPathController.php` `[UBAH]`
- `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buka `app/Services/LearningService.php` `[UBAH]`, tambahkan impor `RemedialStatus` dan `RemedialAssignment`:

```php
use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
// + TAMBAHKAN import enum RemedialStatus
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
// + TAMBAHKAN import model RemedialAssignment
use App\Models\RemedialAssignment;
use Illuminate\Support\Facades\DB;
```

**Penjelasan Kode — `app/Services/LearningService.php` (Impor Status & Model Remedial)**
- **Fungsi & Tujuan:** Mengimpor `RemedialStatus` dan `RemedialAssignment` agar `LearningService` dapat mengelola status tugas remedial dari awal dibuka hingga lulus.
- **Penjelasan Kode:** Kedua `use` ditempatkan di blok impor tanpa mengubah impor `XpActivityType` maupun model lain dari Increment 1.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; impor dipakai oleh `startOrResumeAttempt()` dan `finishAttempt()`.

2. Masih di `app/Services/LearningService.php` `[UBAH]`, perluas `startOrResumeAttempt()` agar mendukung parameter `$mode` dan `$remedial`:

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

            // + TAMBAHKAN filter remedial_assignment_id dan transisi status Pending -> InProgress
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
                // ~ UBAH agar menyimpan ID tugas remedial ketika mode === 'remedial'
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
- **Fungsi & Tujuan:** Memisahkan percobaan belajar reguler dari percobaan remedial yang terikat pada satu `remedial_assignment_id`, serta mencatat perubahan status tugas remedial menjadi `in_progress`.
- **Penjelasan Kode:**
  - Memberi nilai default `$mode = 'regular'` dan `?RemedialAssignment $remedial = null` agar seluruh pemanggil mode reguler tetap bekerja tanpa perubahan.
  - Saat `$mode === 'remedial' && $remedial`, pencarian percobaan aktif menyertakan `remedial_assignment_id` dan langsung mengubah `RemedialStatus::Pending` menjadi `RemedialStatus::InProgress`.
  - Kolom `remedial_assignment_id` pada `LessonAttempt` baru hanya diisi saat `$mode === 'remedial'`.
- **Breakdown Query & Skema/Transaksi:**
  - Seluruh langkah (pencarian `LessonAttempt` berstatus `InProgress`, pembaruan `RemedialAssignment::status`, kalkulasi `max('attempt_number') + 1`, dan `LessonAttempt::create`) berjalan atomik di dalam `DB::transaction()`.

3. Masih di `app/Services/LearningService.php` `[UBAH]`, pastikan `completeActivity()` dan pemanggilannya di `submitResponse()` meneruskan `progress_type` serta `remedial_assignment_id` milik `$attempt`:

```php
    // ~ UBAH agar menerima $attempt (bila di Increment 1 belum menyertakan parameter $attempt)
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
                // ~ UBAH agar progress_type dan remedial_assignment_id mengikuti $attempt
                'progress_type' => $attempt->attempt_type,
                'remedial_assignment_id' => $attempt->remedial_assignment_id,
            ],
            [
                'status' => 'completed',
                'completed_at' => now(),
            ]
        );
    }
```

**Penjelasan Kode — `app/Services/LearningService.php` (`completeActivity`)**
- **Fungsi & Tujuan:** Mencatat penyelesaian aktivitas ke tabel `lesson_activity_progress` dalam ruang progres yang terpisah antara mode `regular` dan mode `remedial`.
- **Penjelasan Kode:** Menerima `$attempt` agar pasangan `progress_type => $attempt->attempt_type` dan `remedial_assignment_id => $attempt->remedial_assignment_id` otomatis selaras; pastikan pula pemanggilan di dalam `submitResponse()` meneruskan `$attempt` (`$this->completeActivity($attempt->profile, $attempt->lesson, $activity, $attempt);`).
- **Breakdown Query & Skema/Transaksi:**
  - `LessonActivityProgress::updateOrCreate([...], [...])`: Menyimpan baris progres unik per `(user_id, lesson_id, activity_id, progress_type, remedial_assignment_id)`.

4. Masih di `app/Services/LearningService.php` `[UBAH]`, perbarui query `$completedActivityIds` di dalam `finishAttempt()` agar menyaring aktivitas selesai sesuai tipe percobaan dan assignment remedial:

```php
            $completedActivityIds = LessonActivityProgress::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                // ~ UBAH agar menyaring progres aktivitas berdasarkan tipe percobaan & assignment remedial
                ->where('progress_type', $attempt->attempt_type)
                ->where('remedial_assignment_id', $attempt->remedial_assignment_id)
                ->where('status', 'completed')
                ->pluck('activity_id');
```

**Penjelasan Kode — `app/Services/LearningService.php` (Filter Aktivitas di `finishAttempt`)**
- **Fungsi & Tujuan:** Memastikan validasi materi wajib sebelum mengakhiri pelajaran hanya memeriksa aktivitas selesai pada mode dan tugas remedial yang sedang dikerjakan.
- **Penjelasan Kode:** Query menambahkan klausa `where('progress_type', $attempt->attempt_type)` dan `where('remedial_assignment_id', $attempt->remedial_assignment_id)` sehingga progres mode reguler tidak dianggap menyelesaikan sesi remedial.
- **Breakdown Query & Skema/Transaksi:**
  - `LessonActivityProgress::where(...)->pluck('activity_id')`: Mengambil daftar ID aktivitas selesai khusus untuk sesi berjalan di dalam `DB::transaction()` milik `finishAttempt()`.

5. Masih di `app/Services/LearningService.php` `[UBAH]`, pada `finishAttempt()`, tambahkan blok penyelesaian tugas remedial beserta pemberian `+5 XP` tepat setelah blok kelulusan mode `regular`:

```php
                $xpAwarded = $this->gamificationService->awardXpOnce(
                    $profile,
                    XpActivityType::Lesson,
                    $lesson->id,
                    GamificationService::XP_LESSON
                );
            }

            // + TAMBAHKAN penyelesaian tugas remedial & pemberian +5 XP remedial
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
```

**Penjelasan Kode — `app/Services/LearningService.php` (Penyelesaian Remedial & `+5 XP` di `finishAttempt`)**
- **Fungsi & Tujuan:** Menutup `RemedialAssignment` sebagai `completed` dan menganugerahkan `+5 XP` saat Pelajar lulus mode remedial (`score >= 75.0`), sekaligus menjaga agar `best_score` reguler di `learner_lesson_progress` tidak tertimpa.
- **Penjelasan Kode:**
  - Cabang `regular` dan cabang `remedial` dipisahkan tegas: cabang `remedial` tidak menyentuh tabel `learner_lesson_progress`, sehingga nilai sempurna `100.0` yang sebelumnya diraih di mode reguler tetap terjaga.
  - Menggunakan `XpActivityType::Remedial`, `$lesson->id` sebagai `reference_id`, dan konstanta `GamificationService::XP_REMEDIAL` (`5`). Unique constraint `(user_id, activity_type, reference_id)` pada `xp_transactions` menjamin `+5 XP` remedial tidak diberikan ganda untuk pelajaran yang sama.
  - Baris `$newBadges = $passed ? $this->gamificationService->checkAndAwardBadges($profile) : [];` otomatis mengevaluasi lencana termasuk lencana **`comeback_learner`** begitu ada `RemedialAssignment` berstatus `Completed`.
- **Breakdown Query & Skema/Transaksi:**
  - `RemedialAssignment::where('id', $attempt->remedial_assignment_id)->update(['status' => RemedialStatus::Completed, 'completed_at' => now()])` dan `awardXpOnce(...)`: Berjalan di dalam `DB::transaction()` milik `finishAttempt()`, sehingga status lulus, penutupan tugas remedial, pencatatan `xp_transactions`, dan pemberian `user_badges` selalu konsisten dan atomik.

6. Buka `app/Http/Controllers/Learner/LessonController.php` `[UBAH]`, tambahkan impor `RemedialAssignment`:

```php
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
// + TAMBAHKAN import model RemedialAssignment
use App\Models\RemedialAssignment;
use App\Services\AccessControlService;
use App\Services\LearningService;
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (Impor `RemedialAssignment`)**
- **Fungsi & Tujuan:** Mengimpor model `RemedialAssignment` agar `LessonController@show` dapat memverifikasi parameter URL mode remedial.
- **Penjelasan Kode:** Disisipkan secara alfabetis pada daftar impor `App\Models\*`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; impor dipakai oleh `LessonController@show`.

7. Masih di `app/Http/Controllers/Learner/LessonController.php` `[UBAH]`, perbarui bagian awal `show()` untuk membaca `?mode=remedial&assignment={id}`, memvalidasi kepemilikan `RemedialAssignment`, dan meneruskannya ke `startOrResumeAttempt()`:

```php
        if ($lesson->status !== ContentStatus::Published) {
            abort(404, 'Lesson ini belum diterbitkan.');
        }

        $profile = $request->user()->profile;
        // ~ UBAH deteksi mode dan validasi kepemilikan RemedialAssignment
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

        // ~ UBAH agar meneruskan $mode dan $remedial ke startOrResumeAttempt()
        $attempt = $this->learningService->startOrResumeAttempt($profile, $lesson, $mode, $remedial);

        $lesson->load([
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (Validasi Mode Remedial di `show`)**
- **Fungsi & Tujuan:** Membuka akses pelajaran dalam mode remedial berdasarkan `RemedialAssignment` yang sah milik Pelajar, sembari mempertahankan penjagaan akses mode reguler.
- **Penjelasan Kode:**
  - Nilai `$mode` dikunci hanya ke `'remedial'` atau `'regular'`.
  - Pada mode `remedial`, controller memeriksa bahwa `assignment` memang milik `$profile->id` dan cocok dengan `$lesson->id`, lalu meneruskan `$mode` dan `$remedial` ke `startOrResumeAttempt()`. Pastikan pula `completeActivity()` pada controller ini mengirim `$attempt` ke `$this->learningService->completeActivity($profile, $lesson, $activity, $attempt)`.
- **Breakdown Query & Skema/Transaksi:**
  - `RemedialAssignment::where('id', $assignmentId)->where('user_id', $profile->id)->where('lesson_id', $lesson->id)->firstOrFail()`: Mengembalikan HTTP `404` secara otomatis bila `assignment` tidak ada, milik pengguna lain, atau untuk pelajaran berbeda.

8. Masih di `show()` pada `app/Http/Controllers/Learner/LessonController.php` `[UBAH]`, perbarui query `$completedActivityIds` agar menyaring `LessonActivityProgress` berdasarkan `progress_type` dan `remedial_assignment_id`:

```php
        $completedActivityIds = LessonActivityProgress::where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            // ~ UBAH filter progres aktivitas mengikuti $mode dan $remedial?->id
            ->where('progress_type', $mode)
            ->where('remedial_assignment_id', $remedial?->id)
            ->where('status', 'completed')
            ->pluck('activity_id')
            ->values();
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (Progres Aktivitas per Mode)**
- **Fungsi & Tujuan:** Mengembalikan daftar aktivitas selesai khusus untuk sesi reguler atau tugas remedial yang sedang dibuka di `LessonPlayer.jsx`.
- **Penjelasan Kode:** Filter `progress_type = $mode` dan `remedial_assignment_id = $remedial?->id` mencegah progres mode reguler ikut terbaca di mode remedial.
- **Breakdown Query & Skema/Transaksi:**
  - `LessonActivityProgress::where(...)->where('progress_type', $mode)->where('remedial_assignment_id', $remedial?->id)->pluck('activity_id')`: Menjalankan `SELECT activity_id` terindeks per pengguna, pelajaran, mode, dan assignment.

9. Buka `app/Http/Controllers/Learner/LearningPathController.php` `[UBAH]`, tambahkan perhitungan `$activeRemedials`, `$latestFailedQuizScore`, status `'remedial_blocked'`, dan kirimkan dalam payload tiap unit di `index()`:

```php
            })->values();

            // + TAMBAHKAN pengambilan remedial aktif dan skor kuis gagal terakhir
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
                // + TAMBAHKAN status remedial_blocked saat masih ada remedial tertunda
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
                    // + TAMBAHKAN skor gagal terakhir ke payload quiz
                    'latest_failed_score' => $latestFailedQuizScore,
                ] : null,
                // + TAMBAHKAN daftar active_remedials ke payload unit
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

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (`index`)**
- **Fungsi & Tujuan:** Memperkaya halaman Jalur Belajar (`/learner`) dengan daftar tugas remedial aktif per bagian, skor kuis gagal terakhir, dan status simpul `'remedial_blocked'` ketika pengulangan kuis masih dikunci.
- **Penjelasan Kode:**
  - Memanggil `$this->accessControlService->activeRemedialsForUnit($profile, $unit)` untuk tiap bagian.
  - Jika ada remedial aktif, mengambil `score` dari `QuizAttempt` pemicunya sebagai `latest_failed_score`.
  - Ketika `$eligibility['allowed']` bernilai `false` dan masih ada item remedial berstatus selain `'completed'`, status simpul kuis ditetapkan ke `'remedial_blocked'`.
  - Memetakan `$activeRemedials` menjadi payload ringan berisi `id`, `lesson_id`, `lesson_title`, `lesson_order`, `error_count`, `priority_order`, dan `status`.
- **Breakdown Query & Skema/Transaksi:**
  - `$this->accessControlService->activeRemedialsForUnit($profile, $unit)`: Menjalankan query `QuizAttempt` terbaru + `RemedialAssignment::with('lesson:id,title,order_number,unit_id')`.
  - `QuizAttempt::find($activeRemedials->first()->quiz_attempt_id)?->score`: Query kondisional yang hanya dijalankan bila unit memiliki daftar remedial aktif.

10. Buka `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`, tambahkan ikon `AlertTriangle` pada impor `lucide-react`:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
// ~ UBAH tambahkan ikon AlertTriangle untuk kartu Rekomendasi Remedial
import { Play, Check, Lock, Clock, Trophy, Star, Sparkles, AlertTriangle, BookMarked } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Impor `AlertTriangle`)**
- **Fungsi & Tujuan:** Mengimpor ikon peringatan `AlertTriangle` dari `lucide-react` untuk mendampingi judul kartu Rekomendasi Remedial agar status peringatan tidak hanya mengandalkan warna.
- **Penjelasan Kode:** Menambahkan `AlertTriangle` ke daftar impor `lucide-react` yang sudah ada.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query SQL maupun transaksi DB di komponen frontend React.

11. Masih di `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`, tambahkan keterangan eksplisit saat `status === 'remedial_blocked'` di dalam `QuizNode`:

```jsx
            {status === 'unpublished' && (
                <span className="mt-1 text-xs text-ink-soft">Segera hadir (dalam validasi)</span>
            )}
            {/* + TAMBAHKAN pesan kunci sementara saat menunggu remedial */}
            {status === 'remedial_blocked' && (
                <span className="mt-1 text-xs font-semibold text-brand">
                    Terkunci sementara hingga remedial selesai
                </span>
            )}
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (`QuizNode` Status `remedial_blocked`)**
- **Fungsi & Tujuan:** Memberi umpan balik tekstual yang jelas di bawah simpul Kuis Bagian ketika akses ulang kuis sedang diblokir oleh tugas remedial yang belum tuntas.
- **Penjelasan Kode:** Menampilkan teks `Terkunci sementara hingga remedial selesai` dengan warna `text-brand` apabila `quiz.status === 'remedial_blocked'`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query DB; membaca properti `unit.quiz.status` yang dihitung server di `LearningPathController`.

12. Masih di `resources/js/Pages/Learner/LearningPath.jsx` `[UBAH]`, tambahkan kartu **Rekomendasi Remedial Bagian** beserta tombol `Mulai Remedial` tepat di bawah `<QuizNode unit={unit} />`:

```jsx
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
```

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (Kartu Rekomendasi Remedial)**
- **Fungsi & Tujuan:** Menampilkan daftar prioritas pelajaran remedial tepat di halaman utama Pelajar lengkap dengan jumlah kesalahan, skor kuis terakhir, indikator tugas selesai, dan tombol aksi langsung ke mode remedial.
- **Penjelasan Kode:**
  - Blok hanya dirender saat `unit.active_remedials?.length > 0`.
  - Setiap item menampilkan `Prioritas #1..#3`, jumlah kesalahan kuis, judul pelajaran, serta membedakan status `completed` (badge hijau berikon `Check` dengan teks `Selesai`) dari status tertunda (`TactileButton` varian `accent` bertarget sentuh `min-h-11` menuju `/learner/lessons/${r.lesson_id}?mode=remedial&assignment=${r.id}`).
- **Breakdown Query & Skema/Transaksi:** Tidak ada query DB di browser; komponen merender array `unit.active_remedials` dan `unit.quiz.latest_failed_score` yang dikirim Inertia dari `LearningPathController`.

### Checkpoint Verifikasi Task 6.4

Periksa sintaks PHP seluruh berkas yang diubah serta kompilasi ulang aset Vite:

```powershell
php -l app/Services/LearningService.php
php -l app/Http/Controllers/Learner/LessonController.php
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi Task 6.4**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks pada `LearningService`, `LessonController`, dan `LearningPathController`, serta memastikan JSX `LearningPath.jsx` terkompilasi tanpa error impor atau sintaks.
- **Penjelasan Kode:** Tiga perintah `php -l` memeriksa parser PHP, sedangkan `npm run build` membangun bundel produksi aset React dan CSS Tailwind v4.
- **Breakdown Query & Skema/Transaksi:** Tidak ada eksekusi query database; verifikasi statis kode PHP dan bundling aset statis.

---

## Task 6.5: Melengkapi `QuizAndRemedialTest` & Uji End-to-End Remedial

### Tujuan dan Konsep

Pada Increment 1, `tests/Feature/QuizAndRemedialTest.php` baru memverifikasi gerbang 5 pelajaran dan kelulusan kuis yang membuka Bagian 2 beserta `+25 XP`. Sekarang kita melengkapi feature test tersebut agar membuktikan siklus penuh **Increment 2** secara *end-to-end*:
1. Sebelum 5 pelajaran selesai, akses `GET /learner/quizzes/{unit1}` ditolak (`422`).
2. Setelah 5 pelajaran selesai, Pelajar gagal kuis (`< 75`) -> `status === 'failed'` dan terbentuk tepat `3` `RemedialAssignment`.
3. Akses ulang ke Kuis Bagian diblokir (`422`) selama ada remedial yang belum selesai.
4. Pelajar menyelesaikan ketiga remedial via `?mode=remedial&assignment={id}` -> tiap remedial memberi `+5 XP`, status tugas menjadi `RemedialStatus::Completed`, dan `best_score` reguler tetap `100.0`.
5. Setelah seluruh remedial tuntas, kuis ulang kembali diizinkan (`200 OK`), mengirim jawaban benar menghasilkan `status === 'passed'` dan `xp_awarded === 25`, `UnitUnlock` untuk Bagian 2 tercipta, dan total XP pengguna tepat **`40`** (`3 * 5` remedial + `25` kuis).

### Berkas yang Dibuat atau Diubah

- `tests/Feature/QuizAndRemedialTest.php` `[UBAH]`

### Langkah dan Kode Lengkap

1. Buka `tests/Feature/QuizAndRemedialTest.php` `[UBAH]`, tambahkan impor `RemedialStatus`, `LessonAttempt`, dan `RemedialAssignment` di bagian atas berkas:

```php
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
// + TAMBAHKAN import RemedialStatus
use App\Enums\RemedialStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
// + TAMBAHKAN import LessonAttempt dan RemedialAssignment
use App\Models\LessonAttempt;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (Impor Mode Remedial)**
- **Fungsi & Tujuan:** Mengimpor `RemedialStatus`, `LessonAttempt`, dan `RemedialAssignment` untuk menguji siklus pembuatan, pengerjaan, dan penutupan tugas remedial di feature test.
- **Penjelasan Kode:** Ditambahkan secara alfabetis ke blok `use` di bagian atas berkas uji.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query langsung; impor menyediakan simbol model dan enum bagi skenario pengujian Pest.

2. Masih di `tests/Feature/QuizAndRemedialTest.php` `[UBAH]`, perbarui judul test dan lengkapi skenario gagal kuis -> 3 remedial -> blokir retake `422` -> selesaikan 3 remedial (`+5 XP`, `best_score` tetap `100.0`) -> retake lulus (`+25 XP`, Bagian 2 terbuka, total `40 XP`):

```php
// ~ UBAH nama test untuk mencerminkan siklus penuh kuis & remedial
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

    // ~ UBAH: tambahkan 1 aktivitas latihan & 1 soal pada tiap pelajaran untuk diuji di mode remedial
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

    // + TAMBAHKAN fase gagal kuis, pembuatan 3 remedial, blokir retake, dan penyelesaian 3 remedial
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
    ])->assertSessionHas('quiz_result', fn ($res) => $res['status'] === 'passed' && $res['xp_awarded'] === 25);

    expect(UnitUnlock::where('user_id', $user->id)->where('unit_id', $unit2->id)->exists())->toBeTrue();
    // ~ UBAH asersi total XP menjadi 40 (3*5 remedial + 25 kuis)
    expect(XpTransaction::where('user_id', $user->id)->sum('xp_amount'))->toBe(40); // 3*5 remedial + 25 quiz
});
```

**Penjelasan Kode — `tests/Feature/QuizAndRemedialTest.php` (Skenario End-to-End Kuis & Remedial)**
- **Fungsi & Tujuan:** Menguji seluruh irisan vertikal Increment 2 lewat simulasi HTTP nyata: dari kegagalan kuis yang membentuk maksimal 3 remedial, pemblokiran kuis ulang, pengerjaan 3 remedial yang memberi `+5 XP` per pelajaran tanpa menimpa skor reguler, hingga kelulusan retake kuis (`+25 XP`) yang membuka Bagian 2.
- **Penjelasan Kode:**
  - Setiap pelajaran Bagian 1 dibekali 1 aktivitas latihan dan 1 soal pilihan ganda berkunci `'A'` agar dapat diselesaikan ulang dalam mode remedial.
  - Pengiriman 15 jawaban `'B'` membuat `attempt1` gagal (`status === 'failed'`) dan menghasilkan `3` `RemedialAssignment`.
  - Pemanggilan `GET /learner/quizzes/{$unit1->id}` berikutnya mengembalikan `422` karena `AccessControlService::canStartUnitQuiz()` mendeteksi remedial belum tuntas.
  - Loop penyelesaian 3 remedial memastikan tiap remedial berstatus `passed`, memberi `xp_awarded === 5`, mengubah `RemedialAssignment::$status` menjadi `RemedialStatus::Completed`, dan menjaga `best_score` reguler tetap `100.0`.
  - Retake kuis (`attempt2`) dengan 15 jawaban `'A'` lulus dengan `xp_awarded === 25`, menciptakan `UnitUnlock` untuk Bagian 2, dan menghasilkan total `40` XP (`3 * 5 + 25`).
- **Breakdown Query & Skema/Transaksi:**
  - `QuizAttempt::firstOrFail()`, `RemedialAssignment::where('user_id', $user->id)->get()`, `LessonAttempt::where('remedial_assignment_id', $remedial->id)->firstOrFail()`, `LearnerLessonProgress::where(...)`, `UnitUnlock::where(...)`, dan `XpTransaction::where(...)->sum('xp_amount')`: Memverifikasi langsung efek samping seluruh transaksi database dari `QuizService`, `RecommendationService`, `LearningService`, dan `GamificationService`.

---

### Checkpoint Verifikasi Akhir Increment 2

#### 1. Verifikasi Migrasi, Pengujian Otomatis, dan Build Frontend

Jalankan seluruh perintah berikut di PowerShell:

```powershell
php artisan migrate
php artisan test --filter=RecommendationServiceTest
php artisan test --filter=QuizAndRemedialTest
npm run build
```

**Penjelasan Kode — Verifikasi Otomatis Increment 2**
- **Fungsi & Tujuan:** Membuktikan migrasi *append-only* sudah terpasang, algoritma rekomendasi lulus unit test, siklus penuh kuis-remedial-retake lulus feature test, dan aset React produksi terkompilasi bersih.
- **Penjelasan Kode:** `php artisan test --filter=RecommendationServiceTest` dan `php artisan test --filter=QuizAndRemedialTest` menjalankan pengujian Pest di SQLite `:memory:`, sedangkan `npm run build` membundel `LearningPath.jsx` dan halaman lainnya.
- **Breakdown Query & Skema/Transaksi:** Menjalankan skema penuh termasuk `2026_01_01_000007_create_remedial_tables.php` pada SQLite `:memory:` selama test berlangsung.

#### 2. Uji Interaktif di Browser (`php artisan serve`)

Setelah seluruh tes otomatis lulus, jalankan server lokal untuk menguji pengalaman Pelajar secara langsung di browser:

```powershell
php artisan serve
```

**Penjelasan Kode — Menjalankan Server Uji Lokal**
- **Fungsi & Tujuan:** Membuka aplikasi web PASANKU pada `http://127.0.0.1:8000` untuk menguji alur remedial secara visual.
- **Penjelasan Kode:** `php artisan serve` menyalakan server HTTP bawaan Laravel untuk menerima permintaan browser lokal.
- **Breakdown Query & Skema/Transaksi:** Terhubung langsung ke database MySQL lokal sesuai konfigurasi `.env`.

Ikuti skenario uji browser berikut:
1. **Login sebagai Pelajar** dan pastikan seluruh 5 pelajaran pada Bagian 1 sudah selesai (atau selesaikan Pelajaran 1.1–1.5 dari `SectionOneContentSeeder`).
2. **Sengaja Gagal Kuis Bagian 1:** Buka simpul **KUIS BAGIAN 1**, jawab sebagian besar dari 20 soal secara salah agar nilai akhir di bawah `75`, lalu klik **Kirim Jawaban Kuis Bagian**.
3. **Verifikasi Layar Hasil Kuis:** Pastikan badge `Belum Lulus Kuis Bagian` tampil dan kartu **Rekomendasi Remedial Wajib (Maks. 3 Pelajaran)** muncul dengan prioritas `#1..#3` beserta jumlah kesalahan masing-masing.
4. **Verifikasi Blokir Retake di Jalur Belajar & URL Langsung:** Klik **Kembali ke Jalur Belajar** (`/learner`). Pastikan:
   - Simpul **Evaluasi Bagian 1** menampilkan teks **Terkunci sementara hingga remedial selesai** dan tidak dapat diklik.
   - Kartu **Rekomendasi Remedial Bagian 1** tampil di bawah jalur dengan **Skor Kuis Terakhir** dan tombol **Mulai Remedial**.
   - Jika Anda mencoba membuka URL `/learner/quizzes/{unit_id}` langsung di address bar, server menolak dengan status `422` dan pesan instruksi remedial.
5. **Selesaikan Seluruh Pelajaran Remedial:** Klik **Mulai Remedial** pada setiap item (perhatikan URL `?mode=remedial&assignment={id}`), tandai materi selesai, jawab soal latihan hingga lulus (`>= 75`), dan amati badge **`+5 XP`** serta lencana **`Pejuang Bangkit`** (`comeback_learner`) pada hasil remedial pertama.
6. **Ulangi Kuis Hingga Lulus:** Kembali ke `/learner`, pastikan item remedial berubah menjadi badge hijau **Selesai**, simpul **KUIS BAGIAN 1** kembali aktif, lalu kerjakan kuis dengan benar (`>= 75`) untuk melihat `+25 XP` dan **Bagian 2 kini terbuka!**.

---

[Sebelumnya: Modul 05](./05-inc1e-gamifikasi-profil-dan-kamus-digital.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 07](./07-inc3a-panel-admin-kurikulum-dan-lesson-builder.md)
