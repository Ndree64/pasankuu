[Sebelumnya: Modul 06](./06-inc2-rekomendasi-adaptif-dan-remedial.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 08](./08-inc3b-panel-admin-kuis-kamus-dan-validator.md)

# Modul 07: Panel Admin — Kurikulum dan Lesson Builder (Increment 3A)

Pada modul ini, kita memulai **Increment 3** dengan membangun fondasi dan alur kerja inti **Panel Admin** untuk mengelola kurikulum Bahasa Pasan. Dimulai dari enum, migrasi, dan model pencatatan tinjauan konten (`content_reviews`), komponen antarmuka pendukung (`QuestionSummary`, `QuestionEditor`, `PageSkeleton`, `ErrorState`, serta menu Admin di `AppLayout`), lapisan otorisasi (`LessonPolicy`, `QuizPolicy`, `ValidatorPolicy`) dan layanan validasi versi awal (`ContentValidationService` v1 khusus operasi Admin), hingga halaman **Dasbor Admin**, **Manajemen Bagian & Pelajaran Akordeon**, serta **Editor Pelajaran Terpadu (`LessonBuilder`)** lengkap dengan empat tipe soal terstruktur.

Mulailah dengan membuat branch Git baru untuk Increment 3A:

```powershell
git checkout -b inc-3a-admin-kurikulum
```

**Penjelasan Kode — Persiapan Branch Git**
- **Fungsi & Tujuan:** Mengisolasi seluruh pekerjaan Increment 3A (fondasi review konten, Policy, Dashboard Admin, Manajemen Bagian/Pelajaran, dan `LessonBuilder`) di branch terpisah `inc-3a-admin-kurikulum` dari pekerjaan Increment 2 sebelumnya.
- **Penjelasan Kode:** Perintah `git checkout -b inc-3a-admin-kurikulum` membuat sekaligus berpindah ke branch baru sehingga setiap perubahan pada migrasi, model, service, controller, dan halaman React dapat diverifikasi sebelum melanjutkan ke Increment 3B.
- **Breakdown Query & Skema/Transaksi:** Tidak ada operasi database; perintah ini hanya mengubah pointer branch Git lokal.

---

## Task 7.1: Enum, Migrasi & Model Review Konten + UI Pendukung & Sidebar Admin

### Tujuan dan Konsep

Sebelum Admin dapat menyusun pelajaran dan mengajukannya ke antrean validasi, sistem memerlukan dua fondasi:

1. **Pencatatan Pengajuan Tinjauan (`content_reviews`):** Setiap kali Admin mengajukan pelajaran (`Lesson`) atau kuis bagian (`UnitQuiz`) untuk diperiksa Validator, `ContentValidationService` merekam versi konten, pengaju, status pemeriksaan (`ReviewStatus`), dan nantinya catatan Validator ke tabel `content_reviews`. Model `Lesson` dan `UnitQuiz` dihubungkan lewat relasi `contentReviews()`.
2. **Komponen Antarmuka Pendukung & Navigasi Admin:** Halaman-halaman Admin menggunakan `QuestionSummary.jsx` untuk merender ringkasan soal + kunci jawaban secara aman di sisi Admin/Validator, `QuestionEditor.jsx` sebagai formulir dinamis 4 jenis soal (`multiple_choice`, `word_order`, `matching`, `fill_blank`), `PageSkeleton.jsx` & `ErrorState.jsx` sebagai komponen status standar, serta cabang menu `role === 'admin'` pada `AppLayout.jsx` *(tautan `/preview` belum ditambahkan pada tahap ini karena Mode Pratinjau baru dibangun di Modul 09)*.

### Berkas yang Dibuat atau Diubah

- `app/Enums/ReviewStatus.php` `[BARU]`
- `database/migrations/2026_01_01_000008_create_content_reviews_table.php` `[BARU]`
- `app/Models/ContentReview.php` `[BARU]`
- `app/Models/Lesson.php` `[UBAH]`
- `app/Models/UnitQuiz.php` `[UBAH]`
- `resources/js/Components/UI/QuestionSummary.jsx` `[BARU]`
- `resources/js/Components/Admin/QuestionEditor.jsx` `[BARU]`
- `resources/js/Components/UI/PageSkeleton.jsx` `[BARU]`
- `resources/js/Components/UI/ErrorState.jsx` `[BARU]`
- `resources/js/Layouts/AppLayout.jsx` `[UBAH]`

### Langkah dan Kode Lengkap

#### 1. `app/Enums/ReviewStatus.php` `[BARU]`

Buat berkas `app/Enums/ReviewStatus.php` dengan isi lengkap berikut:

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

**Penjelasan Kode — `app/Enums/ReviewStatus.php`**
- **Fungsi & Tujuan:** *Backed string enum* PHP untuk merepresentasikan status satu entri pengajuan tinjauan di tabel `content_reviews` (`pending`, `approved`, `changes_requested`).
- **Penjelasan Kode:**
  - Dipisahkan dari `ContentStatus` karena sebuah `Lesson` atau `UnitQuiz` memiliki siklus publikasi (`draft` hingga `published`), sedangkan baris `ContentReview` hanya mencatat status satu putaran pemeriksaan oleh Validator.
  - Penggunaan Enum mencegah pemakaian string mentah di service dan controller.
- **Breakdown Query & Skema/Transaksi:** Nilai kasus Enum ini dipetakan 1-ke-1 ke kolom enum `content_reviews.status` dan di-cast otomatis oleh model `ContentReview`.

#### 2. `database/migrations/2026_01_01_000008_create_content_reviews_table.php` `[BARU]`

Buat berkas `database/migrations/2026_01_01_000008_create_content_reviews_table.php` dengan isi lengkap berikut:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000008_create_content_reviews_table.php`**
- **Fungsi & Tujuan:** Membuat tabel `content_reviews` untuk menyimpan seluruh riwayat pengajuan validasi pelajaran maupun kuis bagian beserta keputusan dan catatan dari Validator.
- **Penjelasan Kode:**
  - Menggunakan primary key `uuid('id')` sesuai standar skema PASANKU.
  - Menyediakan dua kolom foreign key opsional (`lesson_id` dan `quiz_id`) dengan `cascadeOnDelete()`, `content_version` untuk melacak versi konten yang diajukan, serta `submitted_at` dan `reviewed_at` sebagai penanda waktu pengajuan dan keputusan.
- **Breakdown Query & Skema/Transaksi:**
  - `Schema::create('content_reviews', ...)`: Menjalankan DDL `CREATE TABLE content_reviews` dengan foreign key ke `lessons(id)` (CASCADE), `unit_quizzes(id)` (CASCADE), `profiles(id)` pada `submitted_by` (CASCADE), dan `profiles(id)` pada `reviewed_by` (`nullOnDelete()` agar jejak riwayat tinjauan tidak hilang apabila profil pemeriksa dihapus).

#### 3. `app/Models/ContentReview.php` `[BARU]`

Buat berkas `app/Models/ContentReview.php` dengan isi lengkap berikut:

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

**Penjelasan Kode — `app/Models/ContentReview.php`**
- **Fungsi & Tujuan:** Model Eloquent untuk tabel `content_reviews` yang memetakan setiap pengajuan tinjauan ke pelajaran atau kuis target serta profil pengaju (`submitter`) dan peninjau (`reviewer`).
- **Penjelasan Kode:**
  - `use HasUuids;` menghasilkan UUID v4 otomatis saat `ContentReview::create()`, sedangkan `$timestamps = false` menyesuaikan skema yang memakai `submitted_at` dan `reviewed_at`.
  - `casts()` mengonversi `status` ke `ReviewStatus::class`, `content_version` ke `integer`, dan kedua kolom timestamp ke `datetime`.
- **Breakdown Query & Skema/Transaksi:** Empat relasi `BelongsTo` (`lesson()`, `quiz()` via `'quiz_id'`, `submitter()` via `'submitted_by'`, dan `reviewer()` via `'reviewed_by'`) memungkinkan controller melakukan *eager loading* riwayat tinjauan tanpa N+1 query.

#### 4. `app/Models/Lesson.php` `[UBAH]`

Buka `app/Models/Lesson.php` dan tambahkan relasi `contentReviews()` tepat setelah `quizQuestions()`:

```php
    public function quizQuestions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class, 'primary_lesson_id');
    }

    // + TAMBAHKAN relasi riwayat tinjauan konten pelajaran
    public function contentReviews(): HasMany
    {
        return $this->hasMany(ContentReview::class, 'lesson_id');
    }
}
```

**Penjelasan Kode — `app/Models/Lesson.php` (penambahan `contentReviews`)**
- **Fungsi & Tujuan:** Menghubungkan model `Lesson` dengan seluruh riwayat pengajuan tinjauan Validator pada tabel `content_reviews`.
- **Penjelasan Kode:** Method `contentReviews()` mengembalikan relasi `HasMany` memakai foreign key `'lesson_id'`, sehingga `LessonBuilderController` dapat menampilkan catatan Validator terbaru di editor pelajaran.
- **Breakdown Query & Skema/Transaksi:** Menjadi dasar *eager-loading* `contentReviews` dengan filter `orderByDesc('submitted_at')->limit(5)` pada halaman edit pelajaran.

#### 5. `app/Models/UnitQuiz.php` `[UBAH]`

Buka `app/Models/UnitQuiz.php` dan tambahkan relasi `contentReviews()` tepat setelah `questions()`:

```php
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class, 'quiz_id')->orderBy('order_number');
    }

    // + TAMBAHKAN relasi riwayat tinjauan konten kuis bagian
    public function contentReviews(): HasMany
    {
        return $this->hasMany(ContentReview::class, 'quiz_id');
    }
}
```

**Penjelasan Kode — `app/Models/UnitQuiz.php` (penambahan `contentReviews`)**
- **Fungsi & Tujuan:** Menghubungkan model `UnitQuiz` dengan daftar catatan tinjauan di tabel `content_reviews`.
- **Penjelasan Kode:** Method `contentReviews()` mengembalikan relasi `HasMany` pada foreign key `'quiz_id'`.
- **Breakdown Query & Skema/Transaksi:** Memudahkan pengambilan riwayat keputusan review milik satu kuis bagian melalui relasi Eloquent.

#### 6. `resources/js/Components/UI/QuestionSummary.jsx` `[BARU]`

Buat berkas `resources/js/Components/UI/QuestionSummary.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { CheckCircle2 } from 'lucide-react';

const QUESTION_TYPE_LABELS = {
    multiple_choice: 'Pilihan Ganda',
    word_order: 'Susun Kata',
    matching: 'Mencocokkan Pasangan',
    fill_blank: 'Melengkapi Kalimat Rumpang',
};

export function questionTypeLabel(type) {
    return QUESTION_TYPE_LABELS[type] ?? type;
}

export default function QuestionSummary({ question }) {
    const qType = question.question_type;
    const qData = question.question_data || {};
    const aKey = question.answer_key || {};

    if (qType === 'multiple_choice') {
        const correctId = aKey.correct_option;
        const options = qData.options || [];

        return (
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                {options.map((opt) => {
                    const isCorrect = opt.id === correctId;
                    return (
                        <div
                            key={opt.id}
                            className={`px-3 py-2 rounded-[10px] border text-sm flex items-center justify-between gap-2 ${
                                isCorrect
                                    ? 'bg-success-tint border-success text-ink font-semibold'
                                    : 'bg-surface border-border-subtle text-ink-soft'
                            }`}
                        >
                            <span>
                                <strong className="mr-1.5">{opt.id}.</strong>
                                {opt.label}
                            </span>
                            {isCorrect && <CheckCircle2 className="w-4 h-4 text-success shrink-0" aria-hidden="true" />}
                        </div>
                    );
                })}
            </div>
        );
    }

    if (qType === 'word_order') {
        const words = qData.words || [];
        const wordMap = Object.fromEntries(words.map((w) => [w.id, w.text]));
        const correctOrder = aKey.correct_order || [];

        return (
            <div className="space-y-2">
                <div className="flex flex-wrap gap-1.5">
                    {words.map((w) => {
                        const isUsed = correctOrder.includes(w.id);
                        return (
                            <span
                                key={w.id}
                                className={`px-2.5 py-1 rounded-[8px] border text-xs ${
                                    isUsed
                                        ? 'bg-surface border-border-control text-ink font-semibold'
                                        : 'bg-surface-soft border-border-subtle text-ink-soft'
                                }`}
                            >
                                {w.text}
                            </span>
                        );
                    })}
                </div>
                {correctOrder.length > 0 && (
                    <div className="px-3 py-2 rounded-[10px] bg-success-tint border border-success text-sm flex items-center justify-between gap-2 text-ink">
                        <span>
                            <strong>Kunci urutan:</strong>{' '}
                            {correctOrder.map((id) => wordMap[id] || id).join(' ')}
                        </span>
                        <CheckCircle2 className="w-4 h-4 text-success shrink-0" aria-hidden="true" />
                    </div>
                )}
            </div>
        );
    }

    if (qType === 'matching') {
        const leftItems = qData.left_items || [];
        const rightMap = Object.fromEntries((qData.right_items || []).map((r) => [r.id, r.text]));
        const pairs = aKey.pairs || {};

        return (
            <div className="space-y-1.5">
                {leftItems.map((left) => {
                    const rightId = pairs[left.id];
                    return (
                        <div
                            key={left.id}
                            className="px-3 py-2 rounded-[10px] bg-success-tint border border-success text-sm flex flex-wrap items-center justify-between gap-2 text-ink"
                        >
                            <span className="font-semibold">{left.text}</span>
                            <span className="text-xs font-bold text-success">
                                Pasangan: {rightMap[rightId] || rightId || '-'}
                            </span>
                        </div>
                    );
                })}
            </div>
        );
    }

    if (qType === 'fill_blank') {
        const correctChoiceId = aKey.correct_choice;
        const choices = qData.choices || [];

        return (
            <div className="space-y-2">
                <p className="px-3 py-2 rounded-[10px] bg-surface border border-border-subtle text-sm text-ink font-medium">
                    Kalimat: {qData.template || '___'}
                </p>
                <div className="flex flex-wrap gap-2">
                    {choices.map((ch) => {
                        const isCorrect = ch.id === correctChoiceId;
                        return (
                            <span
                                key={ch.id}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] border text-xs ${
                                    isCorrect
                                        ? 'bg-success-tint border-success text-ink font-bold'
                                        : 'bg-surface border-border-subtle text-ink-soft'
                                }`}
                            >
                                <span>
                                    {ch.id}. {ch.label}
                                </span>
                                {isCorrect && <CheckCircle2 className="w-3.5 h-3.5 text-success" aria-hidden="true" />}
                            </span>
                        );
                    })}
                </div>
            </div>
        );
    }

    return null;
}
```

**Penjelasan Kode — `resources/js/Components/UI/QuestionSummary.jsx`**
- **Fungsi & Tujuan:** Komponen tampilan ringkas khusus Admin dan Validator untuk meninjau butir soal beserta kunci jawabannya secara visual untuk keempat jenis soal (`multiple_choice`, `word_order`, `matching`, `fill_blank`).
- **Penjelasan Kode:**
  - Mengekspor helper `questionTypeLabel(type)` yang memetakan nilai enum `question_type` ke label berbahasa Indonesia.
  - Untuk setiap tipe soal, komponen menyorot kunci jawaban benar dengan warna `bg-success-tint`, border `border-success`, serta ikon `CheckCircle2` (status tidak hanya bergantung pada warna).
  - Pada `word_order`, `wordMap` menerjemahkan ID balok kata di `correct_order` menjadi kalimat utuh yang mudah dibaca saat meninjau soal.
- **Breakdown Query & Skema/Transaksi:** Komponen presentasi React murni; menerima prop `question` yang sudah diproyeksikan oleh controller Admin atau Validator (tidak pernah digunakan di halaman Pelajar).

#### 7. `resources/js/Components/Admin/QuestionEditor.jsx` `[BARU]`

Buat berkas `resources/js/Components/Admin/QuestionEditor.jsx` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Komponen formulir dinamis terpadu yang dipakai ulang di `LessonBuilder.jsx` maupun `Quizzes.jsx` (Modul 08) untuk membuat dan mengubah soal dari keempat tipe terstruktur (`multiple_choice`, `word_order`, `matching`, `fill_blank`).
- **Penjelasan Kode:**
  - `buildInitialState(initialQuestion, unitLessons)`: Menyiapkan nilai awal form (mode tambah maupun mode ubah) beserta nilai bawaan untuk opsi Pilihan Ganda (A–D), balok kata `W1..W3`, pasangan kiri/kanan `L1..L3`/`R1..R3`, serta kalimat rumpang & pilihan pengisi. Jika prop `unitLessons` diberikan (khusus Kuis Bagian), otomatis menyertakan field `primary_lesson_id`.
  - `removeOptionItem()`, `removeMatchingPair()`, dan `removeWordBlock()`: Menjaga keutuhan ID serta memetakan ulang kunci jawaban secara otomatis apabila item yang dihapus adalah kunci jawaban aktif (misalnya menggeser `correct_option` atau mencari pasangan `right_items` cadangan yang belum dipakai).
  - Pada tipe `word_order`, Admin memilih urutan kunci secara visual dengan mengeklik balok kata sehingga `correct_order` selalu terisi ID valid tanpa mengetik manual.
  - Pada tipe `fill_blank`, komponen menampilkan pratinjau visual bagian kosong `......` setiap kali template mengandung tanda `___`.
  - `collectErrorMessages(errors)`: Menyaring pesan galat Inertia untuk field soal agar tampil terpusat di kotak peringatan `role="alert"` pada bagian atas formulir.
- **Breakdown Query & Skema/Transaksi:** Komponen klien murni; saat submit, ia menyusun payload terstruktur `{ question_type, question_text, question_data, answer_key, explanation, points }` (plus `primary_lesson_id` bila di Kuis Bagian) dan mengirimkannya melalui callback `onSubmit(payload)` ke rute backend.

#### 8. `resources/js/Components/UI/PageSkeleton.jsx` `[BARU]`

Buat berkas `resources/js/Components/UI/PageSkeleton.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';

export default function PageSkeleton({ rows = 3, label = 'Memuat data...' }) {
    return (
        <div className="space-y-4" aria-busy="true" aria-label={label}>
            <div className="h-8 w-52 rounded-[12px] bg-surface-soft animate-pulse" />
            <div className="space-y-3">
                {Array.from({ length: rows }).map((_, index) => (
                    <div
                        key={index}
                        className="p-5 rounded-[16px] bg-surface-soft border border-border-subtle space-y-2.5 animate-pulse"
                    >
                        <div className="h-4 w-2/5 rounded bg-border-subtle" />
                        <div className="h-3.5 w-4/5 rounded bg-border-subtle" />
                    </div>
                ))}
            </div>
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/PageSkeleton.jsx`**
- **Fungsi & Tujuan:** Komponen *loading skeleton* standar PASANKU untuk menampilkan kerangka kartu beranimasi saat data halaman sedang dimuat.
- **Penjelasan Kode:** Menerima prop `rows` (default `3`) dan `label` untuk atribut aksesibilitas `aria-busy="true"` serta `aria-label`. Memakai token warna hangat `bg-surface-soft`, `border-border-subtle`, dan `bg-border-subtle`.
- **Breakdown Query & Skema/Transaksi:** Komponen presentasi React murni tanpa operasi data.

#### 9. `resources/js/Components/UI/ErrorState.jsx` `[BARU]`

Buat berkas `resources/js/Components/UI/ErrorState.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { AlertCircle } from 'lucide-react';
import TactileButton from './TactileButton';

export default function ErrorState({
    title = 'Terjadi kendala',
    message = 'Permintaan tidak dapat diproses saat ini. Silakan coba kembali.',
    backHref = '/',
    backLabel = 'Kembali',
}) {
    return (
        <div
            role="alert"
            className="bg-brand-tint border border-brand rounded-[16px] p-6 flex flex-col sm:flex-row sm:items-center gap-4"
        >
            <div className="flex items-start gap-3 flex-1">
                <AlertCircle className="w-6 h-6 text-brand shrink-0 mt-0.5" aria-hidden="true" />
                <div className="space-y-1">
                    <h2 className="font-display text-lg font-bold text-ink">{title}</h2>
                    <p className="text-sm text-ink-soft">{message}</p>
                </div>
            </div>
            {backHref && (
                <TactileButton variant="neutral" href={backHref} className="shrink-0">
                    {backLabel}
                </TactileButton>
            )}
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/ErrorState.jsx`**
- **Fungsi & Tujuan:** Komponen status galat standar PASANKU dengan `role="alert"` dan tombol kembali opsional.
- **Penjelasan Kode:** Menampilkan ikon `AlertCircle` dalam kotak `bg-brand-tint border-brand`, judul, pesan penjelas, serta tombol `TactileButton` varian `neutral` ketika `backHref` diberikan.
- **Breakdown Query & Skema/Transaksi:** Komponen presentasi React murni tanpa operasi data.

#### 10. `resources/js/Layouts/AppLayout.jsx` `[UBAH]`

Perbarui `resources/js/Layouts/AppLayout.jsx` dengan menambahkan ikon Admin (`LayoutDashboard`, `Layers`, `Users`), cabang `role === 'admin'` di `getNavConfig(role)` *(tanpa tautan `/preview` terlebih dahulu karena Mode Pratinjau baru dibangun di Modul 09)*, serta tombol keluar mobile untuk Admin pada `<header>`:

```jsx
import {
    BookOpen,
    BookMarked,
    User,
    // + TAMBAHKAN tiga ikon navigasi Panel Admin
    LayoutDashboard,
    Layers,
    Users,
    LogOut,
    CheckCircle2,
    AlertCircle,
    Sparkles,
} from 'lucide-react';

function getNavConfig(role) {
    // + TAMBAHKAN konfigurasi menu mobile & sidebar khusus Admin (tautan Mode Pratinjau ditambahkan di Modul 09)
    if (role === 'admin') {
        return {
            sectionLabel: 'PANEL ADMIN',
            mobileTabs: [
                { label: 'Ringkasan', href: '/admin', match: '/admin', exact: true, Icon: LayoutDashboard },
                { label: 'Kurikulum', href: '/admin/units', matches: ['/admin/units', '/admin/lessons', '/admin/quizzes'], Icon: Layers },
                { label: 'Kamus', href: '/admin/kamus', match: '/admin/kamus', Icon: BookMarked },
                { label: 'Validator', href: '/admin/validators', match: '/admin/validators', Icon: Users },
            ],
            sidebarItems: [
                { label: 'Ringkasan', href: '/admin', match: '/admin', exact: true, Icon: LayoutDashboard },
                { label: 'Kurikulum', href: '/admin/units', matches: ['/admin/units', '/admin/lessons', '/admin/quizzes'], Icon: Layers },
                { label: 'Kamus', href: '/admin/kamus', match: '/admin/kamus', Icon: BookMarked },
                { label: 'Validator', href: '/admin/validators', match: '/admin/validators', Icon: Users },
            ],
        };
    }

    return {
        sectionLabel: 'BELAJAR PASAN',
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (Ikon & Menu Admin di `getNavConfig`)**
- **Fungsi & Tujuan:** Menambahkan ikon navigasi Admin (`LayoutDashboard`, `Layers`, `Users`) dan cabang konfigurasi menu `role === 'admin'` pada `getNavConfig(role)`.
- **Penjelasan Kode:** Mendefinisikan 4 tab bawah mobile dan 4 tautan sidebar desktop (`Ringkasan`, `Kurikulum`, `Kamus`, `Validator`). Properti `matches: ['/admin/units', '/admin/lessons', '/admin/quizzes']` menjaga tab `Kurikulum` tetap aktif saat Admin menyunting pelajaran atau kuis. Tautan `/preview` belum ditambahkan hingga Mode Pratinjau dibangun di Modul 09.
- **Breakdown Query & Skema/Transaksi:** Konfigurasi navigasi sisi klien murni; tidak ada query database.

Lalu pada bagian `<header>` mobile di file yang sama (`resources/js/Layouts/AppLayout.jsx`), tambahkan tombol `Keluar` khusus Admin di sebelah kanan badge XP Learner:

```jsx
                    <div className="flex items-center gap-2">
                        {role === 'learner' && (
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                <Sparkles className="w-3.5 h-3.5" aria-hidden="true" />
                                {user?.total_xp ?? 0} XP
                            </span>
                        )}
                        {/* + TAMBAHKAN tombol keluar mobile untuk peran admin */}
                        {role === 'admin' && (
                            <button
                                type="button"
                                onClick={handleLogout}
                                className="inline-flex items-center gap-1 min-h-11 px-2.5 rounded-[12px] text-xs font-semibold text-brand hover:bg-brand-tint"
                            >
                                <LogOut className="w-4 h-4" aria-hidden="true" />
                                <span>Keluar</span>
                            </button>
                        )}
                    </div>
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (Navigasi Admin)**
- **Fungsi & Tujuan:** Mengaktifkan navigasi sidebar desktop dan tab bawah mobile khusus peran `admin` serta menyediakan tombol keluar di bar atas mobile (karena bar bawah mobile Admin sudah penuh oleh 4 tab utama).
- **Penjelasan Kode:**
  - `getNavConfig('admin')` mendefinisikan 4 tab utama (`Ringkasan` `/admin`, `Kurikulum` `/admin/units`, `Kamus` `/admin/kamus`, `Validator` `/admin/validators`). Properti `matches: ['/admin/units', '/admin/lessons', '/admin/quizzes']` menjaga tab `Kurikulum` tetap aktif saat Admin membuka editor pelajaran atau kuis bagian.
  - Menu `Mode Pratinjau` (`/preview`) sengaja belum dimasukkan ke `sidebarItems` maupun header mobile Admin karena halaman `/preview` baru dibangun di Modul 09.
  - Tombol `Keluar` di header mobile memanggil `handleLogout` (`router.post('/logout')`) dengan tinggi sentuh minimum `min-h-11`.
- **Breakdown Query & Skema/Transaksi:** Perubahan antarmuka React murni; membaca `props.auth?.user` dari *shared props* Inertia tanpa query tambahan.

---

## Task 7.2: Policy Admin, `ContentValidationService` v1 (Operasi Admin) & `SaveQuestionRequest`

### Tujuan dan Konsep

Seluruh rute pengelolaan kurikulum, kuis, dan validator harus terlindungi oleh otorisasi sisi server (`Policy`) serta aturan bisnis yang terpusat di `app/Services/`:

1. **`LessonPolicy`, `QuizPolicy`, `ValidatorPolicy`:** Memastikan hanya pengguna dengan `is_active = true` dan `role === UserRole::Admin` yang dapat mengelola pelajaran, kuis bagian, dan akun Validator. Khusus `LessonPolicy` dan `QuizPolicy`, method `preview()` turut disiapkan untuk mengizinkan Admin dan Validator aktif mengakses Mode Pratinjau di Modul 09.
2. **`ContentValidationService` (v1 — Operasi Admin):** Menegakkan aturan penguncian konten `pending_review` (`ensureEditable`), kenaikan versi otomatis + reset ke `draft` ketika konten `published` disunting (`bumpVersionIfPublished` dan `prepareForEdit`), pengajuan ke antrean review + pengecekan 15–20 soal kuis & `primary_lesson_id` (`submitForReview`), pembatalan pengajuan (`cancelReview`), penerbitan konten berstatus `approved` (`publish`), serta sinkronisasi status kosakata materi (`syncLessonVocabulariesStatus`). *(Method keputusan Validator `approve()` dan `requestChanges()` akan ditambahkan pada Modul 09 saat membangun Panel Validator.)*
3. **`SaveQuestionRequest`:** Memvalidasi struktur JSON `question_data` dan `answer_key` untuk keempat tipe soal terstruktur, serta memvalidasi kepemilikan `primary_lesson_id` di bagian yang sama ketika menyimpan soal Kuis Bagian.

### Berkas yang Dibuat atau Diubah

- `app/Policies/LessonPolicy.php` `[BARU]`
- `app/Policies/QuizPolicy.php` `[BARU]`
- `app/Policies/ValidatorPolicy.php` `[BARU]`
- `app/Services/ContentValidationService.php` `[BARU]` *(v1 — operasi Admin)*
- `app/Http/Requests/Admin/SaveQuestionRequest.php` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Policies/LessonPolicy.php` `[BARU]`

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
- **Breakdown Query & Skema/Transaksi:** Mengakses relasi `$user->profile` untuk membaca atribut `is_active` dan `role` pada pemeriksaan otorisasi di server (tanpa transaksi tulis).

#### 2. `app/Policies/QuizPolicy.php` `[BARU]`

Buat berkas `app/Policies/QuizPolicy.php` dengan isi lengkap berikut:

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

#### 3. `app/Policies/ValidatorPolicy.php` `[BARU]`

Buat berkas `app/Policies/ValidatorPolicy.php` dengan isi lengkap berikut:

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
- **Breakdown Query & Skema/Transaksi:** Membaca relasi `$user->profile` untuk memverifikasi status aktif dan peran Admin (tanpa operasi tulis).

#### 4. `app/Services/ContentValidationService.php` `[BARU]` *(v1 — Operasi Admin)*

Buat berkas `app/Services/ContentValidationService.php` dengan isi versi awal (v1) berikut:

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

**Penjelasan Kode — `app/Services/ContentValidationService.php` (v1)**
- **Fungsi & Tujuan:** Pusat logika domain untuk siklus hidup validasi konten (`Lesson` dan `UnitQuiz`) pada operasi sisi Admin. *(Method keputusan Validator `approve()` dan `requestChanges()` akan ditambahkan di Modul 09 ketika Panel Validator dibangun.)*
- **Penjelasan Kode:**
  - `ensureEditable(Lesson|UnitQuiz $model)`: Mengecek apakah `$model->status === ContentStatus::PendingReview`. Jika ya, melempar `ValidationException` pada kunci `'status'` agar konten dalam antrean tinjauan terkunci dari perubahan.
  - `bumpVersionIfPublished(Lesson|UnitQuiz $model)`: Mengembalikan lebih awal bila status bukan `Published`; jika `Published`, menaikkan `content_version` sebesar `1` dan mengembalikan `status` ke `ContentStatus::Draft` agar revisi konten terbit wajib melewati tinjauan ulang.
  - `prepareForEdit(Lesson|UnitQuiz $model)`: Helper komposit yang dipanggil sebelum aksi mutasi Admin (`ensureEditable()` lalu `bumpVersionIfPublished()`).
  - `submitForReview(Lesson|UnitQuiz $model, Profile $admin)`: Menolak pengajuan ganda bila status sudah `PendingReview`. Khusus `UnitQuiz`, memvalidasi rentang jumlah soal 15–20 serta kesamaan `unit_id` setiap `primaryLesson` sebelum mengubah status ke `PendingReview` dan membuat baris `ContentReview`.
  - `cancelReview(Lesson|UnitQuiz $model)`: Mengembalikan status konten `PendingReview` ke `Draft`, menutup baris `ContentReview` berstatus `Pending` dengan catatan pembatalan, dan mengembalikan status kosakata pelajaran dari `PendingReview` ke `Draft`.
  - `publish(Lesson|UnitQuiz $model)`: Menegakkan aturan bahwa hanya konten berstatus `ContentStatus::Approved` yang boleh diterbitkan (`ContentStatus::Published`).
  - `syncLessonVocabulariesStatus(...)`: Menyelaraskan `validation_status` kosakata pada aktivitas materi milik `Lesson`, dengan perlindungan agar kosakata yang sudah `Approved` tidak diturunkan statusnya secara tidak sengaja.
- **Breakdown Query & Transaksi:**
  - `bumpVersionIfPublished()`, `submitForReview()`, `cancelReview()`, dan `publish()` membungkus perubahan status model, penulisan/pembaruan `content_reviews`, serta sinkronisasi `vocabularies` di dalam `DB::transaction()` agar selalu atomik.
  - `submitForReview()` pada `UnitQuiz` menjalankan `$model->questions()->with('primaryLesson:id,unit_id')->get()` untuk memverifikasi jumlah soal dan kesamaan `unit_id` tanpa N+1 query.
  - `syncLessonVocabulariesStatus()` memakai `$lesson->loadMissing('activities.material.vocabularies')` guna menghindari query berulang apabila relasi sudah dimuat.

#### 5. `app/Http/Requests/Admin/SaveQuestionRequest.php` `[BARU]`

Buat berkas `app/Http/Requests/Admin/SaveQuestionRequest.php` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** `FormRequest` terpadu yang memvalidasi seluruh payload soal baik untuk `LessonQuestion` maupun `QuizQuestion` sehingga soal cacat atau kunci jawaban yatim tidak pernah tersimpan ke database.
- **Penjelasan Kode:**
  - `rules()`: Memvalidasi field dasar (`question_type` memakai `Rule::enum(QuestionType::class)`, `question_text`, `question_data`, `answer_key`, `points` 1–100) serta struktur nested spesifik per tipe soal.
  - `resolveQuizUnitId()`: Mendeteksi apakah request berasal dari rute kuis (`$this->route('quiz')` atau `$this->route('question')` bertipe `QuizQuestion`). Jika ya, mewajibkan `primary_lesson_id` berasal dari `unit_id` yang sama.
  - `after()`: Menjalankan validasi semantik lintas-field per tipe soal: keunikan ID & validitas `correct_option` (`validateMultipleChoice`), keunikan ID balok kata & validitas tanpa duplikasi pada `correct_order` (`validateWordOrder`), pemetaan bijektif 1-ke-1 kiri-kanan pada `matching` (`validateMatching`), dan wajib adanya penanda `___` pada `fill_blank` (`validateFillBlank`).
- **Breakdown Query & Skema/Transaksi:**
  - `Rule::exists('lessons', 'id')->where(fn ($q) => $q->where('unit_id', $unitId))`: Mengeksekusi `SELECT COUNT(*)` ke tabel `lessons` untuk memastikan `primary_lesson_id` benar-benar milik bagian kuis bersangkutan. Tidak ada transaksi tulis pada `FormRequest` ini.

---

## Task 7.3: Dashboard Admin (`Admin/DashboardController` & `Dashboard.jsx`)

### Tujuan dan Konsep

Halaman beranda Admin (`/admin`) menyajikan gambaran ringkas status validasi seluruh paket pelajaran dan kuis bagian (`draft`, `pending_review`, `changes_requested`, `approved`, `published`), daftar tindakan prioritas yang membutuhkan tindak lanjut segera (konten `approved` siap diterbitkan atau `changes_requested` untuk direvisi), tautan aksi cepat ke Kurikulum dan Validator, serta ringkasan statistik Pelajar dan Validator aktif.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/DashboardController.php` `[BARU]`
- `resources/js/Pages/Admin/Dashboard.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Admin/DashboardController.php` `[BARU]`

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
- **Fungsi & Tujuan:** Controller *thin* untuk beranda Admin (`/admin`) yang mengumpulkan metrik jalur validasi konten, daftar tindakan prioritas, serta ringkasan aktivitas Pelajar dan Validator.
- **Penjelasan Kode:**
  - `$pipelineCounts`: Menghitung total gabungan `Lesson` dan `UnitQuiz` di setiap status (`draft`, `pending_review`, `changes_requested`, `approved`, `published`) memakai enum `ContentStatus`.
  - `$priorityActions`: Mengambil maksimal 8 item yang berstatus `Approved` (siap diterbitkan) atau `ChangesRequested` (perlu direvisi) beserta tautan langsung ke `LessonBuilder` (`/admin/lessons/{id}`) atau pengelola kuis (`/admin/quizzes?unit_id={unit_id}`).
  - `$learnerSummary`: Menghitung total `Learner`, total penyelesaian pelajaran (`status = 'completed'`), dan jumlah `Validator` aktif (`is_active = true`).
- **Breakdown Query & Skema/Transaksi:**
  - `Lesson::with('unit:id,title,order_number')->get()` dan `UnitQuiz::with('unit:id,title,order_number')->get()`: Mengambil daftar pelajaran dan kuis beserta proyeksi kolom terbatas relasi `unit` untuk menghindari N+1 query saat menyusun `$priorityActions`.
  - Tiga query agregasi `COUNT(*)` (`Profile::where('role', UserRole::Learner)->count()`, `LearnerLessonProgress::where('status', 'completed')->count()`, `Profile::where('role', UserRole::Validator)->where('is_active', true)->count()`) berjalan read-only tanpa transaksi tulis.

#### 2. `resources/js/Pages/Admin/Dashboard.jsx` `[BARU]`

Buat berkas `resources/js/Pages/Admin/Dashboard.jsx` dengan isi lengkap berikut:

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
                            Pantau status validasi konten, kelola bagian kurikulum, dan aktifkan akun Validator.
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
- **Fungsi & Tujuan:** Antarmuka React untuk Dasbor Admin (`/admin`) yang memvisualisasikan status alur validasi konten, pintasan cepat manajemen kurikulum/validator, serta daftar item prioritas.
- **Penjelasan Kode:**
  - Merender grid 4 kolom (`pipelineItems`) untuk jumlah `draft`, `pending_review`, `changes_requested`, dan `published` lengkap dengan ikon pembeda per status, serta pita pengingat hijau apabila `pipeline_counts.approved > 0`.
  - Tombol `Buka Mode Pratinjau` sudah disiapkan mengarah ke `/preview` (saat ini masih menuju placeholder dari Modul 01/03 sebelum `PreviewController` dibangun di Modul 09).
  - Kartu **Aksi Cepat** menyediakan tautan ke `/admin/units` dan `/admin/validators` *(halaman `/admin/validators` akan diisi penuh pada Modul 08)*.
  - Bagian **Tindakan Prioritas** menampilkan `<EmptyState />` bila kosong, atau daftar item dengan `<StatusBadge />` dan tombol `Buka`.
- **Breakdown Query & Skema/Transaksi:** Komponen presentasi Inertia murni; membaca props `pipeline_counts`, `priority_actions`, dan `learner_summary` dari `DashboardController::index()`.

---

## Task 7.4: Manajemen Bagian & Pelajaran Akordeon (`Admin/UnitController` & `Units.jsx`)

### Tujuan dan Konsep

Halaman `/admin/units` menjadi pusat kendali kurikulum Bahasa Pasan. Admin dapat melihat seluruh Bagian (*Units*) dalam tata letak akordeon yang ringkas, menambah Bagian baru (otomatis membuat `UnitQuiz` pendamping berstatus `draft` dengan nilai kelulusan `75.00`), mengubah judul/deskripsi Bagian, menambahkan Pelajaran baru berstatus `draft`, meninjau status serta jumlah soal Kuis Bagian, serta menghapus Bagian atau Pelajaran dengan pengaman ketat:

- Minimal 1 Bagian harus tetap ada di kurikulum.
- Bagian atau Pelajaran yang berstatus `pending_review` dilarang dihapus.
- Menghapus Pelajaran atau Bagian otomatis membersihkan kosakata terkait (`first_lesson_id`) dan melakukan *re-indexing* `order_number` item tersisa (`1, 2, 3, ...`) dalam `DB::transaction()`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/UnitController.php` `[BARU]`
- `resources/js/Pages/Admin/Units.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Admin/UnitController.php` `[BARU]`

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
                'unit' => 'Bagian tidak dapat dihapus karena masih ada pelajaran atau kuis yang menunggu tinjauan Validator.',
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

        return back()->with('success', 'Bagian berhasil dihapus.');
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
- **Fungsi & Tujuan:** Mengelola struktur kurikulum (daftar Bagian, tambah/ubah/hapus Bagian, serta tambah/hapus Pelajaran di dalam Bagian).
- **Penjelasan Kode:**
  - `index()`: Memuat seluruh `Unit` berurutan beserta pelajaran dan ringkasan `quiz` (termasuk `questions_count`) lalu memproyeksikannya menjadi payload terstruktur untuk `Admin/Units`.
  - `store()`: Menambahkan Bagian baru pada `order_number` berikutnya (`max + 1`) sekaligus membuat satu baris `UnitQuiz` pendamping berstatus `ContentStatus::Draft` dengan `passing_score = 75.00`.
  - `update()`: Memperbarui `title` (di-`trim`) dan `description` milik `Unit`.
  - `storeLesson()`: Memvalidasi keunikan `order_number` dalam satu Bagian, membuat `Lesson` baru berstatus `Draft`, lalu langsung mengarahkan Admin ke `admin.lessons.edit`.
  - `destroy()` & `destroyLesson()`: Melindungi konsistensi data dengan menolak penghapusan Bagian terakhir maupun konten yang berstatus `PendingReview`, menghapus kosakata terkait (`first_lesson_id`), lalu menata ulang `order_number` item yang tersisa agar selalu berurutan `1..N`.
- **Breakdown Query & Transaksi:**
  - `index()`: `Unit::with(['lessons' => ..., 'quiz' => fn ($q) => $q->select(...)->withCount('questions')])->orderBy('order_number')->get()` mencegah N+1 query sekaligus menghitung jumlah soal kuis melalui subquery `withCount`.
  - `store()`, `destroy()`, dan `destroyLesson()`: Memakai `DB::transaction()` agar pembuatan `Unit` + `UnitQuiz` serta penghapusan + pembersihan `Vocabulary` + *re-indexing* `order_number` selalu bersifat atomik.

#### 2. `resources/js/Pages/Admin/Units.jsx` `[BARU]`

Buat berkas `resources/js/Pages/Admin/Units.jsx` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Antarmuka akordeon untuk mengelola seluruh Bagian kurikulum, daftar Pelajaran di dalam tiap Bagian, dan tautan ke pengelola Kuis Bagian.
- **Penjelasan Kode:**
  - `expandedIds`: Menyimpan daftar ID Bagian yang sedang terbuka (default hanya Bagian pertama agar halaman tetap ringkas).
  - Menyediakan form inline untuk menambah Bagian (`newUnitForm`), mengubah judul/deskripsi Bagian (`editUnitForm`), dan menambah Pelajaran draf (`newLessonForm`).
  - Setiap baris pelajaran menampilkan nomor pelajaran + versi (`v1`, `v2`, dst.), `<StatusBadge />`, tombol `Kelola` (`/admin/lessons/{id}`), tombol kontekstual `Ajukan Validasi` (untuk status `draft`/`changes_requested`) atau `Terbitkan` (untuk status `approved`), serta tombol `Hapus` yang otomatis nonaktif bila berstatus `pending_review`.
  - Baris footer akordeon menampilkan ringkasan Kuis Bagian (`questions_count / 15-20 soal`) beserta tombol menuju `/admin/quizzes?unit_id={id}` *(halaman `/admin/quizzes` akan dibangun di Modul 08)*.
- **Breakdown Query & Skema/Transaksi:** Komponen Inertia murni; mengirim mutasi `POST`, `PUT`, dan `DELETE` ke rute `admin.units.*` dan `admin.lessons.*` lewat `useForm` maupun `router`.

---

## Task 7.5: Editor Pelajaran Terpadu (`Admin/LessonBuilderController` & `LessonBuilder.jsx`) & Pembaruan Rute

### Tujuan dan Konsep

`LessonBuilder` adalah ruang kerja utama Admin untuk menyusun isi sebuah Pelajaran secara terpadu:

- Mengubah identitas pelajaran (`title`, `description`, `objective`).
- Menambah, menghapus, dan mengubah urutan aktivitas (`material` maupun `exercise`) dengan tombol Naik/Turun (`reorderActivities`).
- Menyunting aktivitas Materi lengkap dengan isi bacaan, catatan, durasi estimasi, daftar kosakata (disinkronkan dengan `material_vocabularies`), dan daftar contoh kalimat (`material_examples`).
- Menyunting aktivitas Latihan dengan 4 tipe soal terstruktur lewat komponen `QuestionEditor` dan `QuestionSummary`.
- Mengajukan tinjauan (`submitReview`), membatalkan pengajuan (`cancelReview`), dan menerbitkan (`publish`) pelajaran. Seluruh aksi mutasi memanggil `$this->validationService->prepareForEdit($lesson)` agar pelajaran `pending_review` terkunci keras dan pelajaran `published` otomatis naik versi (`content_version + 1`) serta kembali ke `draft`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Admin/LessonBuilderController.php` `[BARU]`
- `resources/js/Pages/Admin/LessonBuilder.jsx` `[BARU]`
- `routes/web.php` `[UBAH]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Admin/LessonBuilderController.php` `[BARU]`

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
- **Fungsi & Tujuan:** Controller *thin* untuk halaman penyusunan Pelajaran terpadu (`/admin/lessons/{lesson}`) yang menangani identitas pelajaran, aktivitas materi/latihan, kosakata & contoh kalimat, soal 4 tipe + kunci jawaban, serta aksi siklus validasi.
- **Penjelasan Kode:**
  - `edit(Lesson $lesson)`: Memuat relasi lengkap pelajaran (unit, aktivitas berurutan, materi, kosakata, contoh kalimat, soal + `answerKey`, dan 5 riwayat review terakhir) lalu merender `Admin/LessonBuilder` beserta flag `is_locked`.
  - Seluruh aksi mutasi (`update`, `storeActivity`, `destroyActivity`, `reorderActivities`, `updateMaterial`, `storeQuestion`, `updateQuestion`, `destroyQuestion`) memanggil `$this->validationService->prepareForEdit($lesson)` untuk memastikan pelajaran `pending_review` terkunci dan pelajaran `published` otomatis naik versi ke `draft`.
  - `updateMaterial()` dan `storeQuestion()` menjaga batas tipe aktivitas: materi hanya boleh di `ActivityType::Material`, soal hanya boleh di `ActivityType::Exercise`.
  - `submitReview()`, `cancelReview()`, dan `publish()` mendelegasikan seluruh transisi status ke `ContentValidationService`.
- **Breakdown Query & Transaksi:**
  - `edit()`: Memanggil `$lesson->load([...])` termasuk `activities.questions.answerKey` (diperbolehkan khusus di sisi Admin karena Admin adalah penyusun kunci jawaban) dan `contentReviews` terbatas 5 baris terbaru.
  - `storeActivity()`, `destroyActivity()`, `reorderActivities()`, `updateMaterial()`, `storeQuestion()`, `updateQuestion()`, `destroyQuestion()`: Seluruhnya berjalan di dalam `DB::transaction()`. Khusus `updateMaterial()`, kosakata dibuat/diambil lewat `Vocabulary::firstOrCreate(['first_lesson_id' => $lesson->id, ...])`, ID pivot UUID pada `material_vocabularies` dipertahankan bila sudah ada lewat `$existingPivotIds` atau dibuat baru dengan `Str::uuid()->toString()`, lalu disinkronkan via `$material->vocabularies()->sync($syncVocabs)` diikuti penggantian contoh kalimat.

#### 2. `resources/js/Pages/Admin/LessonBuilder.jsx` `[BARU]`

Buat berkas `resources/js/Pages/Admin/LessonBuilder.jsx` dengan isi lengkap berikut:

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
- **Fungsi & Tujuan:** Antarmuka penyusunan pelajaran terpadu yang memusatkan pengeditan metadata, manajemen urutan aktivitas, penyuntingan materi + kosakata + contoh kalimat, serta pengelolaan 4 tipe soal latihan dalam satu halaman.
- **Penjelasan Kode:**
  - `MaterialEditor`: Komponen lokal untuk aktivitas `material` yang mengelola `title`, `instruction`, `estimated_duration`, `content`, `explanation`, array dinamis `vocabularies` (termasuk `source_note`), dan array dinamis `examples` via `useForm` lalu mengirim `PUT /admin/activities/{id}/material`.
  - `AddActivityForm`: Menambahkan aktivitas `material` atau `exercise` baru pada urutan terakhir.
  - `LessonBuilder`: Menampilkan banner kunci kuning (`is_locked` saat `pending_review`), peringatan kenaikan versi otomatis (saat `published`), dan catatan Validator terakhir (`reviews[0].review_note`), tombol siklus status (`Ajukan Validasi`, `Batalkan Pengajuan`, `Terbitkan Pelajaran`), tombol `Naik`/`Turun` (`moveActivity`), serta integrasi `<QuestionSummary />` dan `<QuestionEditor />` untuk tiap soal latihan.
- **Breakdown Query & Skema/Transaksi:** Komponen Inertia murni; membaca props `lesson`, `activities`, `is_locked`, dan `reviews` dari `LessonBuilderController::edit()` serta memicu request ke rute `admin.lessons.*`, `admin.activities.*`, dan `admin.lesson-questions.*`.

#### 3. `routes/web.php` `[UBAH]`

Perbarui `routes/web.php` dengan menambahkan import `DashboardController`, `LessonBuilderController`, dan `UnitController` di bagian atas file, lalu mengganti rute placeholder `admin` dari Modul 01 dengan grup rute Dashboard, Units, dan LessonBuilder Admin:

```php
<?php

// + TAMBAHKAN impor controller Admin untuk Dashboard, Bagian/Pelajaran, dan LessonBuilder
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LessonBuilderController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
```

**Penjelasan Kode — `routes/web.php` (Impor Controller Admin Increment 3A)**
- **Fungsi & Tujuan:** Mengimpor `DashboardController`, `LessonBuilderController`, dan `UnitController` ke `routes/web.php` sebelum mendaftarkan endpoint Panel Admin tahap 3A.
- **Penjelasan Kode:** Menambahkan tiga statement `use` untuk controller di namespace `App\Http\Controllers\Admin` di bagian atas berkas rute.
- **Breakdown Query & Skema/Transaksi:** Deklarasi namespace PHP saja; tidak ada eksekusi query.

Selanjutnya, cari grup rute placeholder `admin.*` di `routes/web.php` dan ganti blok `Route::middleware(['auth', 'role:admin'])...` menjadi berikut:

```php
Route::middleware(['auth', 'role:validator'])->prefix('validator')->name('validator.')->group(function () {
    Route::get('/', fn () => response('Validator Queue Placeholder'))->name('queue');
});

// ~ UBAH grup rute admin.* (ganti placeholder dengan rute Dashboard, Units, dan LessonBuilder)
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
});

Route::middleware(['auth', 'role:admin,validator'])->prefix('preview')->name('preview.')->group(function () {
```

**Penjelasan Kode — `routes/web.php` (Rute Admin Increment 3A)**
- **Fungsi & Tujuan:** Menggantikan placeholder `/admin` dengan endpoint resmi Dashboard Admin, manajemen Bagian/Pelajaran, serta seluruh aksi CRUD + siklus validasi `LessonBuilder`.
- **Penjelasan Kode:**
  - Membungkus 19 rute di bawah middleware `['auth', 'role:admin']`, prefix `admin`, dan nama rute `admin.*` sehingga hanya pengguna berstatus aktif dengan peran `admin` yang dapat mengaksesnya.
  - Menggunakan *route model binding* untuk `{unit}`, `{lesson}`, `{activity}`, dan `{question}` sehingga ID tidak valid otomatis menghasilkan HTTP `404`.
- **Breakdown Query & Transaksi:** Definisi rute HTTP saja; pemanggilan middleware `EnsureUserHasRole` dan *route model binding* dieksekusi oleh kernel Laravel sebelum controller dipanggil.

---

### Checkpoint Verifikasi Akhir Modul 07

1. Jalankan migrasi tabel `content_reviews`, pemeriksaan sintaks PHP seluruh berkas backend baru, serta kompilasi frontend Vite:

```powershell
php artisan migrate
php -l app/Enums/ReviewStatus.php
php -l app/Models/ContentReview.php
php -l app/Policies/LessonPolicy.php
php -l app/Policies/QuizPolicy.php
php -l app/Policies/ValidatorPolicy.php
php -l app/Services/ContentValidationService.php
php -l app/Http/Requests/Admin/SaveQuestionRequest.php
php -l app/Http/Controllers/Admin/DashboardController.php
php -l app/Http/Controllers/Admin/UnitController.php
php -l app/Http/Controllers/Admin/LessonBuilderController.php
npm run build
```

**Penjelasan Kode — Checkpoint Verifikasi CLI Modul 07**
- **Fungsi & Tujuan:** Memastikan skema tabel `content_reviews` termigrasi mulus ke database, seluruh kelas PHP bebas kesalahan sintaks, dan bundel produksi React + Tailwind CSS v4 berhasil dikompilasi.
- **Penjelasan Kode:** `php artisan migrate` mengeksekusi migrasi `2026_01_01_000008_create_content_reviews_table.php`, `php -l` memeriksa parser PHP tiap file baru, dan `npm run build` mengompilasi halaman `Admin/Dashboard`, `Admin/Units`, `Admin/LessonBuilder`, serta komponen baru ke `public/build/`.
- **Breakdown Query & Skema/Transaksi:** `php artisan migrate` mengeksekusi DDL `CREATE TABLE content_reviews` dan mencatat batch migrasi pada tabel `migrations`.

2. Jalankan server lokal (`php artisan serve` atau melalui virtual host Laragon) lalu verifikasi di browser:
   - Buka `/login` dan masuk dengan akun Admin bawaan `InitialAdminSeeder` (`username`: `admin` — atau `admin@pasanku.test` bila memakai akun seed lama — dengan `password`: `password123`).
   - Pastikan redirect langsung ke `/admin` dan halaman **Ringkasan Kurikulum Pasanku** (`Dashboard.jsx`) menampilkan 4 kartu pipeline, Aksi Cepat, serta Ringkasan Aktivitas tanpa error konsol.
   - Klik **Kelola Kurikulum** menuju `/admin/units` dan verifikasi daftar Bagian tampil dalam akordeon beserta daftar Pelajaran dan ringkasan Kuis Bagian.
   - Klik tombol **Kelola** pada salah satu pelajaran menuju `/admin/lessons/{id}` dan verifikasi `LessonBuilder` merender Identitas Pelajaran, daftar aktivitas Materi/Latihan, serta formulir `QuestionEditor` untuk 4 jenis soal.

---

[Sebelumnya: Modul 06](./06-inc2-rekomendasi-adaptif-dan-remedial.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 08](./08-inc3b-panel-admin-kuis-kamus-dan-validator.md)
