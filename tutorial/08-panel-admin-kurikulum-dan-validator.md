[Sebelumnya: Modul 07](./07-profil-gamifikasi-dan-kamus-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 09](./09-panel-validator-dan-mode-pratinjau.md)

# Modul 08: Panel Admin, Kurikulum, dan Manajemen Validator

Pada modul ini, kita membangun seluruh ruang kerja Admin untuk mengelola kurikulum Bahasa Pasan, mulai dari penguncian status konten, ringkasan statistik Admin, pengelolaan unit dan pelajaran, editor pelajaran terpadu (`LessonBuilder`), pengelola kuis bagian (15 sampai 20 soal beserta pemetaan `primary_lesson_id`), hingga manajemen akun Validator dan pengujian fitur lengkapnya.

---

## Task 8.1: Fondasi Kebijakan Akses Admin, Layanan Validasi Konten, Request Soal, dan Editor Soal (`QuestionEditor`)

### Tujuan dan Konsep

Panel Admin tidak boleh membiarkan pengguna non-Admin mengakses rute pengelolaan kurikulum atau mengubah konten yang sedang ditinjau Validator, dan tidak boleh membiarkan konten `published` berubah diam-diam tanpa melalui siklus tinjauan ulang. Untuk menjaga batas akses di server, tiga *Policy* (`LessonPolicy`, `QuizPolicy`, dan `ValidatorPolicy`) memastikan hanya pengguna berstatus aktif dengan peran `Admin` yang dapat mengelola konten dan akun Validator, sementara `Admin` dan `Validator` aktif diizinkan membuka Mode Pratinjau. Untuk menegakkan alur status `draft` ke `pending_review`, lalu ke `approved` atau `changes_requested`, hingga `published`, seluruh aturan transisi status dipusatkan di `ContentValidationService`.

Di sisi input soal, aplikasi mendukung empat jenis soal terstruktur (`multiple_choice`, `word_order`, `matching`, dan `fill_blank`). `SaveQuestionRequest` memvalidasi struktur JSON `question_data` dan `answer_key` sesuai jenis soal yang dipilih, termasuk konsistensi ID pilihan, keunikan serta validitas `correct_order` pada soal susun kata, jumlah pasangan kiri dan kanan pada soal menjodohkan, keberadaan penanda `___` pada soal rumpang, serta kepemilikan `primary_lesson_id` pada soal kuis bagian. Di sisi antarmuka, komponen `QuestionEditor.jsx` menyediakan formulir dinamis terpadu untuk membuat dan menyunting keempat jenis soal tersebut baik di `LessonBuilder` maupun `Quizzes`.

### Berkas yang Dibuat atau Diubah

- `app/Policies/LessonPolicy.php` `[BARU]`
- `app/Policies/QuizPolicy.php` `[BARU]`
- `app/Policies/ValidatorPolicy.php` `[BARU]`
- `app/Services/ContentValidationService.php` `[BARU]`
- `app/Http/Requests/Admin/SaveQuestionRequest.php` `[BARU]`
- `resources/js/Components/Admin/QuestionEditor.jsx` `[BARU]`

### Langkah dan Kode Lengkap

Buat berkas `app/Policies/LessonPolicy.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class LessonPolicy
{
    public function manage(User $user): bool
    {
        return $user->profile?->is_active && $user->profile->role === UserRole::Admin;
    }

    public function preview(User $user): bool
    {
        return $user->profile?->is_active
            && in_array($user->profile->role, [UserRole::Admin, UserRole::Validator], true);
    }
}
```

**Penjelasan Kode — `app/Policies/LessonPolicy.php`**
- **Fungsi & Tujuan:** Kebijakan otorisasi Laravel (*Policy*) untuk mengatur hak pengelolaan pelajaran di Panel Admin dan hak akses pratinjau pelajaran tanpa menyimpan progres.
- **Penjelasan Kode:**
  - `manage(User $user)`: Memastikan pengguna memiliki profil aktif (`$user->profile?->is_active`) dan berperan `UserRole::Admin` sebelum diizinkan mengelola pelajaran.
  - `preview(User $user)`: Mengizinkan pengguna aktif dengan peran `UserRole::Admin` atau `UserRole::Validator` untuk membuka Mode Pratinjau pelajaran (`/preview`).
- **Breakdown Query & Transaksi:** Mengakses relasi `$user->profile` untuk membaca atribut `is_active` dan `role` pada pemeriksaan otorisasi di server (tanpa transaksi tulis).

Selanjutnya, buat berkas `app/Policies/QuizPolicy.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class QuizPolicy
{
    public function manage(User $user): bool
    {
        return $user->profile?->is_active && $user->profile->role === UserRole::Admin;
    }

    public function preview(User $user): bool
    {
        return $user->profile?->is_active
            && in_array($user->profile->role, [UserRole::Admin, UserRole::Validator], true);
    }
}
```

**Penjelasan Kode — `app/Policies/QuizPolicy.php`**
- **Fungsi & Tujuan:** Kebijakan otorisasi Laravel untuk mengatur hak pengelolaan Kuis Bagian oleh Admin serta hak simulasi pratinjau kuis oleh Admin dan Validator.
- **Penjelasan Kode:**
  - `manage(User $user)`: Mengembalikan `true` hanya jika `$user->profile?->is_active` bernilai benar dan peran profil adalah `UserRole::Admin`.
  - `preview(User $user)`: Mengizinkan peran `UserRole::Admin` dan `UserRole::Validator` yang aktif untuk mengakses Mode Pratinjau Kuis Bagian.
- **Breakdown Query & Transaksi:** Membaca relasi `$user->profile` untuk mengevaluasi `is_active` dan `role` pada sisi server (tanpa operasi tulis).

Selanjutnya, buat berkas `app/Policies/ValidatorPolicy.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class ValidatorPolicy
{
    public function manage(User $user): bool
    {
        return $user->profile?->is_active && $user->profile->role === UserRole::Admin;
    }
}
```

**Penjelasan Kode — `app/Policies/ValidatorPolicy.php`**
- **Fungsi & Tujuan:** Kebijakan otorisasi Laravel untuk membatasi pengelolaan akun Validator (pembuatan akun dan pengaktifan/penonaktifan status) hanya bagi Admin aktif.
- **Penjelasan Kode:**
  - `manage(User $user)`: Memastikan `$user->profile?->is_active` bernilai benar dan `$user->profile->role === UserRole::Admin` sebelum mengizinkan mutasi akun Validator.
- **Breakdown Query & Transaksi:** Membaca relasi `$user->profile` untuk memverifikasi status aktif dan peran Admin (tanpa operasi tulis).

Selanjutnya, buat berkas `app/Services/ContentValidationService.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\ReviewStatus;
use App\Models\ContentReview;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\UnitQuiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentValidationService
{
    public function ensureEditable(Lesson|UnitQuiz $model): void
    {
        if ($model->status === ContentStatus::PendingReview) {
            throw ValidationException::withMessages([
                'status' => 'Konten sedang dalam antrean tinjauan Validator dan terkunci dari perubahan.',
            ]);
        }
    }

    public function bumpVersionIfPublished(Lesson|UnitQuiz $model): void
    {
        if ($model->status !== ContentStatus::Published) {
            return;
        }

        DB::transaction(function () use ($model) {
            $model->update([
                'content_version' => $model->content_version + 1,
                'status' => ContentStatus::Draft,
            ]);
        });
    }

    public function prepareForEdit(Lesson|UnitQuiz $model): void
    {
        $this->ensureEditable($model);
        $this->bumpVersionIfPublished($model);
    }

    public function submitForReview(Lesson|UnitQuiz $model, Profile $admin): ContentReview
    {
        if ($model->status === ContentStatus::PendingReview) {
            throw ValidationException::withMessages([
                'status' => 'Konten sudah berada di antrean tinjauan.',
            ]);
        }

        if ($model instanceof UnitQuiz) {
            $questions = $model->questions()->with('primaryLesson:id,unit_id')->get();
            $count = $questions->count();
            if ($count < 15 || $count > 20) {
                throw ValidationException::withMessages([
                    'questions' => "Kuis Bagian wajib memiliki 15 sampai 20 soal sebelum diajukan (saat ini: {$count} soal).",
                ]);
            }

            $invalidLesson = $questions->first(fn ($q) => ! $q->primaryLesson || $q->primaryLesson->unit_id !== $model->unit_id);
            if ($invalidLesson) {
                throw ValidationException::withMessages([
                    'primary_lesson_id' => 'Setiap soal kuis wajib dipetakan ke satu pelajaran di bagian yang sama.',
                ]);
            }
        }

        return DB::transaction(function () use ($model, $admin) {
            $model->update(['status' => ContentStatus::PendingReview]);

            if ($model instanceof Lesson) {
                $this->syncLessonVocabulariesStatus($model, ContentStatus::PendingReview);
            }

            return ContentReview::create([
                'lesson_id' => $model instanceof Lesson ? $model->id : null,
                'quiz_id' => $model instanceof UnitQuiz ? $model->id : null,
                'content_version' => $model->content_version,
                'status' => ReviewStatus::Pending,
                'submitted_by' => $admin->id,
                'submitted_at' => now(),
            ]);
        });
    }

    public function cancelReview(Lesson|UnitQuiz $model): void
    {
        if ($model->status !== ContentStatus::PendingReview) {
            throw ValidationException::withMessages([
                'status' => 'Hanya konten berstatus Menunggu Tinjauan yang pengajuannya dapat dibatalkan.',
            ]);
        }

        DB::transaction(function () use ($model) {
            $model->update(['status' => ContentStatus::Draft]);

            $column = $model instanceof Lesson ? 'lesson_id' : 'quiz_id';
            ContentReview::where($column, $model->id)
                ->where('status', ReviewStatus::Pending)
                ->update([
                    'status' => ReviewStatus::ChangesRequested,
                    'review_note' => 'Pengajuan tinjauan dibatalkan oleh Admin.',
                    'reviewed_at' => now(),
                ]);

            if ($model instanceof Lesson) {
                $this->syncLessonVocabulariesStatus($model, ContentStatus::Draft, ContentStatus::PendingReview);
            }
        });
    }

    public function approve(ContentReview $review, Profile $validator, ?string $note = null): void
    {
        if ($review->status !== ReviewStatus::Pending) {
            throw ValidationException::withMessages([
                'review' => 'Pengajuan tinjauan ini sudah diproses sebelumnya.',
            ]);
        }

        DB::transaction(function () use ($review, $validator, $note) {
            $review->update([
                'status' => ReviewStatus::Approved,
                'reviewed_by' => $validator->id,
                'review_note' => $note ?: null,
                'reviewed_at' => now(),
            ]);

            $target = $review->lesson ?? $review->quiz;
            $target?->update(['status' => ContentStatus::Approved]);

            if ($review->lesson) {
                $this->syncLessonVocabulariesStatus($review->lesson, ContentStatus::Approved);
            }
        });
    }

    public function requestChanges(ContentReview $review, Profile $validator, string $note): void
    {
        if ($review->status !== ReviewStatus::Pending) {
            throw ValidationException::withMessages([
                'review' => 'Pengajuan tinjauan ini sudah diproses sebelumnya.',
            ]);
        }

        if (trim($note) === '') {
            throw ValidationException::withMessages([
                'review_note' => 'Catatan revisi wajib diisi saat meminta perbaikan.',
            ]);
        }

        DB::transaction(function () use ($review, $validator, $note) {
            $review->update([
                'status' => ReviewStatus::ChangesRequested,
                'reviewed_by' => $validator->id,
                'review_note' => trim($note),
                'reviewed_at' => now(),
            ]);

            $target = $review->lesson ?? $review->quiz;
            $target?->update(['status' => ContentStatus::ChangesRequested]);

            if ($review->lesson) {
                $this->syncLessonVocabulariesStatus($review->lesson, ContentStatus::ChangesRequested, ContentStatus::PendingReview);
            }
        });
    }

    public function publish(Lesson|UnitQuiz $model): void
    {
        if ($model->status !== ContentStatus::Approved) {
            throw ValidationException::withMessages([
                'status' => 'Hanya konten yang sudah Disetujui Validator yang boleh diterbitkan.',
            ]);
        }

        DB::transaction(function () use ($model) {
            $model->update(['status' => ContentStatus::Published]);

            if ($model instanceof Lesson) {
                $this->syncLessonVocabulariesStatus($model, ContentStatus::Approved);
            }
        });
    }

    private function syncLessonVocabulariesStatus(
        Lesson $lesson,
        ContentStatus $targetStatus,
        ?ContentStatus $onlyFrom = null
    ): void {
        $lesson->loadMissing('activities.material.vocabularies');

        foreach ($lesson->activities as $activity) {
            if (! $activity->material) {
                continue;
            }
            foreach ($activity->material->vocabularies as $vocab) {
                if ($onlyFrom !== null && $vocab->validation_status !== $onlyFrom) {
                    continue;
                }
                if ($vocab->validation_status === ContentStatus::Approved && $targetStatus !== ContentStatus::Approved) {
                    continue;
                }
                $vocab->update(['validation_status' => $targetStatus]);
            }
        }
    }
}
```

**Penjelasan Kode — `app/Services/ContentValidationService.php`**
- **Fungsi & Tujuan:** Pusat logika domain untuk siklus hidup validasi konten (`Lesson` dan `UnitQuiz`) di Panel Admin dan Validator PASANKU. Service ini memastikan aturan transisi status (`draft -> pending_review -> approved / changes_requested -> published`), penguncian edit saat ditinjau, kenaikan versi otomatis saat konten terbit diubah, validasi prasyarat kuis bagian, serta sinkronisasi status kosakata pelajaran berjalan konsisten di server.
- **Penjelasan Kode:**
  - `ensureEditable(Lesson|UnitQuiz $model)`: Mengecek apakah `$model->status === ContentStatus::PendingReview`. Jika ya, langsung melempar `ValidationException` pada kunci `'status'` sehingga segala percobaan sunting saat antrean tinjauan ditolak keras di server.
  - `bumpVersionIfPublished(Lesson|UnitQuiz $model)`: Jika status konten bukan `ContentStatus::Published`, method langsung berhenti (*early return*). Jika berstatus `Published`, `content_version` dinaikkan sebesar `1` dan `status` dikembalikan ke `ContentStatus::Draft` agar revisi konten terbit wajib melewati tinjauan Validator ulang.
  - `prepareForEdit(Lesson|UnitQuiz $model)`: Helper komposit yang dipanggil di awal setiap aksi mutasi pada controller Admin; menjalankan `ensureEditable()` terlebih dahulu lalu `bumpVersionIfPublished()`.
  - `submitForReview(Lesson|UnitQuiz $model, Profile $admin)`: Menolak pengajuan ganda jika status sudah `PendingReview`. Khusus untuk `UnitQuiz`, memvalidasi bahwa jumlah soal berada di rentang 15–20 soal dan setiap soal memiliki `primaryLesson` yang valid serta berada pada `unit_id` yang sama dengan kuis. Jika lolos, status model diubah ke `PendingReview`, kosakata pelajaran disinkronkan (bila `Lesson`), dan baris riwayat baru dibuat pada tabel `content_reviews` dengan `ReviewStatus::Pending`, `content_version`, `submitted_by`, dan `submitted_at`.
  - `cancelReview(Lesson|UnitQuiz $model)`: Hanya mengizinkan pembatalan bila status konten `PendingReview`. Mengembalikan status konten ke `Draft`, memperbarui entri `ContentReview` berstatus `Pending` menjadi `ReviewStatus::ChangesRequested` dengan catatan pembatalan otomatis, serta mengembalikan kosakata pelajaran yang tadinya `PendingReview` ke `Draft`.
  - `approve(ContentReview $review, Profile $validator, ?string $note = null)`: Memastikan `$review->status === ReviewStatus::Pending`. Menandai review sebagai `ReviewStatus::Approved` dengan `reviewed_by`, `review_note` (opsional), dan `reviewed_at`, mengubah status target (`$review->lesson ?? $review->quiz`) menjadi `ContentStatus::Approved`, serta menyinkronkan kosakata pelajaran ke `Approved`.
  - `requestChanges(ContentReview $review, Profile $validator, string $note)`: Memvalidasi `$review->status === ReviewStatus::Pending` dan mewajibkan `trim($note) !== ''`. Menandai review dan konten target menjadi `ChangesRequested`, serta mengembalikan kosakata pelajaran berstatus `PendingReview` ke `ChangesRequested`.
  - `publish(Lesson|UnitQuiz $model)`: Menegakkan aturan bahwa hanya konten berstatus `ContentStatus::Approved` yang boleh diterbitkan (`ContentStatus::Published`). Bila `Lesson`, memanggil `syncLessonVocabulariesStatus()` ke `Approved` agar kosakata yang terkait dipastikan konsisten.
  - `syncLessonVocabulariesStatus(Lesson $lesson, ContentStatus $targetStatus, ?ContentStatus $onlyFrom = null)`: Method privat untuk menyelaraskan `validation_status` kosakata pada setiap aktivitas materi milik pelajaran. Menggunakan parameter opsional `$onlyFrom` agar transisi mundur hanya menyentuh kosakata dengan status tertentu, serta menjaga kosakata yang sudah `Approved` agar tidak diturunkan statusnya secara tidak sengaja.
- **Breakdown Query & Transaksi:**
  - `bumpVersionIfPublished()`: Membungkus `$model->update(['content_version' => ..., 'status' => ContentStatus::Draft])` di dalam `DB::transaction()` agar kenaikan versi dan perubahan status berlangsung atomik.
  - `submitForReview()`: Untuk `UnitQuiz`, mengeksekusi query eager-loading terbatas `$model->questions()->with('primaryLesson:id,unit_id')->get()` untuk menghitung total soal dan memeriksa kesamaan `unit_id` tanpa N+1 query. Kemudian di dalam `DB::transaction()`, menjalankan `UPDATE` status model, sinkronisasi kosakata (jika `Lesson`), dan `ContentReview::create(...)` secara atomik sehingga tidak ada status `pending_review` tanpa rekaman antrean tinjauan.
  - `cancelReview()`: Di dalam `DB::transaction()`, menjalankan `UPDATE` status model menjadi `Draft`, query mass-update `ContentReview::where($column, $model->id)->where('status', ReviewStatus::Pending)->update(...)`, dan pembaruan status kosakata terkait.
  - `approve()` dan `requestChanges()`: Keduanya memakai `DB::transaction()` untuk memperbarui baris `content_reviews`, mengubah status `lesson` atau `quiz` target, dan menyinkronkan `vocabularies` dalam satu transaksi tunggal.
  - `publish()`: Membungkus `UPDATE` status ke `Published` dan sinkronisasi kosakata di dalam `DB::transaction()`.
  - `syncLessonVocabulariesStatus()`: Memanggil `$lesson->loadMissing('activities.material.vocabularies')` untuk menghindari query berulang jika relasi sudah dimuat, lalu mengeksekusi `$vocab->update(...)` hanya pada kosakata yang memenuhi kondisi filter `$onlyFrom` dan perlindungan status `Approved`.

Selanjutnya, buat berkas `app/Http/Requests/Admin/SaveQuestionRequest.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Requests\Admin;

use App\Enums\QuestionType;
use App\Models\QuizQuestion;
use App\Models\UnitQuiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'question_type' => ['required', Rule::enum(QuestionType::class)],
            'question_text' => ['required', 'string'],
            'question_data' => ['required', 'array'],
            'answer_key' => ['required', 'array'],
            'explanation' => ['nullable', 'string'],
            'points' => ['required', 'numeric', 'min:1', 'max:100'],
        ];

        $unitId = $this->resolveQuizUnitId();
        if ($unitId !== null) {
            $rules['primary_lesson_id'] = [
                'required',
                'uuid',
                Rule::exists('lessons', 'id')->where(fn ($q) => $q->where('unit_id', $unitId)),
            ];
        }

        $type = QuestionType::tryFrom((string) $this->input('question_type'));

        if ($type === QuestionType::MultipleChoice) {
            $rules['question_data.options'] = ['required', 'array', 'min:2', 'max:6'];
            $rules['question_data.options.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.options.*.label'] = ['required', 'string', 'max:255'];
            $rules['answer_key.correct_option'] = ['required', 'string'];
        } elseif ($type === QuestionType::WordOrder) {
            $rules['question_data.words'] = ['required', 'array', 'min:2', 'max:12'];
            $rules['question_data.words.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.words.*.text'] = ['required', 'string', 'max:120'];
            $rules['answer_key.correct_order'] = ['required', 'array', 'min:2'];
            $rules['answer_key.correct_order.*'] = ['required', 'string', 'max:10'];
        } elseif ($type === QuestionType::Matching) {
            $rules['question_data.left_items'] = ['required', 'array', 'min:2', 'max:8'];
            $rules['question_data.left_items.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.left_items.*.text'] = ['required', 'string', 'max:255'];
            $rules['question_data.right_items'] = ['required', 'array', 'min:2', 'max:8'];
            $rules['question_data.right_items.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.right_items.*.text'] = ['required', 'string', 'max:255'];
            $rules['answer_key.pairs'] = ['required', 'array', 'min:2'];
            $rules['answer_key.pairs.*'] = ['required', 'string'];
        } elseif ($type === QuestionType::FillBlank) {
            $rules['question_data.template'] = ['required', 'string'];
            $rules['question_data.choices'] = ['required', 'array', 'min:2', 'max:6'];
            $rules['question_data.choices.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.choices.*.label'] = ['required', 'string', 'max:255'];
            $rules['answer_key.correct_choice'] = ['required', 'string'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = QuestionType::tryFrom((string) $this->input('question_type'));
                if ($type === null) {
                    return;
                }

                if ($type === QuestionType::MultipleChoice) {
                    $this->validateMultipleChoice($validator);
                } elseif ($type === QuestionType::WordOrder) {
                    $this->validateWordOrder($validator);
                } elseif ($type === QuestionType::Matching) {
                    $this->validateMatching($validator);
                } elseif ($type === QuestionType::FillBlank) {
                    $this->validateFillBlank($validator);
                }
            },
        ];
    }

    private function resolveQuizUnitId(): ?string
    {
        $quiz = $this->route('quiz');
        if ($quiz instanceof UnitQuiz) {
            return $quiz->unit_id;
        }

        $question = $this->route('question');
        if ($question instanceof QuizQuestion) {
            return $question->quiz?->unit_id;
        }

        return null;
    }

    private function validateMultipleChoice(Validator $validator): void
    {
        $options = $this->input('question_data.options', []);
        if (! is_array($options)) {
            return;
        }

        $optionIds = array_map(fn ($opt) => (string) ($opt['id'] ?? ''), $options);
        if (count($optionIds) !== count(array_unique($optionIds))) {
            $validator->errors()->add('question_data.options', 'Setiap opsi jawaban harus memiliki ID yang unik.');
        }

        $correct = (string) $this->input('answer_key.correct_option', '');
        if ($correct !== '' && ! in_array($correct, $optionIds, true)) {
            $validator->errors()->add('answer_key.correct_option', 'Kunci jawaban harus merujuk ke salah satu ID opsi yang tersedia.');
        }
    }

    private function validateWordOrder(Validator $validator): void
    {
        $words = $this->input('question_data.words', []);
        $correctOrder = $this->input('answer_key.correct_order', []);

        if (! is_array($words) || ! is_array($correctOrder)) {
            return;
        }

        $wordIds = array_map(fn ($word) => (string) ($word['id'] ?? ''), $words);
        if (count($wordIds) !== count(array_unique($wordIds))) {
            $validator->errors()->add('question_data.words', 'Setiap balok kata harus memiliki ID yang unik.');
        }

        $normalizedOrder = array_map('strval', $correctOrder);
        if (count($normalizedOrder) !== count(array_unique($normalizedOrder))) {
            $validator->errors()->add('answer_key.correct_order', 'Setiap balok kata pada kunci urutan hanya boleh digunakan satu kali.');

            return;
        }

        foreach ($normalizedOrder as $wordId) {
            if (! in_array($wordId, $wordIds, true)) {
                $validator->errors()->add('answer_key.correct_order', 'Kunci urutan harus merujuk ke ID balok kata yang tersedia.');

                return;
            }
        }
    }

    private function validateMatching(Validator $validator): void
    {
        $leftItems = $this->input('question_data.left_items', []);
        $rightItems = $this->input('question_data.right_items', []);
        $pairs = $this->input('answer_key.pairs', []);

        if (! is_array($leftItems) || ! is_array($rightItems) || ! is_array($pairs)) {
            return;
        }

        if (count($leftItems) !== count($rightItems)) {
            $validator->errors()->add('question_data.right_items', 'Jumlah item kiri dan kanan harus sama.');
            return;
        }

        $leftIds = array_map(fn ($item) => (string) ($item['id'] ?? ''), $leftItems);
        $rightIds = array_map(fn ($item) => (string) ($item['id'] ?? ''), $rightItems);

        if (count($leftIds) !== count(array_unique($leftIds))) {
            $validator->errors()->add('question_data.left_items', 'Setiap item kiri harus memiliki ID yang unik.');
        }

        if (count($rightIds) !== count(array_unique($rightIds))) {
            $validator->errors()->add('question_data.right_items', 'Setiap item kanan harus memiliki ID yang unik.');
        }

        if (count($pairs) !== count($leftIds)) {
            $validator->errors()->add('answer_key.pairs', 'Setiap item kiri harus dipasangkan tepat satu ke item kanan.');
            return;
        }

        $usedRightIds = [];
        foreach ($leftIds as $leftId) {
            if (! array_key_exists($leftId, $pairs)) {
                $validator->errors()->add('answer_key.pairs', "Pasangan kunci untuk {$leftId} belum ditentukan.");
                return;
            }

            $targetRightId = (string) $pairs[$leftId];
            if (! in_array($targetRightId, $rightIds, true)) {
                $validator->errors()->add('answer_key.pairs', "Target pasangan {$targetRightId} untuk {$leftId} tidak valid.");
                return;
            }

            if (in_array($targetRightId, $usedRightIds, true)) {
                $validator->errors()->add('answer_key.pairs', 'Setiap item kanan hanya boleh menjadi pasangan untuk satu item kiri.');
                return;
            }

            $usedRightIds[] = $targetRightId;
        }
    }

    private function validateFillBlank(Validator $validator): void
    {
        $template = (string) $this->input('question_data.template', '');
        if ($template !== '' && ! str_contains($template, '___')) {
            $validator->errors()->add('question_data.template', 'Kalimat rumpang wajib menyertakan tanda ___ untuk bagian yang kosong.');
        }

        $choices = $this->input('question_data.choices', []);
        if (! is_array($choices)) {
            return;
        }

        $choiceIds = array_map(fn ($ch) => (string) ($ch['id'] ?? ''), $choices);
        if (count($choiceIds) !== count(array_unique($choiceIds))) {
            $validator->errors()->add('question_data.choices', 'Setiap pilihan pengisi harus memiliki ID yang unik.');
        }

        $correct = (string) $this->input('answer_key.correct_choice', '');
        if ($correct !== '' && ! in_array($correct, $choiceIds, true)) {
            $validator->errors()->add('answer_key.correct_choice', 'Kunci jawaban harus merujuk ke salah satu ID pilihan yang tersedia.');
        }
    }
}
```

**Penjelasan Kode — `app/Http/Requests/Admin/SaveQuestionRequest.php`**
- **Fungsi & Tujuan:** `FormRequest` terpusat untuk memvalidasi payload pembuatan dan pembaruan soal latihan pelajaran (`LessonQuestion`) maupun soal kuis bagian (`QuizQuestion`) lintas 4 jenis soal terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`).
- **Penjelasan Kode:**
  - `authorize()`: Mengembalikan `true` karena otorisasi peran Admin sudah dijaga oleh middleware `role:admin` pada grup rute.
  - `rules()`: Menetapkan aturan dasar (`question_type` sesuai enum `QuestionType`, `question_text`, `question_data`, `answer_key`, `explanation` opsional, `points` 1–100). Jika `resolveQuizUnitId()` mengembalikan UUID unit (artinya request ditujukan untuk soal kuis), aturan `primary_lesson_id` (`required`, `uuid`, dan `Rule::exists` pada unit terkait) otomatis ditambahkan. Selanjutnya aturan struktur JSON dipecah kondisional per `QuestionType`:
    - `MultipleChoice`: `options` 2–6 item (`id`, `label`) + `answer_key.correct_option`.
    - `WordOrder`: `words` 2–12 item (`id`, `text`) + `answer_key.correct_order` minimal 2 ID.
    - `Matching`: `left_items` dan `right_items` masing-masing 2–8 item (`id`, `text`) + `answer_key.pairs` minimal 2 pasangan.
    - `FillBlank`: `template` string, `choices` 2–6 item (`id`, `label`) + `answer_key.correct_choice`.
  - `after()`: Menjalankan validasi semantik lintas-field setelah aturan dasar selesai melalui empat validator khusus:
    - `validateMultipleChoice()`: Memastikan semua `options.*.id` unik dan `answer_key.correct_option` merujuk ke salah satu ID opsi yang tersedia.
    - `validateWordOrder()`: Memastikan ID balok kata unik, tidak ada ID duplikat pada `correct_order`, dan setiap ID di `correct_order` benar-benar ada di daftar `words`.
    - `validateMatching()`: Memastikan jumlah `left_items` sama dengan `right_items`, ID kiri dan kanan masing-masing unik, jumlah `pairs` sama dengan jumlah item kiri, setiap item kiri memiliki pasangan valid ke item kanan, dan setiap item kanan hanya dipasangkan tepat satu kali (bijeksi 1-ke-1).
    - `validateFillBlank()`: Memastikan `question_data.template` mengandung penanda `___`, ID pilihan unik, dan `answer_key.correct_choice` merujuk ke ID pilihan yang tersedia.
  - `resolveQuizUnitId()`: Mendeteksi konteks soal kuis dengan memeriksa parameter rute `quiz` (`UnitQuiz`) pada aksi tambah atau parameter rute `question` (`QuizQuestion`) pada aksi ubah, lalu mengembalikan `unit_id`-nya (atau `null` untuk soal latihan pelajaran biasa).
- **Breakdown Query & Transaksi:**
  - Pada `rules()`, saat `resolveQuizUnitId()` tidak bernilai `null`, `Rule::exists('lessons', 'id')->where(fn ($q) => $q->where('unit_id', $unitId))` mengeksekusi query `SELECT EXISTS` ke tabel `lessons` dengan filter ganda (`id` dan `unit_id`) untuk menjamin `primary_lesson_id` tidak berasal dari unit lain.
  - Pada `resolveQuizUnitId()`, akses `$question->quiz?->unit_id` saat pembaruan soal kuis akan memuat relasi `quiz` milik `QuizQuestion` bila belum ter-load. Tidak ada transaksi tulis pada `FormRequest` ini.

Selanjutnya, buat berkas `resources/js/Components/Admin/QuestionEditor.jsx` dengan isi lengkap berikut:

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

**Penjelasan Kode — `resources/js/Components/Admin/QuestionEditor.jsx`**
- **Fungsi & Tujuan:** Komponen formulir React terpadu untuk membuat dan menyunting 4 jenis soal terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`), dipakai oleh `LessonBuilder` (soal latihan pelajaran) dan `Quizzes` (soal kuis bagian dengan pemetaan `primary_lesson_id`).
- **Penjelasan Kode:**
  - **Konstanta & Helper Awal:** `QUESTION_TYPES` mendefinisikan 4 tipe soal sesuai enum backend; `OPTION_LETTERS` (`A`–`F`) memberi label huruf opsi otomatis; `nextNumericSuffix(items, prefix)` membaca angka terbesar pada ID berawalan prefix (`W`, `L`, `R`) agar ID baru tetap unik saat ada item yang dihapus; `buildInitialState(initialQuestion, unitLessons)` mengisi state awal form dari soal yang disunting atau nilai bawaan (4 opsi pilihan ganda, 3 balok kata, 3 pasangan matching, 3 pilihan rumpang, serta `primary_lesson_id` ke pelajaran pertama bila `unitLessons` disediakan); `collectErrorMessages(errors)` menyaring error Laravel yang relevan dengan field soal (`question_type`, `question_text`, `points`, `primary_lesson_id`, `question_data*`, `answer_key*`) untuk ditampilkan di banner `role="alert"`.
  - **Handler `handleSubmit`:** Mengemas `question_data` dan `answer_key` sesuai `form.question_type` aktif, mengonversi `points` ke `Number`, menyertakan `primary_lesson_id` hanya bila `unitLessons` dikirim (konteks Kuis Bagian), lalu memanggil `onSubmit(payload)`.
  - **Manipulasi Dinamis per Tipe Soal:**
    - `multiple_choice` & `fill_blank`: `addOptionItem` (maksimal 6) dan `removeOptionItem` (minimal 2) mengindeks ulang ID opsi ke huruf `A`–`F` secara berurutan dan memperbarui kunci jawaban (`correct_option` / `correct_choice`) agar tetap sinkron atau jatuh ke opsi pertama bila kunci lama dihapus.
    - `word_order`: `addWordBlock` (2–12 balok kata `W*`) dan `removeWordBlock` (sekaligus menghapus ID balok tersebut dari `correct_order`). Bagian kunci urutan menyediakan kotak pratinjau urutan terpilih (klik untuk menghapus), daftar balok kata untuk diklik sesuai urutan, tombol `Atur Ulang Urutan`, serta pengingat minimal 2 balok kata.
    - `matching`: `addMatchingPair` (2–8 pasangan `L*`/`R*`) dan `removeMatchingPair` yang menjaga konsistensi bijeksi `pairs` (menghapus kunci kiri terbuang dan menetapkan ulang fallback item kanan bagi item kiri lain bila item kanan pasangannya ikut terhapus).
    - `fill_blank`: Input `template` memvalidasi keberadaan penanda `___` secara visual dan merender pratinjau langsung (`templateParts`) yang menyorot posisi bagian kosong.
  - **Aksesibilitas & Kontrol:** Menggunakan token `@theme`, target sentuh minimal `44px` (`min-h-11` / `h-11` / `h-12`), `aria-label` pada radio kunci dan tombol hapus, serta prop `disabled` untuk mengunci seluruh kontrol ketika konten berstatus `pending_review`.

### Checkpoint Verifikasi

Pastikan seluruh berkas Policy, service, dan FormRequest bebas syntax error PHP, serta komponen React berhasil dikompilasi Vite:

```bash
php -l app/Policies/LessonPolicy.php
php -l app/Policies/QuizPolicy.php
php -l app/Policies/ValidatorPolicy.php
php -l app/Services/ContentValidationService.php
php -l app/Http/Requests/Admin/SaveQuestionRequest.php
npm run build
```

---

## Task 8.2: Membangun Dashboard Ringkasan Admin

### Tujuan dan Konsep

Dasbor Admin (`/admin`) memberi Admin gambaran cepat kondisi seluruh pipeline konten kurikulum tanpa harus membuka satu per satu unit. Di halaman ini, Admin dapat melihat jumlah paket konten (pelajaran dan kuis bagian) pada setiap fase status, spanduk pengingat apabila ada konten `approved` yang siap diterbitkan, statistik ringkas pelajar dan validator aktif, serta daftar tindakan prioritas untuk konten `approved` atau `changes_requested`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/DashboardController.php` `[BARU]`
- `resources/js/Pages/Admin/Dashboard.jsx` `[BARU]`

### Langkah dan Kode Lengkap

Buat berkas `app/Http/Controllers/Admin/DashboardController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\UnitQuiz;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $lessons = Lesson::with('unit:id,title,order_number')->get();
        $quizzes = UnitQuiz::with('unit:id,title,order_number')->get();

        $pipelineCounts = [
            'draft' => $lessons->where('status', ContentStatus::Draft)->count()
                + $quizzes->where('status', ContentStatus::Draft)->count(),
            'pending_review' => $lessons->where('status', ContentStatus::PendingReview)->count()
                + $quizzes->where('status', ContentStatus::PendingReview)->count(),
            'changes_requested' => $lessons->where('status', ContentStatus::ChangesRequested)->count()
                + $quizzes->where('status', ContentStatus::ChangesRequested)->count(),
            'approved' => $lessons->where('status', ContentStatus::Approved)->count()
                + $quizzes->where('status', ContentStatus::Approved)->count(),
            'published' => $lessons->where('status', ContentStatus::Published)->count()
                + $quizzes->where('status', ContentStatus::Published)->count(),
        ];

        $priorityActions = collect()
            ->merge(
                $lessons->whereIn('status', [ContentStatus::Approved, ContentStatus::ChangesRequested])->map(fn (Lesson $l) => [
                    'id' => $l->id,
                    'type' => 'lesson',
                    'title' => $l->title,
                    'unit_title' => $l->unit?->title,
                    'status' => $l->status->value,
                    'href' => "/admin/lessons/{$l->id}",
                ])
            )
            ->merge(
                $quizzes->whereIn('status', [ContentStatus::Approved, ContentStatus::ChangesRequested])->map(fn (UnitQuiz $q) => [
                    'id' => $q->id,
                    'type' => 'quiz',
                    'title' => $q->title,
                    'unit_title' => $q->unit?->title,
                    'status' => $q->status->value,
                    'href' => "/admin/quizzes?unit_id={$q->unit_id}",
                ])
            )
            ->take(8)
            ->values();

        $learnerSummary = [
            'total_learners' => Profile::where('role', UserRole::Learner)->count(),
            'completed_lessons' => LearnerLessonProgress::where('status', 'completed')->count(),
            'active_validators' => Profile::where('role', UserRole::Validator)->where('is_active', true)->count(),
        ];

        return Inertia::render('Admin/Dashboard', [
            'pipeline_counts' => $pipelineCounts,
            'priority_actions' => $priorityActions,
            'learner_summary' => $learnerSummary,
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/DashboardController.php`**
- **Fungsi & Tujuan:** Controller *thin* untuk halaman beranda Panel Admin (`/admin`) yang mengumpulkan ringkasan status pipeline kurikulum (`Lesson` dan `UnitQuiz`), daftar tindakan prioritas bagi Admin, serta statistik aktivitas pengguna.
- **Penjelasan Kode:**
  - `index()`: Mengambil seluruh pelajaran dan kuis beserta relasi unit ringkasnya, lalu membentuk tiga kelompok props Inertia untuk komponen `Admin/Dashboard`:
    - `pipeline_counts`: Menjumlahkan jumlah `Lesson` dan `UnitQuiz` pada lima status `ContentStatus` (`draft`, `pending_review`, `changes_requested`, `approved`, `published`) menggunakan koleksi hasil query.
    - `priority_actions`: Menggabungkan pelajaran dan kuis yang berstatus `ContentStatus::Approved` (siap diterbitkan Admin) atau `ContentStatus::ChangesRequested` (membutuhkan revisi dari catatan Validator), memetakan tiap item menjadi payload standar (`id`, `type`, `title`, `unit_title`, `status`, `href`), lalu membatasi maksimal 8 item pertama (`take(8)->values()`). Tautan `href` otomatis mengarah ke `/admin/lessons/{id}` untuk pelajaran atau `/admin/quizzes?unit_id={unit_id}` untuk kuis.
    - `learner_summary`: Menyajikan ringkasan tiga metrik utama: `total_learners`, `completed_lessons`, dan `active_validators`.
- **Breakdown Query & Transaksi:**
  - `Lesson::with('unit:id,title,order_number')->get()` dan `UnitQuiz::with('unit:id,title,order_number')->get()`: Menggunakan eager loading dengan proyeksi kolom eksplisit (`id,title,order_number`) pada relasi `unit` untuk menghindari N+1 query saat membentuk `unit_title` di `priority_actions`, sementara agregasi `pipeline_counts` dan penyaringan `priority_actions` dilakukan di memori koleksi agar tidak memecah menjadi banyak query `COUNT`.
  - `Profile::where('role', UserRole::Learner)->count()`: Menghitung total profil pelajar menggunakan `SELECT COUNT(*)`.
  - `LearnerLessonProgress::where('status', 'completed')->count()`: Menghitung total penyelesaian pelajaran lintas pelajar di tabel `learner_lesson_progress`.
  - `Profile::where('role', UserRole::Validator)->where('is_active', true)->count()`: Menghitung jumlah akun Validator yang sedang aktif.
  - Tidak ada transaksi tulis karena endpoint ini murni bersifat baca (*read-only*).

Selanjutnya, buat berkas `resources/js/Pages/Admin/Dashboard.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    Layers,
    Users,
    Eye,
    ArrowRight,
    Pencil,
    Clock,
    AlertTriangle,
    Globe,
    CheckCircle2,
} from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

export default function Dashboard({ pipeline_counts, priority_actions, learner_summary }) {
    const pipelineItems = [
        { key: 'draft', label: 'Draf', count: pipeline_counts.draft, tone: 'bg-surface border-border-subtle', Icon: Pencil },
        { key: 'pending_review', label: 'Menunggu Tinjauan', count: pipeline_counts.pending_review, tone: 'bg-accent-tint border-accent-border', Icon: Clock },
        { key: 'changes_requested', label: 'Perlu Revisi', count: pipeline_counts.changes_requested, tone: 'bg-brand-tint border-brand', Icon: AlertTriangle },
        { key: 'published', label: 'Terbit', count: pipeline_counts.published, tone: 'bg-success-tint border-success', Icon: Globe },
    ];

    return (
        <AppLayout>
            <Head title="Dasbor Admin" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Ringkasan Kurikulum Pasanku
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Pantau status validasi konten, kelola bagian, dan aktifkan akun Validator.
                        </p>
                    </div>
                    <TactileButton variant="accent" href="/preview">
                        <Eye className="w-4 h-4" aria-hidden="true" />
                        <span>Buka Mode Pratinjau</span>
                    </TactileButton>
                </div>

                {/* Pipeline 4 kolom */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    {pipelineItems.map((item) => {
                        const Icon = item.Icon;
                        return (
                            <div key={item.key} className={`rounded-[16px] border p-4 space-y-1 ${item.tone}`}>
                                <div className="flex items-center justify-between text-ink-soft">
                                    <span className="text-xs font-bold uppercase tracking-wider">{item.label}</span>
                                    <Icon className="w-4 h-4 shrink-0" aria-hidden="true" />
                                </div>
                                <p className="font-display text-3xl font-bold text-ink">{item.count}</p>
                            </div>
                        );
                    })}
                </div>

                {pipeline_counts.approved > 0 && (
                    <div className="bg-success-tint border-2 border-success rounded-[16px] p-4 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 text-sm font-semibold text-ink">
                            <CheckCircle2 className="w-5 h-5 text-success shrink-0" aria-hidden="true" />
                            <span>
                                Ada {pipeline_counts.approved} paket konten berstatus Disetujui Validator yang siap diterbitkan.
                            </span>
                        </div>
                        <TactileButton variant="success" href="/admin/units">
                            Kelola Penerbitan
                        </TactileButton>
                    </div>
                )}

                {/* Aksi Cepat + Ringkasan Pelajar */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                        <h2 className="font-display text-lg font-bold text-ink">Aksi Cepat</h2>
                        <div className="space-y-2">
                            <Link
                                href="/admin/units"
                                className="flex items-center justify-between min-h-12 px-4 rounded-[12px] bg-surface-soft hover:bg-surface-highlight border border-border-subtle text-sm font-semibold text-ink"
                            >
                                <span className="inline-flex items-center gap-2.5">
                                    <Layers className="w-4 h-4 text-brand" aria-hidden="true" />
                                    Kelola Kurikulum (Bagian, Pelajaran, & Kuis)
                                </span>
                                <ArrowRight className="w-4 h-4 text-ink-soft" aria-hidden="true" />
                            </Link>
                            <Link
                                href="/admin/validators"
                                className="flex items-center justify-between min-h-12 px-4 rounded-[12px] bg-surface-soft hover:bg-surface-highlight border border-border-subtle text-sm font-semibold text-ink"
                            >
                                <span className="inline-flex items-center gap-2.5">
                                    <Users className="w-4 h-4 text-brand" aria-hidden="true" />
                                    Kelola Akun Validator
                                </span>
                                <ArrowRight className="w-4 h-4 text-ink-soft" aria-hidden="true" />
                            </Link>
                        </div>
                    </div>

                    <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                        <h2 className="font-display text-lg font-bold text-ink">Ringkasan Aktivitas</h2>
                        <dl className="grid grid-cols-3 gap-3 pt-1">
                            <div className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                                <dt className="text-xs text-ink-soft">Pelajar</dt>
                                <dd className="font-display text-2xl font-bold text-ink mt-1">
                                    {learner_summary.total_learners}
                                </dd>
                            </div>
                            <div className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                                <dt className="text-xs text-ink-soft">Pelajaran Lulus</dt>
                                <dd className="font-display text-2xl font-bold text-ink mt-1">
                                    {learner_summary.completed_lessons}
                                </dd>
                            </div>
                            <div className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                                <dt className="text-xs text-ink-soft">Validator Aktif</dt>
                                <dd className="font-display text-2xl font-bold text-ink mt-1">
                                    {learner_summary.active_validators}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                {/* Daftar Tindakan Prioritas */}
                <div className="space-y-3">
                    <h2 className="font-display text-lg font-bold text-ink">Tindakan Prioritas</h2>
                    {priority_actions.length === 0 ? (
                        <EmptyState
                            title="Belum ada tindakan mendesak"
                            description="Mulai isi materi pada pelajaran berstatus Draf, lalu ajukan ke Validator untuk pemeriksaan."
                            actionLabel="Buka Daftar Bagian"
                            actionHref="/admin/units"
                        />
                    ) : (
                        <div className="bg-surface border border-border-subtle rounded-[16px] divide-y divide-border-subtle">
                            {priority_actions.map((action) => (
                                <div key={action.id} className="p-4 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-semibold text-ink-soft">
                                            {action.unit_title} ({action.type === 'lesson' ? 'Pelajaran' : 'Kuis Bagian'})
                                        </p>
                                        <p className="font-semibold text-ink">{action.title}</p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <StatusBadge status={action.status} />
                                        <TactileButton variant="neutral" href={action.href} className="min-h-11 px-4 text-xs">
                                            Buka
                                        </TactileButton>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Dashboard.jsx`**
- **Fungsi & Tujuan:** Antarmuka halaman Dasbor Admin yang menyajikan status pipeline kurikulum secara visual, spanduk pengingat penerbitan, pintasan aksi cepat, ringkasan metrik aktivitas, serta daftar tindakan prioritas.
- **Penjelasan Kode:**
  - Menerima props `{ pipeline_counts, priority_actions, learner_summary }` dari `DashboardController@index` dan dibungkus `AppLayout` dengan judul `<Head title="Dasbor Admin" />`.
  - **Header & Mode Pratinjau:** Menampilkan judul halaman dan tombol `TactileButton` bervarian `accent` menuju `/preview` agar Admin dapat langsung menguji pengalaman belajar tanpa mencemari data progres.
  - **Pipeline 4 Kolom:** Memetakan array `pipelineItems` (`draft`, `pending_review`, `changes_requested`, `published`) ke grid responsif `grid-cols-2 lg:grid-cols-4`. Setiap kartu memadukan warna token `@theme` (`bg-surface`, `bg-accent-tint`, `bg-brand-tint`, `bg-success-tint`), ikon Lucide (`Pencil`, `Clock`, `AlertTriangle`, `Globe`), label teks, dan angka besar sehingga informasi status tidak bergantung pada warna saja.
  - **Spanduk Konten Siap Terbit:** Dirender secara kondisional saat `pipeline_counts.approved > 0`, menyorot jumlah paket berstatus `Approved` beserta tautan langsung ke `/admin/units`.
  - **Aksi Cepat & Ringkasan Aktivitas:** Grid 2 kolom yang memasangkan tautan cepat (`/admin/units` dan `/admin/validators` dengan `min-h-12` untuk target sentuh nyaman) dengan elemen semantik `<dl>` berisi 3 kartu angka dari `learner_summary`.
  - **Tindakan Prioritas:** Menampilkan `<EmptyState />` bila `priority_actions.length === 0`, atau daftar kartu berisi judul unit, tipe konten (`Pelajaran` / `Kuis Bagian`), `StatusBadge`, dan tombol `Buka` (`min-h-11`) yang langsung menavigasi ke `action.href`.

### Checkpoint Verifikasi

Pastikan tidak ada error sintaks pada controller dan komponen JSX dapat dirender Vite nantinya:

```bash
php -l app/Http/Controllers/Admin/DashboardController.php
```

---

## Task 8.3: Membangun Manajemen Bagian dan Pelajaran Akordeon

### Tujuan dan Konsep

Admin membutuhkan halaman terpusat untuk melihat hirarki kurikulum: daftar Unit, pelajaran di dalam tiap Unit, dan Kuis Bagian yang berpasangan dengan bagian tersebut. Halaman `/admin/units` menggunakan pola akordeon agar Admin tetap fokus pada bagian yang sedang dikelola, sambil tetap menyediakan aksi cepat: membuat Unit baru (yang otomatis membuatkan kerangka `UnitQuiz` berstatus `draft`), menambah pelajaran draf baru, mengajukan validasi, menerbitkan pelajaran `approved`, hingga menghapus unit atau pelajaran dengan pengamanan relasi dan penomoran ulang otomatis.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/UnitController.php` `[BARU]`
- `resources/js/Pages/Admin/Units.jsx` `[BARU]`

### Langkah dan Kode Lengkap

Buat berkas `app/Http/Controllers/Admin/UnitController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\Vocabulary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(): Response
    {
        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
            'quiz' => fn ($q) => $q->select(['id', 'unit_id', 'title', 'status', 'content_version'])->withCount('questions'),
        ])
            ->orderBy('order_number')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'title' => $unit->title,
                'description' => $unit->description,
                'order_number' => $unit->order_number,
                'status' => $unit->status->value,
                'quiz' => $unit->quiz ? [
                    'id' => $unit->quiz->id,
                    'title' => $unit->quiz->title,
                    'status' => $unit->quiz->status->value,
                    'content_version' => $unit->quiz->content_version,
                    'questions_count' => (int) ($unit->quiz->questions_count ?? 0),
                ] : null,
                'lessons' => $unit->lessons->map(fn (Lesson $lesson) => [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'order_number' => $lesson->order_number,
                    'content_version' => $lesson->content_version,
                    'status' => $lesson->status->value,
                ])->values(),
            ]);

        return Inertia::render('Admin/Units', [
            'units' => $units,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
        ]);

        $nextOrder = DB::transaction(function () use ($validated) {
            $nextOrder = (int) Unit::max('order_number') + 1;

            $unit = Unit::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'order_number' => $nextOrder,
                'status' => ContentStatus::Published,
            ]);

            UnitQuiz::create([
                'unit_id' => $unit->id,
                'title' => "Kuis Bagian {$nextOrder}: {$validated['title']}",
                'description' => "Evaluasi pemahaman seluruh materi pada Bagian {$nextOrder}.",
                'passing_score' => 75.00,
                'content_version' => 1,
                'status' => ContentStatus::Draft,
            ]);

            return $nextOrder;
        });

        return back()->with('success', "Bagian {$nextOrder} berhasil ditambahkan.");
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
        ]);

        $unit->update([
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) && trim($validated['description']) !== ''
                ? trim($validated['description'])
                : null,
        ]);

        return back()->with('success', "Bagian {$unit->order_number} berhasil diperbarui.");
    }

    public function storeLesson(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'order_number' => ['nullable', 'integer', 'min:1'],
        ]);

        $orderNumber = $validated['order_number'] ?? ((int) $unit->lessons()->max('order_number') + 1);

        if ($unit->lessons()->where('order_number', $orderNumber)->exists()) {
            return back()->withErrors([
                'order_number' => "Nomor urut pelajaran {$orderNumber} sudah digunakan pada bagian ini.",
            ]);
        }

        $lesson = $unit->lessons()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'objective' => $validated['objective'] ?? null,
            'order_number' => $orderNumber,
            'content_version' => 1,
            'status' => ContentStatus::Draft,
        ]);

        return redirect()
            ->route('admin.lessons.edit', $lesson)
            ->with('success', 'Pelajaran draf baru berhasil ditambahkan.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        if (Unit::count() <= 1) {
            return back()->withErrors([
                'unit' => 'Minimal harus ada 1 bagian di kurikulum.',
            ]);
        }

        $hasPending = $unit->lessons()->where('status', ContentStatus::PendingReview)->exists()
            || $unit->quiz?->status === ContentStatus::PendingReview;

        if ($hasPending) {
            return back()->withErrors([
                'unit' => 'Unit tidak dapat dihapus karena masih ada pelajaran atau kuis yang menunggu tinjauan Validator.',
            ]);
        }

        DB::transaction(function () use ($unit) {
            Vocabulary::whereIn('first_lesson_id', $unit->lessons()->pluck('id'))->delete();
            $unit->delete();

            Unit::orderBy('order_number')->get()->each(function (Unit $remaining, int $index) {
                $targetOrder = $index + 1;
                if ($remaining->order_number !== $targetOrder) {
                    $remaining->update(['order_number' => $targetOrder]);
                }
            });
        });

        return back()->with('success', 'Unit berhasil dihapus.');
    }

    public function destroyLesson(Lesson $lesson): RedirectResponse
    {
        if ($lesson->status === ContentStatus::PendingReview) {
            return back()->withErrors([
                'lesson' => 'Pelajaran yang sedang menunggu tinjauan Validator tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($lesson) {
            $unit = $lesson->unit;
            Vocabulary::where('first_lesson_id', $lesson->id)->delete();
            $lesson->delete();

            $unit->lessons()->orderBy('order_number')->get()->each(function (Lesson $remaining, int $index) {
                $targetOrder = $index + 1;
                if ($remaining->order_number !== $targetOrder) {
                    $remaining->update(['order_number' => $targetOrder]);
                }
            });
        });

        return back()->with('success', 'Pelajaran berhasil dihapus.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/UnitController.php`**
- **Fungsi & Tujuan:** Mengelola struktur hierarki kurikulum di `/admin/units` — menampilkan daftar Bagian (`Unit`), pelajaran di dalamnya (`Lesson`), serta ringkasan Kuis Bagian (`UnitQuiz`), termasuk operasi tambah/ubah/hapus Unit dan tambah/hapus Pelajaran secara aman.
- **Penjelasan Kode:**
  - `index()`: Memuat semua `Unit` berurutan menurut `order_number` beserta pelajaran terurut dan ringkasan kuis (termasuk jumlah soalnya), lalu memetakan payload eksplisit untuk komponen `Admin/Units`.
  - `store(Request $request)`: Memvalidasi `title` (wajib, maks 200 karakter) dan `description` (opsional), lalu membuat `Unit` baru berstatus `ContentStatus::Published` sekaligus satu kerangka `UnitQuiz` pendamping berstatus `ContentStatus::Draft` dengan `passing_score` `75.00` dan `content_version` `1`.
  - `update(Request $request, Unit $unit)`: Memvalidasi dan menormalisasi (`trim`) judul serta deskripsi bagian; string deskripsi kosong diubah menjadi `null`.
  - `storeLesson(Request $request, Unit $unit)`: Memvalidasi metadata pelajaran baru (`title`, `description`, `objective`, `order_number` opsional). Jika `order_number` tidak dikirim, dihitung otomatis dari `max('order_number') + 1`. Menolak jika nomor urut bentrok pada unit yang sama, membuat `Lesson` berstatus `ContentStatus::Draft` versi `1`, lalu langsung mengarahkan Admin ke rute `admin.lessons.edit` agar bisa langsung mengisi materi.
  - `destroy(Unit $unit)`: Melindungi integritas kurikulum dengan dua guard: menolak hapus jika total unit `<= 1`, serta menolak jika ada pelajaran atau kuis pada unit tersebut yang berstatus `ContentStatus::PendingReview`. Jika aman, menghapus kosakata yang terkait `first_lesson_id`, menghapus unit, dan merapikan ulang `order_number` unit tersisa mulai dari `1`.
  - `destroyLesson(Lesson $lesson)`: Menolak penghapusan apabila pelajaran berstatus `ContentStatus::PendingReview`. Jika aman, menghapus kosakata dengan `first_lesson_id` milik pelajaran tersebut, menghapus pelajaran, lalu merapikan ulang `order_number` pelajaran tersisa pada unit yang sama.
- **Breakdown Query & Transaksi:**
  - `index()`: Menjalankan `Unit::with(['lessons' => fn ($q) => $q->orderBy('order_number'), 'quiz' => fn ($q) => $q->select(['id', 'unit_id', 'title', 'status', 'content_version'])->withCount('questions')])->orderBy('order_number')->get()`. Penggunaan `withCount('questions')` pada relasi `quiz` menghasilkan subquery `COUNT(*)` tanpa memuat seluruh baris soal kuis, dan proyeksi `select(...)` menjaga payload tetap ringan.
  - `store()`: Membungkus `Unit::max('order_number') + 1`, `Unit::create(...)`, dan `UnitQuiz::create(...)` dalam satu `DB::transaction()` agar setiap Unit baru dijamin memiliki pasangan `UnitQuiz` secara atomik.
  - `storeLesson()`: Mengeksekusi `$unit->lessons()->max('order_number')` untuk penomoran otomatis dan `$unit->lessons()->where('order_number', $orderNumber)->exists()` untuk mencegah duplikasi urutan sebelum `$unit->lessons()->create(...)`.
  - `destroy()`: Mengecek `Unit::count() <= 1` serta `$unit->lessons()->where('status', ContentStatus::PendingReview)->exists()`. Di dalam `DB::transaction()`, menjalankan `Vocabulary::whereIn('first_lesson_id', $unit->lessons()->pluck('id'))->delete()`, `$unit->delete()`, lalu iterasi `Unit::orderBy('order_number')->get()` untuk memperbarui `order_number` yang bergeser (`re-indexing`).
  - `destroyLesson()`: Di dalam `DB::transaction()`, menghapus `Vocabulary::where('first_lesson_id', $lesson->id)->delete()`, menjalankan `$lesson->delete()`, lalu melakukan *re-indexing* pada `$unit->lessons()->orderBy('order_number')->get()` agar urutan pelajaran tetap rapat tanpa celah.

Selanjutnya, buat berkas `resources/js/Pages/Admin/Units.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Plus,
    Send,
    Globe,
    Pencil,
    AlertCircle,
    Trophy,
    ChevronDown,
    ChevronUp,
    Trash2,
} from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';

export default function Units({ units }) {
    const { errors } = usePage().props;
    const [showNewUnitForm, setShowNewUnitForm] = useState(false);
    const [activeUnitId, setActiveUnitId] = useState(null);
    const [editingUnitId, setEditingUnitId] = useState(null);
    const [expandedIds, setExpandedIds] = useState(() => (units[0]?.id ? [units[0].id] : []));

    const newUnitForm = useForm({
        title: '',
        description: '',
    });

    const editUnitForm = useForm({
        title: '',
        description: '',
    });

    const newLessonForm = useForm({
        title: '',
        description: '',
        objective: '',
    });

    const toggleExpand = (unitId) => {
        setExpandedIds((prev) =>
            prev.includes(unitId) ? prev.filter((id) => id !== unitId) : [...prev, unitId]
        );
    };

    const handleCreateUnit = (e) => {
        e.preventDefault();
        newUnitForm.post('/admin/units', {
            preserveScroll: true,
            onSuccess: () => {
                newUnitForm.reset();
                setShowNewUnitForm(false);
            },
        });
    };

    const startEditUnit = (unit) => {
        if (editingUnitId === unit.id) {
            setEditingUnitId(null);
            return;
        }
        setActiveUnitId(null);
        editUnitForm.clearErrors();
        editUnitForm.setData({
            title: unit.title,
            description: unit.description || '',
        });
        setEditingUnitId(unit.id);
    };

    const handleUpdateUnit = (e, unitId) => {
        e.preventDefault();
        editUnitForm.put(`/admin/units/${unitId}`, {
            preserveScroll: true,
            onSuccess: () => setEditingUnitId(null),
        });
    };

    const handleCreateLesson = (e, unitId) => {
        e.preventDefault();
        newLessonForm.post(`/admin/units/${unitId}/lessons`, {
            onSuccess: () => {
                newLessonForm.reset();
                setActiveUnitId(null);
            },
        });
    };

    const handleDeleteUnit = (unit) => {
        if (!window.confirm(`Hapus Bagian ${unit.order_number}: "${unit.title}" beserta seluruh pelajaran dan kuis di dalamnya?`)) {
            return;
        }
        router.delete(`/admin/units/${unit.id}`, { preserveScroll: true });
    };

    const handleDeleteLesson = (unitOrder, lesson) => {
        if (!window.confirm(`Hapus Pelajaran ${unitOrder}.${lesson.order_number}: "${lesson.title}"?`)) {
            return;
        }
        router.delete(`/admin/lessons/${lesson.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="Kurikulum & Bagian" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Kurikulum & Bagian
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Kelola seluruh bagian, pelajaran, dan kuis bagian dalam satu tampilan ringkas.
                        </p>
                    </div>
                    <TactileButton
                        variant="brand"
                        onClick={() => setShowNewUnitForm((prev) => !prev)}
                    >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        <span>Tambah Bagian</span>
                    </TactileButton>
                </div>

                {(errors.unit || errors.lesson) && (
                    <div
                        role="alert"
                        className="p-4 rounded-[16px] bg-brand-tint border border-brand text-sm font-semibold text-brand flex items-center gap-2.5"
                    >
                        <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                        <span>{errors.unit || errors.lesson}</span>
                    </div>
                )}

                {showNewUnitForm && (
                    <form
                        onSubmit={handleCreateUnit}
                        className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4"
                    >
                        <h2 className="font-display text-lg font-bold text-ink">Tambah Bagian Baru</h2>
                        <div className="space-y-3">
                            <div>
                                <label htmlFor="new_unit_title" className="block text-sm font-semibold text-ink mb-1">
                                    Judul Bagian
                                </label>
                                <input
                                    id="new_unit_title"
                                    type="text"
                                    value={newUnitForm.data.title}
                                    onChange={(e) => newUnitForm.setData('title', e.target.value)}
                                    placeholder="Contoh: Kegiatan di Pasar"
                                    className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                    required
                                />
                                {newUnitForm.errors.title && (
                                    <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                        <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                        <span>{newUnitForm.errors.title}</span>
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="new_unit_desc" className="block text-sm font-semibold text-ink mb-1">
                                    Deskripsi Singkat (opsional)
                                </label>
                                <textarea
                                    id="new_unit_desc"
                                    rows={2}
                                    value={newUnitForm.data.description}
                                    onChange={(e) => newUnitForm.setData('description', e.target.value)}
                                    placeholder="Gambaran materi yang dipelajari pada bagian ini"
                                    className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                />
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2 justify-end">
                            <TactileButton
                                variant="neutral"
                                onClick={() => {
                                    newUnitForm.reset();
                                    setShowNewUnitForm(false);
                                }}
                            >
                                Batal
                            </TactileButton>
                            <TactileButton type="submit" variant="brand" disabled={newUnitForm.processing}>
                                {newUnitForm.processing ? 'Menyimpan...' : 'Simpan Bagian'}
                            </TactileButton>
                        </div>
                    </form>
                )}

                <div className="space-y-4">
                    {units.map((unit) => {
                        const publishedCount = unit.lessons.filter((l) => l.status === 'published').length;
                        const isExpanded = expandedIds.includes(unit.id);
                        const quizQuestionsCount = unit.quiz?.questions_count ?? 0;
                        const hasPendingReview = unit.lessons.some((l) => l.status === 'pending_review')
                            || unit.quiz?.status === 'pending_review';

                        return (
                            <section
                                key={unit.id}
                                className="bg-surface border border-border-subtle rounded-[20px] overflow-hidden"
                            >
                                <button
                                    type="button"
                                    aria-expanded={isExpanded}
                                    onClick={() => toggleExpand(unit.id)}
                                    className="w-full tactile-brand px-5 py-4 flex items-center justify-between gap-3 text-left"
                                >
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold uppercase tracking-wider text-white/90">
                                            BAGIAN {unit.order_number} | {publishedCount} / {unit.lessons.length} Pelajaran Terbit | Kuis: {quizQuestionsCount}/15-20 soal
                                        </p>
                                        <h2 className="font-display text-xl font-bold text-white truncate">
                                            {unit.title}
                                        </h2>
                                    </div>
                                    <span className="inline-flex items-center gap-1.5 min-h-11 px-3 rounded-[12px] bg-white/15 text-white text-xs font-bold shrink-0">
                                        <span>{isExpanded ? 'Tutup' : 'Lihat'}</span>
                                        {isExpanded ? (
                                            <ChevronUp className="w-4 h-4" aria-hidden="true" />
                                        ) : (
                                            <ChevronDown className="w-4 h-4" aria-hidden="true" />
                                        )}
                                    </span>
                                </button>

                                {isExpanded && (
                                    <div>
                                        <div className="px-5 py-3.5 bg-surface-soft border-b border-border-subtle flex flex-wrap items-center justify-between gap-3">
                                            <p className="text-xs sm:text-sm text-ink-soft">
                                                {unit.description || 'Belum ada deskripsi untuk bagian ini.'}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-2 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => startEditUnit(unit)}
                                                    className="inline-flex items-center gap-1.5 min-h-11 px-3.5 rounded-[12px] bg-surface border border-border-control text-ink text-xs font-bold hover:bg-surface-highlight"
                                                >
                                                    <Pencil className="w-4 h-4" aria-hidden="true" />
                                                    <span>Edit Bagian</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setEditingUnitId(null);
                                                        setActiveUnitId(activeUnitId === unit.id ? null : unit.id);
                                                    }}
                                                    className="inline-flex items-center gap-1.5 min-h-11 px-3.5 rounded-[12px] bg-surface border border-border-control text-ink text-xs font-bold hover:bg-surface-highlight"
                                                >
                                                    <Plus className="w-4 h-4" aria-hidden="true" />
                                                    <span>Tambah Pelajaran Draf</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={units.length <= 1 || hasPendingReview}
                                                    onClick={() => handleDeleteUnit(unit)}
                                                    className="inline-flex items-center gap-1.5 min-h-11 px-3.5 rounded-[12px] bg-brand-tint text-brand text-xs font-bold hover:opacity-90 disabled:opacity-40"
                                                >
                                                    <Trash2 className="w-4 h-4" aria-hidden="true" />
                                                    <span>Hapus Bagian</span>
                                                </button>
                                            </div>
                                        </div>

                                        {editingUnitId === unit.id && (
                                            <form
                                                onSubmit={(e) => handleUpdateUnit(e, unit.id)}
                                                className="p-4 sm:p-5 bg-surface-soft border-b border-border-subtle space-y-3"
                                            >
                                                <h3 className="font-semibold text-sm text-ink">
                                                    Ubah Bagian {unit.order_number}
                                                </h3>
                                                <div>
                                                    <label
                                                        htmlFor={`edit_unit_title_${unit.id}`}
                                                        className="block text-xs font-semibold text-ink mb-1"
                                                    >
                                                        Judul Bagian
                                                    </label>
                                                    <input
                                                        id={`edit_unit_title_${unit.id}`}
                                                        type="text"
                                                        value={editUnitForm.data.title}
                                                        onChange={(e) => editUnitForm.setData('title', e.target.value)}
                                                        placeholder="Judul bagian"
                                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                                        required
                                                    />
                                                    {editUnitForm.errors.title && (
                                                        <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                                            <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                                            <span>{editUnitForm.errors.title}</span>
                                                        </p>
                                                    )}
                                                </div>
                                                <div>
                                                    <label
                                                        htmlFor={`edit_unit_desc_${unit.id}`}
                                                        className="block text-xs font-semibold text-ink mb-1"
                                                    >
                                                        Deskripsi Singkat (opsional)
                                                    </label>
                                                    <textarea
                                                        id={`edit_unit_desc_${unit.id}`}
                                                        rows={2}
                                                        value={editUnitForm.data.description}
                                                        onChange={(e) => editUnitForm.setData('description', e.target.value)}
                                                        placeholder="Gambaran materi yang dipelajari pada bagian ini"
                                                        className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                                    />
                                                </div>
                                                <div className="flex gap-2 justify-end">
                                                    <TactileButton variant="neutral" onClick={() => setEditingUnitId(null)}>
                                                        Batal
                                                    </TactileButton>
                                                    <TactileButton type="submit" variant="brand" disabled={editUnitForm.processing}>
                                                        {editUnitForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                                                    </TactileButton>
                                                </div>
                                            </form>
                                        )}

                                        {activeUnitId === unit.id && (
                                            <form
                                                onSubmit={(e) => handleCreateLesson(e, unit.id)}
                                                className="p-4 sm:p-5 bg-surface-soft border-b border-border-subtle space-y-3"
                                            >
                                                <h3 className="font-semibold text-sm text-ink">
                                                    Pelajaran Draf Baru di Bagian {unit.order_number}
                                                </h3>
                                                <div>
                                                    <label
                                                        htmlFor={`new_title_${unit.id}`}
                                                        className="block text-xs font-semibold text-ink mb-1"
                                                    >
                                                        Judul Pelajaran
                                                    </label>
                                                    <input
                                                        id={`new_title_${unit.id}`}
                                                        type="text"
                                                        value={newLessonForm.data.title}
                                                        onChange={(e) => newLessonForm.setData('title', e.target.value)}
                                                        placeholder="Judul pelajaran"
                                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                                        required
                                                    />
                                                    {newLessonForm.errors.title && (
                                                        <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                                            <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                                            <span>{newLessonForm.errors.title}</span>
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex gap-2 justify-end">
                                                    <TactileButton variant="neutral" onClick={() => setActiveUnitId(null)}>
                                                        Batal
                                                    </TactileButton>
                                                    <TactileButton type="submit" variant="brand" disabled={newLessonForm.processing}>
                                                        Simpan Draf
                                                    </TactileButton>
                                                </div>
                                            </form>
                                        )}

                                        <div className="divide-y divide-border-subtle">
                                            {unit.lessons.length === 0 ? (
                                                <div className="px-5 py-4 text-sm text-ink-soft">
                                                    Bagian ini belum memiliki pelajaran. Klik Tambah Pelajaran Draf di atas untuk mulai mengisi materi.
                                                </div>
                                            ) : (
                                                unit.lessons.map((lesson) => (
                                                    <div
                                                        key={lesson.id}
                                                        className="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                                                    >
                                                        <div className="space-y-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="text-xs font-bold text-ink-soft">
                                                                    Pelajaran {unit.order_number}.{lesson.order_number} (v{lesson.content_version})
                                                                </span>
                                                                <StatusBadge status={lesson.status} />
                                                            </div>
                                                            <p className="font-semibold text-ink">{lesson.title}</p>
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <TactileButton
                                                                variant="neutral"
                                                                href={`/admin/lessons/${lesson.id}`}
                                                                className="min-h-11 px-3.5 text-xs"
                                                            >
                                                                <Pencil className="w-3.5 h-3.5" aria-hidden="true" />
                                                                <span>Kelola</span>
                                                            </TactileButton>

                                                            {(lesson.status === 'draft' || lesson.status === 'changes_requested') && (
                                                                <TactileButton
                                                                    variant="accent"
                                                                    onClick={() => router.post(`/admin/lessons/${lesson.id}/submit-review`)}
                                                                    className="min-h-11 px-3.5 text-xs"
                                                                >
                                                                    <Send className="w-3.5 h-3.5" aria-hidden="true" />
                                                                    <span>Ajukan Validasi</span>
                                                                </TactileButton>
                                                            )}

                                                            {lesson.status === 'approved' && (
                                                                <TactileButton
                                                                    variant="success"
                                                                    onClick={() => router.post(`/admin/lessons/${lesson.id}/publish`)}
                                                                    className="min-h-11 px-3.5 text-xs"
                                                                >
                                                                    <Globe className="w-3.5 h-3.5" aria-hidden="true" />
                                                                    <span>Terbitkan</span>
                                                                </TactileButton>
                                                            )}

                                                            <button
                                                                type="button"
                                                                disabled={lesson.status === 'pending_review'}
                                                                onClick={() => handleDeleteLesson(unit.order_number, lesson)}
                                                                aria-label={`Hapus ${lesson.title}`}
                                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] bg-brand-tint text-brand text-xs font-bold hover:opacity-90 disabled:opacity-40"
                                                            >
                                                                <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                                                                <span>Hapus</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))
                                            )}

                                            {unit.quiz && (
                                                <div className="px-5 py-3.5 bg-surface-soft flex flex-wrap items-center justify-between gap-3">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Trophy className="w-4 h-4 text-accent-lip" aria-hidden="true" />
                                                        <span className="text-sm font-bold text-ink">{unit.quiz.title}</span>
                                                        <StatusBadge status={unit.quiz.status} />
                                                        <span className="text-xs font-semibold text-ink-soft">
                                                            ({quizQuestionsCount} / 15-20 soal)
                                                        </span>
                                                    </div>
                                                    <TactileButton
                                                        variant="neutral"
                                                        href={`/admin/quizzes?unit_id=${unit.id}`}
                                                        className="min-h-11 px-3.5 text-xs"
                                                    >
                                                        Kelola Kuis Bagian
                                                    </TactileButton>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                )}
                            </section>
                        );
                    })}
                </div>
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Units.jsx`**
- **Fungsi & Tujuan:** Antarmuka akordeon Manajemen Kurikulum (`/admin/units`) yang memungkinkan Admin melihat struktur Bagian, Pelajaran, dan Kuis dalam satu layar tanpa perpindahan halaman yang berlebihan.
- **Penjelasan Kode:**
  - **State & Form Inertia:** Menggunakan `usePage().props` untuk membaca `errors.unit` / `errors.lesson` dari server; `showNewUnitForm` (toggle form tambah bagian), `activeUnitId` (unit yang sedang membuka form tambah pelajaran draf), `editingUnitId` (unit yang sedang disunting metadata-nya), dan `expandedIds` (daftar ID akordeon yang terbuka, diinisialisasi otomatis membuka `units[0].id`). Tiga instance `useForm` terpisah (`newUnitForm`, `editUnitForm`, `newLessonForm`) memastikan state dan error validasi tiap formulir tidak saling menimpa.
  - **Handler Aksi:**
    - `toggleExpand(unitId)`: Menambah/menghapus ID unit dari `expandedIds`.
    - `handleCreateUnit`: Mengirim `POST /admin/units` dengan `preserveScroll: true` lalu mereset dan menutup formulir.
    - `startEditUnit` & `handleUpdateUnit`: Mengisi `editUnitForm` dengan data unit terpilih (sekaligus menutup form tambah pelajaran agar tidak bertumpuk) dan mengirim `PUT /admin/units/${unitId}`.
    - `handleCreateLesson`: Mengirim `POST /admin/units/${unitId}/lessons`.
    - `handleDeleteUnit` & `handleDeleteLesson`: Menampilkan konfirmasi `window.confirm` sebelum memanggil `router.delete(...)` dengan `preserveScroll: true`.
  - **Tampilan Akordeon & Aksesibilitas:** Header setiap bagian adalah `<button type="button" aria-expanded={isExpanded}>` dengan gaya `tactile-brand` yang menampilkan ringkasan progres (`publishedCount / total`, jumlah soal kuis `/15-20 soal`) serta ikon `ChevronUp`/`ChevronDown`. Di dalam panel yang terbuka tersedia toolbar unit (`Edit Bagian`, `Tambah Pelajaran Draf`, `Hapus Bagian` yang otomatis `disabled` saat `units.length <= 1 || hasPendingReview`), daftar baris pelajaran dengan `StatusBadge`, tombol kontekstual sesuai status (`Kelola`, `Ajukan Validasi` untuk `draft`/`changes_requested`, `Terbitkan` untuk `approved`, dan `Hapus` yang `disabled` saat `pending_review`), serta baris ringkasan `UnitQuiz` yang mengarah ke `/admin/quizzes?unit_id=${unit.id}`. Seluruh tombol aksi mematuhi target sentuh minimal `44px` (`min-h-11`).

### Checkpoint Verifikasi

Pastikan controller bebas error sintaks PHP:

```bash
php -l app/Http/Controllers/Admin/UnitController.php
```

---

## Task 8.4: Membangun Editor Pelajaran Terpadu (`LessonBuilder`)

### Tujuan dan Konsep

`LessonBuilder` (`/admin/lessons/{lesson}`) adalah ruang kerja utama Admin untuk menyusun isi sebuah pelajaran secara utuh di satu halaman: mengedit metadata pelajaran, menambah aktivitas bertipe `material` atau `exercise`, mengatur ulang urutan aktivitas (Naik/Turun), mengisi materi beserta daftar kosakata dan contoh kalimat, mengelola daftar soal latihan menggunakan komponen `QuestionEditor`, serta mengelola siklus tinjauan (mengajukan validasi, membatalkan pengajuan, atau menerbitkan pelajaran yang sudah `approved`).

Seluruh aksi edit pada `LessonBuilderController` terlebih dahulu memanggil `ContentValidationService::prepareForEdit()` sehingga pelajaran berstatus `pending_review` terkunci keras di server, sedangkan pelajaran `published` otomatis naik versi (`content_version + 1`) dan kembali ke `draft`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/LessonBuilderController.php` `[BARU]`
- `resources/js/Pages/Admin/LessonBuilder.jsx` `[BARU]`

### Langkah dan Kode Lengkap

Buat berkas `app/Http/Controllers/Admin/LessonBuilderController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveQuestionRequest;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\MaterialExample;
use App\Models\Vocabulary;
use App\Services\ContentValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LessonBuilderController extends Controller
{
    public function __construct(private ContentValidationService $validationService)
    {
    }

    public function edit(Lesson $lesson): Response
    {
        $lesson->load([
            'unit:id,title,order_number',
            'activities' => fn ($q) => $q->orderBy('order_number'),
            'activities.material.vocabularies',
            'activities.material.examples',
            'activities.questions.answerKey',
            'contentReviews' => fn ($q) => $q->with('reviewer:id,full_name')->orderByDesc('submitted_at')->limit(5),
        ]);

        $activities = $lesson->activities->map(fn (LessonActivity $activity) => [
            'id' => $activity->id,
            'activity_type' => $activity->activity_type->value,
            'title' => $activity->title,
            'instruction' => $activity->instruction,
            'order_number' => $activity->order_number,
            'is_required' => $activity->is_required,
            'material' => $activity->material ? [
                'id' => $activity->material->id,
                'content' => $activity->material->content,
                'explanation' => $activity->material->explanation,
                'estimated_duration' => $activity->material->estimated_duration,
                'vocabularies' => $activity->material->vocabularies->map(fn (Vocabulary $v) => [
                    'id' => $v->id,
                    'pasan_word' => $v->pasan_word,
                    'indonesian_meaning' => $v->indonesian_meaning,
                    'category' => $v->category,
                    'source_note' => $v->source_note,
                    'validation_status' => $v->validation_status->value,
                ])->values(),
                'examples' => $activity->material->examples->map(fn (MaterialExample $ex) => [
                    'id' => $ex->id,
                    'pasan_text' => $ex->pasan_text,
                    'indonesian_translation' => $ex->indonesian_translation,
                    'order_number' => $ex->order_number,
                ])->values(),
            ] : null,
            'questions' => $activity->questions->map(fn (LessonQuestion $q) => [
                'id' => $q->id,
                'question_type' => $q->question_type->value,
                'question_text' => $q->question_text,
                'question_data' => $q->question_data,
                'answer_key' => $q->answerKey?->answer_key ?? [],
                'explanation' => $q->explanation,
                'points' => $q->points,
                'order_number' => $q->order_number,
            ])->values(),
        ])->values();

        return Inertia::render('Admin/LessonBuilder', [
            'lesson' => [
                'id' => $lesson->id,
                'unit_id' => $lesson->unit_id,
                'unit_title' => $lesson->unit?->title,
                'unit_order' => $lesson->unit?->order_number,
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'order_number' => $lesson->order_number,
                'content_version' => $lesson->content_version,
                'status' => $lesson->status->value,
            ],
            'activities' => $activities,
            'is_locked' => $lesson->status === ContentStatus::PendingReview,
            'reviews' => $lesson->contentReviews->map(fn ($r) => [
                'id' => $r->id,
                'status' => $r->status->value,
                'review_note' => $r->review_note,
                'reviewer_name' => $r->reviewer?->full_name,
                'submitted_at' => $r->submitted_at?->toDateTimeString(),
                'reviewed_at' => $r->reviewed_at?->toDateTimeString(),
            ])->values(),
        ]);
    }

    public function update(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->validationService->prepareForEdit($lesson);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
        ]);

        $lesson->update($validated);

        return back()->with('success', 'Identitas pelajaran berhasil diperbarui.');
    }

    public function storeActivity(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->validationService->prepareForEdit($lesson);

        $validated = $request->validate([
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'title' => ['required', 'string', 'max:200'],
            'instruction' => ['nullable', 'string'],
            'is_required' => ['boolean'],
        ]);

        DB::transaction(function () use ($lesson, $validated) {
            $nextOrder = (int) $lesson->activities()->max('order_number') + 1;
            $activity = $lesson->activities()->create([
                'activity_type' => $validated['activity_type'],
                'title' => $validated['title'],
                'instruction' => $validated['instruction'] ?? null,
                'order_number' => $nextOrder,
                'is_required' => $validated['is_required'] ?? true,
            ]);

            if ($activity->activity_type === ActivityType::Material) {
                $activity->material()->create([
                    'content' => '',
                    'explanation' => null,
                    'estimated_duration' => 60,
                ]);
            }
        });

        return back()->with('success', 'Aktivitas baru berhasil ditambahkan.');
    }

    public function destroyActivity(LessonActivity $activity): RedirectResponse
    {
        $lesson = $activity->lesson;
        $this->validationService->prepareForEdit($lesson);

        DB::transaction(function () use ($activity, $lesson) {
            $activity->delete();
            $remaining = $lesson->activities()->orderBy('order_number')->get();
            foreach ($remaining as $index => $item) {
                $item->update(['order_number' => $index + 1]);
            }
        });

        return back()->with('success', 'Aktivitas berhasil dihapus.');
    }

    public function reorderActivities(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->validationService->prepareForEdit($lesson);

        $validated = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['required', 'uuid'],
        ]);

        DB::transaction(function () use ($lesson, $validated) {
            foreach ($validated['ordered_ids'] as $index => $activityId) {
                $lesson->activities()
                    ->where('id', $activityId)
                    ->update(['order_number' => $index + 1]);
            }
        });

        return back()->with('success', 'Urutan aktivitas berhasil disimpan.');
    }

    public function updateMaterial(Request $request, LessonActivity $activity): RedirectResponse
    {
        if ($activity->activity_type !== ActivityType::Material) {
            throw ValidationException::withMessages([
                'activity' => 'Konten materi hanya dapat disimpan pada aktivitas bertipe Materi.',
            ]);
        }

        $lesson = $activity->lesson;
        $this->validationService->prepareForEdit($lesson);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'instruction' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'explanation' => ['nullable', 'string'],
            'estimated_duration' => ['nullable', 'integer', 'min:10'],
            'vocabularies' => ['array'],
            'vocabularies.*.pasan_word' => ['required', 'string', 'max:200'],
            'vocabularies.*.indonesian_meaning' => ['required', 'string', 'max:255'],
            'vocabularies.*.category' => ['nullable', 'string', 'max:100'],
            'vocabularies.*.source_note' => ['nullable', 'string'],
            'examples' => ['array'],
            'examples.*.pasan_text' => ['required', 'string'],
            'examples.*.indonesian_translation' => ['required', 'string'],
        ]);

        DB::transaction(function () use ($activity, $lesson, $validated) {
            $activityUpdates = [];
            if (! empty($validated['title'])) {
                $activityUpdates['title'] = $validated['title'];
            }
            if (array_key_exists('instruction', $validated)) {
                $activityUpdates['instruction'] = $validated['instruction'] ?: null;
            }
            if ($activityUpdates !== []) {
                $activity->update($activityUpdates);
            }

            $material = $activity->material()->updateOrCreate(
                ['activity_id' => $activity->id],
                [
                    'content' => $validated['content'],
                    'explanation' => $validated['explanation'] ?? null,
                    'estimated_duration' => $validated['estimated_duration'] ?? 60,
                ]
            );

            $existingPivotIds = $material->vocabularies()->pluck('material_vocabularies.id', 'vocabularies.id');
            $syncVocabs = [];
            foreach ($validated['vocabularies'] ?? [] as $index => $vocabData) {
                $vocab = Vocabulary::firstOrCreate(
                    [
                        'first_lesson_id' => $lesson->id,
                        'pasan_word' => trim($vocabData['pasan_word']),
                        'indonesian_meaning' => trim($vocabData['indonesian_meaning']),
                    ],
                    [
                        'unit_id' => $lesson->unit_id,
                        'category' => $vocabData['category'] ?? null,
                        'source_note' => $vocabData['source_note'] ?? null,
                        'validation_status' => ContentStatus::Draft,
                    ]
                );
                $syncVocabs[$vocab->id] = [
                    'id' => $existingPivotIds[$vocab->id] ?? Str::uuid()->toString(),
                    'order_number' => $index + 1,
                ];
            }
            $material->vocabularies()->sync($syncVocabs);

            $material->examples()->delete();
            foreach ($validated['examples'] ?? [] as $index => $exampleData) {
                $material->examples()->create([
                    'pasan_text' => $exampleData['pasan_text'],
                    'indonesian_translation' => $exampleData['indonesian_translation'],
                    'order_number' => $index + 1,
                ]);
            }
        });

        return back()->with('success', 'Materi, kosakata, dan contoh kalimat berhasil disimpan.');
    }

    public function storeQuestion(SaveQuestionRequest $request, LessonActivity $activity): RedirectResponse
    {
        if ($activity->activity_type !== ActivityType::Exercise) {
            throw ValidationException::withMessages([
                'activity' => 'Soal latihan hanya dapat ditambahkan pada aktivitas bertipe Latihan.',
            ]);
        }

        $lesson = $activity->lesson;
        $this->validationService->prepareForEdit($lesson);

        $validated = $request->validated();

        DB::transaction(function () use ($activity, $validated) {
            $nextOrder = (int) $activity->questions()->max('order_number') + 1;
            $question = $activity->questions()->create([
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
                'order_number' => $nextOrder,
            ]);

            $question->answerKey()->create([
                'answer_key' => $validated['answer_key'],
            ]);
        });

        return back()->with('success', 'Soal latihan berhasil ditambahkan.');
    }

    public function updateQuestion(SaveQuestionRequest $request, LessonQuestion $question): RedirectResponse
    {
        $lesson = $question->activity->lesson;
        $this->validationService->prepareForEdit($lesson);

        $validated = $request->validated();

        DB::transaction(function () use ($question, $validated) {
            $question->update([
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
            ]);

            $question->answerKey()->updateOrCreate(
                ['question_id' => $question->id],
                ['answer_key' => $validated['answer_key']]
            );
        });

        return back()->with('success', 'Soal latihan berhasil diperbarui.');
    }

    public function destroyQuestion(LessonQuestion $question): RedirectResponse
    {
        $activity = $question->activity;
        $lesson = $activity->lesson;
        $this->validationService->prepareForEdit($lesson);

        DB::transaction(function () use ($question, $activity) {
            $question->delete();
            $remaining = $activity->questions()->orderBy('order_number')->get();
            foreach ($remaining as $index => $item) {
                $item->update(['order_number' => $index + 1]);
            }
        });

        return back()->with('success', 'Soal latihan berhasil dihapus.');
    }

    public function submitReview(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->validationService->submitForReview($lesson, $request->user()->profile);

        return back()->with('success', 'Pelajaran berhasil diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(Lesson $lesson): RedirectResponse
    {
        $this->validationService->cancelReview($lesson);

        return back()->with('success', 'Pengajuan tinjauan dibatalkan. Pelajaran kembali ke status Draf.');
    }

    public function publish(Lesson $lesson): RedirectResponse
    {
        $this->validationService->publish($lesson);

        return back()->with('success', 'Pelajaran berhasil diterbitkan ke Pelajar.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/LessonBuilderController.php`**
- **Fungsi & Tujuan:** Controller utama ruang kerja `LessonBuilder` (`/admin/lessons/{lesson}`) yang menangani seluruh siklus penyuntingan pelajaran — metadata, CRUD & pengurutan aktivitas, pengelolaan konten materi (kosakata + contoh kalimat), CRUD soal latihan beserta kunci jawabannya, serta transisi status validasi dan penerbitan.
- **Penjelasan Kode:**
  - `__construct(private ContentValidationService $validationService)`: Menyuntikkan `ContentValidationService` agar seluruh aksi mutasi konsisten menegakkan aturan penguncian `PendingReview` dan kenaikan `content_version` saat menyunting konten `Published`.
  - `edit(Lesson $lesson)`: Memuat detail pelajaran lengkap dengan relasi unit, aktivitas terurut, materi (kosakata & contoh), soal + `answerKey` (aman di sini karena rute terproteksi `role:admin`, berbeda dengan controller Learner yang melarang eager-load `answerKey`), serta 5 riwayat tinjauan terakhir (`contentReviews`). Mengembalikan props `lesson`, `activities`, `is_locked` (`$lesson->status === ContentStatus::PendingReview`), dan `reviews` ke halaman `Admin/LessonBuilder`.
  - `update(Request $request, Lesson $lesson)`: Memanggil `prepareForEdit($lesson)`, memvalidasi `title`, `description`, `objective`, lalu memperbarui identitas pelajaran.
  - `storeActivity(Request $request, Lesson $lesson)`: Memanggil `prepareForEdit($lesson)`, memvalidasi `activity_type` (`ActivityType` enum), `title`, `instruction`, `is_required`, menambahkan aktivitas di urutan terakhir, dan otomatis membuat baris kosong `material` (`estimated_duration: 60`) bila tipenya `ActivityType::Material`.
  - `destroyActivity(LessonActivity $activity)`: Memanggil `prepareForEdit($lesson)`, menghapus aktivitas, lalu menomori ulang `order_number` aktivitas tersisa mulai dari `1`.
  - `reorderActivities(Request $request, Lesson $lesson)`: Memanggil `prepareForEdit($lesson)`, memvalidasi array UUID `ordered_ids`, lalu memperbarui `order_number` setiap aktivitas sesuai posisi indeksnya.
  - `updateMaterial(Request $request, LessonActivity $activity)`: Menjaga guard bahwa `$activity->activity_type === ActivityType::Material` (melempar `ValidationException` bila salah tipe), memanggil `prepareForEdit($lesson)`, memvalidasi metadata aktivitas, isi materi, array `vocabularies`, dan array `examples`, lalu menyimpan semuanya secara atomik.
  - `storeQuestion(SaveQuestionRequest $request, LessonActivity $activity)`: Menjaga guard `$activity->activity_type === ActivityType::Exercise`, memanggil `prepareForEdit($lesson)`, memanfaatkan validasi terstruktur dari `SaveQuestionRequest`, lalu membuat `LessonQuestion` dan baris `answerKey` terkait.
  - `updateQuestion(SaveQuestionRequest $request, LessonQuestion $question)`: Memanggil `prepareForEdit($lesson)`, memperbarui kolom soal, dan melakukan *upsert* kunci jawaban via `answerKey()->updateOrCreate(...)`.
  - `destroyQuestion(LessonQuestion $question)`: Memanggil `prepareForEdit($lesson)`, menghapus soal, dan menomori ulang `order_number` soal tersisa pada aktivitas tersebut.
  - `submitReview()`, `cancelReview()`, `publish()`: Mendelegasikan langsung transisi status ke `ContentValidationService` (`submitForReview`, `cancelReview`, `publish`) sesuai prinsip *thin controller*.
- **Breakdown Query & Transaksi:**
  - `edit()`: Menjalankan satu panggilan `$lesson->load([...])` dengan eager-loading bertingkat (`unit:id,title,order_number`, `activities` diurutkan `order_number`, `activities.material.vocabularies`, `activities.material.examples`, `activities.questions.answerKey`, serta `contentReviews` dengan `with('reviewer:id,full_name')->orderByDesc('submitted_at')->limit(5)`) sehingga seluruh halaman editor dimuat tanpa N+1 query.
  - `storeActivity()`: Dalam `DB::transaction()`, menghitung `(int) $lesson->activities()->max('order_number') + 1`, mengeksekusi `INSERT` pada `lesson_activities`, dan (jika bertipe `Material`) `INSERT` awal pada `lesson_materials`.
  - `destroyActivity()` & `destroyQuestion()`: Keduanya menggunakan `DB::transaction()` untuk menghapus target lalu membaca item tersisa (`orderBy('order_number')->get()`) dan melakukan *re-indexing* `order_number` mulai dari `1`.
  - `reorderActivities()`: Dalam `DB::transaction()`, memperbarui `order_number` per aktivitas dengan klausa `$lesson->activities()->where('id', $activityId)->update(['order_number' => $index + 1])` sehingga hanya aktivitas milik pelajaran tersebut yang bisa diubah urutannya.
  - `updateMaterial()`: Dalam `DB::transaction()`, memperbarui `title`/`instruction` aktivitas bila ada, melakukan `$activity->material()->updateOrCreate(['activity_id' => $activity->id], [...])`, lalu menyinkronkan kosakata: mengambil `$existingPivotIds` dari tabel pivot `material_vocabularies`, memanggil `Vocabulary::firstOrCreate(...)` (kunci unik: `first_lesson_id`, `pasan_word`, `indonesian_meaning` dengan status awal `Draft`), menyusun array `$syncVocabs` yang mempertahankan `id` pivot lama atau membuat UUID baru (`Str::uuid()->toString()`) beserta `order_number`, lalu memanggil `$material->vocabularies()->sync($syncVocabs)`. Untuk contoh kalimat, seluruh baris lama dihapus (`$material->examples()->delete()`) lalu dibuat ulang sesuai urutan terbaru.
  - `storeQuestion()` & `updateQuestion()`: Membungkus operasi pada tabel `lesson_questions` dan `lesson_question_answer_keys` dalam `DB::transaction()` agar setiap soal selalu memiliki pasangan kunci jawaban yang sinkron (memakai `updateOrCreate(['question_id' => $question->id], ...)` saat update).

Selanjutnya, buat berkas `resources/js/Pages/Admin/LessonBuilder.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Lock,
    ArrowUp,
    ArrowDown,
    ArrowLeft,
    Plus,
    Trash2,
    Send,
    Globe,
    RotateCcw,
    BookOpen,
    HelpCircle,
    AlertCircle,
} from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';
import QuestionEditor from '../../Components/Admin/QuestionEditor';

function MaterialEditor({ activity, disabled }) {
    const initial = activity.material || {};
    const form = useForm({
        title: activity.title || '',
        instruction: activity.instruction || '',
        content: initial.content || '',
        explanation: initial.explanation || '',
        estimated_duration: initial.estimated_duration ?? 60,
        vocabularies: (initial.vocabularies || []).map((v) => ({
            pasan_word: v.pasan_word || '',
            indonesian_meaning: v.indonesian_meaning || '',
            category: v.category || '',
            source_note: v.source_note || '',
        })),
        examples: (initial.examples || []).map((ex) => ({
            pasan_text: ex.pasan_text || '',
            indonesian_translation: ex.indonesian_translation || '',
        })),
    });

    const materialErrors = Object.entries(form.errors).filter(([, msg]) => Boolean(msg));

    const handleSave = (e) => {
        e.preventDefault();
        form.put(`/admin/activities/${activity.id}/material`);
    };

    return (
        <form onSubmit={handleSave} className="space-y-4 pt-3 border-t border-border-subtle">
            {materialErrors.length > 0 && (
                <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand space-y-1">
                    {materialErrors.map(([key, msg]) => (
                        <div key={key} className="flex items-start gap-2">
                            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>{msg}</span>
                        </div>
                    ))}
                </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div className="sm:col-span-3">
                    <label htmlFor={`mat_title_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                        Judul Aktivitas Materi
                    </label>
                    <input
                        id={`mat_title_${activity.id}`}
                        type="text"
                        value={form.data.title}
                        disabled={disabled}
                        onChange={(e) => form.setData('title', e.target.value)}
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                        required
                    />
                </div>
                <div>
                    <label htmlFor={`dur_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                        Estimasi (detik)
                    </label>
                    <input
                        id={`dur_${activity.id}`}
                        type="number"
                        min={10}
                        value={form.data.estimated_duration}
                        disabled={disabled}
                        onChange={(e) => form.setData('estimated_duration', Number(e.target.value) || 60)}
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                    />
                </div>
            </div>

            <div>
                <label htmlFor={`inst_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                    Instruksi Belajar (opsional)
                </label>
                <input
                    id={`inst_${activity.id}`}
                    type="text"
                    value={form.data.instruction}
                    disabled={disabled}
                    onChange={(e) => form.setData('instruction', e.target.value)}
                    placeholder="Arahan singkat sebelum Pelajar membaca materi"
                    className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                />
            </div>

            <div>
                <label htmlFor={`content_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                    Isi Materi Singkat
                </label>
                <textarea
                    id={`content_${activity.id}`}
                    rows={3}
                    value={form.data.content}
                    disabled={disabled}
                    onChange={(e) => form.setData('content', e.target.value)}
                    placeholder="Tuliskan penjelasan materi singkat Bahasa Pasan"
                    className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm"
                    required
                />
            </div>

            <div>
                <label htmlFor={`exp_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                    Kotak Catatan (opsional)
                </label>
                <input
                    id={`exp_${activity.id}`}
                    type="text"
                    value={form.data.explanation}
                    disabled={disabled}
                    onChange={(e) => form.setData('explanation', e.target.value)}
                    placeholder="Catatan penggunaan atau konteks budaya"
                    className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                />
            </div>

            {/* Kosakata */}
            <div className="space-y-2">
                <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold text-ink">Daftar Kosakata</span>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() =>
                            form.setData('vocabularies', [
                                ...form.data.vocabularies,
                                { pasan_word: '', indonesian_meaning: '', category: '', source_note: '' },
                            ])
                        }
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold"
                    >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        Tambah Kosakata
                    </button>
                </div>
                {form.data.vocabularies.map((v, idx) => (
                    <div key={idx} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <input
                            type="text"
                            value={v.pasan_word}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, pasan_word: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Kata Bahasa Pasan"
                            className="sm:col-span-3 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <input
                            type="text"
                            value={v.indonesian_meaning}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, indonesian_meaning: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Arti Bahasa Indonesia"
                            className="sm:col-span-4 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <input
                            type="text"
                            value={v.category || ''}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, category: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Kategori"
                            className="sm:col-span-2 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                        />
                        <input
                            type="text"
                            value={v.source_note || ''}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, source_note: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Catatan sumber (opsional)"
                            className="sm:col-span-2 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                        />
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={() => form.setData('vocabularies', form.data.vocabularies.filter((_, i) => i !== idx))}
                            aria-label="Hapus kosakata"
                            className="sm:col-span-1 min-h-11 flex items-center justify-center text-brand"
                        >
                            <Trash2 className="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                ))}
            </div>

            {/* Contoh Kalimat */}
            <div className="space-y-2">
                <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold text-ink">Contoh Kalimat</span>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() =>
                            form.setData('examples', [...form.data.examples, { pasan_text: '', indonesian_translation: '' }])
                        }
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold"
                    >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        Tambah Contoh
                    </button>
                </div>
                {form.data.examples.map((ex, idx) => (
                    <div key={idx} className="grid grid-cols-1 sm:grid-cols-11 gap-2 items-center">
                        <input
                            type="text"
                            value={ex.pasan_text}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.examples];
                                next[idx] = { ...ex, pasan_text: e.target.value };
                                form.setData('examples', next);
                            }}
                            placeholder="Kalimat Bahasa Pasan"
                            className="sm:col-span-5 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <input
                            type="text"
                            value={ex.indonesian_translation}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.examples];
                                next[idx] = { ...ex, indonesian_translation: e.target.value };
                                form.setData('examples', next);
                            }}
                            placeholder="Terjemahan Bahasa Indonesia"
                            className="sm:col-span-5 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={() => form.setData('examples', form.data.examples.filter((_, i) => i !== idx))}
                            aria-label="Hapus contoh kalimat"
                            className="sm:col-span-1 min-h-11 flex items-center justify-center text-brand"
                        >
                            <Trash2 className="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                ))}
            </div>

            <div className="flex justify-end">
                <TactileButton type="submit" variant="brand" disabled={disabled || form.processing}>
                    {form.processing ? 'Menyimpan...' : 'Simpan Materi'}
                </TactileButton>
            </div>
        </form>
    );
}

function AddActivityForm({ lessonId, disabled, form }) {
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/admin/lessons/${lessonId}/activities`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset('title', 'instruction'),
                });
            }}
            className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3"
        >
            <h3 className="font-display text-lg font-bold text-ink">Tambah Aktivitas Baru</h3>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label htmlFor="act_type" className="block text-xs font-semibold text-ink mb-1">
                        Jenis Aktivitas
                    </label>
                    <select
                        id="act_type"
                        value={form.data.activity_type}
                        disabled={disabled}
                        onChange={(e) => form.setData('activity_type', e.target.value)}
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                    >
                        <option value="material">Materi Singkat</option>
                        <option value="exercise">Latihan Interaktif</option>
                    </select>
                </div>
                <div className="sm:col-span-2">
                    <label htmlFor="act_title" className="block text-xs font-semibold text-ink mb-1">
                        Judul Aktivitas
                    </label>
                    <input
                        id="act_title"
                        type="text"
                        value={form.data.title}
                        disabled={disabled}
                        onChange={(e) => form.setData('title', e.target.value)}
                        placeholder="Contoh: Pengenalan Sapaan Pagi"
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                        required
                    />
                </div>
            </div>
            <div className="flex justify-end">
                <TactileButton type="submit" variant="brand" disabled={disabled || form.processing}>
                    <Plus className="w-4 h-4" aria-hidden="true" />
                    <span>{form.processing ? 'Menambahkan...' : 'Tambah Aktivitas'}</span>
                </TactileButton>
            </div>
        </form>
    );
}

export default function LessonBuilder({ lesson, activities, is_locked, reviews }) {
    const { errors } = usePage().props;
    const [addingQuestionFor, setAddingQuestionFor] = useState(null);
    const [editingQuestion, setEditingQuestion] = useState(null);

    const metaForm = useForm({
        title: lesson.title,
        description: lesson.description || '',
        objective: lesson.objective || '',
    });

    const newActivityForm = useForm({
        activity_type: 'material',
        title: '',
        instruction: '',
    });

    const moveActivity = (index, direction) => {
        const targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= activities.length) return;
        const reordered = [...activities];
        const [moved] = reordered.splice(index, 1);
        reordered.splice(targetIndex, 0, moved);
        router.patch(`/admin/lessons/${lesson.id}/activities/reorder`, {
            ordered_ids: reordered.map((a) => a.id),
        });
    };

    return (
        <AppLayout>
            <Head title={`Kelola Pelajaran: ${lesson.title}`} />

            <div className="space-y-6">
                <Link
                    href="/admin/units"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Daftar Bagian & Pelajaran</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            Bagian {lesson.unit_order}: {lesson.unit_title} / Pelajaran {lesson.unit_order}.{lesson.order_number} (v{lesson.content_version})
                        </p>
                        <div className="flex flex-wrap items-center gap-2.5 mt-1">
                            <h1 className="font-display text-2xl font-bold text-ink">{lesson.title}</h1>
                            <StatusBadge status={lesson.status} />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {(lesson.status === 'draft' || lesson.status === 'changes_requested') && (
                            <TactileButton
                                variant="accent"
                                onClick={() => router.post(`/admin/lessons/${lesson.id}/submit-review`)}
                            >
                                <Send className="w-4 h-4" aria-hidden="true" />
                                <span>Ajukan Validasi</span>
                            </TactileButton>
                        )}
                        {lesson.status === 'pending_review' && (
                            <TactileButton
                                variant="neutral"
                                onClick={() => router.post(`/admin/lessons/${lesson.id}/cancel-review`)}
                            >
                                <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                <span>Batalkan Pengajuan</span>
                            </TactileButton>
                        )}
                        {lesson.status === 'approved' && (
                            <TactileButton
                                variant="success"
                                onClick={() => router.post(`/admin/lessons/${lesson.id}/publish`)}
                            >
                                <Globe className="w-4 h-4" aria-hidden="true" />
                                <span>Terbitkan Pelajaran</span>
                            </TactileButton>
                        )}
                    </div>
                </div>

                {is_locked && (
                    <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-4 flex items-center gap-3">
                        <Lock className="w-5 h-5 text-ink shrink-0" aria-hidden="true" />
                        <p className="text-sm font-semibold text-ink">
                            Pelajaran sedang berstatus Menunggu Tinjauan dan terkunci dari perubahan hingga Validator memberi keputusan atau pengajuan dibatalkan.
                        </p>
                    </div>
                )}

                {lesson.status === 'published' && (
                    <div className="bg-surface-soft border border-border-control rounded-[16px] p-4 text-sm text-ink-soft">
                        Catatan: mengubah pelajaran berstatus Terbit akan menaikkan versi konten otomatis dan mengembalikan status ke Draf untuk validasi ulang.
                    </div>
                )}

                {reviews.length > 0 && reviews[0].review_note && (
                    <div className="bg-brand-tint border border-brand rounded-[16px] p-4 text-sm text-ink">
                        <p className="font-bold text-brand">Catatan Validator Terakhir ({reviews[0].reviewer_name || 'Validator'}):</p>
                        <p className="mt-1">{reviews[0].review_note}</p>
                    </div>
                )}

                <div className="space-y-6">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                metaForm.put(`/admin/lessons/${lesson.id}`);
                            }}
                            className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4"
                        >
                            <h2 className="font-display text-lg font-bold text-ink">Identitas Pelajaran</h2>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label htmlFor="lesson_title" className="block text-sm font-semibold text-ink mb-1">
                                        Judul Pelajaran
                                    </label>
                                    <input
                                        id="lesson_title"
                                        type="text"
                                        value={metaForm.data.title}
                                        disabled={is_locked}
                                        onChange={(e) => metaForm.setData('title', e.target.value)}
                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control text-sm"
                                        required
                                    />
                                </div>
                                <div>
                                    <label htmlFor="lesson_objective" className="block text-sm font-semibold text-ink mb-1">
                                        Tujuan Belajar
                                    </label>
                                    <input
                                        id="lesson_objective"
                                        type="text"
                                        value={metaForm.data.objective}
                                        disabled={is_locked}
                                        onChange={(e) => metaForm.setData('objective', e.target.value)}
                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control text-sm"
                                    />
                                </div>
                            </div>
                            <div>
                                <label htmlFor="lesson_desc" className="block text-sm font-semibold text-ink mb-1">
                                    Deskripsi Singkat
                                </label>
                                <textarea
                                    id="lesson_desc"
                                    rows={2}
                                    value={metaForm.data.description}
                                    disabled={is_locked}
                                    onChange={(e) => metaForm.setData('description', e.target.value)}
                                    className="w-full p-3 rounded-[12px] border border-border-control text-sm"
                                />
                            </div>
                            <div className="flex justify-end">
                                <TactileButton type="submit" variant="brand" disabled={is_locked || metaForm.processing}>
                                    Simpan Identitas
                                </TactileButton>
                            </div>
                        </form>

                        {activities.length === 0 ? (
                            <EmptyState
                                title="Pelajaran belum memiliki aktivitas"
                                description="Gunakan formulir Tambah Aktivitas Baru di bawah untuk menambahkan Materi Singkat atau Latihan Interaktif."
                            />
                        ) : (
                            activities.map((activity, idx) => (
                                <section
                                    key={activity.id}
                                    id={`activity-${activity.id}`}
                                    className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-2.5">
                                            {activity.activity_type === 'material' ? (
                                                <BookOpen className="w-5 h-5 text-brand" aria-hidden="true" />
                                            ) : (
                                                <HelpCircle className="w-5 h-5 text-accent-lip" aria-hidden="true" />
                                            )}
                                            <div>
                                                <span className="text-xs font-bold uppercase text-ink-soft">
                                                    Aktivitas {activity.order_number}: {activity.activity_type === 'material' ? 'Materi' : 'Latihan'}
                                                </span>
                                                <h3 className="font-display text-lg font-bold text-ink">{activity.title}</h3>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                disabled={is_locked || idx === 0}
                                                onClick={() => moveActivity(idx, -1)}
                                                aria-label={`Naikkan ${activity.title}`}
                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                                            >
                                                <ArrowUp className="w-4 h-4" aria-hidden="true" />
                                                <span>Naik</span>
                                            </button>
                                            <button
                                                type="button"
                                                disabled={is_locked || idx === activities.length - 1}
                                                onClick={() => moveActivity(idx, 1)}
                                                aria-label={`Turunkan ${activity.title}`}
                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                                            >
                                                <ArrowDown className="w-4 h-4" aria-hidden="true" />
                                                <span>Turun</span>
                                            </button>
                                            <button
                                                type="button"
                                                disabled={is_locked}
                                                onClick={() => router.delete(`/admin/activities/${activity.id}`)}
                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] text-xs font-bold text-brand hover:bg-brand-tint disabled:opacity-40"
                                            >
                                                <Trash2 className="w-4 h-4" aria-hidden="true" />
                                                <span>Hapus Aktivitas</span>
                                            </button>
                                        </div>
                                    </div>

                                    {activity.activity_type === 'material' ? (
                                        <MaterialEditor activity={activity} disabled={is_locked} />
                                    ) : (
                                        <div className="space-y-3 pt-3 border-t border-border-subtle">
                                            {activity.questions.map((q) => (
                                                <div key={q.id} className="p-4 rounded-[12px] bg-surface-soft border border-border-subtle space-y-3">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="text-xs font-bold text-ink-soft">
                                                            Soal #{q.order_number} | {questionTypeLabel(q.question_type)} | {q.points} poin
                                                        </span>
                                                        <div className="flex gap-2">
                                                            <button
                                                                type="button"
                                                                disabled={is_locked}
                                                                onClick={() => setEditingQuestion(editingQuestion?.id === q.id ? null : q)}
                                                                className="min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink"
                                                            >
                                                                Ubah
                                                            </button>
                                                            <button
                                                                type="button"
                                                                disabled={is_locked}
                                                                onClick={() => router.delete(`/admin/lesson-questions/${q.id}`)}
                                                                className="min-h-11 px-3 rounded-[10px] bg-brand-tint text-xs font-bold text-brand"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <p className="font-semibold text-ink text-sm">{q.question_text}</p>
                                                    <QuestionSummary question={q} />

                                                    {editingQuestion?.id === q.id && (
                                                        <QuestionEditor
                                                            initialQuestion={q}
                                                            disabled={is_locked}
                                                            errors={errors}
                                                            onCancel={() => setEditingQuestion(null)}
                                                            onSubmit={(payload) => {
                                                                router.put(`/admin/lesson-questions/${q.id}`, payload, {
                                                                    onSuccess: () => setEditingQuestion(null),
                                                                });
                                                            }}
                                                        />
                                                    )}
                                                </div>
                                            ))}

                                            {addingQuestionFor === activity.id ? (
                                                <QuestionEditor
                                                    disabled={is_locked}
                                                    errors={errors}
                                                    onCancel={() => setAddingQuestionFor(null)}
                                                    onSubmit={(payload) => {
                                                        router.post(`/admin/activities/${activity.id}/questions`, payload, {
                                                            onSuccess: () => setAddingQuestionFor(null),
                                                        });
                                                    }}
                                                />
                                            ) : (
                                                <TactileButton
                                                    variant="neutral"
                                                    disabled={is_locked}
                                                    onClick={() => setAddingQuestionFor(activity.id)}
                                                >
                                                    <Plus className="w-4 h-4" aria-hidden="true" />
                                                    <span>Tambah Soal Latihan</span>
                                                </TactileButton>
                                            )}
                                        </div>
                                    )}
                                </section>
                            ))
                        )}

                        <AddActivityForm
                            lessonId={lesson.id}
                            disabled={is_locked}
                            form={newActivityForm}
                        />
                    </div>
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/LessonBuilder.jsx`**
- **Fungsi & Tujuan:** Antarmuka editor pelajaran terpadu untuk Admin yang menyatukan penyuntingan identitas pelajaran, pengaturan urutan aktivitas, editor materi/kosakata/contoh kalimat, serta daftar dan editor soal latihan dalam satu halaman.
- **Penjelasan Kode:**
  - **Subkomponen `MaterialEditor({ activity, disabled })`:** Mengelola form materi via `useForm` (judul aktivitas, instruksi, isi materi, catatan, estimasi durasi, daftar dinamis `vocabularies`, dan daftar dinamis `examples`). Mengirim `PUT /admin/activities/${activity.id}/material`, menampilkan banner error validasi dengan `role="alert"`, serta menyediakan tombol tambah/hapus baris kosakata dan contoh kalimat secara dinamis. Seluruh input menghormati prop `disabled` saat pelajaran terkunci.
  - **Subkomponen `AddActivityForm({ lessonId, disabled, form })`:** Form di bagian bawah halaman untuk menambah aktivitas baru (`material` atau `exercise`) via `POST /admin/lessons/${lessonId}/activities` dengan `preserveScroll: true` dan reset otomatis `title` serta `instruction` saat sukses.
  - **Komponen Utama `LessonBuilder({ lesson, activities, is_locked, reviews })`:**
    - Mengelola `metaForm` (identitas pelajaran -> `PUT /admin/lessons/${lesson.id}`), `newActivityForm`, serta state lokal `addingQuestionFor` dan `editingQuestion` untuk membuka komponen `QuestionEditor` secara *inline*.
    - `moveActivity(index, direction)`: Menukar posisi elemen pada salinan array `activities` lalu mengirim `PATCH /admin/lessons/${lesson.id}/activities/reorder` dengan `ordered_ids`.
    - **Header & Spanduk Status:** Menampilkan breadcrumb unit/pelajaran beserta nomor versi (`v{lesson.content_version}`), `StatusBadge`, dan tombol aksi siklus validasi kontekstual (`Ajukan Validasi`, `Batalkan Pengajuan`, atau `Terbitkan Pelajaran`). Menampilkan spanduk kunci kuning (`is_locked`), spanduk peringatan auto-versioning jika `lesson.status === 'published'`, serta spanduk catatan revisi Validator terakhir (`reviews[0].review_note`).
    - **Daftar Aktivitas:** Merender `<EmptyState />` bila belum ada aktivitas, atau kartu per aktivitas lengkap dengan kontrol `Naik`, `Turun`, `Hapus Aktivitas`. Aktivitas `material` merender `<MaterialEditor />`, sedangkan aktivitas `exercise` menampilkan ringkasan tiap soal lewat `<QuestionSummary />` dan menyematkan `<QuestionEditor />` (dari Task 8.1) untuk mode tambah (`POST /admin/activities/${activity.id}/questions`) maupun ubah (`PUT /admin/lesson-questions/${q.id}`).

### Checkpoint Verifikasi

Pastikan controller bebas error sintaks PHP:

```bash
php -l app/Http/Controllers/Admin/LessonBuilderController.php
```

---

## Task 8.5: Membangun Pengelola Kuis Bagian (15-20 Soal dan `primary_lesson_id`)

### Tujuan dan Konsep

Setiap Unit memiliki tepat satu `UnitQuiz` sebagai evaluasi akhir sebelum Pelajar membuka Bagian berikutnya. Agar sistem rekomendasi remedial dapat memetakan kesalahan kuis secara akurat ke maksimal tiga pelajaran, setiap soal di Kuis Bagian wajib memiliki `primary_lesson_id` yang berasal dari bagian yang sama, dan total soal sebuah Kuis Bagian harus berada pada rentang 15 sampai 20 soal sebelum dapat diajukan ke Validator.

Halaman `/admin/quizzes` memungkinkan Admin berpindah antar Unit melalui dropdown selector, memantau progres kelengkapan 15 soal minimal lewat `ProgressBar`, menambah/mengubah/menghapus soal dengan pemetaan `unitLessons`, serta mengelola status tinjauan Kuis Bagian.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/QuizController.php` `[BARU]`
- `resources/js/Pages/Admin/Quizzes.jsx` `[BARU]`

### Langkah dan Kode Lengkap

Buat berkas `app/Http/Controllers/Admin/QuizController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveQuestionRequest;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Services\ContentValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QuizController extends Controller
{
    public function __construct(private ContentValidationService $validationService)
    {
    }

    public function index(Request $request): Response
    {
        $units = Unit::orderBy('order_number')->get(['id', 'title', 'order_number']);
        $selectedUnitId = $request->query('unit_id') ?: $units->first()?->id;

        $selectedQuiz = null;
        $unitLessons = [];
        $lessonQuestionBank = [];

        if ($selectedUnitId) {
            $selectedQuiz = UnitQuiz::with(['questions' => fn ($q) => $q->orderBy('order_number'), 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])
                ->where('unit_id', $selectedUnitId)
                ->first();

            $lessons = Lesson::where('unit_id', $selectedUnitId)
                ->with([
                    'activities' => fn ($q) => $q->where('activity_type', ActivityType::Exercise)->orderBy('order_number'),
                    'activities.questions.answerKey',
                ])
                ->orderBy('order_number')
                ->get();

            $unitLessons = $lessons->map(fn (Lesson $lesson) => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'order_number' => $lesson->order_number,
            ])->values()->all();

            $lessonQuestionBank = $lessons->map(fn (Lesson $lesson) => [
                'lesson_id' => $lesson->id,
                'order_number' => $lesson->order_number,
                'title' => $lesson->title,
                'status' => $lesson->status->value,
                'questions' => $lesson->activities
                    ->flatMap(fn (LessonActivity $activity) => $activity->questions)
                    ->map(fn (LessonQuestion $q) => [
                        'id' => $q->id,
                        'question_type' => $q->question_type->value,
                        'question_text' => $q->question_text,
                        'question_data' => $q->question_data,
                        'answer_key' => $q->answerKey?->answer_key ?? [],
                        'explanation' => $q->explanation,
                        'points' => $q->points,
                    ])
                    ->values(),
            ])->values();
        }

        return Inertia::render('Admin/Quizzes', [
            'units' => $units,
            'selected_unit_id' => $selectedUnitId,
            'unit_lessons' => $unitLessons,
            'lesson_question_bank' => $lessonQuestionBank,
            'selected_quiz' => $selectedQuiz ? [
                'id' => $selectedQuiz->id,
                'unit_id' => $selectedQuiz->unit_id,
                'title' => $selectedQuiz->title,
                'description' => $selectedQuiz->description,
                'passing_score' => $selectedQuiz->passing_score,
                'content_version' => $selectedQuiz->content_version,
                'status' => $selectedQuiz->status->value,
                'is_locked' => $selectedQuiz->status === ContentStatus::PendingReview,
                'questions' => $selectedQuiz->questions->map(fn (QuizQuestion $q) => [
                    'id' => $q->id,
                    'primary_lesson_id' => $q->primary_lesson_id,
                    'primary_lesson_title' => $q->primaryLesson?->title,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'answer_key' => $q->answerKey?->answer_key ?? [],
                    'explanation' => $q->explanation,
                    'points' => $q->points,
                    'order_number' => $q->order_number,
                ])->values(),
            ] : null,
        ]);
    }

    public function storeQuestion(SaveQuestionRequest $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->prepareForEdit($quiz);

        if ($quiz->questions()->count() >= 20) {
            return back()->withErrors([
                'questions' => 'Kuis Bagian maksimal memiliki 20 soal.',
            ]);
        }

        $validated = $request->validated();

        DB::transaction(function () use ($quiz, $validated) {
            $nextOrder = (int) $quiz->questions()->max('order_number') + 1;
            $question = $quiz->questions()->create([
                'primary_lesson_id' => $validated['primary_lesson_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
                'order_number' => $nextOrder,
            ]);

            $question->answerKey()->create([
                'answer_key' => $validated['answer_key'],
            ]);
        });

        return back()->with('success', 'Soal kuis berhasil ditambahkan.');
    }

    public function importQuestions(Request $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->ensureEditable($quiz);

        $validated = $request->validate([
            'lesson_question_ids' => ['required', 'array', 'min:1'],
            'lesson_question_ids.*' => ['required', 'uuid'],
        ], [
            'lesson_question_ids.required' => 'Pilih minimal satu soal pelajaran untuk disalin ke kuis.',
            'lesson_question_ids.min' => 'Pilih minimal satu soal pelajaran untuk disalin ke kuis.',
        ]);

        $requestedIds = $validated['lesson_question_ids'];
        $sources = LessonQuestion::with(['activity.lesson:id,unit_id', 'answerKey'])
            ->whereIn('id', $requestedIds)
            ->whereHas('activity.lesson', fn ($q) => $q->where('unit_id', $quiz->unit_id))
            ->get()
            ->keyBy('id');

        foreach ($requestedIds as $id) {
            if (! $sources->has($id)) {
                return back()->withErrors([
                    'lesson_question_ids' => 'Hanya soal dari pelajaran pada bagian yang sama yang dapat disalin ke kuis ini.',
                ]);
            }
        }

        $currentCount = $quiz->questions()->count();
        $incomingCount = count($requestedIds);

        if ($currentCount + $incomingCount > 20) {
            $remaining = max(0, 20 - $currentCount);

            return back()->withErrors([
                'questions' => "Kuis Bagian maksimal memiliki 20 soal (sisa slot saat ini: {$remaining} soal).",
            ]);
        }

        DB::transaction(function () use ($quiz, $requestedIds, $sources) {
            $this->validationService->bumpVersionIfPublished($quiz);
            $nextOrder = (int) $quiz->questions()->max('order_number') + 1;

            foreach ($requestedIds as $sourceId) {
                $source = $sources->get($sourceId);

                $question = $quiz->questions()->create([
                    'primary_lesson_id' => $source->activity->lesson_id,
                    'question_type' => $source->question_type,
                    'question_text' => $source->question_text,
                    'question_data' => $source->question_data,
                    'explanation' => $source->explanation,
                    'points' => $source->points,
                    'order_number' => $nextOrder++,
                ]);

                $question->answerKey()->create([
                    'answer_key' => $source->answerKey?->answer_key ?? [],
                ]);
            }
        });

        return back()->with('success', "{$incomingCount} soal pelajaran berhasil disalin ke Kuis Bagian.");
    }

    public function updateQuestion(SaveQuestionRequest $request, QuizQuestion $question): RedirectResponse
    {
        $quiz = $question->quiz;
        $this->validationService->prepareForEdit($quiz);

        $validated = $request->validated();

        DB::transaction(function () use ($question, $validated) {
            $question->update([
                'primary_lesson_id' => $validated['primary_lesson_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
            ]);

            $question->answerKey()->updateOrCreate(
                ['question_id' => $question->id],
                ['answer_key' => $validated['answer_key']]
            );
        });

        return back()->with('success', 'Soal kuis berhasil diperbarui.');
    }

    public function destroyQuestion(QuizQuestion $question): RedirectResponse
    {
        $quiz = $question->quiz;
        $this->validationService->prepareForEdit($quiz);

        DB::transaction(function () use ($question, $quiz) {
            $question->delete();
            $remaining = $quiz->questions()->orderBy('order_number')->get();
            foreach ($remaining as $index => $item) {
                $item->update(['order_number' => $index + 1]);
            }
        });

        return back()->with('success', 'Soal kuis berhasil dihapus.');
    }

    public function submitReview(Request $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->submitForReview($quiz, $request->user()->profile);

        return back()->with('success', 'Kuis Bagian berhasil diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->cancelReview($quiz);

        return back()->with('success', 'Pengajuan tinjauan Kuis Bagian dibatalkan.');
    }

    public function publish(UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->publish($quiz);

        return back()->with('success', 'Kuis Bagian berhasil diterbitkan ke Pelajar.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/QuizController.php`**
- **Fungsi & Tujuan:** Mengelola Kuis Bagian (`/admin/quizzes`) — menampilkan bank soal Kuis Bagian per Unit, menyediakan bank soal pelajaran untuk fitur salin (*import*), menegakkan batas maksimal 20 soal serta pemetaan `primary_lesson_id`, dan mendelegasikan pengajuan validasi, pembatalan, serta penerbitan ke `ContentValidationService`.
- **Penjelasan Kode:**
  - `__construct(private ContentValidationService $validationService)`: Menyuntikkan `ContentValidationService` untuk seluruh pemeriksaan kunci status dan transisi validasi.
  - `index(Request $request)`: Memuat daftar unit untuk dropdown selector, memilih `selectedUnitId` dari query string `unit_id` (atau unit pertama sebagai default), lalu menyusun 3 data utama: `selected_quiz` (lengkap dengan soal, `answerKey`, `primary_lesson_title`, dan flag `is_locked`), `unit_lessons` (daftar pelajaran pada unit tersebut untuk dropdown `primary_lesson_id`), dan `lesson_question_bank` (kumpulan soal latihan dari seluruh pelajaran di unit terpilih untuk fitur impor cepat).
  - `storeQuestion(SaveQuestionRequest $request, UnitQuiz $quiz)`: Memanggil `prepareForEdit($quiz)`, menolak langsung jika `$quiz->questions()->count() >= 20`, lalu menyimpan `QuizQuestion` beserta `answerKey` menggunakan payload tervalidasi dari `SaveQuestionRequest` (termasuk `primary_lesson_id`).
  - `importQuestions(Request $request, UnitQuiz $quiz)`: Memanggil `ensureEditable($quiz)` terlebih dahulu, memvalidasi array UUID `lesson_question_ids`, memverifikasi bahwa setiap ID benar-benar berasal dari pelajaran pada `unit_id` yang sama, mengecek agar `$currentCount + $incomingCount <= 20`, lalu menyalin soal beserta kunci jawabannya ke `quiz_questions` dan `quiz_question_answer_keys` dengan `primary_lesson_id` otomatis diisi dari `$source->activity->lesson_id`.
  - `updateQuestion(SaveQuestionRequest $request, QuizQuestion $question)`: Memanggil `prepareForEdit($quiz)`, memperbarui kolom soal kuis (termasuk `primary_lesson_id`), dan melakukan *upsert* pada `answerKey`.
  - `destroyQuestion(QuizQuestion $question)`: Memanggil `prepareForEdit($quiz)`, menghapus soal kuis, dan menomori ulang `order_number` soal yang tersisa mulai dari `1`.
  - `submitReview()`, `cancelReview()`, `publish()`: Mendelegasikan langsung ke `ContentValidationService` (`submitForReview` memvalidasi rentang 15–20 soal dan kecocokan `primary_lesson_id`).
- **Breakdown Query & Transaksi:**
  - `index()`: Menjalankan 3 query terstruktur tanpa N+1:
    1. `Unit::orderBy('order_number')->get(['id', 'title', 'order_number'])` dengan proyeksi kolom eksplisit.
    2. `UnitQuiz::with(['questions' => fn ($q) => $q->orderBy('order_number'), 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->where('unit_id', $selectedUnitId)->first()`.
    3. `Lesson::where('unit_id', $selectedUnitId)->with(['activities' => fn ($q) => $q->where('activity_type', ActivityType::Exercise)->orderBy('order_number'), 'activities.questions.answerKey'])->orderBy('order_number')->get()`, lalu mem-flatten soal per pelajaran memakai `flatMap` untuk `lesson_question_bank`.
  - `storeQuestion()`: Mengeksekusi `$quiz->questions()->count()` sebelum transaksi. Di dalam `DB::transaction()`, menghitung `(int) $quiz->questions()->max('order_number') + 1`, lalu membuat baris di `quiz_questions` dan `quiz_question_answer_keys` secara atomik.
  - `importQuestions()`: Memuat sumber soal secara selektif dengan `LessonQuestion::with(['activity.lesson:id,unit_id', 'answerKey'])->whereIn('id', $requestedIds)->whereHas('activity.lesson', fn ($q) => $q->where('unit_id', $quiz->unit_id))->get()->keyBy('id')` sehingga soal lintas unit otomatis terfilter dan langsung ditolak pada loop pengecekan. Di dalam `DB::transaction()`, memanggil `bumpVersionIfPublished($quiz)` (agar versi hanya naik jika semua validasi kuota dan kepemilikan unit sudah lolos), menghitung `$nextOrder`, lalu menyalin semua soal dan `answerKey` secara berurutan.
  - `updateQuestion()`: Membungkus `$question->update(...)` dan `$question->answerKey()->updateOrCreate(['question_id' => $question->id], ['answer_key' => $validated['answer_key']])` dalam `DB::transaction()`.
  - `destroyQuestion()`: Di dalam `DB::transaction()`, menghapus soal lalu melakukan query `$quiz->questions()->orderBy('order_number')->get()` untuk memperbarui `order_number` agar berurutan kembali dari `1`.

Selanjutnya, buat berkas `resources/js/Pages/Admin/Quizzes.jsx` dengan isi lengkap berikut:

```jsx
import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, CopyPlus, Send, Globe, RotateCcw, Lock, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import ProgressBar from '../../Components/UI/ProgressBar';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';
import QuestionEditor from '../../Components/Admin/QuestionEditor';

export default function Quizzes({
    units,
    selected_unit_id,
    unit_lessons,
    lesson_question_bank = [],
    selected_quiz,
}) {
    const { errors } = usePage().props;
    const [showAdd, setShowAdd] = useState(false);
    const [showImport, setShowImport] = useState(false);
    const [selectedImportIds, setSelectedImportIds] = useState([]);
    const [importing, setImporting] = useState(false);
    const [editingId, setEditingId] = useState(null);

    const questionCount = selected_quiz?.questions?.length || 0;
    const isCountValid = questionCount >= 15 && questionCount <= 20;
    const remainingSlots = Math.max(0, 20 - questionCount);
    const totalLessonQuestions = lesson_question_bank.reduce(
        (sum, lesson) => sum + (lesson.questions?.length || 0),
        0
    );
    const existingQuestionTexts = new Set(
        (selected_quiz?.questions || []).map((q) => q.question_text)
    );

    const toggleImportId = (questionId) => {
        setSelectedImportIds((prev) =>
            prev.includes(questionId)
                ? prev.filter((id) => id !== questionId)
                : [...prev, questionId]
        );
    };

    const handleImportSubmit = (e) => {
        e.preventDefault();
        if (!selected_quiz || selectedImportIds.length === 0 || selectedImportIds.length > remainingSlots) {
            return;
        }
        setImporting(true);
        router.post(
            `/admin/quizzes/${selected_quiz.id}/questions/import`,
            { lesson_question_ids: selectedImportIds },
            {
                preserveScroll: true,
                onFinish: () => setImporting(false),
                onSuccess: () => {
                    setShowImport(false);
                    setSelectedImportIds([]);
                },
            }
        );
    };

    return (
        <AppLayout>
            <Head title="Manajemen Kuis Bagian" />

            <div className="space-y-6">
                <Link
                    href="/admin/units"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Kurikulum</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Manajemen Kuis Bagian
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Setiap Kuis Bagian wajib berisi 15 sampai 20 soal dan dipetakan ke satu pelajaran sumber utama.
                        </p>
                    </div>

                    <div>
                        <label htmlFor="unit_selector" className="sr-only">
                            Pilih Bagian
                        </label>
                        <select
                            id="unit_selector"
                            value={selected_unit_id || ''}
                            onChange={(e) => {
                                setShowAdd(false);
                                setShowImport(false);
                                setSelectedImportIds([]);
                                router.get('/admin/quizzes', { unit_id: e.target.value });
                            }}
                            className="h-12 px-4 rounded-[12px] border border-border-control bg-surface font-semibold text-sm text-ink"
                        >
                            {units.map((u) => (
                                <option key={u.id} value={u.id}>
                                    Bagian {u.order_number}: {u.title}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {selected_quiz && (
                    <div className="space-y-5">
                        <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4">
                            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-display text-xl font-bold text-ink">{selected_quiz.title}</h2>
                                        <StatusBadge status={selected_quiz.status} />
                                    </div>
                                    <p className={`text-sm font-semibold ${isCountValid ? 'text-success' : 'text-brand'}`}>
                                        Jumlah soal saat ini: {questionCount} / 15 sampai 20 soal
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    {(selected_quiz.status === 'draft' || selected_quiz.status === 'changes_requested') && (
                                        <TactileButton
                                            variant="accent"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/submit-review`)}
                                        >
                                            <Send className="w-4 h-4" aria-hidden="true" />
                                            <span>Ajukan Validasi</span>
                                        </TactileButton>
                                    )}
                                    {selected_quiz.status === 'pending_review' && (
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/cancel-review`)}
                                        >
                                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                            <span>Batalkan Pengajuan</span>
                                        </TactileButton>
                                    )}
                                    {selected_quiz.status === 'approved' && (
                                        <TactileButton
                                            variant="success"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/publish`)}
                                        >
                                            <Globe className="w-4 h-4" aria-hidden="true" />
                                            <span>Terbitkan Kuis</span>
                                        </TactileButton>
                                    )}
                                </div>
                            </div>

                            <ProgressBar
                                value={Math.min(15, questionCount)}
                                max={15}
                                tone={isCountValid ? 'success' : 'accent'}
                                label="Kelengkapan minimal 15 soal Kuis Bagian"
                            />
                        </div>

                        {selected_quiz.is_locked && (
                            <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-4 flex items-center gap-3">
                                <Lock className="w-5 h-5 text-ink shrink-0" aria-hidden="true" />
                                <p className="text-sm font-semibold text-ink">
                                    Kuis sedang menunggu tinjauan Validator dan terkunci dari perubahan.
                                </p>
                            </div>
                        )}

                        {!isCountValid && (
                            <div className="bg-brand-tint border border-brand rounded-[16px] p-4 flex items-center gap-2.5 text-sm font-semibold text-brand">
                                <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                                <span>Tambahkan soal hingga berjumlah 15 sampai 20 soal sebelum mengajukan validasi.</span>
                            </div>
                        )}

                        {!selected_quiz.is_locked && questionCount < 20 && (
                            <div className="space-y-4">
                                {showImport ? (
                                    <form
                                        onSubmit={handleImportSubmit}
                                        className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4"
                                    >
                                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-border-subtle">
                                            <div>
                                                <h3 className="font-display text-lg font-bold text-ink">
                                                    Ambil dari Soal Pelajaran
                                                </h3>
                                                <p className="text-xs text-ink-soft">
                                                    Pilih soal dari pelajaran pada bagian ini (semua status diterima) untuk disalin ke kuis. Dipilih:{' '}
                                                    <strong className="text-ink">{selectedImportIds.length}</strong> | Sisa slot:{' '}
                                                    <strong className="text-ink">{remainingSlots} soal</strong>
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setShowImport(false);
                                                    setSelectedImportIds([]);
                                                }}
                                                className="self-start sm:self-auto min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink"
                                            >
                                                Tutup
                                            </button>
                                        </div>

                                        {(errors?.lesson_question_ids || errors?.questions) && (
                                            <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand flex items-start gap-2">
                                                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                                                <span>{errors.lesson_question_ids || errors.questions}</span>
                                            </div>
                                        )}

                                        {totalLessonQuestions === 0 ? (
                                            <EmptyState
                                                title="Belum ada soal di pelajaran pada bagian ini"
                                                description="Tambahkan soal latihan pada pelajaran terlebih dahulu atau gunakan tombol Tambah Soal Manual."
                                                actionLabel="Kelola Pelajaran di Kurikulum"
                                                actionHref="/admin/units"
                                            />
                                        ) : (
                                            <div className="space-y-4 max-h-[480px] overflow-y-auto pr-1">
                                                {lesson_question_bank.map((lesson) => {
                                                    if (!lesson.questions || lesson.questions.length === 0) {
                                                        return null;
                                                    }

                                                    return (
                                                        <div key={lesson.lesson_id} className="space-y-2.5">
                                                            <div className="flex flex-wrap items-center justify-between gap-2 px-1">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="text-sm font-bold text-ink">
                                                                        Pelajaran {lesson.order_number}: {lesson.title}
                                                                    </span>
                                                                    <StatusBadge status={lesson.status} />
                                                                </div>
                                                                <span className="text-xs font-semibold text-ink-soft">
                                                                    {lesson.questions.length} soal
                                                                </span>
                                                            </div>

                                                            <div className="space-y-2">
                                                                {lesson.questions.map((q) => {
                                                                    const isChecked = selectedImportIds.includes(q.id);
                                                                    const alreadyInQuiz = existingQuestionTexts.has(q.question_text);

                                                                    return (
                                                                        <label
                                                                            key={q.id}
                                                                            className={`flex items-start gap-3 p-3.5 rounded-[12px] border cursor-pointer transition-colors min-h-11 ${
                                                                                isChecked
                                                                                    ? 'bg-surface-highlight border-2 border-brand'
                                                                                    : 'bg-surface-soft border-border-subtle hover:bg-surface'
                                                                            }`}
                                                                        >
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={isChecked}
                                                                                disabled={importing}
                                                                                onChange={() => toggleImportId(q.id)}
                                                                                className="mt-1 w-4 h-4 accent-brand shrink-0"
                                                                            />
                                                                            <div className="flex-1 space-y-1 min-w-0">
                                                                                <div className="flex flex-wrap items-center gap-2">
                                                                                    <span className="text-xs font-bold text-ink-soft">
                                                                                        {questionTypeLabel(q.question_type)} | {q.points} poin
                                                                                    </span>
                                                                                    {alreadyInQuiz && (
                                                                                        <span className="px-2 py-0.5 rounded-[6px] bg-accent-tint border border-accent-border text-[11px] font-bold text-ink">
                                                                                            Sudah ada di kuis
                                                                                        </span>
                                                                                    )}
                                                                                </div>
                                                                                <p className="text-sm font-semibold text-ink">
                                                                                    {q.question_text}
                                                                                </p>
                                                                            </div>
                                                                        </label>
                                                                    );
                                                                })}
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}

                                        {selectedImportIds.length > remainingSlots && (
                                            <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand flex items-center gap-2">
                                                <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                                <span>
                                                    Jumlah pilihan ({selectedImportIds.length}) melebihi sisa kuota ({remainingSlots} soal). Kurangi pilihan Anda.
                                                </span>
                                            </div>
                                        )}

                                        <div className="flex flex-wrap justify-end gap-2 pt-2 border-t border-border-subtle">
                                            <TactileButton
                                                variant="neutral"
                                                disabled={importing}
                                                onClick={() => {
                                                    setShowImport(false);
                                                    setSelectedImportIds([]);
                                                }}
                                            >
                                                Batal
                                            </TactileButton>
                                            <TactileButton
                                                type="submit"
                                                variant="brand"
                                                disabled={
                                                    importing ||
                                                    selectedImportIds.length === 0 ||
                                                    selectedImportIds.length > remainingSlots
                                                }
                                            >
                                                <CopyPlus className="w-4 h-4" aria-hidden="true" />
                                                <span>
                                                    {importing
                                                        ? 'Menyalin Soal...'
                                                        : `Salin ${selectedImportIds.length} Soal ke Kuis`}
                                                </span>
                                            </TactileButton>
                                        </div>
                                    </form>
                                ) : showAdd ? (
                                    <QuestionEditor
                                        unitLessons={unit_lessons}
                                        disabled={selected_quiz.is_locked}
                                        errors={errors}
                                        onCancel={() => setShowAdd(false)}
                                        onSubmit={(payload) => {
                                            router.post(`/admin/quizzes/${selected_quiz.id}/questions`, payload, {
                                                onSuccess: () => setShowAdd(false),
                                            });
                                        }}
                                    />
                                ) : (
                                    <div className="flex flex-wrap gap-2.5">
                                        <TactileButton
                                            variant="brand"
                                            onClick={() => {
                                                setShowAdd(false);
                                                setShowImport(true);
                                            }}
                                        >
                                            <CopyPlus className="w-4 h-4" aria-hidden="true" />
                                            <span>Ambil dari Soal Pelajaran</span>
                                        </TactileButton>
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => {
                                                setShowImport(false);
                                                setShowAdd(true);
                                            }}
                                        >
                                            <Plus className="w-4 h-4" aria-hidden="true" />
                                            <span>Tambah Soal Manual</span>
                                        </TactileButton>
                                    </div>
                                )}
                            </div>
                        )}

                        {selected_quiz.questions.length === 0 ? (
                            <EmptyState
                                title="Belum ada soal di Kuis Bagian ini"
                                description="Mulai tambahkan soal terstruktur dan petakan masing-masing ke pelajaran sumber utama untuk rekomendasi remedial."
                            />
                        ) : (
                            <div className="space-y-3">
                                {selected_quiz.questions.map((q) => (
                                    <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="text-xs font-bold text-ink-soft">
                                                Soal #{q.order_number} | {questionTypeLabel(q.question_type)} | Sumber: {q.primary_lesson_title} | {q.points} poin
                                            </div>
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    disabled={selected_quiz.is_locked}
                                                    onClick={() => setEditingId(editingId === q.id ? null : q.id)}
                                                    className="min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold"
                                                >
                                                    Ubah
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={selected_quiz.is_locked}
                                                    onClick={() => router.delete(`/admin/quiz-questions/${q.id}`)}
                                                    className="min-h-11 px-3 rounded-[10px] bg-brand-tint text-xs font-bold text-brand"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>
                                        <p className="font-semibold text-ink">{q.question_text}</p>
                                        <QuestionSummary question={q} />

                                        {editingId === q.id && (
                                            <QuestionEditor
                                                initialQuestion={q}
                                                unitLessons={unit_lessons}
                                                disabled={selected_quiz.is_locked}
                                                errors={errors}
                                                onCancel={() => setEditingId(null)}
                                                onSubmit={(payload) => {
                                                    router.put(`/admin/quiz-questions/${q.id}`, payload, {
                                                        onSuccess: () => setEditingId(null),
                                                    });
                                                }}
                                            />
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Quizzes.jsx`**
- **Fungsi & Tujuan:** Antarmuka pengelola Kuis Bagian (`/admin/quizzes`) yang memungkinkan Admin memilih Unit, memantau progres minimal 15 soal, mengimpor soal dari pelajaran atau membuat soal manual dengan pemetaan `primary_lesson_id`, serta mengendalikan status tinjauan kuis.
- **Penjelasan Kode:**
  - **State & Nilai Turunan:** Mengelola `showAdd` (editor soal manual), `showImport` (panel impor dari bank soal pelajaran), `selectedImportIds`, `importing`, dan `editingId`. Menghitung secara reaktif `questionCount`, `isCountValid` (`15 <= count <= 20`), `remainingSlots` (`Math.max(0, 20 - questionCount)`), `totalLessonQuestions`, serta `existingQuestionTexts` (`Set` dari teks soal kuis yang sudah ada untuk memberi lencana penanda `"Sudah ada di kuis"` pada panel impor).
  - **Pemilih Bagian & Kartu Ringkasan Kuis:** Dropdown `#unit_selector` memicu `router.get('/admin/quizzes', { unit_id })` sambil mereset state modal/pilihan lokal. Kartu ringkasan menampilkan judul kuis, `StatusBadge`, counter jumlah soal (`text-success` jika valid, `text-brand` jika belum), tombol aksi status kontekstual (`Ajukan Validasi`, `Batalkan Pengajuan`, `Terbitkan Kuis`), dan `<ProgressBar value={Math.min(15, questionCount)} max={15} />`.
  - **Spanduk Pengaman:** Menampilkan spanduk kunci kuning ketika `selected_quiz.is_locked` dan spanduk peringatan merah saat `!isCountValid`.
  - **Panel Impor & Tambah Soal Manual:** Hanya muncul ketika `!selected_quiz.is_locked && questionCount < 20`. Mode impor menampilkan soal per pelajaran dalam daftar *scrollable* lengkap dengan checkbox, `StatusBadge` pelajaran, penanda duplikat teks, peringatan jika pilihan melebihi `remainingSlots`, dan submit ke `POST /admin/quizzes/${selected_quiz.id}/questions/import`. Mode tambah manual merender `<QuestionEditor unitLessons={unit_lessons} ... />` yang mewajibkan pilihan `primary_lesson_id` dari pelajaran unit terkait.
  - **Daftar Soal Kuis:** Merender `<EmptyState />` bila kosong, atau kartu tiap soal lengkap dengan nomor urut, label tipe soal, nama pelajaran sumber (`primary_lesson_title`), poin, `<QuestionSummary />`, tombol `Ubah` (membuka `<QuestionEditor />` sebaris ke `PUT /admin/quiz-questions/${q.id}`), dan tombol `Hapus` (`DELETE /admin/quiz-questions/${q.id}`). Tombol edit/hapus dinonaktifkan saat `selected_quiz.is_locked`.

### Checkpoint Verifikasi

Pastikan controller bebas error sintaks PHP:

```bash
php -l app/Http/Controllers/Admin/QuizController.php
```

---

## Task 8.6: Membangun `DictionaryService` (v1), Validasi, dan Halaman Kelola Kamus di Panel Admin (`/admin/kamus`)

### Tujuan dan Konsep

Panel Admin memerlukan layanan domain serta antarmuka khusus untuk menambah, menyaring, mengubah, menghapus, mengajukan tinjauan, serta membatalkan pengajuan entri kamus mandiri. Pada tahap ini, kita membangun `DictionaryService` versi awal (v1) khusus operasi Admin — berisi `save`, `delete`, `submitForReview`, `cancelReview`, beserta helper penjaga `ensureEntry`, `ensureEditable`, dan `requirePending` (method keputusan Validator `approve` dan `requestChanges` akan ditambahkan kemudian pada Modul 09 saat membangun Panel Validator). `Admin\DictionaryController` mempertahankan pola *thin controller*: menerima parameter pencarian `q`, memanggil `Vocabulary::dictionary()` agar kosakata materi pelajaran tidak ikut tampil, mengurutkan entri secara alfabetis dengan `mb_strtolower`, serta mendelegasikan seluruh aksi mutasi ke `DictionaryService`.

Di sisi frontend, `resources/js/Pages/Admin/Dictionary.jsx` menampilkan daftar entri kamus yang dikelompokkan berdasarkan huruf awal (`A`, `B`, `C`, dan seterusnya), disertai formulir tambah/ubah sebaris (*inline*), pencarian dengan *debounce* 300 milidetik, pesan error status dari server, serta kontrol tombol yang otomatis menonaktifkan aksi Ubah dan Hapus saat entri berstatus `pending_review`.

### Berkas yang Dibuat atau Diubah

- `app/Services/DictionaryService.php` `[BARU]` (v1 — khusus operasi Admin)
- `app/Http/Requests/Admin/SaveVocabularyRequest.php` `[BARU]`
- `app/Http/Controllers/Admin/DictionaryController.php` `[BARU]`
- `resources/js/Pages/Admin/Dictionary.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Services/DictionaryService.php` (v1 — Operasi Admin)

Buat berkas `app/Services/DictionaryService.php` dengan isi versi awal (khusus operasi Admin) berikut:

```php
<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\Vocabulary;
use Illuminate\Validation\ValidationException;

class DictionaryService
{
    public function save(?Vocabulary $entry, array $data): Vocabulary
    {
        $attributes = [
            'pasan_word' => $data['pasan_word'],
            'indonesian_meaning' => $data['indonesian_meaning'],
            'source_note' => $data['source_note'] ?? null,
            'validation_status' => ContentStatus::Draft,
        ];

        if ($entry === null) {
            return Vocabulary::create($attributes);
        }

        $this->ensureEditable($entry);
        $entry->update($attributes);

        return $entry;
    }

    public function delete(Vocabulary $entry): void
    {
        $this->ensureEditable($entry);
        $entry->delete();
    }

    public function submitForReview(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);

        if (! in_array($entry->validation_status, [ContentStatus::Draft, ContentStatus::ChangesRequested], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hanya entri berstatus Draf atau Perlu Revisi yang dapat diajukan.',
            ]);
        }

        $entry->update(['validation_status' => ContentStatus::PendingReview]);
    }

    public function cancelReview(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang pengajuannya dapat dibatalkan.');

        $entry->update(['validation_status' => ContentStatus::Draft]);
    }

    private function ensureEntry(Vocabulary $entry): void
    {
        abort_if($entry->first_lesson_id !== null, 404);
    }

    private function ensureEditable(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);

        if ($entry->validation_status === ContentStatus::PendingReview) {
            throw ValidationException::withMessages([
                'status' => 'Entri sedang menunggu tinjauan Validator dan terkunci dari perubahan.',
            ]);
        }
    }

    private function requirePending(Vocabulary $entry, string $message): void
    {
        if ($entry->validation_status !== ContentStatus::PendingReview) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
```

**Penjelasan Kode — `app/Services/DictionaryService.php`**
- **Fungsi & Tujuan:** Layanan domain khusus untuk mengelola entri kamus mandiri Admin (`first_lesson_id IS NULL`) pada versi awal (v1) — menangani pembuatan/pembaruan, penghapusan, pengajuan tinjauan, serta pembatalan pengajuan. Method keputusan Validator (`approve` dan `requestChanges`) akan ditambahkan kemudian di Modul 09.
- **Penjelasan Kode:**
  - `save(?Vocabulary $entry, array $data)`: Menyiapkan payload atribut dengan `validation_status => ContentStatus::Draft`. Apabila `$entry === null`, membuat entri kamus baru (`Vocabulary::create`); apabila memperbarui entri yang ada, menjalankan `ensureEditable($entry)` terlebih dahulu lalu memanggil `$entry->update($attributes)` agar suntingan selalu mengembalikan status ke Draf untuk validasi ulang.
  - `delete(Vocabulary $entry)`: Memanggil `ensureEditable($entry)` sebelum menghapus entri sehingga entri yang sedang berstatus `PendingReview` tidak bisa dihapus.
  - `submitForReview(Vocabulary $entry)`: Memanggil `ensureEntry()` lalu memverifikasi bahwa `validation_status` adalah `ContentStatus::Draft` atau `ContentStatus::ChangesRequested` sebelum mengubahnya menjadi `ContentStatus::PendingReview`.
  - `cancelReview(Vocabulary $entry)`: Memanggil `ensureEntry()` dan `requirePending()` sebelum mengembalikan status entri dari `PendingReview` ke `Draft`.
  - `ensureEntry(Vocabulary $entry)`: Guard `abort_if($entry->first_lesson_id !== null, 404)` yang menolak akses apabila record ternyata merupakan kosakata materi pelajaran.
  - `ensureEditable(Vocabulary $entry)`: Memanggil `ensureEntry()` lalu melempar `ValidationException` pada kunci `'status'` bila entri berstatus `ContentStatus::PendingReview`.
  - `requirePending(Vocabulary $entry, string $message)`: Memastikan status entri saat ini adalah `ContentStatus::PendingReview` sebelum aksi pembatalan diproses.
- **Breakdown Query & Transaksi:**
  - `save()`: Menjalankan query `INSERT INTO vocabularies` (`Vocabulary::create`) atau `UPDATE vocabularies` (`$entry->update`) setelah guard memastikan `first_lesson_id === null` dan status bukan `PendingReview`.
  - `delete()`: Menjalankan `DELETE FROM vocabularies WHERE id = ?` setelah lolos guard `ensureEditable()`.
  - `submitForReview()` & `cancelReview()`: Menjalankan operasi pembaruan status baris tunggal (`UPDATE vocabularies SET validation_status = ? WHERE id = ?`) secara langsung di database.

#### 2. `app/Http/Requests/Admin/SaveVocabularyRequest.php`

Buat berkas `app/Http/Requests/Admin/SaveVocabularyRequest.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVocabularyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'pasan_word' => trim((string) $this->input('pasan_word', '')),
            'indonesian_meaning' => trim((string) $this->input('indonesian_meaning', '')),
        ]);
    }

    public function rules(): array
    {
        $current = $this->route('vocabulary');

        return [
            'pasan_word' => ['required', 'string', 'max:200'],
            'indonesian_meaning' => [
                'required',
                'string',
                'max:255',
                Rule::unique('vocabularies', 'indonesian_meaning')
                    ->whereNull('first_lesson_id')
                    ->where('pasan_word', $this->input('pasan_word'))
                    ->ignore($current?->id),
            ],
            'source_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'indonesian_meaning.unique' => 'Entri dengan kata dan arti yang sama sudah ada di kamus.',
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Requests/Admin/SaveVocabularyRequest.php`**
- **Fungsi & Tujuan:** `FormRequest` khusus untuk memvalidasi input pembuatan dan pembaruan entri kamus mandiri Admin (`/admin/kamus`), memastikan kata Bahasa Pasan dan artinya bersih dari spasi berlebih serta tidak menduplikasi entri kamus mandiri yang sudah ada.
- **Penjelasan Kode:**
  - `authorize()`: Mengembalikan `true` karena pembatasan peran Admin ditangani oleh middleware rute `role:admin`.
  - `prepareForValidation()`: Melakukan `trim()` pada `pasan_word` dan `indonesian_meaning` sebelum aturan validasi dijalankan agar spasi di awal/akhir tidak lolos pengecekan `required` maupun lolos dari pengecekan duplikat.
  - `rules()`: Mengambil model rute `$this->route('vocabulary')` (bernilai `null` saat `store`, berisi instance `Vocabulary` saat `update`). Menetapkan validasi `pasan_word` (`required`, maks 200), `indonesian_meaning` (`required`, maks 255, plus aturan unik kombinasi), dan `source_note` (`nullable`, maks 1000).
  - `messages()`: Menyediakan pesan error berbahasa Indonesia yang jelas pada `indonesian_meaning.unique` ketika pasangan kata dan arti yang sama sudah terdaftar di kamus.
- **Breakdown Query & Transaksi:**
  - `Rule::unique('vocabularies', 'indonesian_meaning')->whereNull('first_lesson_id')->where('pasan_word', $this->input('pasan_word'))->ignore($current?->id)`: Mengeksekusi query `SELECT COUNT(*)` ke tabel `vocabularies` yang dibatasi hanya pada entri kamus mandiri (`first_lesson_id IS NULL`) dengan `pasan_word` dan `indonesian_meaning` identik, sambil mengecualikan ID entri sendiri saat operasi `update`. Dengan `whereNull('first_lesson_id')`, kosakata milik materi pelajaran tidak menghalangi Admin menambahkan kata yang sama ke kamus mandiri. Tidak ada transaksi tulis pada `FormRequest` ini.

#### 3. `app/Http/Controllers/Admin/DictionaryController.php`

Buat berkas `app/Http/Controllers/Admin/DictionaryController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveVocabularyRequest;
use App\Models\Vocabulary;
use App\Services\DictionaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DictionaryController extends Controller
{
    public function __construct(private DictionaryService $dictionary)
    {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $query = Vocabulary::dictionary();
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('pasan_word', 'like', "%{$q}%")
                    ->orWhere('indonesian_meaning', 'like', "%{$q}%");
            });
        }

        $vocabularies = $query->get()
            ->sortBy(fn (Vocabulary $v) => mb_strtolower($v->pasan_word))
            ->map(fn (Vocabulary $v) => [
                'id' => $v->id,
                'pasan_word' => $v->pasan_word,
                'indonesian_meaning' => $v->indonesian_meaning,
                'source_note' => $v->source_note,
                'validation_status' => $v->validation_status->value,
            ])
            ->values();

        return Inertia::render('Admin/Dictionary', [
            'vocabularies' => $vocabularies,
            'filters' => ['q' => $q],
        ]);
    }

    public function store(SaveVocabularyRequest $request): RedirectResponse
    {
        $this->dictionary->save(null, $request->validated());

        return back()->with('success', 'Entri kamus berhasil ditambahkan sebagai Draf.');
    }

    public function update(SaveVocabularyRequest $request, Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->save($vocabulary, $request->validated());

        return back()->with('success', 'Entri kamus berhasil diperbarui dan kembali berstatus Draf.');
    }

    public function destroy(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->delete($vocabulary);

        return back()->with('success', 'Entri kamus berhasil dihapus.');
    }

    public function submitReview(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->submitForReview($vocabulary);

        return back()->with('success', 'Entri kamus diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->cancelReview($vocabulary);

        return back()->with('success', 'Pengajuan entri kamus dibatalkan.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/DictionaryController.php`**
- **Fungsi & Tujuan:** Controller *thin* untuk pengelolaan kamus mandiri di `/admin/kamus` — menyediakan pencarian entri kamus serta mendelegasikan operasi simpan, hapus, ajukan tinjauan, dan batal tinjauan ke `DictionaryService`.
- **Penjelasan Kode:**
  - `__construct(private DictionaryService $dictionary)`: Menyuntikkan `DictionaryService` agar seluruh logika bisnis (penguncian status `pending_review`, reset status ke `draft` saat update, dan transisi review) tetap berada di layer service.
  - `index(Request $request)`: Membaca dan men-`trim` parameter query `q`, memfilter entri kamus mandiri (`Vocabulary::dictionary()`), mengurutkan secara alfabetis *case-insensitive*, memproyeksikan 5 field eksplisit (`id`, `pasan_word`, `indonesian_meaning`, `source_note`, `validation_status`), lalu merender `Admin/Dictionary` bersama `filters => ['q' => $q]`.
  - `store(SaveVocabularyRequest $request)`: Memanggil `$this->dictionary->save(null, $request->validated())` untuk menyimpan entri baru berstatus Draf.
  - `update(SaveVocabularyRequest $request, Vocabulary $vocabulary)`: Memanggil `$this->dictionary->save($vocabulary, $request->validated())` untuk memperbarui entri dan mengembalikannya ke status Draf.
  - `destroy(Vocabulary $vocabulary)`: Memanggil `$this->dictionary->delete($vocabulary)`.
  - `submitReview(Vocabulary $vocabulary)` & `cancelReview(Vocabulary $vocabulary)`: Mendelegasikan pengajuan dan pembatalan tinjauan Validator ke `DictionaryService`.
- **Breakdown Query & Transaksi:**
  - `index()`: Memulai query dari scope `Vocabulary::dictionary()` (yang memfilter `whereNull('first_lesson_id')` agar kosakata materi pelajaran tidak tercampur). Bila `$q !== ''`, menambahkan klausa terkelompok `where(fn ($sub) => $sub->where('pasan_word', 'like', "%{$q}%")->orWhere('indonesian_meaning', 'like', "%{$q}%"))` agar operator `OR` terisolasi di dalam tanda kurung dan tidak mematahkan filter `first_lesson_id IS NULL`. Hasil `$query->get()` kemudian diurutkan dengan `sortBy(fn (Vocabulary $v) => mb_strtolower($v->pasan_word))` untuk konsistensi urutan huruf tanpa sensitivitas kapital.
  - Seluruh query tulis (`INSERT`, `UPDATE`, `DELETE`) dan pengamanan transaksi pada `store`, `update`, `destroy`, `submitReview`, dan `cancelReview` didelegasikan sepenuhnya ke `DictionaryService`.

#### 4. `resources/js/Pages/Admin/Dictionary.jsx`

Buat berkas `resources/js/Pages/Admin/Dictionary.jsx` dengan isi lengkap berikut:

```jsx
import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus, Search, Send, RotateCcw, Trash2, Pencil, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

function EntryForm({ initial = null, onDone, onCancel = null }) {
    const form = useForm({
        pasan_word: initial?.pasan_word ?? '',
        indonesian_meaning: initial?.indonesian_meaning ?? '',
        source_note: initial?.source_note ?? '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                if (!initial) form.reset();
                onDone();
            },
        };
        if (initial) {
            form.put(`/admin/kamus/${initial.id}`, options);
        } else {
            form.post('/admin/kamus', options);
        }
    };

    const field = (name, label, placeholder, required = true) => (
        <div>
            <label htmlFor={`${initial?.id ?? 'new'}_${name}`} className="block text-sm font-semibold text-ink mb-1">
                {label}
            </label>
            <input
                id={`${initial?.id ?? 'new'}_${name}`}
                type="text"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                placeholder={placeholder}
                required={required}
                className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
            />
            {form.errors[name] && (
                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                    <span>{form.errors[name]}</span>
                </p>
            )}
        </div>
    );

    return (
        <form onSubmit={handleSubmit} className="space-y-3 bg-surface-soft border border-border-subtle rounded-[16px] p-4">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                {field('pasan_word', 'Kata Bahasa Pasan', 'Contoh: Tabea')}
                {field('indonesian_meaning', 'Arti Bahasa Indonesia', 'Contoh: Salam hormat')}
                {field('source_note', 'Catatan Sumber (opsional)', 'Penutur atau asal data', false)}
            </div>
            <div className="flex flex-wrap gap-2 justify-end">
                {onCancel && (
                    <TactileButton variant="neutral" onClick={onCancel}>
                        Batal
                    </TactileButton>
                )}
                <TactileButton type="submit" variant="brand" disabled={form.processing}>
                    {form.processing ? 'Menyimpan...' : initial ? 'Simpan Perubahan' : 'Simpan Entri'}
                </TactileButton>
            </div>
        </form>
    );
}

function EntryRow({ entry }) {
    const [editing, setEditing] = useState(false);
    const locked = entry.validation_status === 'pending_review';
    const canSubmit = entry.validation_status === 'draft' || entry.validation_status === 'changes_requested';

    const act = (method, url) => router[method](url, {}, { preserveScroll: true });

    const handleDelete = () => {
        if (window.confirm(`Hapus entri "${entry.pasan_word}" dari kamus?`)) {
            act('delete', `/admin/kamus/${entry.id}`);
        }
    };

    return (
        <div className="p-4 space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="space-y-0.5 min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-bold text-lg text-ink">{entry.pasan_word}</span>
                        <StatusBadge status={entry.validation_status} />
                    </div>
                    <p className="text-sm font-semibold text-ink-soft">{entry.indonesian_meaning}</p>
                    {entry.source_note && <p className="text-xs text-ink-soft">{entry.source_note}</p>}
                </div>

                <div className="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        disabled={locked}
                        onClick={() => setEditing((prev) => !prev)}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                    >
                        <Pencil className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Ubah</span>
                    </button>
                    {canSubmit && (
                        <TactileButton
                            variant="accent"
                            onClick={() => act('post', `/admin/kamus/${entry.id}/submit-review`)}
                            className="min-h-11 px-3 text-xs"
                        >
                            <Send className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Ajukan Validasi</span>
                        </TactileButton>
                    )}
                    {locked && (
                        <TactileButton
                            variant="neutral"
                            onClick={() => act('post', `/admin/kamus/${entry.id}/cancel-review`)}
                            className="min-h-11 px-3 text-xs"
                        >
                            <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Batalkan Pengajuan</span>
                        </TactileButton>
                    )}
                    <button
                        type="button"
                        disabled={locked}
                        onClick={handleDelete}
                        aria-label={`Hapus ${entry.pasan_word}`}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] bg-brand-tint text-brand text-xs font-bold disabled:opacity-40"
                    >
                        <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Hapus</span>
                    </button>
                </div>
            </div>

            {editing && (
                <EntryForm initial={entry} onDone={() => setEditing(false)} onCancel={() => setEditing(false)} />
            )}
        </div>
    );
}

export default function Dictionary({ vocabularies, filters }) {
    const { errors } = usePage().props;
    const [q, setQ] = useState(filters.q || '');
    const [showAdd, setShowAdd] = useState(false);

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get('/admin/kamus', { q }, { preserveState: true, replace: true });
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const groups = vocabularies.reduce((acc, entry) => {
        const letter = entry.pasan_word.charAt(0).toUpperCase();
        (acc[letter] ||= []).push(entry);
        return acc;
    }, {});

    return (
        <AppLayout>
            <Head title="Kelola Kamus" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">Kelola Kamus</h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Entri kamus diinput langsung oleh Admin, lalu diperiksa Validator sebelum tampil bagi Pelajar. Kosakata pada materi pelajaran tidak otomatis masuk kamus.
                        </p>
                    </div>
                    <TactileButton variant="brand" onClick={() => setShowAdd((prev) => !prev)}>
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        <span>Tambah Entri</span>
                    </TactileButton>
                </div>

                {errors.status && (
                    <div role="alert" className="p-4 rounded-[16px] bg-brand-tint border border-brand text-sm font-semibold text-brand flex items-center gap-2.5">
                        <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                        <span>{errors.status}</span>
                    </div>
                )}

                {showAdd && <EntryForm onDone={() => setShowAdd(false)} onCancel={() => setShowAdd(false)} />}

                <div className="relative">
                    <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                    <label htmlFor="admin_dict_search" className="sr-only">
                        Cari kata Bahasa Pasan atau arti Indonesia
                    </label>
                    <input
                        id="admin_dict_search"
                        type="search"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Cari kata Bahasa Pasan atau arti..."
                        className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                    />
                </div>

                {vocabularies.length === 0 ? (
                    <EmptyState
                        title="Belum ada entri kamus"
                        description="Klik Tambah Entri untuk menambahkan kata Bahasa Pasan beserta artinya."
                    />
                ) : (
                    <div className="space-y-5">
                        {Object.entries(groups).map(([letter, entries]) => (
                            <section key={letter} className="space-y-2">
                                <h2 className="font-display text-lg font-bold text-brand">{letter}</h2>
                                <div className="bg-surface border border-border-subtle rounded-[16px] divide-y divide-border-subtle">
                                    {entries.map((entry) => (
                                        <EntryRow key={entry.id} entry={entry} />
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Dictionary.jsx`**
- **Fungsi & Tujuan:** Halaman React Panel Admin untuk mengelola entri kamus mandiri yang dikelompokkan berdasarkan huruf awal (`A`–`Z`), lengkap dengan pencarian *debounced*, form tambah/sunting sebaris, dan kontrol tombol yang mengikuti status validasi.
- **Penjelasan Kode:**
  - **Subkomponen `EntryForm({ initial = null, onDone, onCancel = null })`:** Komponen formulir serbaguna berbasis `useForm` untuk mode tambah (`initial === null` -> `POST /admin/kamus` + `form.reset()`) maupun mode ubah (`initial` terisi -> `PUT /admin/kamus/${initial.id}`) dengan `preserveScroll: true`. Helper `field(...)` memberi atribut `id` unik berawalan `${initial?.id ?? 'new'}` agar asosiasi `<label htmlFor>` tetap valid meskipun beberapa baris dibuka untuk disunting bersamaan, serta merender pesan error validasi per kolom.
  - **Subkomponen `EntryRow({ entry })`:** Menampilkan `pasan_word`, `StatusBadge`, `indonesian_meaning`, dan `source_note` opsional. Menghitung flag `locked` (`entry.validation_status === 'pending_review'`) dan `canSubmit` (`draft` atau `changes_requested`). Saat `locked`, tombol `Ubah` dan `Hapus` otomatis dinonaktifkan (`disabled={locked}`) dan tombol `Batalkan Pengajuan` (`POST /admin/kamus/${entry.id}/cancel-review`) menggantikan `Ajukan Validasi` (`POST /admin/kamus/${entry.id}/submit-review`). Aksi hapus dilindungi `window.confirm`, dan klik `Ubah` membuka `<EntryForm />` secara *inline* di bawah baris. Semua kontrol memakai `min-h-11` (target sentuh ≥ 44px).
  - **Komponen Utama `Dictionary({ vocabularies, filters })`:** Mengelola state pencarian `q` dengan `useEffect` ber-`setTimeout` 300ms (*debounce*) yang memanggil `router.get('/admin/kamus', { q }, { preserveState: true, replace: true })` hanya jika `q` berubah dari `filters.q`, serta membersihkan timer pada *cleanup* agar tidak menumpuk request. Mengelompokkan `vocabularies` ke objek `groups` berdasarkan huruf pertama kapital (`entry.pasan_word.charAt(0).toUpperCase()`), menampilkan banner error `errors.status` dengan `role="alert"`, toggle `<EntryForm />` baru, dan `<EmptyState />` saat daftar kosong.

### Checkpoint Verifikasi

Pastikan seluruh berkas PHP untuk layanan, validasi, dan controller kamus Admin bebas error sintaks dengan menjalankan:

```bash
php -l app/Services/DictionaryService.php
php -l app/Http/Requests/Admin/SaveVocabularyRequest.php
php -l app/Http/Controllers/Admin/DictionaryController.php
```

---

## Task 8.7: Membangun Manajemen Akun Validator, Memperbarui Rute `/admin/*`, dan Menjalankan `AdminContentManagementTest`

### Tujuan dan Konsep

Akun Validator dibuat khusus oleh Admin agar penutur jati atau ahli Bahasa Pasan bisa langsung masuk dengan `username` tanpa kewajiban memiliki alamat `email`. Admin juga harus dapat menonaktifkan atau mengaktifkan kembali akun Validator kapan saja melalui tombol status, yang langsung dibaca oleh middleware `EnsureUserHasRole` saat sesi berjalan.

Setelah seluruh controller dan halaman React Admin siap, kita mengganti rute placeholder `/admin` dari Modul 03 di `routes/web.php` dengan blok rute `admin.*` yang lengkap, lalu menjalankan pengujian fitur `AdminContentManagementTest` serta kompilasi aset frontend `npm run build`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/ValidatorManagementController.php` `[BARU]`
- `resources/js/Pages/Admin/Validators.jsx` `[BARU]`
- `routes/web.php` `[UBAH]`
- `tests/Feature/AdminContentManagementTest.php` `[BARU]`

### Langkah dan Kode Lengkap

Buat berkas `app/Http/Controllers/Admin/ValidatorManagementController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ValidatorManagementController extends Controller
{
    public function index(): Response
    {
        $validators = Profile::with('user:id,username,email')
            ->where('role', UserRole::Validator)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Profile $profile) => [
                'id' => $profile->id,
                'full_name' => $profile->full_name,
                'username' => $profile->user?->username,
                'email' => $profile->user?->email,
                'is_active' => $profile->is_active,
                'created_at' => $profile->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/Validators', [
            'validators' => $validators,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'username' => strtolower(trim((string) $request->input('username', ''))),
            'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null,
        ]);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', 'unique:users,username'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
        ]);

        DB::transaction(function () use ($validated) {
            $user = User::create([
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
                'password' => Hash::make($validated['password']),
            ]);

            Profile::create([
                'id' => $user->id,
                'full_name' => trim($validated['full_name']),
                'role' => UserRole::Validator,
                'is_active' => true,
            ]);
        });

        return back()->with('success', 'Akun Validator baru berhasil ditambahkan.');
    }

    public function toggleStatus(Profile $profile): RedirectResponse
    {
        if ($profile->role !== UserRole::Validator) {
            abort(403, 'Hanya akun Validator yang dapat diubah statusnya di halaman ini.');
        }

        $profile->update([
            'is_active' => ! $profile->is_active,
        ]);

        $label = $profile->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun Validator {$profile->full_name} berhasil {$label}.");
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Admin/ValidatorManagementController.php`**
- **Fungsi & Tujuan:** Controller Admin untuk mengelola siklus hidup akun Validator (`/admin/validators`) — mendaftar seluruh Validator, membuat akun Validator baru berbasis `username` (tanpa kewajiban `email`), serta mengaktifkan atau menonaktifkan akun Validator.
- **Penjelasan Kode:**
  - `index()`: Mengambil seluruh profil berperanan `UserRole::Validator` beserta data `user` terkait, mengurutkan dari yang terbaru, memproyeksikan kolom eksplisit (`id`, `full_name`, `username`, `email`, `is_active`, `created_at`), lalu merender `Admin/Validators`.
  - `store(Request $request)`: Menormalisasi `username` (`strtolower(trim(...))`) dan `email` (diubah ke `null` jika kosong) melalui `$request->merge(...)` sebelum validasi. Memvalidasi `full_name` (maks 150), `username` (3–50 karakter, regex `/^[a-z0-9._-]+$/`, unik pada `users.username`), `email` (`nullable`, format email valid, unik pada `users.email`), dan `password` (minimal 8 karakter via `Password::min(8)`). Membuat `User` (dengan `Hash::make`) dan `Profile` (`role => UserRole::Validator`, `is_active => true`) dengan UUID yang sama.
  - `toggleStatus(Profile $profile)`: Melakukan guard otorisasi eksplisit `if ($profile->role !== UserRole::Validator) abort(403, ...)` agar endpoint tidak dapat disalahgunakan untuk menonaktifkan akun Admin atau Pelajar. Membalik nilai boolean `is_active` dan mengembalikan flash message sesuai status baru (`diaktifkan` / `dinonaktifkan`).
- **Breakdown Query & Transaksi:**
  - `index()`: Menjalankan `Profile::with('user:id,username,email')->where('role', UserRole::Validator)->orderByDesc('created_at')->get()` — menggunakan proyeksi kolom terbatas pada relasi `user` sehingga `password` hash dan `remember_token` tidak ikut dimuat, serta mencegah N+1 query.
  - `store()`: Aturan validasi menjalankan `SELECT EXISTS` untuk mengecek keunikan `username` dan `email` di tabel `users`. Kemudian di dalam `DB::transaction()`, mengeksekusi `User::create(...)` diikuti `Profile::create(['id' => $user->id, ...])` secara atomik sehingga tidak pernah tercipta baris `users` yatim tanpa `profiles`.
  - `toggleStatus()`: Menjalankan satu query `UPDATE profiles SET is_active = ? WHERE id = ?` melalui `$profile->update(['is_active' => ! $profile->is_active])`. Perubahan ini langsung dibaca oleh middleware `EnsureUserHasRole` pada request Validator berikutnya.

Selanjutnya, buat berkas `resources/js/Pages/Admin/Validators.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { UserPlus, CheckCircle2, XCircle, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

export default function Validators({ validators }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        full_name: '',
        username: '',
        email: '',
        password: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/admin/validators', {
            onSuccess: () => reset(),
        });
    };

    return (
        <AppLayout>
            <Head title="Manajemen Akun Validator" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Manajemen Akun Validator
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Buat akun Validator menggunakan username agar penutur atau ahli bahasa dapat langsung masuk tanpa perlu email khusus.
                    </p>
                </div>

                <form
                    onSubmit={handleSubmit}
                    className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 sm:p-6 space-y-4"
                >
                    <h2 className="font-display text-lg font-bold text-ink flex items-center gap-2">
                        <UserPlus className="w-5 h-5 text-brand" aria-hidden="true" />
                        <span>Tambah Akun Validator</span>
                    </h2>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label htmlFor="val_name" className="block text-sm font-semibold text-ink mb-1">
                                Nama Lengkap
                            </label>
                            <input
                                id="val_name"
                                type="text"
                                value={data.full_name}
                                onChange={(e) => setData('full_name', e.target.value)}
                                placeholder="Nama penutur / ahli"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                                required
                            />
                            {errors.full_name && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.full_name}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="val_username" className="block text-sm font-semibold text-ink mb-1">
                                Username (huruf kecil, angka, titik, atau garis bawah)
                            </label>
                            <input
                                id="val_username"
                                type="text"
                                value={data.username}
                                onChange={(e) => setData('username', e.target.value)}
                                placeholder="validator_pasan"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                                required
                            />
                            {errors.username && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.username}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="val_email" className="block text-sm font-semibold text-ink mb-1">
                                Email (opsional)
                            </label>
                            <input
                                id="val_email"
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="Boleh dikosongkan"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                            />
                            {errors.email && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.email}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="val_pass" className="block text-sm font-semibold text-ink mb-1">
                                Password Awal
                            </label>
                            <input
                                id="val_pass"
                                type="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                placeholder="Minimal 8 karakter"
                                className="w-full h-12 px-3.5 rounded-[12px] border border-border-control text-sm"
                                required
                            />
                            {errors.password && (
                                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.password}</span>
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <TactileButton type="submit" variant="brand" disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Buat Akun Validator'}
                        </TactileButton>
                    </div>
                </form>

                {validators.length === 0 ? (
                    <EmptyState
                        title="Belum ada akun Validator"
                        description="Tambahkan minimal satu Validator untuk memeriksa materi Bahasa Pasan."
                    />
                ) : (
                    <div className="bg-surface border border-border-subtle rounded-[16px] divide-y divide-border-subtle">
                        {validators.map((validator) => (
                            <div
                                key={validator.id}
                                className="p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                            >
                                <div>
                                    <p className="font-semibold text-ink">{validator.full_name}</p>
                                    <p className="text-sm text-ink-soft">
                                        {validator.username ? `@${validator.username}` : '-'}
                                        {validator.email ? ` | ${validator.email}` : ''}
                                    </p>
                                </div>

                                <div className="flex items-center gap-3">
                                    <span
                                        className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[8px] border text-xs font-semibold ${
                                            validator.is_active
                                                ? 'bg-success-tint text-success border-success'
                                                : 'bg-brand-tint text-brand border-brand'
                                        }`}
                                    >
                                        {validator.is_active ? (
                                            <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                        ) : (
                                            <XCircle className="w-3.5 h-3.5" aria-hidden="true" />
                                        )}
                                        <span>{validator.is_active ? 'Aktif' : 'Nonaktif'}</span>
                                    </span>

                                    <TactileButton
                                        variant="neutral"
                                        onClick={() => router.patch(`/admin/validators/${validator.id}/toggle-status`)}
                                        className="min-h-11 px-3.5 text-xs"
                                    >
                                        {validator.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                    </TactileButton>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Admin/Validators.jsx`**
- **Fungsi & Tujuan:** Antarmuka React untuk halaman Manajemen Akun Validator (`/admin/validators`), menyediakan formulir pembuatan akun Validator baru serta daftar akun lengkap dengan indikator status dan tombol toggle aktif/nonaktif.
- **Penjelasan Kode:**
  - Menggunakan `useForm` Inertia dengan field `full_name`, `username`, `email`, dan `password`. `handleSubmit` mengirim `POST /admin/validators` dan memanggil `reset()` pada callback `onSuccess` agar formulir kembali bersih.
  - **Formulir Tambah Validator:** Grid 2 kolom responsif (`grid-cols-1 md:grid-cols-2`) dengan input berdimensi nyaman (`h-12`) untuk Nama Lengkap, Username, Email (opsional, tanpa atribut `required`), dan Password Awal. Setiap field menampilkan pesan error validasi server disertai ikon `AlertCircle`.
  - **Daftar Akun Validator:** Merender `<EmptyState />` bila `validators.length === 0`. Bila ada data, merender daftar kartu berisi nama lengkap, `@username` (dan `email` bila ada), lencana status yang memadukan warna token (`bg-success-tint`/`bg-brand-tint`), ikon (`CheckCircle2`/`XCircle`), dan teks (`Aktif`/`Nonaktif`), serta tombol `TactileButton` (`min-h-11`) yang memicu `router.patch('/admin/validators/${validator.id}/toggle-status')`.

Sekarang perbarui `routes/web.php` menggunakan potongan berjangkar berikut. Pertama, tambahkan daftar statement `use` untuk keenam controller Admin tepat di bagian atas `routes/web.php` sebelum `use` controller Auth:

```php
<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DictionaryController as AdminDictionaryController;
use App\Http\Controllers\Admin\LessonBuilderController;
use App\Http\Controllers\Admin\QuizController as AdminQuizController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\ValidatorManagementController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
```

**Penjelasan Kode — `routes/web.php` (Impor Controller Admin)**
- **Fungsi & Tujuan:** Mendaftarkan seluruh controller Panel Admin ke `routes/web.php` tanpa bentrok nama dengan controller milik Pelajar.
- **Penjelasan Kode:**
  - Mengimpor 6 controller Admin (`DashboardController`, `DictionaryController` dengan alias `AdminDictionaryController`, `LessonBuilderController`, `QuizController` dengan alias `AdminQuizController`, `UnitController`, dan `ValidatorManagementController`). Pemberian alias mencegah tabrakan nama kelas dengan `Learner\DictionaryController` dan `Learner\QuizController`.

Selanjutnya, cari grup rute placeholder `admin.*` dari Modul 03 pada `routes/web.php` (di antara grup rute `validator.*` dan grup rute `preview.*`), lalu ganti blok `Route::middleware(['auth', 'role:admin'])...` tersebut dengan definisi rute lengkap berikut:

```php
    // ... akhir grup rute validator.*
    Route::get('/', fn () => response('Validator Queue Placeholder'))->name('queue');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/units', [UnitController::class, 'index'])->name('units.index');
    Route::post('/units', [UnitController::class, 'store'])->name('units.store');
    Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');
    Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');
    Route::post('/units/{unit}/lessons', [UnitController::class, 'storeLesson'])->name('lessons.store');
    Route::delete('/lessons/{lesson}', [UnitController::class, 'destroyLesson'])->name('lessons.destroy');

    Route::get('/lessons/{lesson}', [LessonBuilderController::class, 'edit'])->name('lessons.edit');
    Route::put('/lessons/{lesson}', [LessonBuilderController::class, 'update'])->name('lessons.update');
    Route::post('/lessons/{lesson}/activities', [LessonBuilderController::class, 'storeActivity'])->name('lessons.activities.store');
    Route::delete('/activities/{activity}', [LessonBuilderController::class, 'destroyActivity'])->name('activities.destroy');
    Route::patch('/lessons/{lesson}/activities/reorder', [LessonBuilderController::class, 'reorderActivities'])->name('lessons.activities.reorder');
    Route::put('/activities/{activity}/material', [LessonBuilderController::class, 'updateMaterial'])->name('activities.material.update');

    Route::post('/activities/{activity}/questions', [LessonBuilderController::class, 'storeQuestion'])->name('activities.questions.store');
    Route::put('/lesson-questions/{question}', [LessonBuilderController::class, 'updateQuestion'])->name('lesson-questions.update');
    Route::delete('/lesson-questions/{question}', [LessonBuilderController::class, 'destroyQuestion'])->name('lesson-questions.destroy');

    Route::post('/lessons/{lesson}/submit-review', [LessonBuilderController::class, 'submitReview'])->name('lessons.submit-review');
    Route::post('/lessons/{lesson}/cancel-review', [LessonBuilderController::class, 'cancelReview'])->name('lessons.cancel-review');
    Route::post('/lessons/{lesson}/publish', [LessonBuilderController::class, 'publish'])->name('lessons.publish');

    Route::get('/quizzes', [AdminQuizController::class, 'index'])->name('quizzes.index');
    Route::post('/quizzes/{quiz}/questions/import', [AdminQuizController::class, 'importQuestions'])->name('quizzes.questions.import');
    Route::post('/quizzes/{quiz}/questions', [AdminQuizController::class, 'storeQuestion'])->name('quizzes.questions.store');
    Route::put('/quiz-questions/{question}', [AdminQuizController::class, 'updateQuestion'])->name('quiz-questions.update');
    Route::delete('/quiz-questions/{question}', [AdminQuizController::class, 'destroyQuestion'])->name('quiz-questions.destroy');
    Route::post('/quizzes/{quiz}/submit-review', [AdminQuizController::class, 'submitReview'])->name('quizzes.submit-review');
    Route::post('/quizzes/{quiz}/cancel-review', [AdminQuizController::class, 'cancelReview'])->name('quizzes.cancel-review');
    Route::post('/quizzes/{quiz}/publish', [AdminQuizController::class, 'publish'])->name('quizzes.publish');

    Route::get('/validators', [ValidatorManagementController::class, 'index'])->name('validators.index');
    Route::post('/validators', [ValidatorManagementController::class, 'store'])->name('validators.store');
    Route::patch('/validators/{profile}/toggle-status', [ValidatorManagementController::class, 'toggleStatus'])->name('validators.toggle');

    Route::get('/kamus', [AdminDictionaryController::class, 'index'])->name('dictionary.index');
    Route::post('/kamus', [AdminDictionaryController::class, 'store'])->name('dictionary.store');
    Route::put('/kamus/{vocabulary}', [AdminDictionaryController::class, 'update'])->name('dictionary.update');
    Route::delete('/kamus/{vocabulary}', [AdminDictionaryController::class, 'destroy'])->name('dictionary.destroy');
    Route::post('/kamus/{vocabulary}/submit-review', [AdminDictionaryController::class, 'submitReview'])->name('dictionary.submit-review');
    Route::post('/kamus/{vocabulary}/cancel-review', [AdminDictionaryController::class, 'cancelReview'])->name('dictionary.cancel-review');
});

Route::middleware(['auth', 'role:admin,validator'])->prefix('preview')->name('preview.')->group(function () {
    Route::get('/', fn () => response('Preview Path Placeholder'))->name('path');
});
```

**Penjelasan Kode — `routes/web.php` (Grup Rute `admin.*`)**
- **Fungsi & Tujuan:** Menggantikan rute placeholder `/admin` dari Modul 03 dengan definisi lengkap seluruh endpoint Panel Admin di bawah satu grup rute terproteksi.
- **Penjelasan Kode:**
  - **Grup Rute `admin.*`:** Dibungkus `Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')` sehingga seluruh 33 rute di dalamnya otomatis terproteksi autentikasi, peran `admin`, dan status akun aktif (`is_active`) di server:
    - Dasbor: `GET /admin` (`admin.dashboard`).
    - Kurikulum & Bagian: CRUD `units` (`index`, `store`, `update`, `destroy`) dan tambah/hapus pelajaran (`units/{unit}/lessons`, `lessons/{lesson}`).
    - LessonBuilder: `edit`/`update` pelajaran, CRUD + `PATCH reorder` aktivitas, `PUT` materi aktivitas, CRUD soal latihan (`activities/{activity}/questions`, `lesson-questions/{question}`), serta aksi siklus validasi (`submit-review`, `cancel-review`, `publish`).
    - Kuis Bagian: `GET /admin/quizzes`, `POST .../questions/import` (ditempatkan sebelum rute `questions` umum), CRUD soal kuis (`quizzes/{quiz}/questions`, `quiz-questions/{question}`), serta aksi siklus validasi kuis.
    - Validator: `GET`/`POST /admin/validators` dan `PATCH /admin/validators/{profile}/toggle-status`.
    - Kamus Mandiri: CRUD `/admin/kamus` beserta `submit-review` dan `cancel-review`.
- **Breakdown Query & Transaksi:** Tidak ada query langsung pada definisi rute; seluruh permintaan ke grup `/admin/*` melewati middleware `auth` dan `EnsureUserHasRole` (`role:admin`) sebelum menyentuh controller, lalu menggunakan *route model binding* Laravel untuk mengikat parameter `{unit}`, `{lesson}`, `{activity}`, `{question}`, `{quiz}`, `{profile}`, dan `{vocabulary}`.

Selanjutnya, buat berkas pengujian `tests/Feature/AdminContentManagementTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\Profile;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use App\Services\ScoringService;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can build lesson activities, reorder them, manage validators, and version published edits', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Materi 1',
    ])->assertRedirect();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Latihan 1',
    ])->assertRedirect();

    $activities = LessonActivity::where('lesson_id', $lesson->id)->orderBy('order_number')->get();
    expect($activities)->toHaveCount(2);

    $this->patch("/admin/lessons/{$lesson->id}/activities/reorder", [
        'ordered_ids' => [$activities[1]->id, $activities[0]->id],
    ])->assertRedirect();

    expect($activities[1]->fresh()->order_number)->toBe(1);
    expect($activities[0]->fresh()->order_number)->toBe(2);

    $this->post("/admin/activities/{$activities[1]->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Apa arti kata uji?',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect();

    $lesson->update(['status' => ContentStatus::Published]);

    $this->put("/admin/lessons/{$lesson->id}", [
        'title' => 'Judul Revisi',
        'description' => 'Deskripsi baru',
        'objective' => 'Tujuan baru',
    ])->assertRedirect();

    $lesson->refresh();
    expect($lesson->content_version)->toBe(2);
    expect($lesson->status)->toBe(ContentStatus::Draft);

    $this->post('/admin/validators', [
        'full_name' => 'Validator Baru',
        'username' => 'validator_baru',
        'password' => 'password123',
    ])->assertRedirect();

    $newValidator = Profile::where('full_name', 'Validator Baru')->firstOrFail();
    expect($newValidator->role)->toBe(UserRole::Validator);
    expect($newValidator->user->username)->toBe('validator_baru');
    expect($newValidator->user->email)->toBeNull();
    expect($newValidator->is_active)->toBeTrue();

    $this->patch("/admin/validators/{$newValidator->id}/toggle-status")->assertRedirect();
    expect($newValidator->fresh()->is_active)->toBeFalse();
});

test('admin cannot submit unit quiz for review unless it has 15 to 20 questions mapped to unit lessons', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $unit = Unit::where('order_number', 1)->firstOrFail();
    $quiz = UnitQuiz::where('unit_id', $unit->id)->firstOrFail();
    $lesson = Lesson::where('unit_id', $unit->id)->firstOrFail();

    for ($i = 1; $i <= 14; $i++) {
        $this->post("/admin/quizzes/{$quiz->id}/questions", [
            'primary_lesson_id' => $lesson->id,
            'question_type' => QuestionType::MultipleChoice->value,
            'question_text' => "Soal {$i}",
            'question_data' => ['options' => [['id' => 'A', 'label' => 'A'], ['id' => 'B', 'label' => 'B']]],
            'answer_key' => ['correct_option' => 'A'],
            'points' => 10,
        ])->assertRedirect();
    }

    $this->post("/admin/quizzes/{$quiz->id}/submit-review")
        ->assertSessionHasErrors('questions');

    $this->post("/admin/quizzes/{$quiz->id}/questions", [
        'primary_lesson_id' => $lesson->id,
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Soal 15',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'A'], ['id' => 'B', 'label' => 'B']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect();

    $this->post("/admin/quizzes/{$quiz->id}/submit-review")
        ->assertSessionHasNoErrors();

    expect($quiz->fresh()->status)->toBe(ContentStatus::PendingReview);
});

test('admin can save complete material activity with vocabularies and examples', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Materi Awal',
    ])->assertRedirect();

    $materialActivity = LessonActivity::where('lesson_id', $lesson->id)->firstOrFail();

    $this->put("/admin/activities/{$materialActivity->id}/material", [
        'title' => 'Sapaan Pagi Pasan',
        'instruction' => 'Bacalah kosakata dan contoh berikut.',
        'estimated_duration' => 90,
        'content' => 'Materi pengenalan sapaan pagi.',
        'explanation' => 'Digunakan pada situasi formal maupun santai.',
        'vocabularies' => [
            [
                'pasan_word' => 'Tabea',
                'indonesian_meaning' => 'Salam hormat',
                'category' => 'Sapaan',
                'source_note' => 'Tuturan umum',
            ],
        ],
        'examples' => [
            [
                'pasan_text' => 'Tabea tuama',
                'indonesian_translation' => 'Salam hormat bapak',
            ],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $materialActivity->refresh()->load('material.vocabularies', 'material.examples');
    expect($materialActivity->title)->toBe('Sapaan Pagi Pasan');
    expect($materialActivity->instruction)->toBe('Bacalah kosakata dan contoh berikut.');
    expect($materialActivity->material->estimated_duration)->toBe(90);
    expect($materialActivity->material->vocabularies)->toHaveCount(1);
    expect($materialActivity->material->vocabularies->first()->source_note)->toBe('Tuturan umum');
    expect($materialActivity->material->examples)->toHaveCount(1);
});

test('admin can create all 4 structured question types and scoring service grades each accurately', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Latihan 4 Tipe',
    ])->assertRedirect();

    $exercise = LessonActivity::where('lesson_id', $lesson->id)
        ->where('activity_type', ActivityType::Exercise)
        ->firstOrFail();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Apa arti kata Pasan A?',
        'question_data' => [
            'options' => [
                ['id' => 'A', 'label' => 'Pagi'],
                ['id' => 'B', 'label' => 'Malam'],
            ],
        ],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => "Susun kalimat 'saya juga'",
        'question_data' => [
            'words' => [
                ['id' => 'W1', 'text' => 'ren'],
                ['id' => 'W2', 'text' => "ya'"],
                ['id' => 'W3', 'text' => 'kumu'],
            ],
        ],
        'answer_key' => ['correct_order' => ['W2', 'W1']],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::Matching->value,
        'question_text' => 'Cocokkan pasangan kata berikut',
        'question_data' => [
            'left_items' => [
                ['id' => 'L1', 'text' => 'Kiri 1'],
                ['id' => 'L2', 'text' => 'Kiri 2'],
            ],
            'right_items' => [
                ['id' => 'R1', 'text' => 'Kanan 1'],
                ['id' => 'R2', 'text' => 'Kanan 2'],
            ],
        ],
        'answer_key' => ['pairs' => ['L1' => 'R2', 'L2' => 'R1']],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::FillBlank->value,
        'question_text' => 'Lengkapi kalimat rumpang',
        'question_data' => [
            'template' => '___ kabar hari ini?',
            'choices' => [
                ['id' => 'A', 'label' => 'Apa'],
                ['id' => 'B', 'label' => 'Siapa'],
            ],
        ],
        'answer_key' => ['correct_choice' => 'A'],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $questions = LessonQuestion::where('activity_id', $exercise->id)->orderBy('order_number')->get();
    expect($questions)->toHaveCount(4);

    $scoring = app(ScoringService::class);
    expect($scoring->gradeQuestion($questions[0], ['selected_option' => 'A'])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[1], ['ordered_words' => ['W2', 'W1']])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[1], ['ordered_words' => ['W1', 'W2']])['earned_points'])->toBe(0.0);
    expect($scoring->gradeQuestion($questions[2], ['pairs' => ['L1' => 'R2', 'L2' => 'R1']])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[2], ['pairs' => ['L1' => 'R2', 'L2' => 'R2']])['earned_points'])->toBe(5.0);
    expect($scoring->gradeQuestion($questions[3], ['selected_choice' => 'A'])['is_correct'])->toBeTrue();
});

test('admin rejects malformed question payloads and mismatched activity actions', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Aktivitas Materi',
    ])->assertRedirect();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Aktivitas Latihan',
    ])->assertRedirect();

    $material = LessonActivity::where('lesson_id', $lesson->id)->where('activity_type', ActivityType::Material)->firstOrFail();
    $exercise = LessonActivity::where('lesson_id', $lesson->id)->where('activity_type', ActivityType::Exercise)->firstOrFail();

    // Wrong activity type guards
    $this->post("/admin/activities/{$material->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Tidak boleh di materi',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertSessionHasErrors('activity');

    $this->put("/admin/activities/{$exercise->id}/material", [
        'content' => 'Tidak boleh di latihan',
    ])->assertSessionHasErrors('activity');

    // Multiple choice with unknown correct_option
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Kunci tidak valid',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'Z'],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_option');

    // Matching with duplicate right target
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::Matching->value,
        'question_text' => 'Pasangan duplikat',
        'question_data' => [
            'left_items' => [['id' => 'L1', 'text' => 'Satu'], ['id' => 'L2', 'text' => 'Dua']],
            'right_items' => [['id' => 'R1', 'text' => 'One'], ['id' => 'R2', 'text' => 'Two']],
        ],
        'answer_key' => ['pairs' => ['L1' => 'R1', 'L2' => 'R1']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.pairs');

    // Fill blank missing ___ placeholder
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::FillBlank->value,
        'question_text' => 'Tanpa rumpang',
        'question_data' => [
            'template' => 'Kalimat tanpa garis bawah',
            'choices' => [['id' => 'A', 'label' => 'Apa'], ['id' => 'B', 'label' => 'Siapa']],
        ],
        'answer_key' => ['correct_choice' => 'A'],
        'points' => 10,
    ])->assertSessionHasErrors('question_data.template');

    // Word order referencing unknown word ID
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => 'Urutan ID tidak valid',
        'question_data' => [
            'words' => [['id' => 'W1', 'text' => 'Satu'], ['id' => 'W2', 'text' => 'Dua']],
        ],
        'answer_key' => ['correct_order' => ['W1', 'W9']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_order');

    // Word order duplicate word ID in correct_order
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => 'Urutan duplikat',
        'question_data' => [
            'words' => [['id' => 'W1', 'text' => 'Satu'], ['id' => 'W2', 'text' => 'Dua']],
        ],
        'answer_key' => ['correct_order' => ['W1', 'W1']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_order');
});

test('admin can create additional unit beyond 5 and view units with quiz question counts', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $this->post('/admin/units', [
        'title' => 'Kegiatan di Pasar',
        'description' => 'Kosakata jual beli sehari-hari.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $unit6 = Unit::where('order_number', 6)->firstOrFail();
    expect($unit6->title)->toBe('Kegiatan di Pasar');
    expect($unit6->status)->toBe(ContentStatus::Published);
    expect($unit6->quiz)->not->toBeNull();
    expect($unit6->quiz->status)->toBe(ContentStatus::Draft);
    expect((float) $unit6->quiz->passing_score)->toBe(75.0);

    $this->get('/admin/units')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Units')
        ->has('units', 6)
        ->where('units.5.title', 'Kegiatan di Pasar')
        ->where('units.5.quiz.questions_count', 0)
    );
});

test('admin can delete unit and lesson safely, reindexing remaining order numbers and blocking pending review', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $unit2 = Unit::where('order_number', 2)->firstOrFail();
    $lesson2 = Lesson::where('unit_id', $unit2->id)->where('order_number', 2)->firstOrFail();

    // Cannot delete pending_review lesson or unit containing one
    $lesson2->update(['status' => ContentStatus::PendingReview]);

    $this->delete("/admin/lessons/{$lesson2->id}")
        ->assertSessionHasErrors('lesson');
    $this->delete("/admin/units/{$unit2->id}")
        ->assertSessionHasErrors('unit');

    // Revert lesson to draft, delete lesson 2, verify remaining lessons reindex 1..4
    $lesson2->update(['status' => ContentStatus::Draft]);
    $this->delete("/admin/lessons/{$lesson2->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Lesson::where('unit_id', $unit2->id)->orderBy('order_number')->pluck('order_number')->all())
        ->toBe([1, 2, 3, 4]);

    // Delete Bagian 2, verify remaining units reindex 1..4
    $this->delete("/admin/units/{$unit2->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Unit::find($unit2->id))->toBeNull();
    expect(Unit::orderBy('order_number')->pluck('order_number')->all())->toBe([1, 2, 3, 4]);
});

test('admin can update unit title and description, rejects empty title, and blocks non-admin', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $unit1 = Unit::where('order_number', 1)->firstOrFail();

    $this->actingAs($validator)
        ->put("/admin/units/{$unit1->id}", ['title' => 'Tidak Boleh'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->put("/admin/units/{$unit1->id}", ['title' => '   '])
        ->assertSessionHasErrors('title');

    $this->put("/admin/units/{$unit1->id}", [
        'title' => 'Sapaan Dasar Ratahan',
        'description' => 'Deskripsi baru bagian 1.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $unit1->refresh();
    expect($unit1->title)->toBe('Sapaan Dasar Ratahan');
    expect($unit1->description)->toBe('Deskripsi baru bagian 1.');

    $this->get('/admin/units')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Units')
        ->where('units.0.title', 'Sapaan Dasar Ratahan')
    );
});
```

**Penjelasan Kode — `tests/Feature/AdminContentManagementTest.php`**
- **Fungsi & Tujuan:** Rangkaian tes fitur Pest end-to-end untuk memverifikasi seluruh kontrak perilaku Panel Admin, integritas validasi soal, penguncian status, auto-versioning, re-indexing urutan, serta RBAC di sisi server.
- **Penjelasan Kode:**
  - **Test 1 (`admin can build lesson activities, reorder them, manage validators, and version published edits`):** Menjalankan seeder awal, masuk sebagai `admin`, menambah 2 aktivitas (`material` dan `exercise`), membalik urutan via `PATCH .../reorder` dan memverifikasi `order_number` berubah (`1` dan `2`), menambah soal pilihan ganda, mengubah status pelajaran ke `Published` lalu menyunting metadata untuk membuktikan `content_version` naik menjadi `2` dan status kembali ke `Draft`. Dilanjutkan membuat akun Validator tanpa email (`email` bernilai `null`, `is_active` bernilai `true`) lalu memverifikasi `toggle-status` mengubah `is_active` menjadi `false`.
  - **Test 2 (`admin cannot submit unit quiz for review unless it has 15 to 20 questions mapped to unit lessons`):** Menambahkan 14 soal ke Kuis Bagian 1, memastikan `POST .../submit-review` ditolak dengan error sesi `'questions'`, lalu menambahkan soal ke-15 dan memverifikasi pengajuan berhasil tanpa error dengan status berubah menjadi `ContentStatus::PendingReview`.
  - **Test 3 (`admin can save complete material activity with vocabularies and examples`):** Membuat aktivitas materi lalu mengirim `PUT /admin/activities/{id}/material` lengkap dengan judul, instruksi, durasi estimasi, isi, catatan, kosakata (termasuk `source_note`), dan contoh kalimat, lalu memverifikasi seluruh relasi tersimpan akurat di database.
  - **Test 4 (`admin can create all 4 structured question types and scoring service grades each accurately`):** Membuat masing-masing 1 soal untuk keempat tipe (`MultipleChoice`, `WordOrder`, `Matching`, `FillBlank`) lalu memverifikasi langsung terhadap `ScoringService::gradeQuestion()` — termasuk penilaian benar/salah `WordOrder` (`0.0` poin jika urutan salah) dan penilaian parsial `Matching` (`5.0` dari `10` poin ketika 1 dari 2 pasangan benar).
  - **Test 5 (`admin rejects malformed question payloads and mismatched activity actions`):** Menguji seluruh guard negatif: menolak tambah soal pada aktivitas `Material` dan menolak simpan materi pada aktivitas `Exercise` (`errors('activity')`), menolak `correct_option` tidak dikenal pada `MultipleChoice`, menolak target kanan duplikat pada `Matching`, menolak template tanpa `___` pada `FillBlank`, serta menolak ID kata tidak dikenal dan ID kata duplikat pada `WordOrder`.
  - **Test 6 (`admin can create additional unit beyond 5 and view units with quiz question counts`):** Membuat Unit ke-6 via `POST /admin/units`, memverifikasi `status = Published` beserta `UnitQuiz` pendamping (`Draft`, `passing_score = 75.0`), lalu memverifikasi halaman Inertia `Admin/Units` menampilkan 6 unit dengan `units.5.quiz.questions_count = 0`.
  - **Test 7 (`admin can delete unit and lesson safely, reindexing remaining order numbers and blocking pending review`):** Mengubah Pelajaran 2 di Unit 2 menjadi `PendingReview`, memverifikasi penghapusan pelajaran maupun unitnya ditolak (`errors('lesson')` dan `errors('unit')`), mengembalikan ke `Draft`, menghapus pelajaran dan memverifikasi `order_number` pelajaran tersisa ter-reindex rapi `[1, 2, 3, 4]`, lalu menghapus Unit 2 dan memverifikasi unit tersisa ter-reindex `[1, 2, 3, 4]`.
  - **Test 8 (`admin can update unit title and description, rejects empty title, and blocks non-admin`):** Memverifikasi RBAC menolak `validator` dengan HTTP `403` (`assertForbidden`), menolak judul kosong/spasi dengan error `'title'`, memverifikasi pembaruan judul & deskripsi tersimpan, serta memastikan props Inertia `Admin/Units` merefleksikan judul baru pada `units.0.title`.
- **Breakdown Query & Transaksi:**
  - Setiap test case memakai `$this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class])` pada database pengujian yang terisolasi, lalu membaca ulang state aktual dari database melalui `fresh()`, `refresh()`, `firstOrFail()`, `where(...)->orderBy('order_number')->pluck('order_number')`, dan `assertInertia(...)` untuk memastikan seluruh mutasi dan transaksi pada controller/service benar-benar terkomit ke database.

### Checkpoint Verifikasi

Jalankan tes fitur panel Admin dan kompilasi aset frontend:

```bash
php artisan test --filter=AdminContentManagementTest
npm run build
```

Pastikan seluruh test case pada `AdminContentManagementTest` lulus tanpa error dan `npm run build` selesai membangun bundle produksi Vite.

---

[Sebelumnya: Modul 07](./07-profil-gamifikasi-dan-kamus-learner.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 09](./09-panel-validator-dan-mode-pratinjau.md)
