[Sebelumnya: Modul 01](./01-inisialisasi-dan-design-system.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 03](./03-autentikasi-middleware-dan-rbac.md)

# Modul 02: Database, Enum, Model, dan Seeder

Modul ini membangun fondasi data Pasanku secara lengkap: delapan PHP Backed String Enums, seluruh skema migrasi berbasis UUID (pengguna, profil, kurikulum, kamus, soal, kunci jawaban terpisah, kuis, review konten, progres belajar, remedial, dan gamifikasi), 26 model Eloquent beserta relasi dan casting-nya, serta factory, seeder awal, dan smoke test database.

---

## Task 2.1: Membuat 8 PHP Backed String Enums

### Tujuan dan Konsep

Di Pasanku, status konten, peran pengguna, tipe soal, status pengerjaan, dan jenis transaksi XP tidak boleh ditulis sebagai string mentah yang tersebar di banyak file. Penggunaan PHP 8.1+ Backed String Enums memastikan nilai tetap konsisten di level bahasa PHP, mudah di-cast oleh Eloquent, dan aman dari kesalahan ketik (*typo*).

Delapan Enum yang dibuat meliputi:
1. `UserRole`: peran pengguna (`admin`, `validator`, `learner`).
2. `ContentStatus`: alur status konten (`draft`, `pending_review`, `changes_requested`, `approved`, `published`).
3. `ReviewStatus`: keputusan review dari validator (`pending`, `approved`, `changes_requested`).
4. `ActivityType`: jenis aktivitas di dalam lesson (`material`, `exercise`).
5. `QuestionType`: empat jenis soal terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`).
6. `AttemptStatus`: status pengerjaan lesson atau quiz (`in_progress`, `passed`, `failed`).
7. `RemedialStatus`: siklus tugas remedial (`pending`, `in_progress`, `completed`).
8. `XpActivityType`: sumber perolehan XP unik (`lesson`, `remedial`, `quiz`).

### Berkas yang Dibuat atau Diubah

- `app/Enums/ActivityType.php`
- `app/Enums/AttemptStatus.php`
- `app/Enums/ContentStatus.php`
- `app/Enums/QuestionType.php`
- `app/Enums/RemedialStatus.php`
- `app/Enums/ReviewStatus.php`
- `app/Enums/UserRole.php`
- `app/Enums/XpActivityType.php`

### Langkah dan Kode Lengkap

Buat direktori `app/Enums/` jika belum ada, lalu buat delapan file Enum berikut secara utuh.

#### 1. `app/Enums/ActivityType.php`

```php
<?php

namespace App\Enums;

enum ActivityType: string
{
    case Material = 'material';
    case Exercise = 'exercise';
}
```

#### 2. `app/Enums/AttemptStatus.php`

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

#### 3. `app/Enums/ContentStatus.php`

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

#### 4. `app/Enums/QuestionType.php`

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

#### 5. `app/Enums/RemedialStatus.php`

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

#### 6. `app/Enums/ReviewStatus.php`

```php
<?php

namespace App\Enums;

enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';
}
```

#### 7. `app/Enums/UserRole.php`

```php
<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Validator = 'validator';
    case Learner = 'learner';
}
```

#### 8. `app/Enums/XpActivityType.php`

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

### Bedah Kode Penting

- **Backed String Enum (`enum Nama: string`)**: setiap `case` memiliki nilai string yang sama persis dengan nilai kolom di database (`enum` atau `string` di MySQL) dan payload API. Dengan begitu, saat Laravel melakukan casting pada model Eloquent (`'role' => UserRole::class`), pembacaan dari database otomatis menjadi instance Enum, dan penyimpanan ke database otomatis mengekstrak `.value`-nya.
- **Pemisahan `ContentStatus` dan `ReviewStatus`**: `ContentStatus` menyimpan status terkini dari unit, lesson, atau kuis (termasuk `Draft` dan `Published`), sedangkan `ReviewStatus` khusus mencatat keputusan pada tabel `content_reviews` (`pending`, `approved`, `changes_requested`).
- **Empat Jenis Soal di `QuestionType`**: Pasanku hanya mengizinkan empat format soal terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`), sehingga seluruh validasi request, renderer frontend, dan logika penilaian di `ScoringService` mengacu pada keempat case ini.

### Checkpoint Verifikasi

Pastikan kedelapan file dapat di-autoload oleh Composer tanpa error sintaks PHP:

```bash
php -r "require 'vendor/autoload.php'; var_dump(\App\Enums\UserRole::cases(), \App\Enums\QuestionType::cases());"
```

Jika seluruh case tercetak tanpa error, lanjutkan ke Task 2.2.

---

## Task 2.2: Migrasi dan Model Fondasi Pengguna dan Profil (UUID)

### Tujuan dan Konsep

Seluruh tabel utama di Pasanku menggunakan UUID sebagai primary key, bukan auto-increment integer. Pemisahan antara `users` (kredensial autentikasi: `username`, `email`, `password`) dan `profiles` (identitas domain: `full_name`, `role`, `is_active`) menggunakan relasi 1:1 berbasis primary key yang sama (`profiles.id` merujuk langsung ke `users.id`). Sementara itu, migrasi bawaan Laravel `0001_01_01_000001_create_cache_table.php` dan `0001_01_01_000002_create_jobs_table.php` tetap memakai bawaan Laravel tanpa modifikasi.

Selain `email`, kolom `username` ditambahkan melalui migrasi `2026_01_02_000001_add_username_to_users_table.php` agar pengguna dapat masuk menggunakan username unik maupun email (kolom `email` dijadikan nullable).

### Berkas yang Dibuat atau Diubah

- `database/migrations/0001_01_01_000000_create_users_table.php`
- `database/migrations/2026_01_02_000001_add_username_to_users_table.php`
- `database/migrations/2026_01_01_000001_create_profiles_table.php`
- `app/Models/User.php`
- `app/Models/Profile.php`
- `database/factories/UserFactory.php`
- Catatan: `database/migrations/0001_01_01_000001_create_cache_table.php` dan `database/migrations/0001_01_01_000002_create_jobs_table.php` tetap menggunakan berkas bawaan Laravel.

### Langkah dan Kode Lengkap

#### 1. `database/migrations/0001_01_01_000000_create_users_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
```

#### 2. `database/migrations/2026_01_02_000001_add_username_to_users_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('id');
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
            $table->string('email')->nullable(false)->change();
        });
    }
};
```

#### 3. `database/migrations/2026_01_01_000001_create_profiles_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreign('id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->enum('role', ['admin', 'validator', 'learner'])->default('learner');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
```

#### 4. `app/Models/User.php`

```php
<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    protected $fillable = [
        'username',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'id', 'id');
    }
}
```

#### 5. `app/Models/Profile.php`

```php
<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profile extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'full_name',
        'role',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id', 'id');
    }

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

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'user_id');
    }

    public function remedialAssignments(): HasMany
    {
        return $this->hasMany(RemedialAssignment::class, 'user_id');
    }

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

#### 6. `database/factories/UserFactory.php`

```php
<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
```

### Bedah Kode Penting

- **Relasi Shared Primary Key (`users.id` dan `profiles.id`)**: pada tabel `profiles`, kolom `id` sekaligus menjadi primary key dan foreign key ke `users.id` dengan `cascadeOnDelete()`. Karena itu, model `Profile` memasukkan `'id'` ke dalam `$fillable`, menonaktifkan `$incrementing`, dan menyetel `$keyType = 'string'`. Saat membuat user baru, ID dari `User` langsung diisikan sebagai `id` milik `Profile`.
- **Sessions dengan `foreignUuid('user_id')`**: karena primary key `users` berupa UUID, tabel `sessions` bawaan Laravel diubah dari `foreignId` menjadi `foreignUuid('user_id')->nullable()->index()` agar driver session database tidak gagal saat menyimpan ID pengguna.
- **Casting `UserRole` pada `Profile`**: kolom `role` di-cast langsung ke `UserRole::class`, sedangkan `is_active` di-cast menjadi boolean untuk dipakai oleh middleware otorisasi (`EnsureUserHasRole`).

### Checkpoint Verifikasi

Periksa status file migrasi dan sintaks model `User` serta `Profile`:

```bash
php -l app/Models/User.php && php -l app/Models/Profile.php && php -l database/factories/UserFactory.php
```

Semua file harus melaporkan `No syntax errors detected`.

---

## Task 2.3: Migrasi dan 7 Model Kurikulum serta Kamus

### Tujuan dan Konsep

Struktur kurikulum Pasanku disusun secara hierarkis: `units` berisi beberapa `lessons`, setiap lesson berisi `lesson_activities` yang bertipe `material` atau `exercise`. Untuk aktivitas bertipe `material`, rinciannya disimpan pada relasi 1:1 `lesson_materials` yang terhubung ke daftar kosakata (`vocabularies` melalui pivot `material_vocabularies`) dan contoh kalimat (`material_examples`).

Selain menopang materi lesson, tabel `vocabularies` juga melayani kamus mandiri melalui `scopeDictionary()` (entri dengan `first_lesson_id` bernilai `null`).

### Berkas yang Dibuat atau Diubah

- `database/migrations/2026_01_01_000002_create_curriculum_tables.php`
- `app/Models/Unit.php`
- `app/Models/Lesson.php`
- `app/Models/LessonActivity.php`
- `app/Models/LessonMaterial.php`
- `app/Models/Vocabulary.php`
- `app/Models/MaterialVocabulary.php`
- `app/Models/MaterialExample.php`

### Langkah dan Kode Lengkap

#### 1. `database/migrations/2026_01_01_000002_create_curriculum_tables.php`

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

#### 2. `app/Models/Unit.php`

```php
<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    public function quiz(): HasOne
    {
        return $this->hasOne(UnitQuiz::class, 'unit_id');
    }

    public function vocabularies(): HasMany
    {
        return $this->hasMany(Vocabulary::class);
    }
}
```

#### 3. `app/Models/Lesson.php`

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

    public function quizQuestions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class, 'primary_lesson_id');
    }

    public function contentReviews(): HasMany
    {
        return $this->hasMany(ContentReview::class, 'lesson_id');
    }
}
```

#### 4. `app/Models/LessonActivity.php`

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

#### 5. `app/Models/LessonMaterial.php`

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

#### 6. `app/Models/Vocabulary.php`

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

#### 7. `app/Models/MaterialVocabulary.php`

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

#### 8. `app/Models/MaterialExample.php`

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

### Bedah Kode Penting

- **Constraint Urutan Unik**: `units.order_number` bersifat unik secara global, sedangkan `lessons` memakai composite unique `['unit_id', 'order_number']`. Relasi `Unit::lessons()` dan `Lesson::activities()` langsung menambahkan `->orderBy('order_number')` agar urutan penyajian materi selalu konsisten.
- **Versi Konten (`content_version`)**: kolom `content_version` di `lessons` menjadi fondasi alur penerbitan konten. Saat lesson yang sudah `published` disunting ulang oleh admin, nilainya naik dan statusnya kembali ke `draft` agar melewati validasi ulang.
- **Kamus Mandiri dan Materi Terhubung**: `vocabularies` mempunyai foreign key nullable ke `units` dan `lessons` (`nullOnDelete()`), sehingga entri kamus tetap bertahan meski unit atau lesson dihapus. Untuk entri kamus mandiri yang tidak terikat lesson tertentu, `Vocabulary::scopeDictionary()` menyaring `whereNull('first_lesson_id')`.
- **Pivot Tanpa Timestamp**: `MaterialVocabulary` dan `MaterialExample` menonaktifkan `$timestamps = false` sesuai skema migrasi yang memang tidak membuat kolom `created_at` dan `updated_at`.

### Checkpoint Verifikasi

Pastikan tidak ada error sintaks pada seluruh model kurikulum:

```bash
php -l app/Models/Unit.php && php -l app/Models/Lesson.php && php -l app/Models/LessonActivity.php && php -l app/Models/LessonMaterial.php && php -l app/Models/Vocabulary.php && php -l app/Models/MaterialVocabulary.php && php -l app/Models/MaterialExample.php
```

---

## Task 2.4: Migrasi dan 6 Model Soal, Kunci Jawaban Terpisah, Kuis, dan Review

### Tujuan dan Konsep

Migrasi ketiga membentuk infrastruktur evaluasi dan alur kurasi konten:
- Soal latihan lesson (`lesson_questions`) dan kunci jawabannya (`lesson_question_answer_keys`).
- Kuis penutup unit (`unit_quizzes`), bank soal kuis (`quiz_questions`) yang setiap butirnya wajib menunjuk tepat satu `primary_lesson_id` untuk kebutuhan rekomendasi remedial, dan kunci jawabannya (`quiz_question_answer_keys`).
- Riwayat peninjauan konten (`content_reviews`) untuk melacak pengajuan oleh admin dan keputusan validasi oleh validator.

Kunci jawaban sengaja tidak disimpan di kolom pada tabel `lesson_questions` atau `quiz_questions`, melainkan dipisah ke tabel `*_answer_keys` tersendiri sebagai lapisan keamanan arsitektural.

### Berkas yang Dibuat atau Diubah

- `database/migrations/2026_01_01_000003_create_questions_and_quizzes_tables.php`
- `app/Models/LessonQuestion.php`
- `app/Models/LessonQuestionAnswerKey.php`
- `app/Models/UnitQuiz.php`
- `app/Models/QuizQuestion.php`
- `app/Models/QuizQuestionAnswerKey.php`
- `app/Models/ContentReview.php`

### Langkah dan Kode Lengkap

#### 1. `database/migrations/2026_01_01_000003_create_questions_and_quizzes_tables.php`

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

        Schema::create('content_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lesson_id')->nullable()->constrained('lessons')->cascadeOnDelete();
            $table->foreignUuid('quiz_id')->nullable()->constrained('unit_quizzes')->cascadeOnDelete();
            $table->integer('content_version');
            $table->enum('status', ['pending', 'approved', 'changes_requested'])->default('pending');
            $table->foreignUuid('submitted_by')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('profiles')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reviews');
        Schema::dropIfExists('quiz_question_answer_keys');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('unit_quizzes');
        Schema::dropIfExists('lesson_question_answer_keys');
        Schema::dropIfExists('lesson_questions');
    }
};
```

#### 2. `app/Models/LessonQuestion.php`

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

#### 3. `app/Models/LessonQuestionAnswerKey.php`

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

#### 4. `app/Models/UnitQuiz.php`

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

    public function contentReviews(): HasMany
    {
        return $this->hasMany(ContentReview::class, 'quiz_id');
    }
}
```

#### 5. `app/Models/QuizQuestion.php`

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

#### 6. `app/Models/QuizQuestionAnswerKey.php`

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

#### 7. `app/Models/ContentReview.php`

```php
<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentReview extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'lesson_id',
        'quiz_id',
        'content_version',
        'status',
        'submitted_by',
        'reviewed_by',
        'review_note',
        'submitted_at',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'content_version' => 'integer',
            'status' => ReviewStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(UnitQuiz::class, 'quiz_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'reviewed_by');
    }
}
```

### Bedah Kode Penting

- **Alasan Keamanan Pemisahan Tabel `*_answer_keys`**: Inertia.js mengirimkan seluruh props dari controller langsung ke atribut `data-page` pada DOM HTML serta payload respons JSON di jaringan browser. Jika kunci jawaban berada di dalam tabel `lesson_questions` atau `quiz_questions`, satu kelalaian saja (misalnya memakai `->get()` tanpa `select()` atau lupa menyembunyikan kolom via `$hidden`) akan membocorkan kunci jawaban ke browser learner. Dengan memisahkan kunci jawaban ke `lesson_question_answer_keys` dan `quiz_question_answer_keys`, query default `LessonQuestion` dan `QuizQuestion` sama sekali tidak pernah mengambil kunci jawaban kecuali relasi `answerKey` dipanggil secara eksplisit. Controller sisi Learner dilarang melakukan eager-load `answerKey`, dan kunci jawaban hanya di-query di server di dalam `ScoringService` saat jawaban dikirimkan.
- **Primary Key Non-Increment di Model Kunci Jawaban**: `LessonQuestionAnswerKey` dan `QuizQuestionAnswerKey` menggunakan `question_id` sebagai primary key sekaligus foreign key ke soal terkait (`cascadeOnDelete()`), sehingga trait `HasUuids` tidak dipasang dan `$primaryKey = 'question_id'` dideklarasikan eksplisit.
- **Pemetaan Soal Kuis ke Pelajaran (`primary_lesson_id`)**: setiap `QuizQuestion` wajib memiliki `primary_lesson_id` (`NOT NULL`). Ketika learner gagal pada kuis bagian, sistem menghitung kesalahan per `primary_lesson_id` untuk menghasilkan rekomendasi remedial maksimal 3 lesson.

### Checkpoint Verifikasi

Periksa sintaks keenam model pada Task 2.4:

```bash
php -l app/Models/LessonQuestion.php && php -l app/Models/LessonQuestionAnswerKey.php && php -l app/Models/UnitQuiz.php && php -l app/Models/QuizQuestion.php && php -l app/Models/QuizQuestionAnswerKey.php && php -l app/Models/ContentReview.php
```

---

## Task 2.5: Migrasi dan 11 Model Progres Belajar, Remedial, dan Gamifikasi

### Tujuan dan Konsep

Migrasi keempat menampung seluruh jejak belajar dan sistem gamifikasi sisi learner:
- Pembukaan unit (`unit_unlocks`), progres lesson (`learner_lesson_progress`), progres aktivitas (`lesson_activity_progress`), serta percobaan dan jawaban latihan lesson (`lesson_attempts`, `lesson_responses`).
- Percobaan dan jawaban kuis bagian (`quiz_attempts`, `quiz_responses`) serta penugasan remedial otomatis (`remedial_assignments`).
- Transaksi XP idempoten (`xp_transactions`), daftar lencana (`badges`), dan lencana yang diraih learner (`user_badges`).

### Berkas yang Dibuat atau Diubah

- `database/migrations/2026_01_01_000004_create_learning_and_gamification_tables.php`
- `app/Models/UnitUnlock.php`
- `app/Models/LearnerLessonProgress.php`
- `app/Models/LessonActivityProgress.php`
- `app/Models/LessonAttempt.php`
- `app/Models/LessonResponse.php`
- `app/Models/QuizAttempt.php`
- `app/Models/QuizResponse.php`
- `app/Models/RemedialAssignment.php`
- `app/Models/XpTransaction.php`
- `app/Models/Badge.php`
- `app/Models/UserBadge.php`

### Langkah dan Kode Lengkap

#### 1. `database/migrations/2026_01_01_000004_create_learning_and_gamification_tables.php`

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

        Schema::create('lesson_activity_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->foreignUuid('activity_id')->constrained('lesson_activities')->cascadeOnDelete();
            $table->enum('progress_type', ['regular', 'remedial'])->default('regular');
            $table->foreignUuid('remedial_assignment_id')->nullable()->constrained('remedial_assignments')->cascadeOnDelete();
            $table->enum('status', ['not_started', 'completed'])->default('not_started');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::create('lesson_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->enum('attempt_type', ['regular', 'remedial'])->default('regular');
            $table->foreignUuid('remedial_assignment_id')->nullable()->constrained('remedial_assignments')->cascadeOnDelete();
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
        Schema::dropIfExists('lesson_responses');
        Schema::dropIfExists('lesson_attempts');
        Schema::dropIfExists('lesson_activity_progress');
        Schema::dropIfExists('remedial_assignments');
        Schema::dropIfExists('quiz_responses');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('learner_lesson_progress');
        Schema::dropIfExists('unit_unlocks');
    }
};
```

#### 2. `app/Models/UnitUnlock.php`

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

#### 3. `app/Models/LearnerLessonProgress.php`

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

#### 4. `app/Models/LessonActivityProgress.php`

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
        'progress_type',
        'remedial_assignment_id',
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

    public function remedialAssignment(): BelongsTo
    {
        return $this->belongsTo(RemedialAssignment::class, 'remedial_assignment_id');
    }
}
```

#### 5. `app/Models/LessonAttempt.php`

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
        'attempt_type',
        'remedial_assignment_id',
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

    public function remedialAssignment(): BelongsTo
    {
        return $this->belongsTo(RemedialAssignment::class, 'remedial_assignment_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(LessonResponse::class, 'attempt_id');
    }
}
```

#### 6. `app/Models/LessonResponse.php`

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

#### 7. `app/Models/QuizAttempt.php`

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

    public function remedialAssignments(): HasMany
    {
        return $this->hasMany(RemedialAssignment::class, 'quiz_attempt_id')->orderBy('priority_order');
    }
}
```

#### 8. `app/Models/QuizResponse.php`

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

#### 9. `app/Models/RemedialAssignment.php`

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

#### 10. `app/Models/XpTransaction.php`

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

#### 11. `app/Models/Badge.php`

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

#### 12. `app/Models/UserBadge.php`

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

### Bedah Kode Penting

- **Anti-XP Ganda dengan Unique Constraint**: tabel `xp_transactions` memiliki `$table->unique(['user_id', 'activity_type', 'reference_id'])`. Dengan constraint level database ini, pemberian XP (+10 lesson, +5 remedial, +25 quiz) dijamin idempoten walaupun terjadi pengiriman ganda atau retry request.
- **Nama Tabel Eksplisit untuk Bentuk Tidak Jamak**: `LearnerLessonProgress` dan `LessonActivityProgress` mendeklarasikan `protected $table` secara eksplisit karena akhiran `progress` tidak mengikuti konvensi plural otomatis Laravel yang diharapkan oleh nama tabel (`learner_lesson_progress` dan `lesson_activity_progress`).
- **Pemisahan Progres Reguler dan Remedial**: `lesson_activity_progress` dan `lesson_attempts` menyimpan `progress_type` atau `attempt_type` (`regular` vs `remedial`) serta foreign key opsional `remedial_assignment_id`, sehingga learner dapat mengulang lesson saat remedial tanpa menimpa catatan progres reguler sebelumnya.
- **Urutan Penghapusan di `down()`**: metode `down()` menghapus tabel anak terlebih dahulu (`user_badges` hingga `unit_unlocks`) agar rollback migrasi berjalan bersih tanpa melanggar foreign key constraint.

### Checkpoint Verifikasi

Pastikan seluruh 11 model baru bebas dari syntax error:

```bash
php -l app/Models/UnitUnlock.php && php -l app/Models/LearnerLessonProgress.php && php -l app/Models/LessonActivityProgress.php && php -l app/Models/LessonAttempt.php && php -l app/Models/LessonResponse.php && php -l app/Models/QuizAttempt.php && php -l app/Models/QuizResponse.php && php -l app/Models/RemedialAssignment.php && php -l app/Models/XpTransaction.php && php -l app/Models/Badge.php && php -l app/Models/UserBadge.php
```

---

## Task 2.6: Membuat Seeder Awal dan Smoke Test Database

### Tujuan dan Konsep

Agar aplikasi siap diuji sejak awal, kita perlu menanamkan data awal secara idempoten melalui seeder:
1. `InitialAdminSeeder`: membuat akun `admin` dan `validator` (password awal `password123`) beserta profil aktif masing-masing.
2. `InitialCurriculumSeeder`: membuat 5 Bagian berstatus `published`, 25 cangkang Lesson berstatus `draft` (5 lesson per bagian), serta 5 `UnitQuiz` berstatus `draft` dengan `passing_score` 75.00.
3. `BadgeSeeder`: mengisi 5 lencana gamifikasi standar Pasanku (`first_lesson`, `first_unit`, `comeback_learner`, `xp_collector_100`, `curriculum_master`).
4. `SectionOneContentSeeder`: mengisi konten terbit (`published`) lengkap untuk **Bagian 1** (Pelajaran 1.1 sampai 1.5 beserta materi ringkas, kosakata terkait materi dengan `first_lesson_id`, contoh kalimat, **30 soal evaluasi**, dan **20 soal Kuis Bagian 1** proporsional 4 soal per pelajaran).
5. `DatabaseSeeder`: memanggil keempat seeder secara berurutan.
6. `FoundationSmokeTest` & `SectionOneContentSeederTest`: menguji apakah migrasi, `DatabaseSeeder`, idempotensi seeder Bagian 1, penilaian 4 tipe soal (termasuk skor parsial *matching*), serta perlindungan `answer_key` berjalan mulus.

### Berkas yang Dibuat atau Diubah

- `database/seeders/InitialAdminSeeder.php`
- `database/seeders/InitialCurriculumSeeder.php`
- `database/seeders/BadgeSeeder.php`
- `database/seeders/SectionOneContentSeeder.php`
- `database/seeders/DatabaseSeeder.php`
- `tests/Feature/FoundationSmokeTest.php`
- `tests/Feature/SectionOneContentSeederTest.php`

### Langkah dan Kode Lengkap

#### 1. `database/seeders/InitialAdminSeeder.php`

```php
<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            [
                'username' => 'admin',
                'legacy_email' => 'admin@pasanku.test',
                'full_name' => 'Admin Pasanku',
                'role' => UserRole::Admin,
            ],
            [
                'username' => 'validator',
                'legacy_email' => 'validator@pasanku.test',
                'full_name' => 'Validator Bahasa Pasan',
                'role' => UserRole::Validator,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::where('username', $account['username'])
                ->orWhere('email', $account['legacy_email'])
                ->first();

            if ($user) {
                $user->update([
                    'username' => $account['username'],
                    'email' => null,
                ]);
            } else {
                $user = User::create([
                    'username' => $account['username'],
                    'email' => null,
                    'password' => Hash::make('password123'),
                ]);
            }

            Profile::updateOrCreate(
                ['id' => $user->id],
                [
                    'full_name' => $account['full_name'],
                    'role' => $account['role'],
                    'is_active' => true,
                ]
            );
        }
    }
}
```

#### 2. `database/seeders/InitialCurriculumSeeder.php`

```php
<?php

namespace Database\Seeders;

use App\Enums\ContentStatus;
use App\Models\Lesson;
use App\Models\Unit;
use App\Models\UnitQuiz;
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

#### 3. `database/seeders/BadgeSeeder.php`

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

#### 4. `database/seeders/SectionOneContentSeeder.php`

Seeder ini mengisi Bagian 1 (`Identitas, Sapaan & Kata Tanya`): Pelajaran 1.1 sampai 1.5, masing-masing mengikuti alur `Kartu Materi 1 → 3 Soal → Kartu Materi 2 → 3 Soal` (total 10 Kartu Materi, 25 kosakata/frasa, dan 30 soal latihan) serta 20 soal Kuis Bagian 1 (4 soal per pelajaran). Soal menggunakan keempat tipe resmi sistem (`multiple_choice`, `word_order` untuk Susun Kata beserta pengecohnya, `matching`, dan `fill_blank`), dan kosakata materi selalu diisi `first_lesson_id` agar tidak mencemari tabel Kamus mandiri.

```php
<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\MaterialExample;
use App\Models\Unit;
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

#### 5. `database/seeders/DatabaseSeeder.php`

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            InitialAdminSeeder::class,
            InitialCurriculumSeeder::class,
            BadgeSeeder::class,
            SectionOneContentSeeder::class,
        ]);
    }
}
```

#### 6. `tests/Feature/FoundationSmokeTest.php`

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

#### 7. `tests/Feature/SectionOneContentSeederTest.php`

Catatan: Tes ketiga pada berkas ini menguji pembukaan pelajaran lewat rute `/register` dan `/learner/lessons/{lesson}`, sehingga tes tersebut baru akan lulus penuh setelah rute Learner didaftarkan pada Modul 03 dan Modul 05. Pada tahap Modul 02, Anda bisa menjalankan `FoundationSmokeTest` terlebih dahulu.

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
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Database\Seeders\SectionOneContentSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('section one content seeder populates lessons 1.1-1.5 and quiz idempotently without leaking dictionary entries', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class, SectionOneContentSeeder::class]);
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
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class, SectionOneContentSeeder::class]);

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

### Bedah Kode Penting

- **Seeder Idempoten (`firstOrCreate`, `updateOrCreate`, dan `DB::transaction`)**: keempat seeder aman dijalankan berulang kali tanpa duplikasi data. Pada `InitialCurriculumSeeder`, lesson dan kuis menggunakan `firstOrCreate`, sedangkan `SectionOneContentSeeder` membungkus pembaruan aktivitas Bagian 1 dalam `DB::transaction()`.
- **Pemisahan Ketat Kosakata Materi vs Kamus Mandiri**: setiap `Vocabulary` pada `SectionOneContentSeeder` mengisi `first_lesson_id => $lesson->id` sehingga `Vocabulary::dictionary()` (`whereNull('first_lesson_id')`) tetap bernilai `0`.
- **Migrasi Username Akun Awal**: `InitialAdminSeeder` menangani akun lama berbasis `legacy_email` (`admin@pasanku.test`, `validator@pasanku.test`) sekaligus akun baru berbasis `username` (`admin`, `validator`), lalu menyelaraskan `email` ke `null`.
- **Verifikasi Fondasi dengan Pest**: `FoundationSmokeTest` memastikan seluruh migrasi, Enum casting pada model, serta pemetaan UUID di `DatabaseSeeder` benar-benar sinkron sebelum melangkah ke modul autentikasi dan RBAC.

### Checkpoint Verifikasi

Jalankan migrasi ulang beserta seeder, lalu jalankan smoke test:

```bash
php artisan migrate:fresh --seed
php artisan test --filter=FoundationSmokeTest
```

Pastikan seluruh migrasi dan seeder selesai tanpa galat, dan pengujian `FoundationSmokeTest` lulus seluruhnya (lalu jalankan `php artisan test --filter=SectionOneContentSeederTest` setelah Modul 05 selesai).

---

[Sebelumnya: Modul 01](./01-inisialisasi-dan-design-system.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 03](./03-autentikasi-middleware-dan-rbac.md)

