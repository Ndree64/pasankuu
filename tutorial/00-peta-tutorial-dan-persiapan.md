[Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 01](./01-inisialisasi-dan-design-system.md)

# Modul 00: Peta Tutorial dan Persiapan Lingkungan PASANKU

Selamat datang di panduan pembangunan aplikasi web **PASANKU** dari nol hingga siap diuji. Tutorial ini dirancang agar Anda dapat membangun ulang seluruh sistem **PASANKU** secara bertahap dari proyek Laravel baru tanpa menemui *error* ketergantungan (*zero forward-reference error*).

---

## 1. Gambaran Umum PASANKU dan Arsitektur Modern Monolith

**PASANKU** adalah aplikasi web pembelajaran **Bahasa Pasan** (Ratahan, Minahasa Tenggara) berbasis *microlearning*, evaluasi bagian, rekomendasi remedial adaptif berbasis aturan, gamifikasi (XP, Level, Lencana, Papan Skor Top 5), kamus Bahasa Pasan *real-time*, serta alur validasi konten berjenjang.

Aplikasi ini melayani tiga peran utama beserta satu mode simulasi khusus:

- **Pelajar (`learner`):** Menelusuri jalur belajar zig-zag per bagian, mempelajari materi singkat, mengerjakan empat jenis soal terstruktur, mengikuti Kuis Bagian (15 sampai 20 soal), menyelesaikan remedial adaptif bila diperlukan, mencari kata di Kamus, serta memantau Level, Lencana, dan Papan Skor di halaman Profil.
- **Validator (`validator`):** Meninjau antrean konten yang diajukan (`pending_review`), memeriksa kelengkapan materi dan kunci jawaban, lalu menyetujui (`approved`) atau mengembalikan untuk revisi (`changes_requested`) dengan catatan wajib.
- **Admin (`admin`):** Mengelola unit, pelajaran, urutan aktivitas, soal dan kunci jawaban, kuis bagian, entri kamus mandiri, akun validator, serta menerbitkan konten yang sudah berstatus `approved`.
- **Mode Pratinjau (`/preview`):** Khusus untuk `admin` dan `validator` guna menguji alur pelajaran dan kuis secara *stateless* tanpa menyimpan data ke tabel progres, percobaan, remedial, atau XP.

### Alur Arsitektur Modern Monolith

PASANKU menggunakan pola **Modern Monolith** dengan **Laravel 13 + Inertia.js + React 19 (JSX) + Tailwind CSS v4 + MySQL**. Seluruh perpindahan halaman terasa seperti SPA, namun tetap memanfaatkan autentikasi sesi Laravel, CSRF, RBAC server, dan transaksi database tanpa harus memelihara REST API terpisah.

```mermaid
flowchart TB
    B["Browser (React 19 + Tailwind CSS v4)"]
    I["Inertia.js Client Adapter + Ziggy route()"]
    M["Middleware Laravel (HandleInertiaRequests, EnsureUserHasRole)"]
    C["Thin Controllers & FormRequests (Validasi + Policy)"]
    S["Service Layer di app/Services/ dalam DB::transaction()"]
    E["Eloquent Models (UUID) & Backed String Enums"]
    DB[("MySQL 8.0+ (Lokal/Laragon) atau SQLite :memory: (Pest Tests)")]

    B <-->|"Props JSON & Form Visits"| I
    I <-->|"HTTP + CSRF + Session Cookie via routes/web.php"| M
    M --> C
    C --> S
    S --> E
    E --> DB
```

Setiap permintaan dari browser mengikuti alur kerja yang ketat:

1. **Browser (React + Inertia):** Komponen React menerima `props` JSON dari Inertia dan mengirim aksi menggunakan `router`, `useForm`, atau `Link` dengan URL dari helper `route()`.
2. **Middleware:** `HandleInertiaRequests` menyuntikkan *shared props* global (`auth`, `flash`), sedangkan `EnsureUserHasRole` (`role`) memastikan pengguna terautentikasi, berstatus `is_active`, dan memiliki peran yang sah.
3. **Thin Controller & FormRequest:** Controller tidak menulis logika bisnis yang rumit. Ia memvalidasi input melalui `FormRequest`, memeriksa `Policy`, memanggil `Service`, lalu mengembalikan `Inertia::render(...)` atau `redirect()->back()`.
4. **Service Layer dalam `DB::transaction()`:** Operasi kritis seperti penilaian jawaban, pemberian XP, pembukaan unit, dan penentuan remedial dieksekusi di `app/Services/` secara atomik agar data tidak pernah setengah tersimpan.
5. **Eloquent Models (UUID) & MySQL:** Seluruh 26 tabel domain menggunakan kunci utama UUID (`HasUuids`) dan relasi eksplisit ke MySQL 8.0+ (serta SQLite `:memory:` saat menjalankan test suite Pest).

---

## 2. Dua Belas Aturan Domain Wajib

Aturan berikut merupakan hukum inti domain PASANKU (merujuk `AGENTS.md` bagian 5). Pelanggaran terhadap salah satu aturan di bawah ini dianggap sebagai bug serius:

1. **Kunci jawaban tidak pernah ke browser Pelajar:** Data `lesson_question_answer_keys` dan `quiz_question_answer_keys` dilarang masuk ke *props* Inertia sisi Pelajar (`data-page`), HTML, maupun payload jaringan. Controller Pelajar dilarang melakukan *eager-load* relasi `answerKey` dan wajib menggunakan proyeksi kolom eksplisit; kunci jawaban hanya di-query di server oleh `ScoringService` saat evaluasi.
2. **Logika bisnis berada di `app/Services/`:** Controller tetap tipis (*thin controllers*): validasi input lewat `FormRequest`, periksa `Policy`, panggil service, lalu kembalikan respons Inertia atau redirect.
3. **Penilaian, kelulusan, XP, pembukaan unit, dan remedial dihitung di server:** Seluruh proses ini wajib dibungkus `DB::transaction()` agar tidak pernah terjadi status lulus tanpa XP, atau XP tercatat tanpa status lulus.
4. **Ambang lulus 75 dan empat jenis soal terstruktur:** Ambang kelulusan untuk lesson maupun quiz adalah `75`. Lesson hanya lulus bila semua materi selesai, semua soal terjawab, dan nilai akhir minimal `75`. Empat jenis soal yang didukung adalah `multiple_choice` (terjemahan Bahasa Pasan ↔ Bahasa Indonesia), `word_order` (susun kata), `matching` (dengan penilaian parsial), dan `fill_blank`.
5. **XP tidak pernah ganda:** Dijaga melalui unique constraint pada `xp_transactions` (`user_id`, `activity_type`, `reference_id`). Nilai perolehan XP: lesson reguler `+10 XP`, remedial `+5 XP`, dan kuis bagian `+25 XP`.
6. **Alur status konten berjenjang:** Siklus status berjalan dari `draft` -> `pending_review` -> `approved` atau `changes_requested` -> `published`. Status `pending_review` mengunci konten dari penyuntingan. Validator tidak boleh menerbitkan konten, dan Admin hanya dapat menerbitkan konten berstatus `approved`. Mengedit konten `published` otomatis menaikkan `content_version` dan mengembalikan status ke `draft`.
7. **RBAC ditegakkan di server:** Akses dikawal middleware `EnsureUserHasRole` (termasuk cek `profiles.is_active`) dan `Policy`. Akses lintas peran menghasilkan HTTP `403`. Menyembunyikan tombol di antarmuka React bukan pengganti otorisasi server.
8. **Registrasi publik selalu menghasilkan peran `learner`:** Input peran apa pun dari formulir pendaftaran diabaikan oleh server, dan akun baru langsung membuka Bagian 1 di `unit_unlocks`. Akun Admin awal hanya dibuat melalui seeder.
9. **Mode Pratinjau `/preview` bersifat *stateless*:** Evaluasi pelajaran maupun kuis di `/preview` berjalan murni di memori dan dilarang melakukan `INSERT` atau `UPDATE` ke `lesson_attempts`, `quiz_attempts`, `learner_lesson_progress`, `remedial_assignments`, maupun `xp_transactions`.
10. **Aturan Kuis Bagian dan Remedial:** Kuis unit berisi 15 sampai 20 soal, dan setiap soal wajib memetakan tepat satu `primary_lesson_id`. Jika gagal kuis, sistem membuat maksimal 3 tugas remedial yang diurutkan berdasarkan `error_count DESC` lalu `order_number ASC`. Pengulangan kuis diblokir selama remedial terbaru belum selesai, dan unit yang sudah terbuka tidak pernah terkunci kembali.
11. **Konten belum terbit tidak tampil ke Pelajar:** Hanya pelajaran dan kuis berstatus `published` (serta kosakata kamus berstatus `approved`) yang boleh muncul di halaman Pelajar.
12. **Berkas `.env` tidak boleh masuk ke Git:** Seluruh kredensial lokal maupun produksi harus tetap terisolasi di luar riwayat repositori Git.

---

## 3. Prasyarat Lingkungan Lokal dan Verifikasi PowerShell

Untuk membangun dan menjalankan proyek ini di Windows (disarankan menggunakan **Laragon**), siapkan komponen berikut:

| Komponen | Spesifikasi Minimum | Keterangan |
| --- | --- | --- |
| **PHP** | 8.3+ | Wajib mengaktifkan ekstensi `pdo_mysql`, `pdo_sqlite`, `gd`, `mbstring`, dan `openssl`. |
| **Composer** | 2.x | Manajer paket PHP untuk Laravel, Inertia, Ziggy, dan Pest. |
| **Node.js & NPM** | Node.js 20 LTS+ | Runtime untuk Tailwind CSS v4, Vite, React 19, dan paket frontend. |
| **MySQL** | 8.0+ | Database utama aplikasi lokal (bawaan Laragon). |
| **SQLite** | Ekstensi `pdo_sqlite` | Digunakan otomatis di memori (`:memory:`) saat menjalankan `php artisan test`. |

### Langkah Verifikasi Prasyarat di PowerShell

Buka terminal PowerShell (atau Terminal di dalam Laragon) dan jalankan perintah berikut satu per satu untuk memastikan seluruh alat sudah terpasang dan siap dipakai:

```powershell
# 1. Periksa versi PHP (harus 8.3 atau lebih baru)
php -v

# 2. Periksa ekstensi PHP wajib (pdo_mysql, pdo_sqlite, gd, mbstring, openssl)
php -m | Select-String -Pattern "pdo_mysql|pdo_sqlite|gd|mbstring|openssl"

# 3. Periksa versi Composer (harus 2.x)
composer --version

# 4. Periksa versi Node.js dan NPM (disarankan Node 20 LTS+)
node -v
npm -v

# 5. Periksa layanan MySQL (pastikan MySQL di Laragon sudah dijalankan)
mysql --version
```

Jika seluruh perintah di atas menampilkan versi yang sesuai dan kelima ekstensi PHP muncul pada hasil pencarian `php -m`, lingkungan lokal Anda siap masuk ke Modul 01.

---

## 4. Peta Lengkap 10 Modul Pembangunan

Seluruh proses pembangunan PASANKU dipecah menjadi 10 modul berurutan: dimulai dari fondasi bersama dan blok bangunan inti (Modul 01–04), diikuti **pengalaman utama Pelajar secara inkremental** (Modul 05–07) agar gambaran besar aplikasi langsung terlihat dan berjalan utuh di akhir setiap modul, lalu pembangunan Panel Admin, Panel Validator, dan Mode Pratinjau (Modul 08–09), dan ditutup konsolidasi rute serta deployment produksi (Modul 10):

### Konvensi Penulisan Hibrida (Mulai Modul 03)

Agar alur belajar tetap bebas *forward-reference error* sekaligus mudah diikuti saat sebuah berkas berkembang di beberapa modul:

- **`[BARU]` (Berkas Utuh):** Berkas yang pertama kali dibuat pada modul tersebut ditampilkan secara utuh dari baris awal hingga akhir.
- **`[UBAH]` (Potongan Perubahan Berjangkar):** Berkas yang sudah dibuat di modul sebelumnya tidak ditulis ulang seluruhnya; hanya bagian yang berubah yang ditampilkan bersama konteks baris jangkar (*anchored snippet*) dan penanda `// + TAMBAHKAN` atau `// ~ UBAH`.
- **Penjelasan Inline:** Mulai Modul 03, tidak ada bagian bedah kode terpisah di akhir Task—setiap blok kode sumber langsung diikuti blok **`Penjelasan Kode — <nama berkas atau bagian>`** tepat di bawahnya.

| Modul | Berkas Tutorial | Fokus Pembangunan |
| --- | --- | --- |
| **Modul 01** | [Inisialisasi Proyek dan Design System](./01-inisialisasi-dan-design-system.md) | Instalasi paket Laravel, Inertia, React, Tailwind v4, Pest, aset maskot, 8 komponen UI dasar, dan 3 layout responsif. |
| **Modul 02** | [Database, Enum, Model, dan Seeder](./02-database-enum-model-dan-seeder.md) | Delapan PHP Backed String Enums, migrasi 26 tabel UUID, 26 model Eloquent beserta relasinya, factory, seeder awal termasuk `SectionOneContentSeeder` (30 soal Pelajaran 1.1–1.5 + 20 soal Kuis Bagian 1), dan smoke test. |
| **Modul 03** | [Autentikasi, Middleware, dan RBAC](./03-autentikasi-middleware-dan-rbac.md) | `HandleInertiaRequests` v1 (`auth` & `flash` dasar saja), `EnsureUserHasRole`, `bootstrap/app.php`, halaman `Welcome`, `Register`, `Login`, `Logout`, `routes/web.php` v1 (4 placeholder sementara), dan `AuthAndRbacTest`. *(Policy otorisasi dipindah ke Modul 08–09.)* |
| **Modul 04** | [Engine Soal dan Layanan Inti](./04-engine-soal-dan-layanan-inti.md) | `ScoringService` beserta unit test (4 tipe soal + skor parsial *matching*), `AccessControlService` v1 (akses unit & lesson), dan 4 komponen soal React Pelajar (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`). *(Tanpa `RecommendationService`, `GamificationService`, dan `QuestionEditor`.)* |
| **Modul 05** | [Alur Belajar Pelajaran Learner](./05-alur-belajar-pelajaran-learner.md) | `LearningService` v1 (mode belajar reguler), `LearningPath` v1, `LessonPlayer` v1 tanpa membocorkan kunci jawaban, penambahan *flash* pelajaran pada `HandleInertiaRequests`, pembaruan `routes/web.php`, dan `LessonLearningAndSecurityTest` v1. |
| **Modul 06** | [Kuis Bagian dan Remedial Adaptif](./06-kuis-bagian-dan-remedial-adaptif.md) | `RecommendationService` + unit test, perluasan `AccessControlService` untuk kuis & remedial, `QuizService` v1, integrasi mode remedial ke `LearningService`/`LessonController`/`LearningPath`, `QuizController` & `QuizPlayer`, penambahan `quiz_result` di `HandleInertiaRequests`, dan `QuizAndRemedialTest` v1. |
| **Modul 07** | [Profil, Gamifikasi, dan Kamus Pelajar](./07-profil-gamifikasi-dan-kamus-learner.md) | `GamificationService` + unit test (XP, Level, Lencana, Papan Skor Top 5), integrasi XP/Level/Lencana ke `HandleInertiaRequests`, `LearningService`, `QuizService`, dan `LearningPath`, `ProfileController` & `Profile`, `DictionaryController` & `Dictionary` (pencarian kamus Pelajar *real-time*), pembaruan tes terdahulu + `GamificationAndLearnerPagesTest`. |
| **Modul 08** | [Panel Admin, Kurikulum, Kamus, dan Validator](./08-panel-admin-kurikulum-dan-validator.md) | `LessonPolicy`, `QuizPolicy`, `ValidatorPolicy`, `ContentValidationService`, `SaveQuestionRequest`, `QuestionEditor`, seluruh Controller & halaman Admin (Dashboard, Kurikulum akordeon, `LessonBuilder`, Kuis 15–20 soal, akun Validator), `DictionaryService` v1 operasi Admin, `SaveVocabularyRequest`, pembaruan `routes/web.php`, dan `AdminContentManagementTest`. |
| **Modul 09** | [Panel Validator, Kamus Referensi, dan Mode Pratinjau](./09-panel-validator-dan-mode-pratinjau.md) | `ReviewPolicy`, seluruh Controller & halaman Validator (`ReviewQueue`, `ReviewDetail`, `ReviewHistory`, `/validator/kamus`), perluasan `DictionaryService` (`approve`/`requestChanges`), penambahan `preview_result` di `HandleInertiaRequests`, `PreviewController` & 3 halaman Preview *stateless* (`/preview`), pembaruan `routes/web.php`, `ContentValidationAndPreviewTest`, dan `DictionaryManagementTest`. |
| **Modul 10** | [Konsolidasi Pengujian dan Deployment Produksi](./10-konsolidasi-pengujian-dan-deployment.md) | Konsolidasi penuh `routes/web.php`, verifikasi seluruh test suite `php artisan test`, uji coba *end-to-end* 3 peran, serta panduan deployment produksi. |

### Mengapa Urutan Ini Bebas Error Ketergantungan (*Zero Forward-Reference Error*)

Urutan Modul 01 sampai Modul 10 disusun dengan prinsip *just-in-time dependency*: setiap kelas, Policy, maupun komponen hanya dibuat ketika modul konsumennya sudah siap digunakan dan diuji:

1. **Lapisan Tampilan dan Konfigurasi Lebih Dulu (Modul 01):** `app.css`, komponen UI (`TactileButton`, `StatusBadge`, `ProgressBar`), dan ketiga Layout (`GuestLayout`, `AppLayout`, `FocusLayout`) dibangun lebih awal agar setiap halaman di Modul 03 ke atas dapat langsung mengimpornya tanpa file yang belum ada.
2. **Skema Data & Konten Evaluasi Bagian 1 Sejak Awal (Modul 02):** Enum, 26 Model UUID, dan seeder (`InitialAdminSeeder`, `InitialCurriculumSeeder`, `BadgeSeeder`, serta `SectionOneContentSeeder`) disiapkan di awal. Dengan `SectionOneContentSeeder`, Pelajaran 1.1–1.5 (30 soal) dan Kuis Bagian 1 (20 soal) langsung tersedia dalam status `published` sehingga fitur Pelajar di Modul 05–07 bisa langsung dicoba di browser.
3. **Pintu Masuk Minimalis Sebelum Fitur Peran (Modul 03):** `HandleInertiaRequests` v1 (hanya `auth` & `flash` dasar) dan `EnsureUserHasRole` dipasang lebih dulu bersama rute placeholder sementara agar rute Learner, Admin, Validator, dan Preview langsung terlindungi sejak awal. Policy otorisasi sengaja tidak dibuat di sini, melainkan tepat pada Modul 08–09 saat controller Admin dan Validator ditulis.
4. **Engine Penilaian dan Kontrol Akses Pelajaran Sebelum Konsumennya (Modul 04):** `ScoringService`, `AccessControlService` v1 (akses unit dan pelajaran), serta 4 komponen soal React Pelajar dibangun dan diuji di Unit Test lebih dulu agar alur belajar di Modul 05 dapat langsung memakainya. Layanan untuk fitur berikutnya (`RecommendationService`, `GamificationService`, dan `QuestionEditor` Admin) baru dihadirkan tepat di modul masing-masing.
5. **Klaster Pelajar Secara Inkremental (Modul 05 sampai 07):** Pembaca membangun pengalaman Pelajar tahap demi tahap namun selalu utuh pada akhir tiap modul: mulai dari alur pelajaran reguler (`LearningService` v1 & `LessonPlayer` di Modul 05), berlanjut ke Kuis Bagian & Remedial adaptif (`RecommendationService` & `QuizService` di Modul 06), lalu melengkapi Profil, Gamifikasi XP/Level/Lencana (`GamificationService`), dan Kamus Pelajar (Modul 07).
6. **Panel Admin, Panel Validator, Mode Pratinjau, dan Finalisasi (Modul 08 sampai 10):** Setelah memahami bagaimana konten dikonsumsi Pelajar, pembaca membangun Panel Admin lengkap beserta `LessonPolicy`, `QuizPolicy`, `ValidatorPolicy`, `ContentValidationService`, dan `QuestionEditor` (Modul 08), diikuti Panel Validator (`ReviewPolicy`), Kamus Referensi, serta Mode Pratinjau *stateless* (Modul 09), lalu mengonsolidasikan `routes/web.php` dan memverifikasi seluruh test suite hingga siap produksi (Modul 10).
---

## 5. Kamus Konsep Inti

Berikut enam istilah teknis yang paling sering muncul di seluruh tutorial ini:

1. **Inertia Shared Props:** Data global yang dikirim otomatis oleh `App\Http\Middleware\HandleInertiaRequests` ke setiap komponen halaman React (misalnya `auth.user`, `total_xp`, dan pesan `flash.success` / `flash.error`) sehingga dapat dibaca lewat hook `usePage().props` tanpa harus dikirim berulang di setiap Controller.
2. **Ziggy (`tightenco/ziggy`):** Paket yang mengekspor daftar *named routes* Laravel ke browser melalui direktif `@routes` di `app.blade.php`. Dengan Ziggy, kode React dapat memanggil `route('learner.lessons.show', lesson.id)` tanpa menulis URL secara manual.
3. **Backed String Enum:** Fitur PHP 8.1+ (`enum ContentStatus: string`) yang mengikat setiap kasus Enum ke nilai string spesifik di database. Penggunaan Enum mencegah salah ketik string mentah dan memudahkan validasi serta *casting* di Eloquent Model.
4. **UUID Primary Key (`HasUuids`):** Setiap tabel domain menggunakan string UUID 36 karakter sebagai `id` alih-alih angka auto-increment. Keuntungannya adalah ID tidak mudah ditebak dari URL browser dan lebih aman saat menyinkronkan data.
5. **Service Layer:** Kelas bisnis murni di folder `app/Services/` (seperti `ScoringService` dan `LearningService`) yang memisahkan aturan domain dan `DB::transaction()` dari Controller HTTP. Ini membuat logika bisnis mudah diuji lewat Unit Test tanpa perlu simulasi request HTTP.
6. **Stateless Preview:** Mekanisme di `PreviewController` (`/preview`) yang meminjam `ScoringService` dan `RecommendationService` untuk menghitung hasil latihan atau kuis hanya di memori PHP, lalu langsung mengirim umpan balik ke React tanpa menyimpan baris apa pun ke database.

---

[Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 01](./01-inisialisasi-dan-design-system.md)

