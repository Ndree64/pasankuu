[Sebelumnya: Modul 03](./03-autentikasi-middleware-dan-rbac.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 05](./05-alur-belajar-pelajaran-learner.md)

# Modul 04: Engine Penilaian Soal, Kontrol Akses Pelajaran, dan 4 Komponen Soal Pelajar

Pada modul ini, kita membangun mesin penilaian otomatis serta kontrol akses pelajaran di sisi server (`app/Services/`), lalu merangkai empat komponen soal interaktif untuk Pelajar (`resources/js/Components/Questions/`):

1. `ScoringService`: mesin penilaian tunggal di server untuk 4 jenis soal (`multiple_choice`, `word_order`, `fill_blank`, dan `matching` dengan skor parsial) beserta perhitungan persentase skor aman terhadap pembagian nol.
2. `AccessControlService` (v1): sumber kebenaran pembukaan unit dan urutan kelulusan pelajaran (pengecekan Kuis Bagian dan remedial aktif ditambahkan di Modul 06).
3. Empat komponen soal React Pelajar (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`) yang bersifat *controlled component* tanpa pernah menerima kunci jawaban dari server.

*(Layanan gamifikasi `GamificationService` dibangun pada Modul 07, algoritma rekomendasi remedial `RecommendationService` pada Modul 06, dan editor soal Admin `QuestionEditor.jsx` pada Modul 08 agar setiap fitur hadir tepat saat modulnya membutuhkannya.)*

---

## Task 4.1: Membangun `ScoringService` (4 Tipe Soal dan Skor Parsial Matching) beserta Unit Test

### Tujuan dan Konsep

`ScoringService` bertugas menilai satu per satu jawaban Pelajar terhadap soal pelajaran (`LessonQuestion`) maupun soal kuis bagian (`QuizQuestion`), serta menghitung persentase nilai akhir. Sistem Pasanku mendukung 4 jenis soal dari enum `QuestionType`:

1. `multiple_choice`: pilihan ganda tunggal (mencakup terjemahan Bahasa Pasan ↔ Bahasa Indonesia) dengan payload jawaban `selected_option` yang dibandingkan terhadap `correct_option`.
2. `word_order`: menyusun balok kata (mendukung kata pengecoh) dengan payload `ordered_words` yang dibandingkan secara eksak terhadap `correct_order`.
3. `fill_blank`: kalimat rumpang dengan pilihan pengisi, menggunakan payload `selected_choice` yang dibandingkan terhadap `correct_choice`.
4. `matching`: mencocokkan pasangan kolom kiri dan kanan, menggunakan payload `pairs` (peta `leftId => rightId`). Berbeda dari tipe lain yang bersifat benar-salah mutlak, `matching` memberikan skor parsial proporsional sesuai jumlah pasangan yang tepat, namun `is_correct` hanya bernilai `true` jika seluruh pasangan benar.

### Berkas yang Dibuat atau Diubah

- `app/Services/ScoringService.php` `[BARU]`
- `tests/Unit/ScoringServiceTest.php` `[BARU]`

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

**Penjelasan Kode — `app/Services/ScoringService.php`**
- **Fungsi & Tujuan:** Menjadi mesin penilaian tunggal di sisi server untuk menilai jawaban Pelajar pada 4 tipe soal (`multiple_choice`, `word_order`, `fill_blank`, `matching`) baik untuk soal pelajaran (`LessonQuestion`) maupun soal kuis bagian (`QuizQuestion`), serta menghitung persentase skor akhir.
- **Penjelasan Kode:**
  - `gradeQuestion(LessonQuestion|QuizQuestion $question, array $responseData): array`: Menggunakan union type `LessonQuestion|QuizQuestion` agar satu method dapat dipakai ulang untuk pelajaran maupun kuis bagian karena keduanya berbagi kontrak `question_type`, `points`, dan relasi `answerKey`. Method ini mengecek `$question->relationLoaded('answerKey')`, memuat kunci jawaban secara *lazy* jika belum dimuat, mengonversi `$question->points` menjadi `float`, lalu men-dispatch penilaian dengan ekspresi `match ($question->question_type)` ke `gradeSingleChoice()`, `gradeWordOrder()`, dan `gradeMatching()`.
  - `calculatePercentage(float $earnedPoints, float $maxPoints): float`: Menghitung `round(($earnedPoints / $maxPoints) * 100, 2)` dengan pengaman `$maxPoints <= 0` mengembalikan `0.0` agar tidak pernah memicu galat *division by zero*.
  - `gradeSingleChoice(mixed $selected, mixed $correct, float $maxPoints): array`: Memastikan `$selected !== null` dan `$correct !== null` sebelum membandingkan `(string) $selected === (string) $correct`, sehingga jawaban kosong tidak pernah lolos. Mengembalikan skor penuh `$maxPoints` jika benar atau `0.0` jika salah.
  - `gradeWordOrder(mixed $givenOrder, mixed $expectedOrder, float $maxPoints): array`: Memvalidasi bahwa kedua input berupa array dan `$expectedOrder` tidak kosong, lalu menormalkan elemen dengan `array_values(array_map('strval', ...))`. Penilaian bersifat benar-salah mutlak (*all-or-nothing*) sehingga kata pengecoh (*distractor*) yang ikut dipilih atau urutan yang kurang/terbalik langsung bernilai `false` dan `0.0`.
  - `gradeMatching(mixed $givenPairs, mixed $expectedPairs, float $maxPoints): array`: Mengiterasi `$expectedPairs` (`$leftId => $rightId`) dan menghitung `$correctPairs` yang cocok secara string, lalu menghitung skor parsial proporsional `round(($correctPairs / $totalPairs) * $maxPoints, 2)`. Aturan domain: `earned_points` bersifat parsial, tetapi `is_correct` hanya `true` apabila `$correctPairs === $totalPairs`.
- **Breakdown Query & Transaksi:**
  - `$question->load('answerKey')` di dalam `gradeQuestion()` (dipicu hanya saat `! $question->relationLoaded('answerKey')`): Menjalankan `SELECT` ke tabel `lesson_question_answer_keys` atau `quiz_question_answer_keys` tepat saat penilaian di server berlangsung. Aturan keamanan domain: controller Pelajar dilarang melakukan *eager-load* `answerKey` agar kunci jawaban tidak pernah ikut terserialisasi ke props Inertia (`data-page`) atau respons jaringan browser.
  - Service ini bersifat *stateless* (hanya membaca relasi kunci jawaban tanpa operasi tulis DB), sehingga transaksi `DB::transaction()` dikelola oleh service pemanggil (`LearningService` / `QuizService`).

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

**Penjelasan Kode — `tests/Unit/ScoringServiceTest.php`**
- **Fungsi & Tujuan:** Memverifikasi logika penilaian keempat jenis soal, skor parsial `matching`, dukungan kata pengecoh pada `word_order`, dan pengaman pembagian nol tanpa memerlukan koneksi database.
- **Penjelasan Kode:**
  - Test `scoring service grades multiple choice and fill blank questions`: Menguji `MultipleChoice` (poin 10, kunci `B`) dan `FillBlank` (poin 15, kunci `C`) untuk skenario jawaban benar (skor penuh) dan jawaban salah (`0.0`).
  - Test `scoring service grades word order questions strictly with distractor support`: Menguji `WordOrder` dengan kunci `['W2', 'W1']` terhadap 5 kasus: urutan tepat (`true`, `10.0`), urutan terbalik `['W1', 'W2']`, jawaban kurang `['W2']`, jawaban menyertakan kata pengecoh `['W2', 'W1', 'W3']`, dan payload kosong `[]` (semuanya `false`, `0.0`).
  - Test `scoring service grades matching questions with partial credit`: Menguji `Matching` berbobot 9 poin dengan 3 pasangan (`L1 => R2`, `L2 => R1`, `L3 => R3`). Saat 2 dari 3 pasangan benar, `is_correct` harus `false` dengan `earned_points = 6.0`; saat seluruh 3 pasangan benar, `is_correct` menjadi `true` dengan `earned_points = 9.0`.
  - Test `scoring service safely handles zero max points`: Memastikan `calculatePercentage(0, 0)` mengembalikan `0.0` dan `calculatePercentage(75, 100)` mengembalikan `75.0`.
- **Breakdown Query & Transaksi:**
  - Tidak ada query database atau transaksi. Setiap test memakai `new LessonQuestion(...)` dan `$model->setRelation('answerKey', new LessonQuestionAnswerKey(...))` secara *in-memory*, sehingga `$question->relationLoaded('answerKey')` bernilai `true` dan `ScoringService` tidak mengakses database sama sekali.

### Checkpoint Verifikasi

Jalankan unit test khusus `ScoringServiceTest` untuk memastikan seluruh skenario penilaian lulus:

```powershell
php artisan test --filter=ScoringServiceTest
```

**Penjelasan Kode — Verifikasi `ScoringServiceTest`**
- **Fungsi & Tujuan:** Menjalankan keempat unit test penilaian soal secara terisolasi untuk memastikan `ScoringService` sudah bekerja akurat sebelum dipakai oleh layanan lain.
- **Penjelasan Kode:** Flag `--filter=ScoringServiceTest` menyaring eksekusi Pest hanya pada berkas `tests/Unit/ScoringServiceTest.php`.

---

## Task 4.2: Membangun `AccessControlService` v1 (Aturan Pembukaan Unit dan Urutan Pelajaran)

### Tujuan dan Konsep

`AccessControlService` menjadi satu sumber kebenaran di server untuk mengecek apakah seorang Pelajar boleh mengakses sebuah unit maupun pelajaran. Pada versi awal (`v1`) ini, kita membangun tiga gerbang inti yang dibutuhkan oleh `LearningPath` dan `LessonPlayer`:

1. Unit terbuka hanya jika terdapat catatan pada `unit_unlocks` (dan unit yang sudah terbuka tidak pernah dikunci kembali).
2. Pelajaran dianggap selesai hanya jika Pelajar lulus pada `content_version` pelajaran yang sedang aktif (`completed_content_version === content_version`).
3. Pelajaran hanya dapat dibuka jika berstatus `published`, unit induknya terbuka, dan pelajaran sebelumnya di bagian yang sama sudah selesai.

*(Dua metode lanjutan `activeRemedialsForUnit()` dan `canStartUnitQuiz()` akan ditambahkan pada Modul 06 bersamaan dengan pembangunan Kuis Bagian dan Remedial.)*

### Berkas yang Dibuat atau Diubah

- `app/Services/AccessControlService.php` `[BARU]`

### Langkah dan Kode Lengkap

1. Buat berkas `app/Services/AccessControlService.php` dengan isi lengkap berikut.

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
- **Fungsi & Tujuan:** Menjadi satu sumber kebenaran (*single source of truth*) di sisi server untuk memeriksa keterbukaan unit dan urutan akses pelajaran bagi Pelajar.
- **Penjelasan Kode:**
  - `isUnitUnlocked(Profile $profile, Unit $unit): bool`: Mengecek apakah unit sudah terbuka bagi Pelajar. Sesuai aturan domain, unit yang sudah tercatat di `unit_unlocks` tidak pernah dikunci kembali.
  - `isLessonCompleted(Profile $profile, Lesson $lesson): bool`: Mengecek apakah Pelajar sudah menyelesaikan pelajaran pada `content_version` terkini. Jika Admin mengedit pelajaran yang sudah terbit dan menaikkan `content_version`, metode ini otomatis mengembalikan `false` hingga Pelajar menyelesaikan versi terbaru.
  - `isLessonUnlocked(Profile $profile, Lesson $lesson): bool`: Menegakkan 3 syarat berurutan: (1) status pelajaran wajib `ContentStatus::Published`, (2) unit induk harus sudah terbuka (`isUnitUnlocked`), dan (3) jika `order_number <= 1` langsung terbuka, selain itu pelajaran sebelumnya di unit yang sama harus sudah lulus (`isLessonCompleted`).
- **Breakdown Query & Transaksi:**
  - `UnitUnlock::where('user_id', $profile->id)->where('unit_id', $unit->id)->exists()` pada `isUnitUnlocked()`: Query `EXISTS` ringan tanpa memuat kolom model penuh.
  - `LearnerLessonProgress::where('user_id', $profile->id)->where('lesson_id', $lesson->id)->where('status', 'completed')->where('completed_content_version', $lesson->content_version)->exists()` pada `isLessonCompleted()`: Memastikan progres yang dihitung sesuai dengan versi konten yang sedang aktif.
  - `Lesson::where('unit_id', $unit->id)->where('order_number', '<', $lesson->order_number)->orderByDesc('order_number')->first()` pada `isLessonUnlocked()`: Mengambil tepat satu pelajaran tepat sebelum pelajaran saat ini secara aman meski nomor urut memiliki celah. Service ini murni pembacaan (*read-only*) sehingga tidak memerlukan `DB::transaction()`.

### Checkpoint Verifikasi

Pastikan kelas `AccessControlService` dapat di-resolve tanpa galat sintaks oleh container Laravel:

```powershell
php -l app/Services/AccessControlService.php
php artisan tinker --execute="app(\App\Services\AccessControlService::class);"
```

**Penjelasan Kode — Verifikasi `AccessControlService`**
- **Fungsi & Tujuan:** Memastikan tidak ada galat sintaks maupun kesalahan resolusi kelas/dependency pada `AccessControlService`.
- **Penjelasan Kode:** `php -l` memeriksa sintaks PHP, sedangkan `tinker --execute` memverifikasi kelas dapat diinstansiasi melalui service container Laravel.

---

## Task 4.3: Membangun 4 Komponen Soal Interaktif Pelajar

### Tujuan dan Konsep

Untuk menyambungkan payload soal dari server ke antarmuka pengguna tanpa pernah membocorkan kunci jawaban ke sisi Pelajar, kita membangun empat komponen soal React di `resources/js/Components/Questions/`:

1. `MultipleChoice.jsx`: untuk soal tipe `multiple_choice` (terjemahan Bahasa Pasan ↔ Bahasa Indonesia).
2. `WordOrder.jsx`: untuk soal tipe `word_order` dengan interaksi ketuk balok kata berurutan beserta area susunan jawaban dan dukungan kata pengecoh.
3. `MatchingPairs.jsx`: untuk soal tipe `matching` dengan interaksi ketuk kiri-lalu-kanan agar ramah sentuhan dan keyboard.
4. `FillBlank.jsx`: untuk soal tipe `fill_blank` dengan pemecah token `___` dan pratinjau langsung.

Keempatnya bersifat *controlled component* (`value` dan `onChange`) sehingga dapat dipakai ulang di halaman pelajaran (`LessonPlayer`), halaman kuis bagian (`QuizPlayer`), maupun Mode Pratinjau (`/preview`).

### Berkas yang Dibuat atau Diubah

- `resources/js/Components/Questions/MultipleChoice.jsx` `[BARU]`
- `resources/js/Components/Questions/WordOrder.jsx` `[BARU]`
- `resources/js/Components/Questions/MatchingPairs.jsx` `[BARU]`
- `resources/js/Components/Questions/FillBlank.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Components/Questions/MultipleChoice.jsx`**
- **Fungsi & Tujuan:** Komponen soal pilihan ganda tunggal (*controlled component*) yang dipakai ulang di `LessonPlayer`, `QuizPlayer`, dan Mode Pratinjau untuk soal tipe `multiple_choice` (termasuk terjemahan Bahasa Pasan ↔ Bahasa Indonesia).
- **Penjelasan Kode:**
  - **Props:** Menerima `question` (sumber `question_text` dan `question_data.options`), `value` (`{ selected_option }`), `onChange`, dan `disabled`.
  - **Handler & Rendering:** Membaca `selectedOption = value?.selected_option || ''`. Saat tombol opsi diklik, memanggil `onChange({ selected_option: opt.id })` yang selaras dengan payload yang diharapkan `ScoringService::gradeQuestion()`. Opsi terpilih disorot dengan `bg-surface-highlight border-2 border-brand`, badge huruf `bg-brand text-white`, serta ikon `Check` agar status pilihan tidak hanya mengandalkan warna.
  - **Aksesibilitas:** Wadah memakai `role="radiogroup"` dan `aria-label={question.question_text}`, setiap tombol opsi memakai `role="radio"`, `aria-checked={isSelected}`, serta tinggi minimum `min-h-12` (48px, melampaui target sentuh ≥ 44px).

2. Buat berkas `resources/js/Components/Questions/WordOrder.jsx` dengan isi lengkap berikut.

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
- **Fungsi & Tujuan:** Komponen soal susun kata (`word_order`) yang memungkinkan Pelajar mengetuk balok kata dari bank kata secara berurutan ke area susunan jawaban (mendukung adanya kata pengecoh yang tidak harus dipakai semua).
- **Penjelasan Kode:**
  - **Props & Data Turunan:** Menerima `question` (`question_data.words`), `value` (`{ ordered_words }`), `onChange`, dan `disabled`. Membentuk `wordMap` (`Object.fromEntries`) untuk pencarian cepat objek kata berdasarkan `word.id`.
  - **Handler:**
    - `emitOrder(nextOrder)`: Mengirim `{ ordered_words: nextOrder }` jika terisi, atau `null` jika kosong (sehingga tombol "Periksa Jawaban" di pemutar otomatis nonaktif saat susunan dikosongkan).
    - `handleAddWord(wordId)`: Mencegah duplikasi dengan `orderedIds.includes(wordId)` lalu menambahkan ke akhir susunan.
    - `handleRemoveWord(wordId)`: Menghapus kata tertentu dari area susunan jawaban dan mengembalikannya ke bank kata.
    - `handleReset()`: Mengosongkan seluruh susunan lewat `onChange(null)`.
  - **Rendering & Aksesibilitas:** Area susunan jawaban dibungkus `role="region"` berlabel `"Area susunan jawaban"`; setiap balok terpilih menampilkan nomor urut (`idx + 1`), teks kata, ikon `X`, dan `aria-label` deskriptif (`Hapus kata ... dari posisi ...`). Bank kata memakai `role="group"`, atribut `aria-pressed={isUsed}`, menonaktifkan balok yang sudah dipakai (`disabled={disabled || isUsed}`), serta menjaga seluruh target sentuh minimal `min-h-11` (44px).

3. Buat berkas `resources/js/Components/Questions/MatchingPairs.jsx` dengan isi lengkap berikut.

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
- **Fungsi & Tujuan:** Komponen soal mencocokkan pasangan kiri dan kanan (`matching`) dengan interaksi ketuk kiri-lalu-kanan agar ramah perangkat sentuh maupun navigasi keyboard.
- **Penjelasan Kode:**
  - **Props & State:** Menerima `question` (`left_items`, `right_items`), `value` (`{ pairs }`), `onChange`, dan `disabled`. Menyimpan state lokal `selectedLeft` (`useState(null)`) untuk melacak item kiri yang sedang aktif menunggu pasangan.
  - **Handler:**
    - `handleLeftClick(leftId)`: Men-toggle `selectedLeft` (klik ulang membatalkan pilihan).
    - `handleRightClick(rightId)`: Aktif hanya jika `selectedLeft` terisi; menyalin `pairs`, menghapus pemetaan lama yang sudah menunjuk ke `rightId` agar hubungan selalu 1-lawan-1, menetapkan `nextPairs[selectedLeft] = rightId`, mengirim `{ pairs: nextPairs }` lewat `onChange`, lalu mereset `selectedLeft` ke `null`.
    - Tombol **Atur Ulang Pasangan**: Mereset `selectedLeft` dan memanggil `onChange({ pairs: {} })`.
  - **Helper & Rendering:** `pairIndexForLeft()` dan `pairIndexForRight()` menghitung nomor indeks pasangan (1, 2, 3, …) untuk menampilkan badge `Link2` bernomor di kedua kolom sehingga pasangan yang terhubung mudah dikenali tanpa hanya mengandalkan warna. Item kiri yang sedang aktif memakai `bg-accent text-ink` (mematuhi aturan kontras teks `--color-ink` di atas `--color-accent`).
  - **Aksesibilitas:** Tata letak responsif `grid-cols-1 sm:grid-cols-2`, tombol kanan otomatis `disabled` saat `!selectedLeft`, dan seluruh tombol memiliki tinggi minimum `min-h-11` / `min-h-12`.

4. Buat berkas `resources/js/Components/Questions/FillBlank.jsx` dengan isi lengkap berikut.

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
- **Fungsi & Tujuan:** Komponen soal kalimat rumpang (`fill_blank`) yang menampilkan pratinjau kalimat secara langsung dengan bagian kosong terisi saat Pelajar memilih opsi.
- **Penjelasan Kode:**
  - **Props:** Menerima `question` (`question_data.template`, `question_data.choices`), `value` (`{ selected_choice }`), `onChange`, dan `disabled`.
  - **Rendering:** Memecah `template` dengan `template.split('___')` dan menyisipkan kotak bergaris putus-putus (`border-dashed border-brand`) di setiap jeda antar potongan. Kotak tersebut menampilkan `selectedLabel` (dicari dari `choices`) atau placeholder `'......'` jika belum ada pilihan. Daftar pilihan dirender dalam grid responsif `grid-cols-1 sm:grid-cols-2`, memanggil `onChange({ selected_choice: ch.id })` saat diklik, dan menampilkan ikon `Check` pada pilihan aktif.
  - **Aksesibilitas:** Daftar pilihan memakai `role="radiogroup"` dengan `aria-label={question.question_text}`, tiap tombol memakai `role="radio"`, `aria-checked={isSelected}`, dan tinggi `min-h-12`.

### Checkpoint Verifikasi

Jalankan unit test `ScoringServiceTest` dan build aset frontend Vite untuk memastikan seluruh engine penilaian dan komponen soal terkompilasi tanpa error:

```powershell
php artisan test --filter=ScoringServiceTest
npm run build
```

**Penjelasan Kode — Verifikasi Modul 04**
- **Fungsi & Tujuan:** Memastikan `ScoringServiceTest` lulus 100% dan keempat komponen JSX pada `resources/js/Components/Questions/` berhasil dibundle oleh Vite tanpa error impor maupun sintaks.
- **Penjelasan Kode:** `php artisan test --filter=ScoringServiceTest` memvalidasi logika penilaian backend, sementara `npm run build` memverifikasi kompilasi aset frontend React + Tailwind CSS.

---

[Sebelumnya: Modul 03](./03-autentikasi-middleware-dan-rbac.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 05](./05-alur-belajar-pelajaran-learner.md)
