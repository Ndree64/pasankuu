[Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 01](./01-inc1a-setup-auth-dan-rbac.md)

# Modul 00: Peta Tutorial dan Persiapan Lingkungan PASANKU

Selamat datang di panduan pembangunan aplikasi web **PASANKU** dari nol hingga siap diuji dan di-deploy. Tutorial ini disusun dengan pendekatan **3 Increment × True Vertical Slice** agar di setiap modul Anda membangun fitur yang utuh dari lapisan database, backend Laravel, hingga antarmuka React + Inertia dan pengujian Pest yang dapat langsung dijalankan di browser tanpa *error* ketergantungan (*zero forward-reference error*).

---

## 1. Gambaran Umum PASANKU dan Arsitektur Modern Monolith

**PASANKU** adalah aplikasi web pembelajaran **Bahasa Pasan** (Ratahan, Minahasa Tenggara) berbasis *microlearning*, evaluasi bagian, rekomendasi remedial adaptif berbasis aturan, gamifikasi (XP, Level, Lencana, Papan Skor Top 5), kamus Bahasa Pasan *real-time*, serta alur validasi konten berjenjang.

Aplikasi ini melayani tiga peran utama beserta satu mode simulasi khusus:

- **Pelajar (`learner`):** Menelusuri jalur belajar zig-zag per bagian, mempelajari materi singkat, mengerjakan empat jenis soal terstruktur, mengikuti Kuis Bagian (15 sampai 20 soal), menyelesaikan remedial adaptif bila diperlukan, mencari kata di Kamus, serta memantau Level, Lencana, dan Papan Skor di halaman Profil.
- **Validator (`validator`):** Meninjau antrean konten yang diajukan (`pending_review`), memeriksa kelengkapan materi dan kunci jawaban, lalu menyetujui (`approved`) atau mengembalikan untuk revisi (`changes_requested`) dengan catatan wajib.
- **Admin (`admin`):** Mengelola unit, pelajaran, urutan aktivitas, soal dan kunci jawaban, kuis bagian, entri kamus mandiri, akun validator, serta menerbitkan konten yang sudah berstatus `approved`.
- **Mode Pratinjau (`/preview`):** Khusus untuk `admin` dan `validator` guna menguji alur pelajaran dan kuis secara *stateless* tanpa menyimpan data ke tabel progres, percobaan, remedial, atau XP.

### Pipa Koneksi Antar-Berkas (Modern Monolith)

PASANKU menggunakan pola **Modern Monolith** dengan **Laravel 13 + Inertia.js + React 19 (JSX) + Tailwind CSS v4 + MySQL**. Seluruh perpindahan halaman terasa seperti SPA, namun tetap memanfaatkan autentikasi sesi Laravel, CSRF, RBAC server, dan transaksi database tanpa harus memelihara REST API terpisah.

```mermaid
flowchart LR
    P["React Page<br/>(resources/js/Pages/*.jsx)"] -->|"Inertia Form / Link + Ziggy route()"| R["routes/web.php"]
    R -->|"HTTP + Session + CSRF"| M["Middleware<br/>(HandleInertiaRequests, EnsureUserHasRole)"]
    M -->|"Otorisasi & Shared Props"| C["Controller + FormRequest + Policy<br/>(app/Http/, app/Policies/)"]
    C -->|"Validasi Input & Delegasi"| S["Service + DB::transaction()<br/>(app/Services/)"]
    S -->|"Query Atomik & Type Safety"| E["Model & Enum<br/>(app/Models/, app/Enums/)"]
    E -->|"Eloquent UUID"| DB[("MySQL 8.0+ / SQLite :memory:")]
```

Setiap permintaan dari browser mengikuti alur kerja yang ketat:

1. **React Page (`resources/js/Pages/*.jsx`):** Komponen React menerima `props` JSON dari Inertia dan mengirim aksi menggunakan `router`, `useForm`, atau `Link` dengan URL dari helper `route()`.
2. **`routes/web.php` & Middleware:** Rute web memetakan URL ke controller melalui gerbang `HandleInertiaRequests` (*shared props* global seperti `auth` dan `flash`) serta `EnsureUserHasRole` (`role`) yang memverifikasi peran dan status `is_active`.
3. **Controller + FormRequest + Policy:** Controller tetap tipis (*thin controllers*). Input divalidasi oleh `FormRequest`, hak akses entitas diperiksa oleh `Policy`, lalu eksekusi didelegasikan ke `Service`.
4. **Service + `DB::transaction()`:** Operasi kritis seperti penilaian jawaban, pemberian XP, pembukaan unit, dan penentuan remedial dieksekusi di `app/Services/` secara atomik agar data tidak pernah setengah tersimpan.
5. **Model & Enum -> MySQL:** Seluruh tabel domain menggunakan kunci utama UUID (`HasUuids`) dan *Backed String Enums* yang dipetakan ke MySQL 8.0+ (serta SQLite `:memory:` saat menjalankan test suite Pest).

### Peta Koneksi 3 Increment × True Vertical Slice

Pembangunan PASANKU dibagi menjadi tiga increment fungsional yang bertumbuh secara berurutan, ditambah tahap finalisasi:

```mermaid
flowchart TD
    I1["Increment 1 (Modul 01–05): Fondasi, Pembelajaran Learner & Gamifikasi<br/>• Auth & RBAC + 4 Bentuk Soal (Pilihan Ganda, Susun Kata, Mencocokkan, Melengkapi)<br/>• Seeder Awal Pelajaran 1.1 -> diperluas 5 Pelajaran + Kuis Bagian 1<br/>• Lulus Kuis >= 75 langsung membuka unit berikutnya + XP, Level, Lencana, Kamus"]
    I2["Increment 2 (Modul 06): Rekomendasi Adaptif Rule-Based & Remedial<br/>• Pemetaan primary_lesson_id pada Kuis Bagian<br/>• RecommendationService (maks. 3 lesson: error_count DESC, order_number ASC)<br/>• Penguncian kuis ulang hingga remedial selesai + hadiah +5 XP"]
    I3["Increment 3 (Modul 07–09): Panel Admin, Panel Validator & Mode Pratinjau<br/>• Admin Kurikulum, LessonBuilder, Kuis 15–20 Soal, Kamus, Akun Validator<br/>• Validator Antrean Review, Kamus Referensi, Alur draft -> pending_review -> approved -> published<br/>• Mode Pratinjau /preview stateless tanpa mutasi DB"]
    F["Final (Modul 10): Konsolidasi Rute, Pengujian End-to-End & Deployment<br/>• Audit routes/web.php lengkap & seluruh test suite Pest<br/>• Uji coba E2E 3 peran + panduan deployment produksi"]

    I1 --> I2 --> I3 --> F
```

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

## 4. Peta Lengkap 10 Modul Pembangunan (3 Increment × True Vertical Slice)

### Konvensi Penulisan Modul

Agar setiap modul langsung dapat dieksekusi tanpa *forward-reference error* dan mudah diikuti saat sebuah berkas berevolusi lintas increment:

- **`[BARU]` (Berkas Utuh):** Berkas yang baru dibuat pertama kali pada modul tersebut ditulis lengkap dari baris pertama hingga baris terakhir.
- **`[UBAH]` (Potongan Perubahan Berjangkar):** Berkas yang sudah dibuat di modul sebelumnya tidak ditulis ulang seluruhnya; hanya bagian yang berubah yang ditampilkan bersama konteks baris jangkar (*anchored snippet*) dan penanda `// + TAMBAHKAN` atau `// ~ UBAH`.
- **Penjelasan Inline Wajib:** Tidak ada bagian bedah kode terpisah di akhir Task. Setiap blok kode (` ``` `) langsung diikuti di bawahnya oleh blok:
  - **`Penjelasan Kode — <nama berkas atau bagian>`** (berisi *Fungsi & Tujuan*, *Penjelasan Kode*, dan *Breakdown Query & Skema/Transaksi* bila menyentuh migrasi/skema, query, transaksi, validasi DB, atau keamanan payload).

| Increment & Modul | Berkas Tutorial | Rekomendasi Branch Git | Fokus Vertical Slice |
| --- | --- | --- | --- |
| **Inc 1A — Modul 01** | [Setup, Auth, dan RBAC](./01-inc1a-setup-auth-dan-rbac.md) | `inc-1a-auth-rbac` | Inisialisasi Laravel + Inertia + React 19 + Tailwind v4 + Pest, UI autentikasi minimal (`TactileButton`, `WovenDivider`, `GuestLayout`), `UserRole`, migrasi & model `User`/`Profile` v1, `InitialAdminSeeder`, `HandleInertiaRequests` v1, `EnsureUserHasRole`, halaman `Welcome`/`Register`/`Login`, rute v1 + 4 placeholder, serta `AuthAndRbacTest` v1. |
| **Inc 1B — Modul 02** | [Kurikulum, Soal, dan Seeder Awal](./02-inc1b-kurikulum-soal-dan-seeder-awal.md) | `inc-1b-kurikulum-soal` | Enum & migrasi/model kurikulum, materi, kosakata, soal 4 tipe + kunci jawaban terpisah (`LessonQuestion`, `LessonQuestionAnswerKey`), `InitialCurriculumSeeder` v1 & seeder awal Pelajaran 1.1 (`SectionOneContentSeeder` v1), pembaruan `RegisterController` untuk `UnitUnlock`, `ScoringService` + test, `AccessControlService` v1, dan 4 komponen soal React Pelajar (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`). |
| **Inc 1C — Modul 03** | [Jalur Belajar dan Pelajaran Learner](./03-inc1c-jalur-belajar-dan-pelajaran-learner.md) | `inc-1c-lesson-learner` | `AppLayout` v1, `FocusLayout`, `ProgressBar`, `StatusBadge`, `EmptyState`, `LearningService` v1 (mode reguler), halaman `LearningPath` v1 & `LessonPlayer` tanpa membocorkan kunci jawaban, pembaruan `HandleInertiaRequests` & `routes/web.php`, serta `LessonLearningAndSecurityTest` v1. |
| **Inc 1D — Modul 04** | [Kuis Unit dan Buka Bagian Berikutnya](./04-inc1d-kuis-unit-dan-buka-bagian-berikutnya.md) | `inc-1d-unit-quiz` | Perluasan seeder ke 5 Pelajaran (30 soal) + 20 soal Kuis Bagian 1 (`SectionOneContentSeeder` v2), tabel & model `unit_quizzes`/`quiz_questions`/`quiz_attempts`/`quiz_responses`, perluasan `AccessControlService` untuk kuis, `QuizService` v1 (lulus ≥ 75 langsung membuka unit berikutnya), halaman `QuizPlayer`, `SectionOneContentSeederTest` v1, dan `QuizAndRemedialTest` v1. |
| **Inc 1E — Modul 05** | [Gamifikasi, Profil, dan Kamus Digital](./05-inc1e-gamifikasi-profil-dan-kamus-digital.md) | `inc-1e-gamifikasi-kamus` | Enum/tabel/model XP & lencana (`XpTransaction`, `Badge`, `UserBadge`), `BadgeSeeder`, `GamificationService` + unit test (XP unik +10/+25, Level, 5 Lencana), sinkronisasi `total_xp` ke `HandleInertiaRequests` & `AppLayout`, halaman `Profile` (Lencana, Riwayat, Papan Skor Top 5), halaman `Dictionary` real-time, `FoundationSmokeTest`, pembaruan tes terdahulu, dan `GamificationAndLearnerPagesTest`. |
| **Inc 2 — Modul 06** | [Rekomendasi Adaptif dan Remedial](./06-inc2-rekomendasi-adaptif-dan-remedial.md) | `inc-2-remedial-adaptif` | Enum/tabel/model `RemedialAssignment` (migrasi append-only `lesson_activity_progress` & `lesson_attempts`), `RecommendationService` + unit test (maks. 3 lesson `error_count DESC, order_number ASC`), integrasi mode remedial ke `LearningService` (+5 XP), `AccessControlService` & `QuizService` (blokir kuis ulang sebelum remedial selesai), kartu remedial di `LearningPath`, dan `QuizAndRemedialTest` final. |
| **Inc 3A — Modul 07** | [Panel Admin: Kurikulum dan Lesson Builder](./07-inc3a-panel-admin-kurikulum-dan-lesson-builder.md) | `inc-3a-admin-kurikulum` | Enum/tabel/model `ContentReview`, `LessonPolicy`, `QuizPolicy`, `ValidatorPolicy`, `ContentValidationService` v1 (operasi Admin), komponen `QuestionEditor`, `QuestionSummary`, `PageSkeleton`, `ErrorState`, `AppLayout` sidebar Admin, Dashboard Admin, manajemen Unit & Lesson akordeon (`Units`), dan `LessonBuilder`. |
| **Inc 3B — Modul 08** | [Panel Admin: Kuis, Kamus, dan Validator](./08-inc3b-panel-admin-kuis-kamus-dan-validator.md) | `inc-3b-admin-kuis-kamus` | Manajemen Kuis Bagian 15–20 soal & `primary_lesson_id` (`Quizzes`), `DictionaryService` v1 operasi Admin & `SaveVocabularyRequest` (`/admin/kamus`), manajemen akun Validator (`/admin/validators`), pembaruan rute `/admin/*`, serta `AdminContentManagementTest`. |
| **Inc 3C — Modul 09** | [Panel Validator dan Mode Pratinjau](./09-inc3c-panel-validator-dan-mode-pratinjau.md) | `inc-3c-validator-preview` | `ReviewPolicy`, perluasan `ContentValidationService` & `DictionaryService` (`approve`/`requestChanges`), `AppLayout` sidebar Validator & banner Pratinjau, antrean & detail tinjauan (`ReviewQueue`, `ReviewDetail`, `ReviewHistory`), Kamus Referensi Validator (`/validator/kamus`), Mode Pratinjau *stateless* (`/preview`), `ContentValidationAndPreviewTest`, dan `DictionaryManagementTest`. |
| **Final — Modul 10** | [Konsolidasi, Pengujian, dan Deployment](./10-konsolidasi-pengujian-dan-deployment.md) | `final-deploy` | Konsolidasi penuh `routes/web.php`, verifikasi seluruh test suite `php artisan test`, uji coba *end-to-end* 3 peran di browser, dan panduan deployment produksi. |

---

## 5. Kamus Konsep Inti

Berikut enam istilah teknis yang paling sering muncul di seluruh tutorial ini:

1. **Inertia Shared Props:** Data global yang dikirim otomatis oleh `App\Http\Middleware\HandleInertiaRequests` ke setiap komponen halaman React (misalnya `auth.user`, dan nantinya `total_xp` serta pesan `flash`) sehingga dapat dibaca lewat hook `usePage().props` tanpa harus dikirim berulang di setiap Controller.
2. **Ziggy (`tightenco/ziggy`):** Paket yang mengekspor daftar *named routes* Laravel ke browser melalui direktif `@routes` di `app.blade.php`. Dengan Ziggy, kode React dapat memanggil `route('learner.lessons.show', lesson.id)` tanpa menulis URL secara manual.
3. **Backed String Enum:** Fitur PHP 8.1+ (`enum ContentStatus: string`) yang mengikat setiap kasus Enum ke nilai string spesifik di database. Penggunaan Enum mencegah salah ketik string mentah dan memudahkan validasi serta *casting* di Eloquent Model.
4. **UUID Primary Key (`HasUuids`):** Setiap tabel domain menggunakan string UUID 36 karakter sebagai `id` alih-alih angka auto-increment. Keuntungannya adalah ID tidak mudah ditebak dari URL browser dan lebih aman saat menyinkronkan data.
5. **Service Layer:** Kelas bisnis murni di folder `app/Services/` (seperti `ScoringService` dan `LearningService`) yang memisahkan aturan domain dan `DB::transaction()` dari Controller HTTP. Ini membuat logika bisnis mudah diuji lewat Unit Test tanpa perlu simulasi request HTTP.
6. **Stateless Preview:** Mekanisme di `PreviewController` (`/preview`) yang meminjam `ScoringService` dan `RecommendationService` untuk menghitung hasil latihan atau kuis hanya di memori PHP, lalu langsung mengirim umpan balik ke React tanpa menyimpan baris apa pun ke database.

---

[Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 01](./01-inc1a-setup-auth-dan-rbac.md)
