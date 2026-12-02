[Sebelumnya: Modul 09](./09-inc3c-panel-validator-dan-mode-pratinjau.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | Modul Penutup (Akhir Tutorial)

# Modul 10: Konsolidasi Rute, Pengujian End-to-End, dan Deployment Produksi

Pada modul penutup ini, kita mengonsolidasikan seluruh definisi rute di `routes/web.php`, memverifikasi kelulusan seluruh pengujian otomatis Pest beserta kompilasi aset produksi Vite, serta menelusuri panduan uji coba *end-to-end* untuk ketiga peran di browser hingga kesiapan deployment produksi.

> **Rekomendasi Branch Git:** Sebelum melakukan audit akhir dan persiapan rilis produksi, buat branch final dari posisi akhir Increment 3C:
>
> ```bash
> git checkout -b final-deploy
> ```
>
> **Penjelasan Kode — Inisialisasi Branch Final Deployment**
> - **Fungsi & Tujuan:** Menyediakan branch terisolasi `final-deploy` untuk konsolidasi akhir rute, verifikasi seluruh *test suite*, dan pengecekan konfigurasi sebelum rilis ke `main`.
> - **Penjelasan Kode:**
>   - `git checkout -b final-deploy`: Membuat dan langsung mengaktifkan branch baru `final-deploy` untuk tahap penutup Modul 10.
> - **Breakdown Query & Skema/Transaksi:** Perintah Git lokal ini tidak mengakses database dan tidak memicu migrasi maupun perubahan tabel.

---

## Task 10.1: Konsolidasi Kode Utuh `routes/web.php` dan Eksekusi Seluruh Pengujian Otomatis

### Tujuan dan Konsep

Sejak Modul 01 hingga Modul 09, kita menambahkan rute secara bertahap per kelompok peran (`guest`, `learner`, `validator`, `admin`, dan `preview`). Pada tahap konsolidasi ini, kita memastikan isi final `routes/web.php` sudah rapi, konsisten memakai penamaan *named route* Ziggy, dan setiap grup rute terproteksi tepat oleh middleware `EnsureUserHasRole` (`role:...`).

Selain itu, kita memastikan kerangka dasar pengujian (`tests/TestCase.php` dan `tests/Feature/ExampleTest.php`) tetap selaras dengan seluruh *test suite* Pest. Sebagai catatan, berkas `app/Http/Controllers/Controller.php`, `app/Providers/AppServiceProvider.php`, dan `tests/Unit/ExampleTest.php` pada proyek ini tetap menggunakan kerangka standar bawaan instalasi Laravel/Pest tanpa modifikasi khusus.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` `[VERIFIKASI]` *(konsolidasi final dari Modul 01–09)*
- `tests/TestCase.php` `[VERIFIKASI]` *(kerangka dasar pengujian)*
- `tests/Feature/ExampleTest.php` `[VERIFIKASI]` *(tes dasar halaman utama)*

### Langkah dan Kode Lengkap

1. Pastikan isi lengkap `routes/web.php` (baris 1 sampai 115) sama persis dengan kode berikut:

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
use App\Http\Controllers\Learner\DictionaryController;
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
use App\Http\Controllers\Learner\ProfileController;
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\Validator\ReferenceDictionaryController;
use App\Http\Controllers\Validator\ReviewDetailController;
use App\Http\Controllers\Validator\ReviewHistoryController;
use App\Http\Controllers\Validator\ReviewQueueController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
});

Route::post('/logout', [LogoutController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', [LearningPathController::class, 'index'])->name('home');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/activities/{activity}/complete', [LessonController::class, 'completeActivity'])->name('lessons.activities.complete');
    Route::post('/lessons/{lesson}/responses', [LessonController::class, 'storeResponse'])->name('lessons.responses.store');
    Route::post('/lessons/{lesson}/finish', [LessonController::class, 'finish'])->name('lessons.finish');

    Route::get('/quizzes/{unit}', [LearnerQuizController::class, 'show'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/submit', [LearnerQuizController::class, 'submit'])->name('quizzes.submit');

    Route::get('/kamus', [DictionaryController::class, 'index'])->name('dictionary');
    Route::redirect('/papan-skor', '/learner/profil')->name('leaderboard');
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile');
});

Route::middleware(['auth', 'role:validator'])->prefix('validator')->name('validator.')->group(function () {
    Route::get('/', [ReviewQueueController::class, 'index'])->name('queue');
    Route::get('/reviews/{type}/{id}', [ReviewDetailController::class, 'show'])->name('reviews.show');
    Route::post('/reviews/{review}/approve', [ReviewDetailController::class, 'approve'])->name('reviews.approve');
    Route::post('/reviews/{review}/request-changes', [ReviewDetailController::class, 'requestChanges'])->name('reviews.request-changes');
    Route::get('/riwayat', [ReviewHistoryController::class, 'index'])->name('history');
    Route::get('/kamus', [ReferenceDictionaryController::class, 'index'])->name('dictionary');
    Route::post('/kamus/{vocabulary}/approve', [ReferenceDictionaryController::class, 'approve'])->name('dictionary.approve');
    Route::post('/kamus/{vocabulary}/request-changes', [ReferenceDictionaryController::class, 'requestChanges'])->name('dictionary.request-changes');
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
    Route::get('/', [PreviewController::class, 'path'])->name('path');
    Route::get('/lessons/{lesson}', [PreviewController::class, 'showLesson'])->name('lessons.show');
    Route::post('/lessons/{lesson}/evaluate', [PreviewController::class, 'evaluateLesson'])->name('lessons.evaluate');
    Route::get('/quizzes/{unit}', [PreviewController::class, 'showQuiz'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/evaluate', [PreviewController::class, 'evaluateQuiz'])->name('quizzes.evaluate');
});
```

**Penjelasan Kode — `routes/web.php`**
- **Fungsi & Tujuan:** Menjadi peta rute tunggal seluruh aplikasi PASANKU yang mengisolasi area `guest`, `learner`, `validator`, `admin`, dan `preview` menggunakan middleware `auth` serta `EnsureUserHasRole` (`role:...`), sekaligus menyediakan *named routes* yang konsisten bagi Ziggy.
- **Penjelasan Kode:**
  - **Impor & Alias Controller:** Menggunakan alias eksplisit `AdminDictionaryController`, `AdminQuizController`, dan `LearnerQuizController` untuk mencegah tabrakan nama kelas antar namespace `Admin\*` dan `Learner\*`.
  - **Rute Publik, Tamu, dan Logout:** `GET /` (`welcome`) menyajikan halaman pembuka publik; grup `middleware('guest')` membungkus `/login` dan `/register`; `POST /logout` dilindungi `middleware('auth')`.
  - **Grup `learner` (`role:learner`):** Mencakup jalur belajar (`/`), pemutar pelajaran (`/lessons/{lesson}*`), kuis bagian (`/quizzes/{unit}*`), kamus (`/kamus`), profil (`/profil`), serta `Route::redirect('/papan-skor', '/learner/profil')` demi kompatibilitas tautan lama.
  - **Grup `validator` (`role:validator`):** Mencakup antrean validasi (`/`), detail tinjauan paket (`/reviews/{type}/{id}`), keputusan `approve` dan `request-changes`, riwayat validasi (`/riwayat`), serta validasi kamus referensi (`/kamus*`).
  - **Grup `admin` (`role:admin`):** Mencakup dasbor (`/`), CRUD bagian dan pelajaran (`/units*`, `/lessons/{lesson}`), `LessonBuilder`, kelola kuis bagian (`/quizzes*`), manajemen akun validator (`/validators*`), dan kelola kamus mandiri (`/kamus*`).
  - **Grup `preview` (`role:admin,validator`):** Mengizinkan `admin` dan `validator` menjalankan simulasi jalur belajar, pelajaran, dan kuis secara *stateless* melalui `PreviewController`, sementara `learner` ditolak HTTP `403`.
- **Breakdown Query & Skema/Transaksi:** File definisi rute tidak mengeksekusi query SQL secara langsung; seluruh endpoint penulisan di balik rute-rute ini mendelegasikan transaksi ke lapisan `app/Services/` dan dilindungi middleware RBAC (`EnsureUserHasRole`) yang membaca `profiles.role` serta `profiles.is_active`.

2. Verifikasi berkas dasar pengujian `tests/TestCase.php`:

```php
<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //
}
```

**Penjelasan Kode — `tests/TestCase.php`**
- **Fungsi & Tujuan:** Menyediakan kelas induk abstrak bagi seluruh *Feature Test* PHPUnit/Pest agar setiap tes mewarisi utilitas HTTP, autentikasi, session, dan bootstrap aplikasi Laravel.
- **Penjelasan Kode:**
  - `abstract class TestCase extends BaseTestCase`: Mewarisi `Illuminate\Foundation\Testing\TestCase` tanpa modifikasi tambahan, karena konfigurasi *trait* seperti `RefreshDatabase` di proyek ini dikelola terpusat melalui `tests/Pest.php`.
- **Breakdown Query & Skema/Transaksi:** Tidak memiliki skema atau query langsung; berperan sebagai kelas dasar pengujian yang bekerja bersama `RefreshDatabase` di `tests/Pest.php`.

3. Verifikasi berkas `tests/Feature/ExampleTest.php`:

```php
<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
```

**Penjelasan Kode — `tests/Feature/ExampleTest.php`**
- **Fungsi & Tujuan:** Menjadi *smoke test* paling dasar untuk memastikan aplikasi dapat melakukan *boot* penuh dan merender halaman depan publik tanpa galat server.
- **Penjelasan Kode:**
  - `test_the_application_returns_a_successful_response()`: Mengirim permintaan `GET /` melalui `$this->get('/')` dan memverifikasi status respons HTTP `200` (`assertStatus(200)`), memastikan rute `welcome`, middleware web, dan render Inertia berjalan normal.
- **Breakdown Query & Skema/Transaksi:** Menguji rute publik `GET /` yang merender `Welcome` secara *read-only* tanpa melakukan `INSERT` atau `UPDATE` ke database.

> **Catatan Berkas Kerangka Bawaan:** Berkas `app/Http/Controllers/Controller.php`, `app/Providers/AppServiceProvider.php`, dan `tests/Unit/ExampleTest.php` tetap menggunakan templat bawaan Laravel dan Pest (tanpa kode tambahan) agar struktur proyek tetap bersih dan ringan.

### Checkpoint Verifikasi

Jalankan seluruh Unit Test dan Feature Test Pest serta kompilasi produksi Vite:

```powershell
php artisan test
npm run build
```

**Penjelasan Kode — Eksekusi Suite Pengujian & Build Produksi**
- **Fungsi & Tujuan:** Memverifikasi kelulusan seluruh *test suite* backend serta memastikan seluruh halaman React dan aset Tailwind CSS v4 siap dikompilasi untuk produksi.
- **Penjelasan Kode:**
  - `php artisan test`: Menjalankan seluruh Unit Test dan Feature Test Pest di atas database SQLite `:memory:` (`tests/Unit/` dan `tests/Feature/`).
  - `npm run build`: Menjalankan Vite untuk menghasilkan berkas JS/CSS produksi ter-hash di direktori `public/build/`.
- **Breakdown Query & Skema/Transaksi:** Eksekusi `php artisan test` menjalankan seluruh migrasi skema 26 tabel UUID di SQLite `:memory:` pada setiap pengujian `RefreshDatabase`, termasuk verifikasi transaksi `DB::transaction()` pada `ScoringService`, `LearningService`, `QuizService`, `RecommendationService`, `GamificationService`, dan `ContentValidationService`.

Hasil yang diharapkan saat seluruh langkah dari Modul 01 sampai Modul 10 berhasil dibangun:
- `php artisan test`: seluruh Unit Test dan Feature Test pada `tests/Unit/` dan `tests/Feature/` (termasuk `SectionOneContentSeederTest`) lulus 100% tanpa ada yang gagal atau dilewati.
- `npm run build`: Vite selesai mengompilasi aset produksi React dan Tailwind CSS v4 ke `public/build/` tanpa galat kompilasi maupun impor modul yang hilang.

---

## Task 10.2: Panduan Uji Coba End-to-End 3 Peran di Browser dan Persiapan Deployment Produksi

### Tujuan dan Konsep

Pengujian otomatis Pest memastikan aturan bisnis, RBAC, dan skema Inertia berjalan benar di atas database memori SQLite. Namun, sebelum aplikasi dinyatakan tuntas, kita perlu memverifikasi pengalaman interaksi nyata di browser menggunakan MySQL lokal (Laragon) untuk seluruh alur lintas peran: **Admin** membuat dan mengajukan konten, **Validator** meninjau dan menyetujui, **Admin** menerbitkan konten, lalu **Pelajar** mempelajari materi, mengikuti kuis/remedial, mencari kamus, dan melihat profil gamifikasi. Setelah verifikasi lokal tuntas, aplikasi disiapkan mengikuti standar deployment produksi (`VPS Nginx + PHP-FPM`, `Shared Hosting`, atau `Laravel Cloud`).

### Berkas yang Dibuat atau Diubah

- `.env` `[UBAH]` *(konfigurasi lingkungan lokal Laragon dan server produksi; tidak masuk Git)*
- `README.md` `[VERIFIKASI]` *(referensi panduan instalasi dan kredensial demo)*
- `docs/TECH_STACK.md` `[VERIFIKASI]` *(referensi standar deployment produksi)*

### Langkah dan Kode Lengkap

#### A. Persiapan Database Lokal dan Akun Demo

1. Pastikan layanan MySQL di Laragon aktif dan database `pasanku` sudah dibuat, lalu jalankan migrasi, seeder, dan server lokal:

```powershell
php artisan migrate --seed
npm run build
php artisan serve
```

**Penjelasan Kode — Perintah Persiapan Database Lokal dan Server Pengembangan (Bagian A)**
- **Fungsi & Tujuan:** Menyiapkan database MySQL lokal (Laragon) beserta data awal aplikasi, membangun aset frontend, dan menjalankan server pengembangan lokal untuk uji coba klik nyata 3 peran di browser.
- **Penjelasan Kode:**
  - `php artisan migrate --seed`: Menjalankan seluruh berkas migrasi skema tabel di `database/migrations/` lalu langsung mengeksekusi `DatabaseSeeder` (membentuk akun bawaan `admin` & `validator`, 5 bagian kurikulum, 5 lencana master, serta konten Bagian 1 terbit).
  - `npm run build`: Mengompilasi aset React (JSX) dan Tailwind CSS v4 ke `public/build/` agar dapat langsung disajikan oleh `php artisan serve` tanpa perlu Vite dev server (kecuali jika ingin *hot-reload* dengan `npm run dev`).
  - `php artisan serve`: Menjalankan server HTTP bawaan PHP pada `http://127.0.0.1:8000` untuk verifikasi *end-to-end* di browser.
- **Breakdown Query & Skema/Transaksi:** `php artisan migrate --seed` mengeksekusi DDL penciptaan 26 tabel domain UUID beserta tabel sesi/cache/jobs Laravel, lalu menyisipkan seed awal secara idempoten (aman dijalankan ulang tanpa menduplikasi data).

Jika ingin menguji perubahan tampilan dengan *hot-reload*, jalankan `npm run dev` di terminal kedua. Buka aplikasi di `http://127.0.0.1:8000`.

2. Gunakan akun bawaan dari `InitialAdminSeeder` dan pendaftaran Pelajar:

| Peran | Kredensial Login | Password | Halaman Awal |
| --- | --- | --- | --- |
| **Admin** | `admin` (username) | `password123` | `/admin` |
| **Validator** | `validator` (username) | `password123` | `/validator` |
| **Pelajar** | Daftar mandiri di `/register` (email) | Pilihan pengguna (min. 8 karakter) | `/learner` |

#### B. Skenario Klik Nyata End-to-End 3 Peran di Browser

1. **Tahap 1: Admin Menyiapkan Kurikulum dan Kamus**
   - Masuk lewat `/login` menggunakan akun `admin` (`password123`).
   - Buka menu **Kurikulum** (`/admin/units`), perluas **Bagian 2: Perkenalan Diri dan Identitas**, lalu klik **Kelola** pada Pelajaran 2.1 (`/admin/lessons/{lesson}`) *(Bagian 1 dan Kuis Bagian 1 sudah terisi dan terbit otomatis oleh `SectionOneContentSeeder`, sedangkan perubahan pada Bagian 1 terbit akan menaikkan `content_version` ke v2)*.
   - Tambahkan aktivitas **Materi** (isi teks materi, catatan, kosakata, dan contoh kalimat) serta aktivitas **Latihan** yang berisi soal-soal (pilihan ganda, susun kata, mencocokkan pasangan, dan isian rumpang). Coba tombol **Naik** atau **Turun** pada kartu aktivitas untuk memastikan urutan tersimpan.
   - Klik **Ajukan Validasi** dan perhatikan status berubah menjadi `pending_review` serta formulir penyuntingan terkunci.
   - Buka menu **Kamus** (`/admin/kamus`), tambah entri kata Bahasa Pasan baru lewat **Simpan Entri**, lalu ajukan ke Validator.
   - Buka **Mode Pratinjau** (`/preview`), uji pelajaran yang baru dibuat, dan pastikan tidak ada progres atau XP yang tercatat. Klik tombol keluar pratinjau lalu klik **Keluar**.

2. **Tahap 2: Validator Meninjau dan Menyetujui Konten**
   - Masuk lewat `/login` menggunakan akun `validator` (`password123`), lalu buka **Antrean Validasi Konten** (`/validator`).
   - Klik **Periksa Paket** pada pelajaran yang diajukan Admin. Periksa tab **Materi & Kosakata** dan tab **Soal & Kunci Jawaban** (termasuk uji coba di **Uji di Mode Pratinjau** bila perlu).
   - Uji alur revisi (opsional): isi kolom **Catatan Validasi** lalu klik **Minta Revisi** agar Admin dapat mengedit dan mengajukan kembali. Jika sudah sesuai, klik **Setujui Konten**.
   - Buka menu **Kamus Referensi** (`/validator/kamus`) dan setujui entri kamus dari Admin.
   - Periksa menu **Riwayat Validasi** (`/validator/riwayat`) untuk memastikan keputusan tercatat, lalu klik **Keluar**.

3. **Tahap 3: Admin Menerbitkan Konten ke Pelajar**
   - Masuk kembali sebagai `admin` dan buka `/admin/units`.
   - Klik **Terbitkan** pada Pelajaran 2.1 yang sudah berstatus `approved` hingga berubah menjadi `published`.
   - (Jika ingin langsung menguji Kuis Bagian 2 penuh) Buka **Kelola Kuis Bagian** (`/admin/quizzes`), lengkapi 15 sampai 20 soal yang masing-masing dipetakan ke pelajaran di bagian yang sama (`primary_lesson_id`), ajukan ke Validator, setujui di akun Validator, lalu terbitkan di akun Admin. Akhiri sesi dengan klik **Keluar**.

4. **Tahap 4: Pelajar Belajar, Mencari Kamus, dan Memantau Gamifikasi**
   - Buka `/register`, isi **Nama Lengkap**, **Email**, **Password**, dan **Konfirmasi Password**, lalu klik **Buat Akun Pelajar**.
   - Di halaman `/learner`, pastikan Bagian 1 terbuka dan Pelajaran 1.1 menampilkan tombol **MULAI**. Klik untuk membuka `LessonPlayer`.
   - Baca seluruh materi dan jawab semua soal latihan hingga akhir. Pastikan skor `>= 75` menghasilkan status lulus, hadiah `+10 XP`, dan terbukanya pelajaran berikutnya.
   - Buka menu **Kamus** (`/learner/kamus`), coba kolom pencarian dan filter huruf awal untuk memastikan hanya kosakata yang sudah disetujui Validator yang tampil.
   - Buka menu **Profil** (`/learner/profil`), verifikasi tampilan **Tingkat** (*Level*), **Lencana Pencapaian**, **Riwayat Kuis Bagian**, **Riwayat XP**, serta **Papan Skor** 5 teratas di kolom kanan. Kunjungi `/learner/papan-skor` di bilah alamat dan pastikan otomatis dialihkan ke `/learner/profil`.
   - Kerjakan Kuis Bagian 1 dengan skenario gagal (`< 75`) terlebih dahulu untuk memverifikasi munculnya maksimal 3 tugas remedial adaptif dan pemblokiran pengulangan kuis sebelum remedial tuntas, lalu selesaikan remedial (`+5 XP`) dan ulangi kuis hingga lulus (`>= 75`, `+25 XP`, serta Bagian 2 terbuka).

#### C. Persiapan Konfigurasi dan Langkah Deployment Produksi

Sebelum mengunggah aplikasi ke server produksi (**VPS Nginx + PHP-FPM**, **Shared Hosting**, atau **Laravel Cloud**), sesuaikan variabel kunci pada berkas `.env` server produksi (jangan pernah mengunggah `.env` ke repositori Git):

```env
APP_NAME="Pasanku"
APP_ENV=production
APP_KEY=base64:ISI_KUNCI_APLIKASI_PRODUKSI
APP_DEBUG=false
APP_URL=https://domain-pasanku-anda.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pasanku_prod
DB_USERNAME=user_db_produksi
DB_PASSWORD=password_kuat_db

SESSION_DRIVER=database
```

**Penjelasan Kode — Konfigurasi Lingkungan Produksi (`.env`) (Bagian C)**
- **Fungsi & Tujuan:** Menyimpan kredensial dan parameter runtime khusus server produksi secara terpisah dari kode sumber agar `.env` tidak pernah masuk ke repositori Git.
- **Penjelasan Kode:**
  - `APP_NAME="Pasanku"`, `APP_ENV=production`, `APP_DEBUG=false`: Mengaktifkan mode produksi dan mematikan tampilan *stack trace* agar detail query SQL, nama tabel, atau rahasia lingkungan tidak bocor ke pengguna saat terjadi error.
  - `APP_KEY=base64:...`: Kunci enkripsi aplikasi untuk cookie, sesi, dan payload terenkripsi; harus unik di server produksi (`php artisan key:generate`).
  - `APP_URL=https://domain-pasanku-anda.com`: Wajib menggunakan protokol `https://` yang sama dengan domain publik agar cookie sesi dan generator URL Ziggy konsisten.
  - `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: Kredensial koneksi MySQL 8.0+ khusus database produksi dengan kata sandi kuat.
  - `SESSION_DRIVER=database`: Menyimpan sesi pengguna di tabel `sessions` database sehingga konsisten dengan migrasi Laravel dan aman saat aplikasi diskalakan.
- **Breakdown Query & Skema/Transaksi:** Dengan `SESSION_DRIVER=database`, Laravel membaca dan menulis sesi terenkripsi ke tabel `sessions` (dari migrasi awal) serta menghubungkan seluruh operasi Eloquent ke instance MySQL produksi `pasanku_prod`.

Jalankan urutan perintah deployment standar di server produksi berikut (sesuai `docs/TECH_STACK.md` bagian 6):

```bash
# 1. Tarik kode terbaru dari branch main di GitHub
git pull origin main

# 2. Instal dependensi PHP khusus produksi
composer install --no-dev --optimize-autoloader

# 3. Instal dependensi frontend dan kompilasi bundle React + Tailwind CSS v4
npm ci && npm run build

# 4. Jalankan migrasi skema database secara non-interaktif
php artisan migrate --force

# 5. Jalankan seeder awal (hanya dijalankan sekali saat inisialisasi awal)
php artisan db:seed

# 6. Tautkan folder storage publik
php artisan storage:link

# 7. Optimalkan cache konfigurasi, route, dan view Laravel
php artisan optimize
```

**Penjelasan Kode — Urutan Perintah Deployment Produksi 7 Langkah (Bagian C)**
- **Fungsi & Tujuan:** Menstandardisasi proses rilis dari repositori GitHub ke server produksi (**VPS Nginx + PHP-FPM**, **Shared Hosting**, atau **Laravel Cloud**) agar deterministik, aman, dan berkinerja optimal.
- **Penjelasan Kode:**
  - `git pull origin main`: Mengambil commit rilis terbaru dari cabang `main`.
  - `composer install --no-dev --optimize-autoloader`: Menginstal dependensi PHP produksi saja (tanpa Pest/Faker/dev tools) serta membangun *classmap autoloader* yang dioptimalkan.
  - `npm ci && npm run build`: Menginstal dependensi Node secara bersih dan deterministik mengikuti `package-lock.json`, lalu membangun aset statis produksi (`public/build/manifest.json` dan berkas JS/CSS ter-hash) sehingga server produksi tidak menjalankan `npm run dev`.
  - `php artisan migrate --force`: Menjalankan seluruh migrasi skema secara non-interaktif di mode produksi; flag `--force` wajib di `APP_ENV=production` agar proses deployment tidak terhenti menunggu konfirmasi manual.
  - `php artisan db:seed`: Dijalankan **hanya satu kali** saat instalasi pertama untuk membuat akun awal `admin` dan `validator`, kurikulum awal, serta 5 lencana master (segera ganti password bawaan setelah aktif).
  - `php artisan storage:link`: Membuat *symbolic link* dari `public/storage` ke `storage/app/public` agar berkas publik dapat diakses web server.
  - `php artisan optimize`: Meng-cache konfigurasi, rute, dan view Laravel agar setiap kunjungan Inertia memiliki latensi minimal.
- **Breakdown Query & Skema/Transaksi:**
  - **`php artisan migrate --force` berjalan bersih tanpa migrasi *legacy*:** Sejak Modul 02 (`02-inc1b-kurikulum-soal-dan-seeder-awal.md`), kolom ENUM `question_type` pada `lesson_questions` dan `quiz_questions` langsung didefinisikan memakai 4 nilai final (`multiple_choice`, `word_order`, `matching`, `fill_blank`), sehingga tidak ada migrasi konversi ENUM *legacy* yang perlu dijalankan ulang saat deployment produksi.
  - Seluruh migrasi berjalan berurutan dan dicatat pada tabel `migrations`, sedangkan `php artisan db:seed` mengeksekusi penyisipan awal akun, kurikulum Bagian 1, dan lencana master secara idempoten.

Setelah perintah di atas selesai, pastikan hak akses direktori `storage/` dan `bootstrap/cache/` dapat ditulis oleh pengguna web server (misalnya `www-data` pada Nginx + PHP-FPM) serta aktifkan sertifikat SSL (HTTPS).

### Checkpoint Verifikasi

Pastikan seluruh butir verifikasi akhir berikut terpenuhi sebelum proyek dinyatakan selesai dan siap dirilis:

- [ ] Seluruh Unit Test dan Feature Test pada `php artisan test` lulus 100% tanpa ada yang gagal atau dilewati.
- [ ] Perintah `npm run build` selesai membangun bundle `public/build/` tanpa galat.
- [ ] Uji coba manual 3 peran di browser (`admin`, `validator`, dan akun `learner` baru) berjalan lancar tanpa pesan galat konsol browser maupun error HTTP 500.
- [ ] Inspeksi jaringan atau HTML halaman Pelajar memastikan kunci jawaban (`answer_key`) tidak pernah dikirim ke browser Pelajar.
- [ ] Evaluasi di `/preview` dipastikan tidak menulis data baru ke tabel progres, percobaan, remedial, atau transaksi XP.
- [ ] Berkas `.env` tidak tercatat di `git status` dan tetap aman tercantum di `.gitignore`.

---

[Sebelumnya: Modul 09](./09-inc3c-panel-validator-dan-mode-pratinjau.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | Modul Penutup (Akhir Tutorial)
