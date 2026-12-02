[Sebelumnya: Modul 08](./08-inc3b-panel-admin-kuis-kamus-dan-validator.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 10](./10-konsolidasi-pengujian-dan-deployment.md)

# Modul 09 (Increment 3C): Panel Validator dan Mode Pratinjau Stateless

Pada modul **Increment 3C** ini, kita menutup siklus manajemen konten lintas peran dengan membangun ruang kerja **Validator** beserta **Mode Pratinjau (`/preview`)** yang dapat diakses oleh **Admin** dan **Validator**. Validator bertugas memeriksa paket pelajaran maupun kuis bagian yang diajukan Admin (`pending_review`), menelaah materi, kosakata, contoh kalimat, soal, dan kunci jawaban, lalu memutuskan persetujuan (`approved`) atau permintaan revisi (`changes_requested`) dengan catatan wajib. Di saat yang sama, Admin dan Validator dapat menguji pengalaman belajar dan simulasi kuis melalui `/preview` secara *stateless* tanpa menyentuh tabel progres, percobaan, remedial, maupun XP Pelajar.

> **Rekomendasi Branch Git:** Sebelum mulai menulis kode pada modul ini, buat branch baru dari posisi akhir Increment 3B:
>
> ```bash
> git checkout -b inc-3c-validator-preview
> ```
>
> **Penjelasan Kode — Inisialisasi Branch Increment 3C**
> - **Fungsi & Tujuan:** Mengisolasi seluruh perubahan Panel Validator dan Mode Pratinjau (`/preview`) di cabang `inc-3c-validator-preview` sebelum digabungkan ke cabang utama.
> - **Penjelasan Kode:**
>   - `git checkout -b inc-3c-validator-preview`: Membuat sekaligus berpindah ke branch baru untuk pekerjaan Modul 09 (Increment 3C).
> - **Breakdown Query & Skema/Transaksi:** Perintah Git ini hanya memanipulasi pointer branch lokal tanpa memengaruhi database maupun skema tabel aplikasi.

---

## Task 9.1: Policy, Layanan Keputusan Validator & Sidebar Validator/Pratinjau

### Tujuan dan Konsep

Agar pemisahan wewenang (*separation of duties*) antara pembuat konten (`Admin`) dan peninjau bahasa (`Validator`) terjaga di level server, kita menyiapkan tiga fondasi sebelum membangun halaman Validator dan Mode Pratinjau:

1. **`ReviewPolicy`:** Memastikan hanya akun `Validator` yang aktif (`is_active = true`) yang berhak melakukan keputusan validasi.
2. **Ekstensi `ContentValidationService` & `DictionaryService`:** Menambahkan method `approve()` dan `requestChanges()` tepat di bawah `cancelReview()` masing-masing service sehingga transisi status `pending_review` -> `approved` / `changes_requested` berjalan atomik di lapisan Service.
3. **Ekstensi `AppLayout.jsx`:** Menambahkan ikon navigasi (`ClipboardCheck`, `History`, `Eye`), konfigurasi sidebar dan tab mobile untuk `role === 'validator'`, tautan `Mode Pratinjau` di sidebar serta tombol cepat `Pratinjau` di header mobile `admin`, dan banner sticky `isPreview` lengkap dengan tombol **Keluar Pratinjau** dinamis (`/admin` atau `/validator`).

### Berkas yang Dibuat atau Diubah

- `app/Policies/ReviewPolicy.php` `[BARU]`
- `app/Services/ContentValidationService.php` `[UBAH]` *(tambahkan `approve()` dan `requestChanges()` tepat di bawah `cancelReview()`)*
- `app/Services/DictionaryService.php` `[UBAH]` *(tambahkan `approve()` dan `requestChanges()` tepat di bawah `cancelReview()`)*
- `resources/js/Layouts/AppLayout.jsx` `[UBAH]` *(tambahkan ikon, menu `validator`, akses `Mode Pratinjau` untuk `admin`, dan banner sticky `isPreview`)*

### Langkah dan Kode Lengkap

#### 1. `app/Policies/ReviewPolicy.php` `[BARU]`

Buat berkas `app/Policies/ReviewPolicy.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class ReviewPolicy
{
    public function review(User $user): bool
    {
        return $user->profile?->is_active && $user->profile->role === UserRole::Validator;
    }
}
```

**Penjelasan Kode — `app/Policies/ReviewPolicy.php`**
- **Fungsi & Tujuan:** Menegakkan pemisahan wewenang pada proses validasi konten agar hanya Validator berstatus aktif yang boleh menyetujui atau meminta revisi materi, kuis, dan kamus.
- **Penjelasan Kode:**
  - Method `review(User $user): bool` memeriksa `$user->profile?->is_active && $user->profile->role === UserRole::Validator` memakai Enum `UserRole` dengan perbandingan ketat (`===`).
  - Operator null-safe (`?->`) mencegah galat fatal apabila akun `User` belum memiliki relasi `profile`, sementara peran `Admin` maupun `Learner` ditolak sehingga Admin tidak pernah dapat menyetujui konten buatannya sendiri.
- **Breakdown Query & Skema/Transaksi:** Mengakses relasi `$user->profile` untuk membaca atribut `is_active` dan `role` pada tabel `profiles` secara *read-only* tanpa query tulis maupun transaksi database.

#### 2. `app/Services/ContentValidationService.php` `[UBAH]`

Buka `app/Services/ContentValidationService.php` yang sudah dibuat di Modul 07, lalu sisipkan method `approve()` dan `requestChanges()` tepat di bawah `cancelReview()` dan sebelum `publish()`:

```php
            if ($model instanceof Lesson) {
                $this->syncLessonVocabulariesStatus($model, ContentStatus::Draft, ContentStatus::PendingReview);
            }
        });
    }

    // + TAMBAHKAN method keputusan Validator tepat di bawah cancelReview() dan sebelum publish()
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
```

**Penjelasan Kode — `app/Services/ContentValidationService.php` (penambahan `approve` & `requestChanges`)**
- **Fungsi & Tujuan:** Melengkapi siklus validasi konten dengan aksi keputusan Validator (`approved` atau `changes_requested`) secara atomik di lapisan Service.
- **Penjelasan Kode:**
  - `approve(ContentReview $review, Profile $validator, ?string $note = null)`: Menolak pemrosesan ganda bila `$review->status !== ReviewStatus::Pending`, menyimpan status `ReviewStatus::Approved`, ID peninjau, catatan opsional, dan `reviewed_at`, lalu memindahkan status konten target (`Lesson` atau `UnitQuiz`) serta kosakata materinya ke `ContentStatus::Approved`.
  - `requestChanges(ContentReview $review, Profile $validator, string $note)`: Memvalidasi `trim($note) !== ''` agar Admin selalu memperoleh alasan perbaikan yang jelas, memindahkan `ContentReview` dan targetnya ke `ChangesRequested`, serta mengembalikan kosakata materi berstatus `PendingReview` ke `ChangesRequested`.
- **Breakdown Query & Skema/Transaksi:**
  - Seluruh pembaruan pada `content_reviews`, target (`lessons` / `unit_quizzes`), dan `vocabularies` (melalui `syncLessonVocabulariesStatus()`) dibungkus `DB::transaction()`.
  - Dengan atomisitas transaksi, tidak mungkin status di tabel `content_reviews` berubah tanpa pembaruan status pada pelajaran/kuis induknya.

#### 3. `app/Services/DictionaryService.php` `[UBAH]`

Buka `app/Services/DictionaryService.php` dari Modul 08, lalu tambahkan method `approve()` dan `requestChanges()` tepat di bawah `cancelReview()` dan sebelum `ensureEntry()`:

```php
    public function cancelReview(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang pengajuannya dapat dibatalkan.');

        $entry->update(['validation_status' => ContentStatus::Draft]);
    }

    // + TAMBAHKAN method approve() dan requestChanges() tepat di bawah cancelReview() dan sebelum ensureEntry()
    public function approve(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang dapat diputuskan.');

        $entry->update(['validation_status' => ContentStatus::Approved]);
    }

    public function requestChanges(Vocabulary $entry): void
    {
        $this->ensureEntry($entry);
        $this->requirePending($entry, 'Hanya entri berstatus Menunggu Tinjauan yang dapat diputuskan.');

        // shortcut: tanpa catatan revisi (tabel vocabularies belum punya kolom catatan), tambahkan kolom review_note bila Validator perlu menulis alasan.
        $entry->update(['validation_status' => ContentStatus::ChangesRequested]);
    }

    private function ensureEntry(Vocabulary $entry): void
    {
        abort_if($entry->first_lesson_id !== null, 404);
    }
```

**Penjelasan Kode — `app/Services/DictionaryService.php` (penambahan `approve` & `requestChanges`)**
- **Fungsi & Tujuan:** Menyediakan method domain bagi Validator untuk menyetujui (`approve`) atau meminta revisi (`requestChanges`) entri kamus mandiri yang diajukan Admin.
- **Penjelasan Kode:**
  - `approve(Vocabulary $entry)`: Memastikan entri adalah kamus mandiri yang sedang berstatus `pending_review`, lalu mengubah `validation_status` menjadi `ContentStatus::Approved` agar langsung tayang di kamus Pelajar.
  - `requestChanges(Vocabulary $entry)`: Menjalankan penjagaan yang sama lalu mengembalikan `validation_status` ke `ContentStatus::ChangesRequested`. Komentar `// shortcut:` mencatat batas desain bahwa tabel `vocabularies` belum memiliki kolom `review_note`.
- **Breakdown Query & Skema/Transaksi:**
  - `ensureEntry($entry)` memicu `abort_if($entry->first_lesson_id !== null, 404)` sehingga kosakata internal materi pelajaran tidak dapat dimutasi lewat endpoint kamus mandiri.
  - `requirePending($entry, ...)` melempar `ValidationException` bila status bukan `ContentStatus::PendingReview`, lalu `$entry->update(...)` mengeksekusi satu query `UPDATE vocabularies SET validation_status = ? WHERE id = ?` secara atomik.

#### 4. `resources/js/Layouts/AppLayout.jsx` `[UBAH]`

Perbarui `resources/js/Layouts/AppLayout.jsx` dalam tiga bagian berjangkar berikut:

**a. Impor ikon `ClipboardCheck`, `History`, dan `Eye` dari `lucide-react`:**

```jsx
import {
    BookOpen,
    BookMarked,
    User,
    // + TAMBAHKAN ikon navigasi Panel Validator dan Mode Pratinjau
    ClipboardCheck,
    History,
    Eye,
    LayoutDashboard,
    Layers,
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (impor ikon)**
- **Fungsi & Tujuan:** Mengimpor tiga ikon Lucide (`ClipboardCheck`, `History`, `Eye`) yang dipakai oleh menu Panel Validator, tautan Mode Pratinjau Admin, dan banner pratinjau.
- **Penjelasan Kode:**
  - Ketiga ikon diimpor bersama ikon navigasi lain dari `lucide-react` sehingga *tree-shaking* Vite tetap optimal.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query atau transaksi database karena hanya merupakan impor ikon komponen antarmuka React.

**b. Tambah item `Mode Pratinjau` di menu `admin` dan cabang `role === 'validator'` pada `getNavConfig()`:**

```jsx
            sidebarItems: [
                { label: 'Ringkasan', href: '/admin', match: '/admin', exact: true, Icon: LayoutDashboard },
                { label: 'Kurikulum', href: '/admin/units', matches: ['/admin/units', '/admin/lessons', '/admin/quizzes'], Icon: Layers },
                { label: 'Kamus', href: '/admin/kamus', match: '/admin/kamus', Icon: BookMarked },
                { label: 'Validator', href: '/admin/validators', match: '/admin/validators', Icon: Users },
                // + TAMBAHKAN item Mode Pratinjau pada sidebar Admin
                { label: 'Mode Pratinjau', href: '/preview', match: '/preview', Icon: Eye },
            ],
        };
    }

    // + TAMBAHKAN cabang konfigurasi navigasi Panel Validator (mobile tabs & sidebar)
    if (role === 'validator') {
        return {
            sectionLabel: 'PANEL VALIDATOR',
            mobileTabs: [
                { label: 'Antrean', href: '/validator', match: '/validator', exact: true, Icon: ClipboardCheck },
                { label: 'Riwayat', href: '/validator/riwayat', match: '/validator/riwayat', Icon: History },
                { label: 'Kamus', href: '/validator/kamus', match: '/validator/kamus', Icon: BookMarked },
                { label: 'Pratinjau', href: '/preview', match: '/preview', Icon: Eye },
            ],
            sidebarItems: [
                { label: 'Antrean Tinjauan', href: '/validator', match: '/validator', exact: true, Icon: ClipboardCheck },
                { label: 'Riwayat Validasi', href: '/validator/riwayat', match: '/validator/riwayat', Icon: History },
                { label: 'Kamus Referensi', href: '/validator/kamus', match: '/validator/kamus', Icon: BookMarked },
                { label: 'Mode Pratinjau', href: '/preview', match: '/preview', Icon: Eye },
            ],
        };
    }

    return {
        sectionLabel: 'BELAJAR PASAN',
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (`getNavConfig`)**
- **Fungsi & Tujuan:** Menyediakan navigasi sidebar desktop dan bilah tab bawah mobile (`4` kolom) untuk peran `validator`, sekaligus menambahkan pintu masuk **Mode Pratinjau** di sidebar `admin`.
- **Penjelasan Kode:**
  - Cabang `role === 'validator'` menampilkan 4 tujuan utama: Antrean (`/validator`), Riwayat (`/validator/riwayat`), Kamus (`/validator/kamus`), dan Pratinjau (`/preview`).
  - `exact: true` pada rute `/validator` memastikan tab Antrean tidak ikut aktif saat Validator sedang membuka `/validator/riwayat` atau `/validator/kamus`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query SQL atau mutasi DB di `getNavConfig()`; navigasi dibentuk murni dari string `role` pada shared prop `auth.user`.

**c. Tambah props `isPreview` & `previewControls`, tombol header mobile `Pratinjau` untuk `admin`, dan banner sticky `isPreview`:**

```jsx
export default function AppLayout({
    children,
    rightRail = null,
    // + TAMBAHKAN props Mode Pratinjau pada AppLayout
    isPreview = false,
    previewControls = null,
}) {
    const { url, props } = usePage();
    const user = props.auth?.user;
    const flash = props.flash || {};
    const role = user?.role || 'learner';
    const nav = getNavConfig(role);
    // + TAMBAHKAN tujuan tautan Keluar Pratinjau sesuai peran pengguna
    const exitPreviewHref = role === 'admin' ? '/admin' : '/validator';
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (props pratinjau & `exitPreviewHref`)**
- **Fungsi & Tujuan:** Menambahkan dukungan props `isPreview` dan `previewControls` pada `AppLayout` serta menghitung tujuan tombol keluar pratinjau sesuai peran pengguna.
- **Penjelasan Kode:**
  - `isPreview` mengaktifkan banner pratinjau sticky, sedangkan `previewControls` menyediakan slot tombol filter dari halaman pratinjau (`PreviewPath.jsx`).
  - `exitPreviewHref` mengembalikan `admin` ke `/admin` dan `validator` ke `/validator`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query atau transaksi database; penentuan URL keluar dibentuk murni dari `role` pada shared prop `auth.user`.

**d. Tambah tombol cepat `Pratinjau` di header mobile `admin` dan banner sticky `isPreview` tepat di atas `<main>`:**

```jsx
                    <div className="flex items-center gap-2">
                        {role === 'learner' && (
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                <Sparkles className="w-3.5 h-3.5" aria-hidden="true" />
                                {user?.total_xp ?? 0} XP
                            </span>
                        )}
                        {/* + TAMBAHKAN tombol cepat Pratinjau di header mobile Admin */}
                        {role === 'admin' && (
                            <Link
                                href="/preview"
                                className="inline-flex items-center gap-1 min-h-11 px-2.5 rounded-[12px] text-xs font-semibold text-ink hover:bg-surface-soft"
                            >
                                <Eye className="w-4 h-4" aria-hidden="true" />
                                <span>Pratinjau</span>
                            </Link>
                        )}
                        {(role === 'admin' || role === 'validator') && (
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
                </header>

                {/* + TAMBAHKAN banner sticky Mode Pratinjau stateless */}
                {/* Preview Sticky Banner */}
                {isPreview && (
                    <div
                        role="region"
                        aria-label="Mode Pratinjau"
                        className="sticky top-14 md:top-0 z-20 bg-accent-tint border-b-2 border-accent-border px-4 sm:px-6 py-2.5"
                    >
                        <div className="max-w-[1280px] mx-auto flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2 text-sm font-bold text-ink">
                                <Eye className="w-4 h-4 shrink-0" aria-hidden="true" />
                                <span>Mode Pratinjau: progres tidak disimpan</span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {previewControls}
                                <Link
                                    href={exitPreviewHref}
                                    className="inline-flex items-center justify-center min-h-11 px-3.5 rounded-[12px] bg-surface border border-accent-border text-xs font-bold text-ink hover:bg-surface-soft"
                                >
                                    Keluar Pratinjau
                                </Link>
                            </div>
                        </div>
                    </div>
                )}

                {/* Main Content Container */}
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (header mobile & banner `isPreview`)**
- **Fungsi & Tujuan:** Memberikan akses cepat ke Mode Pratinjau di layar kecil untuk Admin serta menampilkan penanda visual permanen (`sticky`) selama Admin atau Validator berada di `/preview`.
- **Penjelasan Kode:**
  - `exitPreviewHref` mengembalikan Admin ke `/admin` dan Validator ke `/validator` saat menekan **Keluar Pratinjau**.
  - Tombol mobile **Pratinjau** (`min-h-11` ≥ 44px) hanya muncul untuk `role === 'admin'` karena Validator sudah memiliki tab **Pratinjau** pada bilah bawah mobile.
  - Banner `isPreview` memakai warna token `--color-accent-tint` dan `--color-ink` (kontras tinggi), merender slot `previewControls` (seperti toggle filter di `PreviewPath.jsx`), dan bertumpu tepat di bawah top bar pada layar kecil (`top-14 md:top-0`).
- **Breakdown Query & Skema/Transaksi:** Tidak ada query atau transaksi DB pada komponen layout ini; kontrol hanya menavigasi rute Inertia.

### Checkpoint Verifikasi

Pastikan berkas PHP yang baru dibuat dan diubah pada Task 9.1 bebas galat sintaks:

```bash
php -l app/Policies/ReviewPolicy.php
php -l app/Services/ContentValidationService.php
php -l app/Services/DictionaryService.php
```

**Penjelasan Kode — Pemeriksaan Sintaks Task 9.1**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan tanda baca, namespace, atau tipe parameter sebelum melanjutkan ke controller Validator.
- **Penjelasan Kode:**
  - `php -l` mem-parse berkas PHP tanpa mengeksekusi aplikasi.
- **Breakdown Query & Skema/Transaksi:** Tidak menjalankan migrasi maupun query ke database.

---

## Task 9.2: Antrean Tinjauan & Riwayat Validasi (`ReviewQueue` & `ReviewHistory`)

### Tujuan dan Konsep

Saat Admin mengajukan pelajaran atau kuis bagian, `ContentValidationService::submitForReview()` mencatat baris baru di tabel `content_reviews` berstatus `pending`. Halaman **Antrean Tinjauan (`/validator`)** menyajikan statistik empat status (`pending`, `approved`, `changes_requested`, `total`), filter tab interaktif, tombol menuju Mode Pratinjau, dan daftar paket konten untuk diperiksa. Sementara itu, halaman **Riwayat Validasi (`/validator/riwayat`)** menyajikan jejak audit keputusan yang sudah selesai diproses (`status != pending`), urut dari keputusan terbaru (`reviewed_at DESC`), lengkap dengan nama peninjau dan `review_note`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Validator/ReviewQueueController.php` `[BARU]`
- `resources/js/Pages/Validator/ReviewQueue.jsx` `[BARU]`
- `app/Http/Controllers/Validator/ReviewHistoryController.php` `[BARU]`
- `resources/js/Pages/Validator/ReviewHistory.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Validator/ReviewQueueController.php` `[BARU]`

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\ContentReview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewQueueController extends Controller
{
    public function index(Request $request): Response
    {
        $statusFilter = $request->query('status', 'pending');

        $counts = [
            'pending' => ContentReview::where('status', ReviewStatus::Pending)->count(),
            'approved' => ContentReview::where('status', ReviewStatus::Approved)->count(),
            'changes_requested' => ContentReview::where('status', ReviewStatus::ChangesRequested)->count(),
            'total' => ContentReview::count(),
        ];

        $query = ContentReview::with([
            'lesson.unit:id,title,order_number',
            'quiz.unit:id,title,order_number',
            'submitter:id,full_name',
        ])->orderByDesc('submitted_at');

        if (in_array($statusFilter, ['pending', 'approved', 'changes_requested'], true)) {
            $query->where('status', $statusFilter);
        }

        $reviews = $query->get()->map(function (ContentReview $review) {
            $isLesson = $review->lesson_id !== null;
            $target = $isLesson ? $review->lesson : $review->quiz;

            return [
                'id' => $review->id,
                'type' => $isLesson ? 'lesson' : 'quiz',
                'target_id' => $target?->id,
                'title' => $target?->title ?? '-',
                'unit_title' => $target?->unit?->title ?? '-',
                'unit_order' => $target?->unit?->order_number,
                'content_version' => $review->content_version,
                'status' => $review->status->value,
                'submitted_by' => $review->submitter?->full_name,
                'submitted_at' => $review->submitted_at?->toDateTimeString(),
                'review_note' => $review->review_note,
            ];
        })->values();

        return Inertia::render('Validator/ReviewQueue', [
            'counts' => $counts,
            'reviews' => $reviews,
            'active_filter' => $statusFilter,
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Validator/ReviewQueueController.php`**
- **Fungsi & Tujuan:** Menjadi controller pintu masuk Panel Validator (`/validator`) yang menyajikan statistik jumlah pengajuan tinjauan per status serta daftar paket konten (`lesson` maupun `quiz`).
- **Penjelasan Kode:**
  - `index(Request $request): Response`: Membaca query `?status` dengan bawaan `'pending'`, menghitung ringkasan `$counts`, dan memetakan baris `ContentReview` menjadi struktur payload seragam untuk `Validator/ReviewQueue`.
  - Karena `content_reviews` memakai dua foreign key nullable (`lesson_id` dan `quiz_id`), `$isLesson = $review->lesson_id !== null` menyatukan metadata target (`type`, `target_id`, `title`, `unit_title`, `unit_order`) sebelum memanggil `->values()`.
- **Breakdown Query & Skema/Transaksi:**
  - **4 query agregasi `$counts`:** Menghitung seluruh baris tabel `content_reviews` per status (`Pending`, `Approved`, `ChangesRequested`, dan total) agar angka kartu statistik tidak berubah saat filter tab diganti.
  - **Eager loading daftar antrean:** `ContentReview::with(['lesson.unit:id,title,order_number', 'quiz.unit:id,title,order_number', 'submitter:id,full_name'])->orderByDesc('submitted_at')` mencegah query N+1 dengan proyeksi kolom minimal.
  - **Filter status *whitelist*:** Hanya nilai `'pending'`, `'approved'`, atau `'changes_requested'` yang ditambahkan ke klausa `where('status', $statusFilter)`; nilai `'all'` menampilkan seluruh baris. Murni *read-only* tanpa transaksi tulis.

#### 2. `resources/js/Pages/Validator/ReviewQueue.jsx` `[BARU]`

```jsx
import React from 'react';
import { Head, router } from '@inertiajs/react';
import { Eye, Clock, CheckCircle2, AlertTriangle, ClipboardList } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

export default function ReviewQueue({ counts, reviews, active_filter }) {
    const tabs = [
        { key: 'pending', label: `Menunggu Tinjauan (${counts.pending})` },
        { key: 'approved', label: `Disetujui (${counts.approved})` },
        { key: 'changes_requested', label: `Perlu Revisi (${counts.changes_requested})` },
        { key: 'all', label: `Semua (${counts.total})` },
    ];

    return (
        <AppLayout>
            <Head title="Antrean Tinjauan Validator" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Antrean Validasi Konten
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Periksa ketepatan Bahasa Pasan, soal, dan kunci jawaban sebelum disetujui untuk diterbitkan Admin.
                        </p>
                    </div>
                    <TactileButton variant="accent" href="/preview">
                        <Eye className="w-4 h-4" aria-hidden="true" />
                        <span>Buka Mode Pratinjau</span>
                    </TactileButton>
                </div>

                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-accent-tint border border-accent-border rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Menunggu</span>
                            <Clock className="w-4 h-4 text-ink" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.pending}</p>
                    </div>
                    <div className="bg-success-tint border border-success rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Disetujui</span>
                            <CheckCircle2 className="w-4 h-4 text-success" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.approved}</p>
                    </div>
                    <div className="bg-brand-tint border border-brand rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Perlu Revisi</span>
                            <AlertTriangle className="w-4 h-4 text-brand" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.changes_requested}</p>
                    </div>
                    <div className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-1">
                        <div className="flex items-center justify-between text-ink-soft">
                            <span className="text-xs font-bold uppercase">Total</span>
                            <ClipboardList className="w-4 h-4 text-ink-soft" aria-hidden="true" />
                        </div>
                        <p className="font-display text-3xl font-bold text-ink">{counts.total}</p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    {tabs.map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => router.get('/validator', { status: tab.key })}
                            className={`min-h-11 px-4 rounded-[12px] text-sm font-bold border ${
                                active_filter === tab.key
                                    ? 'bg-brand text-white border-brand-lip'
                                    : 'bg-surface text-ink-soft border-border-control hover:bg-surface-soft'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {reviews.length === 0 ? (
                    <EmptyState
                        title="Tidak ada konten pada filter ini"
                        description="Belum ada pengajuan konten dari Admin untuk status yang dipilih."
                    />
                ) : (
                    <div className="space-y-3">
                        {reviews.map((item) => (
                            <div
                                key={item.id}
                                className="bg-surface border border-border-subtle rounded-[16px] p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                            >
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-xs font-bold uppercase text-ink-soft">
                                            {item.unit_title} | {item.type === 'lesson' ? 'Pelajaran' : 'Kuis Bagian'} v{item.content_version}
                                        </span>
                                        <StatusBadge status={item.status} />
                                    </div>
                                    <p className="font-display font-bold text-lg text-ink">{item.title}</p>
                                    <p className="text-xs text-ink-soft">
                                        Diajukan oleh {item.submitted_by || 'Admin'} pada {item.submitted_at}
                                    </p>
                                </div>

                                <TactileButton
                                    variant="brand"
                                    href={`/validator/reviews/${item.type}/${item.target_id}`}
                                    className="min-h-11 px-4 text-xs shrink-0"
                                >
                                    Periksa Paket
                                </TactileButton>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Validator/ReviewQueue.jsx`**
- **Fungsi & Tujuan:** Antarmuka utama Panel Validator untuk memantau beban antrean tinjauan, menyaring status pengajuan, membuka Mode Pratinjau, dan masuk ke halaman pemeriksaan paket konten.
- **Penjelasan Kode:**
  - Menerima props `{ counts, reviews, active_filter }` dan menampilkan 4 kartu statistik bertoken warna hangat (`bg-accent-tint`, `bg-success-tint`, `bg-brand-tint`, `bg-surface`) lengkap dengan ikon dan label teks.
  - Tombol filter tab (`min-h-11` ≥ 44px) memanggil `router.get('/validator', { status: tab.key })`. Bila `reviews.length === 0`, komponen `<EmptyState />` ditampilkan; sebaliknya, setiap kartu menampilkan metadata versi, `<StatusBadge />`, serta tombol **Periksa Paket** ke `/validator/reviews/${item.type}/${item.target_id}`.
- **Breakdown Query & Skema/Transaksi:** Komponen React *stateless* yang hanya merender props Inertia dari `ReviewQueueController::index()` dan memicu navigasi `GET` Inertia saat tab filter diklik.

#### 3. `app/Http/Controllers/Validator/ReviewHistoryController.php` `[BARU]`

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\ContentReview;
use Inertia\Inertia;
use Inertia\Response;

class ReviewHistoryController extends Controller
{
    public function index(): Response
    {
        $history = ContentReview::with([
            'lesson.unit:id,title',
            'quiz.unit:id,title',
            'reviewer:id,full_name',
        ])
            ->where('status', '!=', ReviewStatus::Pending)
            ->orderByDesc('reviewed_at')
            ->get()
            ->map(function (ContentReview $review) {
                $isLesson = $review->lesson_id !== null;
                $target = $isLesson ? $review->lesson : $review->quiz;

                return [
                    'id' => $review->id,
                    'type' => $isLesson ? 'lesson' : 'quiz',
                    'target_id' => $target?->id,
                    'title' => $target?->title ?? '-',
                    'unit_title' => $target?->unit?->title ?? '-',
                    'content_version' => $review->content_version,
                    'status' => $review->status->value,
                    'review_note' => $review->review_note,
                    'reviewer_name' => $review->reviewer?->full_name,
                    'reviewed_at' => $review->reviewed_at?->toDateTimeString(),
                ];
            })->values();

        return Inertia::render('Validator/ReviewHistory', [
            'history' => $history,
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Validator/ReviewHistoryController.php`**
- **Fungsi & Tujuan:** Controller halaman `/validator/riwayat` yang menyediakan jejak audit seluruh keputusan validasi yang telah selesai diproses.
- **Penjelasan Kode:**
  - `index(): Response`: Mengambil baris `ContentReview` non-`pending`, menyamakan bentuk target (`lesson` atau `quiz`), lalu mengirim `review_note`, `reviewer_name`, dan `reviewed_at` ke halaman `Validator/ReviewHistory`.
- **Breakdown Query & Skema/Transaksi:**
  - `ContentReview::with(['lesson.unit:id,title', 'quiz.unit:id,title', 'reviewer:id,full_name'])->where('status', '!=', ReviewStatus::Pending)->orderByDesc('reviewed_at')->get()`.
  - Klausa `where('status', '!=', ReviewStatus::Pending)` menyaring hanya keputusan final (`approved` dan `changes_requested`), sedangkan `orderByDesc('reviewed_at')` menempatkan keputusan terbaru di baris teratas. Murni *read-only* tanpa transaksi.

#### 4. `resources/js/Pages/Validator/ReviewHistory.jsx` `[BARU]`

```jsx
import React from 'react';
import { Head } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import EmptyState from '../../Components/UI/EmptyState';

export default function ReviewHistory({ history }) {
    return (
        <AppLayout>
            <Head title="Riwayat Validasi" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Riwayat Keputusan Validasi
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Catatan keputusan persetujuan dan permintaan revisi yang sudah diproses.
                    </p>
                </div>

                {history.length === 0 ? (
                    <EmptyState
                        title="Belum ada riwayat validasi"
                        description="Keputusan pemeriksaan pelajaran maupun kuis akan tercatat otomatis di halaman ini."
                    />
                ) : (
                    <div className="space-y-3">
                        {history.map((item) => (
                            <div key={item.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 sm:p-5 space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-display font-bold text-base text-ink">{item.title}</span>
                                        <StatusBadge status={item.status} />
                                    </div>
                                    <span className="text-xs text-ink-soft">{item.reviewed_at}</span>
                                </div>
                                <p className="text-xs text-ink-soft">
                                    {item.unit_title} | {item.type === 'lesson' ? 'Pelajaran' : 'Kuis Bagian'} v{item.content_version} | Oleh {item.reviewer_name || 'Validator'}
                                </p>
                                {item.review_note && (
                                    <p className="text-sm text-ink bg-surface-soft border border-border-subtle p-3 rounded-[10px]">
                                        {item.review_note}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Validator/ReviewHistory.jsx`**
- **Fungsi & Tujuan:** Menampilkan kronologi keputusan validasi secara ringkas dan mudah diaudit oleh Validator.
- **Penjelasan Kode:**
  - Merender `<EmptyState />` ketika `history.length === 0`, atau daftar kartu berisi judul paket, `<StatusBadge status={item.status} />`, waktu putusan (`reviewed_at`), metadata peninjau, serta blok catatan revisi `item.review_note` secara kondisional.
- **Breakdown Query & Skema/Transaksi:** Komponen presentasi React tanpa query database langsung; data bersumber penuh dari prop `history`.

### Checkpoint Verifikasi

Pastikan kedua controller baru pada Task 9.2 bebas galat sintaks PHP:

```bash
php -l app/Http/Controllers/Validator/ReviewQueueController.php
php -l app/Http/Controllers/Validator/ReviewHistoryController.php
```

**Penjelasan Kode — Pemeriksaan Sintaks Task 9.2**
- **Fungsi & Tujuan:** Memvalidasi sintaks `ReviewQueueController` dan `ReviewHistoryController` sebelum melangkah ke detail tinjauan.
- **Penjelasan Kode:**
  - Menjalankan linter CLI PHP pada dua berkas controller baru.
- **Breakdown Query & Skema/Transaksi:** Tidak ada eksekusi SQL maupun perubahan skema database.

---

## Task 9.3: Detail Pemeriksaan Konten & Kamus Referensi Validator

### Tujuan dan Konsep

Task ini membangun dua fitur inti pengambilan keputusan Validator:

1. **Detail Pemeriksaan Paket (`ReviewDetail` di `/validator/reviews/{type}/{id}`):** Berbeda dari sisi Pelajar yang dilarang keras menerima kunci jawaban, Validator **wajib** melihat materi, kosakata, contoh kalimat, soal, pembahasan, dan kunci jawaban (`answer_key`) melalui komponen `<QuestionSummary />` agar dapat memverifikasi keakuratan Bahasa Pasan sebelum memutuskan **Setujui Konten** (catatan opsional) atau **Minta Revisi** (catatan wajib minimal 3 karakter).
2. **Kamus Referensi Validator (`ReferenceDictionary` di `/validator/kamus`):** Memungkinkan Validator mencari kosakata kamus mandiri, menyaring status (`all`, `pending_review`, `approved`, `changes_requested`, `draft`), lalu memanggil `DictionaryService::approve()` atau `DictionaryService::requestChanges()`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Validator/ReviewDetailController.php` `[BARU]`
- `resources/js/Pages/Validator/ReviewDetail.jsx` `[BARU]`
- `app/Http/Controllers/Validator/ReferenceDictionaryController.php` `[BARU]`
- `resources/js/Pages/Validator/ReferenceDictionary.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Validator/ReviewDetailController.php` `[BARU]`

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Http\Controllers\Controller;
use App\Models\ContentReview;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\UnitQuiz;
use App\Services\ContentValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewDetailController extends Controller
{
    public function __construct(private ContentValidationService $validationService)
    {
    }

    public function show(string $type, string $id): Response
    {
        if (! in_array($type, ['lesson', 'quiz'], true)) {
            abort(404);
        }

        if ($type === 'lesson') {
            $lesson = Lesson::with([
                'unit:id,title,order_number',
                'activities' => fn ($q) => $q->orderBy('order_number'),
                'activities.material.vocabularies',
                'activities.material.examples',
                'activities.questions.answerKey',
            ])->findOrFail($id);

            $review = ContentReview::where('lesson_id', $lesson->id)
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('submitted_at')
                ->firstOrFail();

            $package = [
                'id' => $lesson->id,
                'type' => 'lesson',
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'unit_title' => $lesson->unit?->title,
                'content_version' => $lesson->content_version,
                'status' => $lesson->status->value,
                'activities' => $lesson->activities->map(fn (LessonActivity $act) => [
                    'id' => $act->id,
                    'activity_type' => $act->activity_type->value,
                    'title' => $act->title,
                    'order_number' => $act->order_number,
                    'material' => $act->material ? [
                        'content' => $act->material->content,
                        'explanation' => $act->material->explanation,
                        'vocabularies' => $act->material->vocabularies->map(fn ($v) => [
                            'id' => $v->id,
                            'pasan_word' => $v->pasan_word,
                            'indonesian_meaning' => $v->indonesian_meaning,
                            'category' => $v->category,
                            'source_note' => $v->source_note,
                        ])->values(),
                        'examples' => $act->material->examples->map(fn ($ex) => [
                            'id' => $ex->id,
                            'pasan_text' => $ex->pasan_text,
                            'indonesian_translation' => $ex->indonesian_translation,
                        ])->values(),
                    ] : null,
                    'questions' => $act->questions->map(fn (LessonQuestion $q) => [
                        'id' => $q->id,
                        'question_type' => $q->question_type->value,
                        'question_text' => $q->question_text,
                        'question_data' => $q->question_data,
                        'answer_key' => $q->answerKey?->answer_key ?? [],
                        'explanation' => $q->explanation,
                        'points' => $q->points,
                    ])->values(),
                ])->values(),
            ];
        } else {
            $quiz = UnitQuiz::with([
                'unit:id,title,order_number',
                'questions' => fn ($q) => $q->orderBy('order_number'),
                'questions.primaryLesson:id,title,order_number',
                'questions.answerKey',
            ])->findOrFail($id);

            $review = ContentReview::where('quiz_id', $quiz->id)
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('submitted_at')
                ->firstOrFail();

            $package = [
                'id' => $quiz->id,
                'type' => 'quiz',
                'title' => $quiz->title,
                'description' => $quiz->description,
                'unit_title' => $quiz->unit?->title,
                'content_version' => $quiz->content_version,
                'status' => $quiz->status->value,
                'questions' => $quiz->questions->map(fn (QuizQuestion $q) => [
                    'id' => $q->id,
                    'primary_lesson_title' => $q->primaryLesson?->title,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'answer_key' => $q->answerKey?->answer_key ?? [],
                    'explanation' => $q->explanation,
                    'points' => $q->points,
                ])->values(),
            ];
        }

        return Inertia::render('Validator/ReviewDetail', [
            'review' => [
                'id' => $review->id,
                'status' => $review->status->value,
                'content_version' => $review->content_version,
                'review_note' => $review->review_note,
                'submitted_at' => $review->submitted_at?->toDateTimeString(),
            ],
            'package' => $package,
        ]);
    }

    public function approve(Request $request, ContentReview $review): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->validationService->approve($review, $request->user()->profile, $validated['review_note'] ?? null);

        return redirect()
            ->route('validator.queue')
            ->with('success', 'Konten disetujui. Admin kini dapat menerbitkannya ke Pelajar.');
    }

    public function requestChanges(Request $request, ContentReview $review): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $this->validationService->requestChanges($review, $request->user()->profile, $validated['review_note']);

        return redirect()
            ->route('validator.queue')
            ->with('success', 'Permintaan revisi dan catatan validasi berhasil dikirim ke Admin.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Validator/ReviewDetailController.php`**
- **Fungsi & Tujuan:** Menyajikan paket lengkap pelajaran atau kuis bagian (beserta kunci jawaban dan pembahasan) kepada Validator di `/validator/reviews/{type}/{id}` dan meneruskan keputusan `approve` / `requestChanges` ke `ContentValidationService`.
- **Penjelasan Kode:**
  - `show(string $type, string $id)`: Menolak `$type` selain `'lesson'` atau `'quiz'` dengan `abort(404)`. Untuk `'lesson'`, menyusun aktivitas terurut lengkap dengan materi, kosakata, contoh kalimat, dan soal berikut `answer_key`. Untuk `'quiz'`, menyusun daftar soal lengkap dengan `primary_lesson_title` dan `answer_key`.
  - `approve()` & `requestChanges()`: Memvalidasi `review_note` (opsional pada `approve`, wajib minimal 3 karakter pada `requestChanges`), mendelegasikan mutasi ke `$this->validationService`, dan mengalihkan ke `validator.queue`.
- **Breakdown Query & Skema/Transaksi:**
  - **Eager loading `answerKey` khusus Validator:** Pada controller Validator ini relasi `activities.questions.answerKey` dan `questions.answerKey` memang sengaja di-*eager load* karena Validator bertugas memeriksa kebenaran kunci jawaban (berbeda dari sisi Pelajar yang dilarang keras mengirim `answer_key`).
  - **Prioritas baris `ContentReview` aktif:** `orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('submitted_at')` memastikan pengajuan yang masih menunggu selalu didahulukan sebelum riwayat revisi terdahulu.
  - **Transaksi atomik:** Mutasi status `content_reviews`, target (`lessons` / `unit_quizzes`), dan `vocabularies` dijalankan di dalam `DB::transaction()` milik `ContentValidationService`.

#### 2. `resources/js/Pages/Validator/ReviewDetail.jsx` `[BARU]`

```jsx
import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ShieldAlert, CheckCircle2, AlertTriangle, Eye, AlertCircle, ArrowLeft, BookOpen } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';

export default function ReviewDetail({ review, package: pkg }) {
    const [tab, setTab] = useState(pkg.type === 'lesson' ? 'materials' : 'questions');
    const { data, setData, post, processing, errors } = useForm({
        review_note: review.review_note || '',
    });

    const isPending = review.status === 'pending';
    const questionsList = pkg.type === 'lesson' ? pkg.activities.flatMap((a) => a.questions) : pkg.questions;

    return (
        <AppLayout>
            <Head title={`Periksa: ${pkg.title}`} />

            <div className="space-y-6">
                <Link
                    href="/validator"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Antrean Tinjauan</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            {pkg.unit_title} | {pkg.type === 'lesson' ? 'Paket Pelajaran' : 'Paket Kuis Bagian'} v{pkg.content_version}
                        </p>
                        <div className="flex flex-wrap items-center gap-2.5 mt-1">
                            <h1 className="font-display text-2xl font-bold text-ink">{pkg.title}</h1>
                            <StatusBadge status={review.status} />
                        </div>
                    </div>

                    <TactileButton
                        variant="accent"
                        href={pkg.type === 'lesson' ? `/preview/lessons/${pkg.id}` : '/preview'}
                    >
                        <Eye className="w-4 h-4" aria-hidden="true" />
                        <span>Uji di Mode Pratinjau</span>
                    </TactileButton>
                </div>

                <div className="bg-surface-soft border border-border-control rounded-[16px] p-4 flex items-start gap-3">
                    <ShieldAlert className="w-5 h-5 text-ink shrink-0 mt-0.5" aria-hidden="true" />
                    <p className="text-sm text-ink-soft">
                        Catatan peran: Validator memeriksa keakuratan Bahasa Pasan dan soal, lalu menyetujui atau meminta revisi. Penerbitan akhir ke Pelajar dilakukan oleh Admin.
                    </p>
                </div>

                {pkg.type === 'lesson' && (
                    <div role="tablist" className="flex gap-2 border-b border-border-subtle pb-2">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={tab === 'materials'}
                            onClick={() => setTab('materials')}
                            className={`min-h-11 px-4 rounded-[12px] text-sm font-bold ${
                                tab === 'materials' ? 'bg-brand text-white' : 'bg-surface border border-border-control text-ink-soft'
                            }`}
                        >
                            Materi & Kosakata
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={tab === 'questions'}
                            onClick={() => setTab('questions')}
                            className={`min-h-11 px-4 rounded-[12px] text-sm font-bold ${
                                tab === 'questions' ? 'bg-brand text-white' : 'bg-surface border border-border-control text-ink-soft'
                            }`}
                        >
                            Soal & Kunci Jawaban ({questionsList.length})
                        </button>
                    </div>
                )}

                {pkg.type === 'lesson' && tab === 'materials' && (
                    <div className="space-y-4">
                        {pkg.activities
                            .filter((a) => a.activity_type === 'material')
                            .map((act) => (
                                <section key={act.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4">
                                    <div className="flex items-center gap-2 text-brand font-bold text-sm">
                                        <BookOpen className="w-4 h-4" aria-hidden="true" />
                                        <span>{act.title}</span>
                                    </div>
                                    <p className="text-base text-ink whitespace-pre-line leading-relaxed">
                                        {act.material?.content || '(Materi masih kosong)'}
                                    </p>
                                    {act.material?.explanation && (
                                        <div className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle text-sm text-ink-soft">
                                            <strong className="text-ink">Catatan:</strong> {act.material.explanation}
                                        </div>
                                    )}
                                    {act.material?.vocabularies?.length > 0 && (
                                        <div className="space-y-2 pt-1">
                                            <p className="text-xs font-bold uppercase text-ink-soft">Kosakata</p>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                                {act.material.vocabularies.map((v) => (
                                                    <div key={v.id} className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                                                        <p className="font-bold text-ink">{v.pasan_word}</p>
                                                        <p className="text-sm text-ink-soft">{v.indonesian_meaning}</p>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                    {act.material?.examples?.length > 0 && (
                                        <div className="space-y-2 pt-1">
                                            <p className="text-xs font-bold uppercase text-ink-soft">Contoh Kalimat</p>
                                            <div className="space-y-2">
                                                {act.material.examples.map((ex) => (
                                                    <div key={ex.id} className="p-3 rounded-[12px] bg-surface-highlight border border-border-subtle">
                                                        <p className="font-bold text-ink">{ex.pasan_text}</p>
                                                        <p className="text-sm text-ink-soft">{ex.indonesian_translation}</p>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </section>
                            ))}
                    </div>
                )}

                {tab === 'questions' && (
                    <div className="space-y-3">
                        {questionsList.map((q, idx) => (
                            <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                                <p className="text-xs font-bold text-ink-soft">
                                    Soal #{idx + 1} | {questionTypeLabel(q.question_type)} | {q.points} poin
                                    {q.primary_lesson_title ? ` | Pelajaran: ${q.primary_lesson_title}` : ''}
                                </p>
                                <p className="font-semibold text-base text-ink">{q.question_text}</p>
                                <QuestionSummary question={q} />
                                {q.explanation && (
                                    <p className="text-xs text-ink-soft bg-surface-soft p-3 rounded-[10px]">
                                        Pembahasan: {q.explanation}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                {isPending && (
                    <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 sm:p-6 space-y-4">
                        <h2 className="font-display text-lg font-bold text-ink">Keputusan Validasi</h2>
                        <div>
                            <label htmlFor="review_note" className="block text-sm font-semibold text-ink mb-1.5">
                                Catatan Validasi (wajib diisi jika meminta revisi)
                            </label>
                            <textarea
                                id="review_note"
                                rows={3}
                                value={data.review_note}
                                onChange={(e) => setData('review_note', e.target.value)}
                                placeholder="Tuliskan masukan ketepatan kosakata, ejaan Bahasa Pasan, atau soal..."
                                className="w-full p-3 rounded-[12px] border border-border-control text-sm"
                            />
                            {errors.review_note && (
                                <p className="mt-1 text-xs font-semibold text-brand flex items-center gap-1">
                                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                    <span>{errors.review_note}</span>
                                </p>
                            )}
                        </div>

                        <div className="flex flex-wrap gap-3 justify-end">
                            <TactileButton
                                variant="neutral"
                                disabled={processing}
                                onClick={() => post(`/validator/reviews/${review.id}/request-changes`)}
                            >
                                <AlertTriangle className="w-4 h-4 text-brand" aria-hidden="true" />
                                <span>Minta Revisi</span>
                            </TactileButton>

                            <TactileButton
                                variant="success"
                                disabled={processing}
                                onClick={() => post(`/validator/reviews/${review.id}/approve`)}
                            >
                                <CheckCircle2 className="w-4 h-4" aria-hidden="true" />
                                <span>Setujui Konten</span>
                            </TactileButton>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Validator/ReviewDetail.jsx`**
- **Fungsi & Tujuan:** Antarmuka pemeriksaan paket pelajaran atau kuis bagian yang memperlihatkan materi, kosakata, contoh kalimat, serta daftar soal beserta kunci jawaban dan form keputusan Validator.
- **Penjelasan Kode:**
  - Menggunakan state `tab` (`'materials'` atau `'questions'`) untuk paket pelajaran, dan langsung menampilkan tab `'questions'` untuk paket kuis.
  - Memanfaatkan `QuestionSummary` dan `questionTypeLabel` dari Modul 07 untuk merender keempat tipe soal lengkap dengan kunci jawabannya, serta menyediakan tombol **Uji di Mode Pratinjau**.
  - Saat `isPending` bernilai benar, form `useForm` menampilkan kolom `review_note`, pesan galat validasi server (`errors.review_note`), tombol **Minta Revisi**, dan tombol **Setujui Konten**.
- **Breakdown Query & Skema/Transaksi:** Tidak menjalankan query database di sisi klien; pengiriman form memicu `POST` ke `ReviewDetailController::approve()` atau `requestChanges()`.

#### 3. `app/Http/Controllers/Validator/ReferenceDictionaryController.php` `[BARU]`

```php
<?php

namespace App\Http\Controllers\Validator;

use App\Http\Controllers\Controller;
use App\Models\Vocabulary;
use App\Services\DictionaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReferenceDictionaryController extends Controller
{
    public function __construct(private DictionaryService $dictionary)
    {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $query = Vocabulary::dictionary();

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('pasan_word', 'like', "%{$q}%")
                    ->orWhere('indonesian_meaning', 'like', "%{$q}%");
            });
        }

        if (in_array($status, ['draft', 'pending_review', 'approved', 'changes_requested'], true)) {
            $query->where('validation_status', $status);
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

        return Inertia::render('Validator/ReferenceDictionary', [
            'vocabularies' => $vocabularies,
            'filters' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }

    public function approve(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->approve($vocabulary);

        return back()->with('success', 'Entri kamus disetujui dan kini tampil bagi Pelajar.');
    }

    public function requestChanges(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->requestChanges($vocabulary);

        return back()->with('success', 'Entri kamus dikembalikan ke Admin untuk direvisi.');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Validator/ReferenceDictionaryController.php`**
- **Fungsi & Tujuan:** Menyediakan daftar kamus referensi Bahasa Pasan bagi Validator (`/validator/kamus`) lengkap dengan pencarian, penyaringan status, dan aksi persetujuan/revisi entri kamus mandiri.
- **Penjelasan Kode:**
  - `index(Request $request)`: Membaca parameter `?q` dan `?status`, menyusun daftar entri terurut alfabetis *case-insensitive*, dan merender `Validator/ReferenceDictionary`.
  - `approve()` dan `requestChanges()`: Mendelegasikan pembaruan status ke `DictionaryService` tanpa memberi Validator hak mengubah atau menghapus isi entri kata secara langsung.
- **Breakdown Query & Skema/Transaksi:**
  - `Vocabulary::dictionary()` memfilter `first_lesson_id IS NULL` agar kosakata internal materi pelajaran tidak tercampur.
  - Pencarian `$q` dibungkus dalam closure `where(function ($sub) ...)` agar operator `OR` antara `pasan_word` dan `indonesian_meaning` tidak membocorkan scope kamus mandiri maupun filter `validation_status`.
  - Mutasi status dijalankan oleh `DictionaryService::approve()` / `requestChanges()` yang memvalidasi status wajib `pending_review` sebelum mengeksekusi `UPDATE vocabularies`.

#### 4. `resources/js/Pages/Validator/ReferenceDictionary.jsx` `[BARU]`

```jsx
import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Search, CheckCircle2, AlertTriangle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

const STATUS_CHIPS = [
    { key: 'all', label: 'Semua Status' },
    { key: 'pending_review', label: 'Menunggu Tinjauan' },
    { key: 'approved', label: 'Disetujui' },
    { key: 'changes_requested', label: 'Perlu Revisi' },
    { key: 'draft', label: 'Draf' },
];

export default function ReferenceDictionary({ vocabularies, filters }) {
    const [q, setQ] = useState(filters.q || '');

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get('/validator/kamus', { q, status: filters.status }, { preserveState: true, replace: true });
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const decide = (action, id) =>
        router.post(`/validator/kamus/${id}/${action}`, {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Kamus Referensi Validator" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Kamus Referensi Validator
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Periksa entri kamus yang diajukan Admin. Entri yang disetujui langsung tampil di kamus Pelajar.
                    </p>
                </div>

                <div className="space-y-3">
                    <div className="relative">
                        <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <label htmlFor="val_dict_search" className="sr-only">
                            Cari kata Bahasa Pasan atau arti Indonesia
                        </label>
                        <input
                            id="val_dict_search"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari kata Bahasa Pasan atau arti..."
                            className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {STATUS_CHIPS.map((chip) => (
                            <button
                                key={chip.key}
                                type="button"
                                onClick={() =>
                                    router.get(
                                        '/validator/kamus',
                                        { q, status: chip.key },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className={`min-h-11 px-4 rounded-[10px] text-sm font-bold border ${filters.status === chip.key
                                    ? 'bg-brand text-white border-brand-lip'
                                    : 'bg-surface text-ink-soft border-border-control hover:bg-surface-soft'
                                    }`}
                            >
                                {chip.label}
                            </button>
                        ))}
                    </div>
                </div>

                {vocabularies.length === 0 ? (
                    <EmptyState
                        title="Belum ada entri kamus"
                        description="Entri akan muncul di sini setelah Admin menambahkan dan mengajukannya."
                    />
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        {vocabularies.map((v) => (
                            <article key={v.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h2 className="font-bold text-lg text-ink">{v.pasan_word}</h2>
                                        <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                    </div>
                                    <StatusBadge status={v.validation_status} />
                                </div>
                                {v.source_note && <p className="text-xs text-ink-soft">{v.source_note}</p>}
                                {v.validation_status === 'pending_review' && (
                                    <div className="flex flex-wrap gap-2 justify-end">
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => decide('request-changes', v.id)}
                                            className="min-h-11 px-3 text-xs"
                                        >
                                            <AlertTriangle className="w-3.5 h-3.5 text-brand" aria-hidden="true" />
                                            <span>Minta Revisi</span>
                                        </TactileButton>
                                        <TactileButton
                                            variant="success"
                                            onClick={() => decide('approve', v.id)}
                                            className="min-h-11 px-3 text-xs"
                                        >
                                            <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Setujui</span>
                                        </TactileButton>
                                    </div>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Validator/ReferenceDictionary.jsx`**
- **Fungsi & Tujuan:** Antarmuka Kamus Referensi Validator untuk mencari kata, memfilter status entri, serta menyetujui atau meminta revisi entri berstatus `pending_review`.
- **Penjelasan Kode:**
  - Pencarian `q` memakai *debounce* 300ms dengan `preserveState: true, replace: true` agar mengetik tidak memicu permintaan berlebihan dan mempertahankan filter `status`.
  - Tombol **Minta Revisi** dan **Setujui** (`min-h-11`) hanya muncul pada entri berstatus `pending_review` dan mempertahankan posisi gulir (`preserveScroll: true`).
- **Breakdown Query & Skema/Transaksi:** Komponen klien ini mengirim parameter query `GET /validator/kamus` atau aksi `POST /validator/kamus/{id}/{action}` yang ditangani oleh `ReferenceDictionaryController`.

### Checkpoint Verifikasi

Periksa sintaks PHP kedua controller pada Task 9.3:

```bash
php -l app/Http/Controllers/Validator/ReviewDetailController.php
php -l app/Http/Controllers/Validator/ReferenceDictionaryController.php
```

**Penjelasan Kode — Pemeriksaan Sintaks Task 9.3**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks pada `ReviewDetailController` dan `ReferenceDictionaryController`.
- **Penjelasan Kode:**
  - `php -l` melakukan pemeriksaan parser pada kedua controller.
- **Breakdown Query & Skema/Transaksi:** Tidak ada eksekusi SQL maupun mutasi database.

---

## Task 9.4: Mode Pratinjau Stateless (`/preview`)

### Tujuan dan Konsep

**Mode Pratinjau (`/preview`)** memungkinkan Admin dan Validator menyimulasikan alur belajar Pelajar—jalur zig-zag unit, materi, keempat komponen soal (`MultipleChoice`, `WordOrder`, `MatchingPairs`, `FillBlank`), kalkulasi skor, hingga simulasi daftar rekomendasi remedial—dengan satu hukum mutlak: **100% *stateless***. `PreviewController` meminjam `ScoringService` di memori PHP dan mengembalikan hasil via flash session `preview_result` tanpa pernah melakukan `INSERT` atau `UPDATE` ke `lesson_attempts`, `quiz_attempts`, `learner_lesson_progress`, `remedial_assignments`, maupun `xp_transactions`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]` *(tambahkan `'preview_result'` di array `'flash'`)*
- `app/Http/Controllers/PreviewController.php` `[BARU]`
- `resources/js/Pages/Preview/PreviewPath.jsx` `[BARU]`
- `resources/js/Pages/Preview/PreviewLesson.jsx` `[BARU]`
- `resources/js/Pages/Preview/PreviewQuiz.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`

Buka `app/Http/Middleware/HandleInertiaRequests.php`, lalu tambahkan kunci `'preview_result'` tepat di bawah `'quiz_result'` pada array `'flash'` di method `share()`:

```php
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'lesson_feedback' => fn () => $request->session()->get('lesson_feedback'),
                'lesson_result' => fn () => $request->session()->get('lesson_result'),
                'quiz_result' => fn () => $request->session()->get('quiz_result'),
                // + TAMBAHKAN flash key preview_result untuk hasil simulasi Mode Pratinjau stateless
                'preview_result' => fn () => $request->session()->get('preview_result'),
            ],
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (penambahan `preview_result`)**
- **Fungsi & Tujuan:** Membagikan payload hasil evaluasi simulasi dari `PreviewController` ke `PreviewLesson.jsx` dan `PreviewQuiz.jsx` lewat `flash.preview_result` tanpa penyimpanan database.
- **Penjelasan Kode:**
  - Closure `'preview_result' => fn () => $request->session()->get('preview_result')` dievaluasi *lazy* saat Inertia merender halaman setelah `back()->with('preview_result', [...])`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query atau tabel baru; data hasil simulasi hanya hidup sekali pakai di session PHP.

#### 2. `app/Http/Controllers/PreviewController.php` `[BARU]`

```php
<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Services\ScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PreviewController extends Controller
{
    public function __construct(private ScoringService $scoringService)
    {
    }

    public function path(Request $request): Response
    {
        $filter = $request->query('filter', 'all');
        $onlyPublished = $filter === 'published';

        $units = Unit::with([
            'lessons' => function ($q) use ($onlyPublished) {
                $q->orderBy('order_number');
                if ($onlyPublished) {
                    $q->where('status', ContentStatus::Published);
                }
            },
            'quiz',
        ])
            ->orderBy('order_number')
            ->get()
            ->map(function (Unit $unit) use ($onlyPublished) {
                $quiz = $unit->quiz;
                if ($onlyPublished && $quiz && $quiz->status !== ContentStatus::Published) {
                    $quiz = null;
                }

                return [
                    'id' => $unit->id,
                    'title' => $unit->title,
                    'description' => $unit->description,
                    'order_number' => $unit->order_number,
                    'lessons' => $unit->lessons->map(fn (Lesson $lesson) => [
                        'id' => $lesson->id,
                        'title' => $lesson->title,
                        'order_number' => $lesson->order_number,
                        'status' => $lesson->status->value,
                        'content_version' => $lesson->content_version,
                    ])->values(),
                    'quiz' => $quiz ? [
                        'id' => $quiz->id,
                        'title' => $quiz->title,
                        'status' => $quiz->status->value,
                    ] : null,
                ];
            })->values();

        return Inertia::render('Preview/PreviewPath', [
            'units' => $units,
            'filter' => $onlyPublished ? 'published' : 'all',
        ]);
    }

    public function showLesson(Lesson $lesson): Response
    {
        $lesson->load([
            'unit:id,title,order_number',
            'activities' => fn ($q) => $q->orderBy('order_number'),
            'activities.material.vocabularies',
            'activities.material.examples',
            'activities.questions' => fn ($q) => $q->orderBy('order_number'),
        ]);

        return Inertia::render('Preview/PreviewLesson', [
            'lesson' => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'status' => $lesson->status->value,
                'unit_title' => $lesson->unit?->title,
            ],
            'activities' => $lesson->activities->map(fn (LessonActivity $act) => [
                'id' => $act->id,
                'activity_type' => $act->activity_type->value,
                'title' => $act->title,
                'instruction' => $act->instruction,
                'order_number' => $act->order_number,
                'material' => $act->material ? [
                    'content' => $act->material->content,
                    'explanation' => $act->material->explanation,
                    'vocabularies' => $act->material->vocabularies->map(fn ($v) => [
                        'id' => $v->id,
                        'pasan_word' => $v->pasan_word,
                        'indonesian_meaning' => $v->indonesian_meaning,
                    ])->values(),
                    'examples' => $act->material->examples->map(fn ($ex) => [
                        'id' => $ex->id,
                        'pasan_text' => $ex->pasan_text,
                        'indonesian_translation' => $ex->indonesian_translation,
                    ])->values(),
                ] : null,
                'questions' => $act->questions->map(fn (LessonQuestion $q) => [
                    'id' => $q->id,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'points' => $q->points,
                    'order_number' => $q->order_number,
                ])->values(),
            ])->values(),
        ]);
    }

    public function evaluateLesson(Request $request, Lesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'responses' => ['array'],
        ]);

        $lesson->load('activities.questions.answerKey');
        $questions = $lesson->activities->flatMap(fn (LessonActivity $a) => $a->questions);

        $responses = $validated['responses'] ?? [];
        $maxPoints = 0.0;
        $earnedPoints = 0.0;
        $items = [];

        foreach ($questions as $question) {
            $resp = $responses[$question->id] ?? [];
            $grade = $this->scoringService->gradeQuestion($question, is_array($resp) ? $resp : []);
            $maxPoints += (float) $question->points;
            $earnedPoints += (float) $grade['earned_points'];

            $items[] = [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'is_correct' => $grade['is_correct'],
                'earned_points' => $grade['earned_points'],
                'max_points' => (float) $question->points,
                'explanation' => $question->explanation,
            ];
        }

        $score = $questions->isEmpty() ? 100.0 : $this->scoringService->calculatePercentage($earnedPoints, $maxPoints);

        return back()->with('preview_result', [
            'score' => $score,
            'passed' => $score >= 75.0,
            'items' => $items,
        ]);
    }

    public function showQuiz(Unit $unit): Response
    {
        $quiz = $unit->quiz()->with([
            'questions' => fn ($q) => $q->orderBy('order_number'),
            'questions.primaryLesson:id,title,order_number',
        ])->firstOrFail();

        return Inertia::render('Preview/PreviewQuiz', [
            'unit' => [
                'id' => $unit->id,
                'title' => $unit->title,
                'order_number' => $unit->order_number,
            ],
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'status' => $quiz->status->value,
                'passing_score' => $quiz->passing_score,
            ],
            'questions' => $quiz->questions->map(fn (QuizQuestion $q) => [
                'id' => $q->id,
                'question_type' => $q->question_type->value,
                'question_text' => $q->question_text,
                'question_data' => $q->question_data,
                'points' => $q->points,
                'order_number' => $q->order_number,
                'primary_lesson_title' => $q->primaryLesson?->title,
            ])->values(),
        ]);
    }

    public function evaluateQuiz(Request $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'responses' => ['array'],
        ]);

        $quiz = $unit->quiz()->with(['questions.answerKey', 'questions.primaryLesson:id,title,order_number'])->firstOrFail();
        $responses = $validated['responses'] ?? [];

        $maxPoints = 0.0;
        $earnedPoints = 0.0;
        $items = [];
        $errorsByLesson = [];

        foreach ($quiz->questions as $question) {
            $resp = $responses[$question->id] ?? [];
            $grade = $this->scoringService->gradeQuestion($question, is_array($resp) ? $resp : []);
            $maxPoints += (float) $question->points;
            $earnedPoints += (float) $grade['earned_points'];

            if (! $grade['is_correct'] && $question->primaryLesson) {
                $lid = $question->primaryLesson->id;
                if (! isset($errorsByLesson[$lid])) {
                    $errorsByLesson[$lid] = [
                        'lesson_id' => $lid,
                        'lesson_title' => $question->primaryLesson->title,
                        'order_number' => $question->primaryLesson->order_number,
                        'error_count' => 0,
                    ];
                }
                $errorsByLesson[$lid]['error_count']++;
            }

            $items[] = [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'is_correct' => $grade['is_correct'],
                'earned_points' => $grade['earned_points'],
                'max_points' => (float) $question->points,
                'explanation' => $question->explanation,
            ];
        }

        $score = $this->scoringService->calculatePercentage($earnedPoints, $maxPoints);
        $passed = $score >= (float) $quiz->passing_score;

        $simulatedRemedials = [];
        if (! $passed) {
            $simulatedRemedials = collect($errorsByLesson)
                ->sort(fn ($a, $b) => $b['error_count'] !== $a['error_count']
                    ? $b['error_count'] <=> $a['error_count']
                    : $a['order_number'] <=> $b['order_number'])
                ->take(3)
                ->values()
                ->toArray();
        }

        return back()->with('preview_result', [
            'score' => $score,
            'passed' => $passed,
            'items' => $items,
            'simulated_remedials' => $simulatedRemedials,
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/PreviewController.php`**
- **Fungsi & Tujuan:** Menggerakkan seluruh endpoint Mode Pratinjau (`/preview`) untuk Admin dan Validator secara 100% *stateless*—mulai dari jalur belajar, simulasi pelajaran, hingga simulasi kuis bagian beserta rekomendasi remedial.
- **Penjelasan Kode:**
  - `path()`: Memetakan seluruh unit, pelajaran, dan kuis beserta filter opsional `?filter=published` untuk menyembunyikan konten yang belum terbit saat ingin melihat tampilan Pelajar.
  - `showLesson()` & `showQuiz()`: Memuat aktivitas/soal tanpa kunci jawaban agar simulasi terasa nyata saat diisi.
  - `evaluateLesson()` & `evaluateQuiz()`: Meminjam `ScoringService` untuk menilai seluruh jawaban di memori PHP, lalu pada `evaluateQuiz()` menyusun `simulated_remedials` maksimal 3 pelajaran urut `error_count DESC` lalu `order_number ASC` jika skor belum mencapai `passing_score`.
- **Breakdown Query & Skema/Transaksi:**
  - **Nol `INSERT`/`UPDATE` dan nol transaksi DB:** Tidak ada model penulisan progres (`LessonAttempt`, `QuizAttempt`, `LearnerLessonProgress`, `RemedialAssignment`, `XpTransaction`) yang dipanggil.
  - **Isolasi `answerKey`:** `showLesson()` dan `showQuiz()` tidak memuat relasi `answerKey`; kunci jawaban baru dimuat di server pada `evaluateLesson()` dan `evaluateQuiz()`.

#### 3. `resources/js/Pages/Preview/PreviewPath.jsx` `[BARU]`

```jsx
import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Play, Check, Clock, Trophy, Star, Eye, Layers } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import EmptyState from '../../Components/UI/EmptyState';

const ZIGZAG_OFFSETS = ['translate-x-0', 'sm:translate-x-10', 'sm:-translate-x-8', 'sm:translate-x-8', 'translate-x-0'];

function PreviewLessonNode({ unitOrder, lesson, index }) {
    const offset = ZIGZAG_OFFSETS[index % ZIGZAG_OFFSETS.length];
    const isPublished = lesson.status === 'published';

    return (
        <div className={`flex flex-col items-center text-center max-w-[240px] ${offset}`}>
            {isPublished ? (
                <div className="flex flex-col items-center gap-2">
                    <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                        SIMULASI
                    </span>
                    <Link
                        href={`/preview/lessons/${lesson.id}`}
                        aria-label={`Simulasi Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title}`}
                        className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                    >
                        <Play className="w-8 h-8 text-ink fill-ink ml-0.5" aria-hidden="true" />
                    </Link>
                </div>
            ) : (
                <Link
                    href={`/preview/lessons/${lesson.id}`}
                    aria-label={`Simulasi Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title}`}
                    className="w-[72px] h-[72px] rounded-full bg-surface border-2 border-dashed border-accent-border flex items-center justify-center text-ink hover:bg-accent-tint transition-colors"
                >
                    {lesson.status === 'approved' ? (
                        <Check className="w-7 h-7 text-success" aria-hidden="true" />
                    ) : (
                        <Clock className="w-6 h-6 text-ink-soft" aria-hidden="true" />
                    )}
                </Link>
            )}

            <p className="mt-2.5 text-xs font-bold text-ink-soft">
                Pelajaran {unitOrder}.{lesson.order_number} (v{lesson.content_version})
            </p>
            <p className="text-sm font-bold text-ink leading-snug">{lesson.title}</p>
            <div className="mt-1.5">
                <StatusBadge status={lesson.status} />
            </div>
        </div>
    );
}

export default function PreviewPath({ units, filter }) {
    const totalLessons = units.reduce((acc, u) => acc + u.lessons.length, 0);
    const publishedLessons = units.reduce(
        (acc, u) => acc + u.lessons.filter((l) => l.status === 'published').length,
        0
    );

    const previewControls = (
        <div className="flex items-center gap-1.5">
            <button
                type="button"
                onClick={() => router.get('/preview', { filter: 'all' })}
                className={`min-h-11 px-3 rounded-[10px] text-xs font-bold border ${
                    filter === 'all' ? 'bg-ink text-canvas border-ink' : 'bg-surface text-ink border-accent-border'
                }`}
            >
                Semua Status
            </button>
            <button
                type="button"
                onClick={() => router.get('/preview', { filter: 'published' })}
                className={`min-h-11 px-3 rounded-[10px] text-xs font-bold border ${
                    filter === 'published' ? 'bg-ink text-canvas border-ink' : 'bg-surface text-ink border-accent-border'
                }`}
            >
                Hanya Terbit
            </button>
        </div>
    );

    const rightRail = (
        <div className="space-y-4">
            <div className="bg-accent-tint border-2 border-accent-border rounded-[20px] shadow-focal p-5 space-y-2.5">
                <div className="flex items-center gap-2 text-ink font-display font-bold text-lg">
                    <Eye className="w-5 h-5 shrink-0" aria-hidden="true" />
                    <span>Tentang Mode Pratinjau</span>
                </div>
                <p className="text-sm text-ink-soft leading-relaxed">
                    Tata letak di halaman ini mengikuti jalur belajar Pelajar. Anda dapat mencoba pelajaran maupun kuis status apa pun tanpa batasan kunci urutan dan tanpa mengubah basis data.
                </p>
            </div>

            <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                <div className="flex items-center gap-2 font-display font-bold text-base text-ink">
                    <Layers className="w-4 h-4 text-brand" aria-hidden="true" />
                    <span>Ringkasan Kurikulum</span>
                </div>
                <dl className="grid grid-cols-2 gap-2.5 text-sm">
                    <div className="p-3 rounded-[12px] bg-surface-soft border border-border-subtle">
                        <dt className="text-xs text-ink-soft">Ditampilkan</dt>
                        <dd className="font-display text-2xl font-bold text-ink mt-0.5">{totalLessons}</dd>
                    </div>
                    <div className="p-3 rounded-[12px] bg-success-tint border border-success">
                        <dt className="text-xs text-ink-soft">Sudah Terbit</dt>
                        <dd className="font-display text-2xl font-bold text-ink mt-0.5">{publishedLessons}</dd>
                    </div>
                </dl>
            </div>
        </div>
    );

    return (
        <AppLayout isPreview previewControls={previewControls} rightRail={rightRail}>
            <Head title="Mode Pratinjau Jalur Belajar" />

            <div className="space-y-8">
                <div>
                    <h1 className="font-display text-[24px] sm:text-[26px] lg:text-[28px] font-bold text-ink">
                        Jalur Belajar Bahasa Pasan (Pratinjau)
                    </h1>
                    <p className="text-sm sm:text-[15px] text-ink-soft mt-1">
                        Klik butir pelajaran atau piala Kuis Bagian mana saja untuk menguji materi dan penilaian tanpa menyimpan progres.
                    </p>
                </div>

                {units.length === 0 ? (
                    <EmptyState
                        title="Belum ada konten pada filter ini"
                        description="Ubah filter ke Semua Status untuk melihat pelajaran yang masih berstatus Draf atau Menunggu Tinjauan."
                    />
                ) : (
                    <div className="space-y-10">
                        {units.map((unit) => (
                            <section key={unit.id} className="space-y-6">
                                <div className="tactile-brand rounded-[20px] p-5 sm:p-6">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="space-y-1 max-w-xl">
                                            <p className="text-xs font-bold uppercase tracking-[0.08em] text-white/90">
                                                BAGIAN {unit.order_number}
                                            </p>
                                            <h2 className="font-display text-xl sm:text-[22px] font-bold text-white leading-snug">
                                                {unit.title}
                                            </h2>
                                            {unit.description && (
                                                <p className="text-sm text-white/90 leading-relaxed">
                                                    {unit.description}
                                                </p>
                                            )}
                                        </div>

                                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] bg-white/15 border border-white/25 text-xs font-bold text-white shrink-0">
                                            <Star className="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Pratinjau Bebas</span>
                                        </span>
                                    </div>
                                </div>

                                <div className="flex flex-col items-center gap-7 py-2">
                                    {unit.lessons.length === 0 ? (
                                        <p className="text-sm text-ink-soft py-2">
                                            Belum ada pelajaran yang cocok dengan filter aktif di bagian ini.
                                        </p>
                                    ) : (
                                        unit.lessons.map((lesson, idx) => (
                                            <PreviewLessonNode
                                                key={lesson.id}
                                                unitOrder={unit.order_number}
                                                lesson={lesson}
                                                index={idx}
                                            />
                                        ))
                                    )}

                                    {unit.quiz && (
                                        <div className="flex flex-col items-center text-center max-w-[240px] pt-2">
                                            <div className="flex flex-col items-center gap-2">
                                                <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                                                    SIMULASI KUIS
                                                </span>
                                                <Link
                                                    href={`/preview/quizzes/${unit.id}`}
                                                    aria-label={`Simulasi ${unit.quiz.title}`}
                                                    className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                                                >
                                                    <Trophy className="w-8 h-8 text-ink" aria-hidden="true" />
                                                </Link>
                                            </div>
                                            <p className="mt-2.5 text-xs font-bold text-ink-soft">
                                                Evaluasi Bagian {unit.order_number}
                                            </p>
                                            <p className="text-sm font-bold text-ink">{unit.quiz.title}</p>
                                            <div className="mt-1.5">
                                                <StatusBadge status={unit.quiz.status} />
                                            </div>
                                        </div>
                                    )}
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

**Penjelasan Kode — `resources/js/Pages/Preview/PreviewPath.jsx`**
- **Fungsi & Tujuan:** Menampilkan replika jalur belajar zig-zag Pelajar di `/preview` beserta banner Mode Pratinjau, filter status, dan ringkasan kurikulum di `rightRail`.
- **Penjelasan Kode:**
  - `PreviewLessonNode` memakai posisi `ZIGZAG_OFFSETS` yang sama dengan jalur Pelajar: simpul `published` berikon `Play` besar (`84×84px`), sedangkan status lain memakai lingkaran putus-putus (`72×72px`) dengan ikon `Check` (`approved`) atau `Clock`.
  - Meneruskan `isPreview`, `previewControls` (**Semua Status** vs **Hanya Terbit**), dan `rightRail` ke `AppLayout`.
- **Breakdown Query & Skema/Transaksi:** Tidak ada query atau penulisan DB dari klien; tombol filter hanya memicu navigasi `GET /preview?filter=...`.

#### 4. `resources/js/Pages/Preview/PreviewLesson.jsx` `[BARU]`

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { BookOpen, RotateCcw } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';
import EmptyState from '../../Components/UI/EmptyState';

export default function PreviewLesson({ lesson, activities }) {
    const { flash } = usePage().props;
    const previewResult = flash?.preview_result;
    const [stepIndex, setStepIndex] = useState(0);
    const [responses, setResponses] = useState({});

    const totalSteps = activities.length;
    const current = activities[stepIndex];

    const handleEvaluate = () => {
        router.post(`/preview/lessons/${lesson.id}/evaluate`, { responses }, { preserveScroll: true });
    };

    const renderQuestion = (q) => {
        const props = {
            question: q,
            value: responses[q.id],
            onChange: (val) => setResponses({ ...responses, [q.id]: val }),
        };

        if (q.question_type === 'word_order') return <WordOrder key={q.id} {...props} />;
        if (q.question_type === 'matching') return <MatchingPairs key={q.id} {...props} />;
        if (q.question_type === 'fill_blank') return <FillBlank key={q.id} {...props} />;
        return <MultipleChoice key={q.id} {...props} />;
    };

    return (
        <FocusLayout
            isPreview
            closeHref="/preview"
            progressValue={previewResult ? totalSteps : totalSteps > 0 ? stepIndex + 1 : 1}
            progressMax={Math.max(1, totalSteps)}
            progressTone="accent"
            progressLabel={totalSteps > 0 ? `Aktivitas ${stepIndex + 1} / ${totalSteps}` : 'Kosong'}
        >
            <Head title={`Pratinjau: ${lesson.title}`} />

            {totalSteps === 0 ? (
                <EmptyState
                    title="Belum ada aktivitas di pelajaran ini"
                    description="Tambahkan materi atau latihan di Editor Pelajaran Admin terlebih dahulu."
                    actionLabel="Kembali ke Pratinjau"
                    actionHref="/preview"
                />
            ) : previewResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={previewResult.passed ? 'passed' : 'failed'}
                            labelOverride={
                                previewResult.passed
                                    ? 'Simulasi Lulus (Tidak Disimpan)'
                                    : 'Simulasi Belum Lulus (Min. 75)'
                            }
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">{previewResult.score} / 100</h1>
                    </div>

                    <div className="space-y-2.5">
                        <h2 className="font-display text-lg font-bold text-ink">Pembahasan Simulasi Soal</h2>
                        {previewResult.items.map((item, idx) => (
                            <div
                                key={item.question_id}
                                className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle space-y-1"
                            >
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

                    <div className="flex flex-wrap justify-center gap-3 pt-2">
                        <TactileButton
                            variant="accent"
                            onClick={() => router.visit(`/preview/lessons/${lesson.id}`)}
                        >
                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                            <span>Ulangi Simulasi</span>
                        </TactileButton>
                        <TactileButton variant="neutral" href="/preview">
                            Kembali ke Pratinjau
                        </TactileButton>
                    </div>
                </div>
            ) : (
                <div className="space-y-6">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            {lesson.unit_title} | {lesson.title}
                        </p>
                        <h1 className="font-display text-2xl font-bold text-ink mt-1">{current.title}</h1>
                        {current.instruction && (
                            <p className="text-sm text-ink-soft mt-1">{current.instruction}</p>
                        )}
                    </div>

                    {current.activity_type === 'material' ? (
                        <div className="bg-surface border border-border-subtle rounded-[20px] p-6 space-y-5">
                            <div className="flex items-center gap-2 text-brand font-bold text-sm">
                                <BookOpen className="w-4 h-4" aria-hidden="true" />
                                <span>Materi Singkat</span>
                            </div>

                            <p className="text-base text-ink leading-relaxed whitespace-pre-line">
                                {current.material?.content || '(Materi sedang dilengkapi.)'}
                            </p>

                            {current.material?.explanation && (
                                <div className="p-4 rounded-[12px] bg-surface-soft border border-border-subtle text-sm text-ink-soft">
                                    <strong className="text-ink">Catatan:</strong> {current.material.explanation}
                                </div>
                            )}

                            {current.material?.vocabularies?.length > 0 && (
                                <div className="space-y-2">
                                    <h2 className="font-display text-base font-bold text-ink">Kosakata Kunci</h2>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        {current.material.vocabularies.map((v) => (
                                            <div key={v.id} className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle">
                                                <p className="font-bold text-ink">{v.pasan_word}</p>
                                                <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {current.material?.examples?.length > 0 && (
                                <div className="space-y-2">
                                    <h2 className="font-display text-base font-bold text-ink">Contoh Kalimat</h2>
                                    <div className="space-y-2">
                                        {current.material.examples.map((ex) => (
                                            <div key={ex.id} className="p-3.5 rounded-[12px] bg-surface-highlight border border-border-subtle">
                                                <p className="font-bold text-ink">{ex.pasan_text}</p>
                                                <p className="text-sm text-ink-soft">{ex.indonesian_translation}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="space-y-4">
                            {current.questions.map((q, idx) => (
                                <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4">
                                    <span className="text-xs font-bold text-ink-soft">
                                        Soal {idx + 1} ({q.points} poin)
                                    </span>
                                    <p className="font-semibold text-base text-ink">{q.question_text}</p>
                                    {renderQuestion(q)}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="flex flex-wrap justify-between gap-3 pt-2">
                        <TactileButton
                            variant="neutral"
                            disabled={stepIndex === 0}
                            onClick={() => setStepIndex(Math.max(0, stepIndex - 1))}
                        >
                            Sebelumnya
                        </TactileButton>

                        {stepIndex < totalSteps - 1 ? (
                            <TactileButton variant="success" onClick={() => setStepIndex(stepIndex + 1)}>
                                Lanjut ke Aktivitas Berikutnya
                            </TactileButton>
                        ) : (
                            <TactileButton variant="accent" onClick={handleEvaluate}>
                                Hitung Simulasi Nilai
                            </TactileButton>
                        )}
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Preview/PreviewLesson.jsx`**
- **Fungsi & Tujuan:** Menyimulasikan pemutaran satu pelajaran bertahap per aktivitas di dalam `FocusLayout` Mode Pratinjau, lengkap dengan penilaian dan pembahasan tiap soal.
- **Penjelasan Kode:**
  - Menyimpan jawaban sementara di state React `responses` dan mengirimnya ke `POST /preview/lessons/{id}/evaluate` saat tombol **Hitung Simulasi Nilai** ditekan.
  - Merender hasil dari `flash?.preview_result` dengan label eksplisit `(Tidak Disimpan)` agar pengguna yakin simulasi tidak memengaruhi database.
- **Breakdown Query & Skema/Transaksi:** Seluruh state aktivitas dan jawaban bertahan hanya di memori komponen React hingga dikirim ke endpoint *stateless* `PreviewController::evaluateLesson()`.

#### 5. `resources/js/Pages/Preview/PreviewQuiz.jsx` `[BARU]`

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, RotateCcw } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';
import EmptyState from '../../Components/UI/EmptyState';

export default function PreviewQuiz({ unit, quiz, questions }) {
    const { flash } = usePage().props;
    const previewResult = flash?.preview_result;
    const [responses, setResponses] = useState({});

    const answeredCount = questions.filter((q) => Boolean(responses[q.id])).length;

    const renderQuestion = (q) => {
        const props = {
            question: q,
            value: responses[q.id],
            onChange: (val) => setResponses({ ...responses, [q.id]: val }),
        };

        if (q.question_type === 'word_order') return <WordOrder {...props} />;
        if (q.question_type === 'matching') return <MatchingPairs {...props} />;
        if (q.question_type === 'fill_blank') return <FillBlank {...props} />;
        return <MultipleChoice {...props} />;
    };

    return (
        <FocusLayout
            isPreview
            closeHref="/preview"
            progressValue={previewResult ? questions.length : answeredCount}
            progressMax={Math.max(1, questions.length)}
            progressTone="accent"
            progressLabel={`${answeredCount} / ${questions.length} terjawab`}
        >
            <Head title={`Pratinjau: ${quiz.title}`} />

            {questions.length === 0 ? (
                <EmptyState
                    title="Belum ada soal pada Kuis Bagian ini"
                    description="Tambahkan 15 sampai 20 soal pada Manajemen Kuis Bagian Admin."
                    actionLabel="Kembali ke Pratinjau"
                    actionHref="/preview"
                />
            ) : previewResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={previewResult.passed ? 'passed' : 'failed'}
                            labelOverride={
                                previewResult.passed
                                    ? 'Simulasi Lulus Kuis Bagian (Tidak Disimpan)'
                                    : 'Simulasi Belum Lulus Kuis Bagian'
                            }
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">{previewResult.score} / 100</h1>
                    </div>

                    {previewResult.simulated_remedials?.length > 0 && (
                        <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-5 space-y-3">
                            <div className="flex items-center gap-2 font-display font-bold text-lg text-ink">
                                <AlertTriangle className="w-5 h-5" aria-hidden="true" />
                                <span>Simulasi Rekomendasi Remedial (Maks. 3 Pelajaran)</span>
                            </div>
                            <div className="space-y-2">
                                {previewResult.simulated_remedials.map((r, idx) => (
                                    <div
                                        key={r.lesson_id}
                                        className="bg-surface border border-accent-border rounded-[12px] p-3.5 flex items-center justify-between gap-2"
                                    >
                                        <div>
                                            <p className="text-xs font-bold text-ink-soft">
                                                Prioritas #{idx + 1} | {r.error_count} kesalahan
                                            </p>
                                            <p className="font-bold text-ink">{r.lesson_title}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="space-y-2.5">
                        <h2 className="font-display text-lg font-bold text-ink">Pembahasan Simulasi Jawaban</h2>
                        {previewResult.items?.map((item, idx) => (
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

                    <div className="flex flex-wrap justify-center gap-3">
                        <TactileButton variant="accent" onClick={() => router.visit(`/preview/quizzes/${unit.id}`)}>
                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                            <span>Ulangi Simulasi</span>
                        </TactileButton>
                        <TactileButton variant="neutral" href="/preview">
                            Kembali ke Pratinjau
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
                            Simulasi {questions.length} soal dengan nilai kelulusan minimal {quiz.passing_score}.
                        </p>
                        <div className="flex flex-wrap gap-1.5 pt-1">
                            {questions.map((q, idx) => (
                                <a
                                    key={q.id}
                                    href={`#preview-quiz-q-${idx + 1}`}
                                    className={`w-9 h-9 rounded-[8px] flex items-center justify-center text-xs font-bold border ${
                                        responses[q.id]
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
                            id={`preview-quiz-q-${idx + 1}`}
                            key={q.id}
                            className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4"
                        >
                            <span className="text-xs font-bold text-ink-soft">
                                Soal {idx + 1} / {questions.length} | Sumber: {q.primary_lesson_title} ({q.points} poin)
                            </span>
                            <p className="font-semibold text-ink">{q.question_text}</p>
                            {renderQuestion(q)}
                        </section>
                    ))}

                    <div className="flex justify-end">
                        <TactileButton
                            variant="accent"
                            onClick={() =>
                                router.post(`/preview/quizzes/${unit.id}/evaluate`, { responses }, { preserveScroll: true })
                            }
                        >
                            Hitung Simulasi Kuis
                        </TactileButton>
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Preview/PreviewQuiz.jsx`**
- **Fungsi & Tujuan:** Menyimulasikan pengerjaan Kuis Bagian (15–20 soal) lengkap dengan navigasi nomor soal, skor akhir, pembahasan, dan pratinjau urutan rekomendasi remedial saat nilai belum lulus.
- **Penjelasan Kode:**
  - Menghitung `answeredCount` untuk bilah progres `FocusLayout`, menandai nomor soal yang sudah diisi dengan warna hijau, serta merender keempat jenis soal.
  - Saat `previewResult.simulated_remedials` tidak kosong, menampilkan daftar maksimal 3 pelajaran prioritas (`Prioritas #{idx + 1} | {r.error_count} kesalahan`).
- **Breakdown Query & Skema/Transaksi:** Tidak ada query SQL dari klien; evaluasi dikirim ke `POST /preview/quizzes/{unit}/evaluate` yang bekerja 100% *stateless* di server.

### Checkpoint Verifikasi

Pastikan `HandleInertiaRequests.php` dan `PreviewController.php` bebas kesalahan sintaks PHP:

```bash
php -l app/Http/Middleware/HandleInertiaRequests.php
php -l app/Http/Controllers/PreviewController.php
```

**Penjelasan Kode — Pemeriksaan Sintaks Task 9.4**
- **Fungsi & Tujuan:** Memastikan middleware Inertia dan controller pratinjau dapat di-parse tanpa galat sebelum didaftarkan di `routes/web.php`.
- **Penjelasan Kode:**
  - Memeriksa sintaks PHP pada dua berkas backend Mode Pratinjau.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query atau mengubah tabel database.

---

## Task 9.5: Rute `/validator/*` & `/preview/*` serta Feature Tests

### Tujuan dan Konsep

Pada Modul 01, rute `validator.*` dan `preview.*` masih berupa placeholder sementara sebelum controller masing-masing selesai dibangun. Setelah seluruh controller Validator (`ReviewQueueController`, `ReviewDetailController`, `ReviewHistoryController`, `ReferenceDictionaryController`) dan `PreviewController` siap, kita mengganti kedua blok placeholder di `routes/web.php` ke implementasi produksi lalu memverifikasinya dengan dua suite Pest: `ContentValidationAndPreviewTest` dan `DictionaryManagementTest`.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` `[UBAH]` *(tambahkan import `use` controller Validator & Preview serta ganti grup placeholder `validator.*` dan `preview.*`)*
- `tests/Feature/ContentValidationAndPreviewTest.php` `[BARU]`
- `tests/Feature/DictionaryManagementTest.php` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `routes/web.php` `[UBAH]`

**a. Tambahkan pernyataan `use` untuk controller Mode Pratinjau dan Panel Validator:**

```php
use App\Http\Controllers\Learner\ProfileController;
use App\Http\Controllers\Learner\QuizController as LearnerQuizController;
// + TAMBAHKAN import controller Mode Pratinjau dan Panel Validator
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\Validator\ReferenceDictionaryController;
use App\Http\Controllers\Validator\ReviewDetailController;
use App\Http\Controllers\Validator\ReviewHistoryController;
use App\Http\Controllers\Validator\ReviewQueueController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
```

**Penjelasan Kode — `routes/web.php` (import controller Validator & Preview)**
- **Fungsi & Tujuan:** Mengimpor seluruh kelas controller Panel Validator dan Mode Pratinjau ke berkas rute utama.
- **Penjelasan Kode:**
  - Mengimpor `PreviewController`, `ReferenceDictionaryController`, `ReviewDetailController`, `ReviewHistoryController`, dan `ReviewQueueController` berdampingan dengan alias controller Admin dan Learner tanpa konflik nama kelas.
- **Breakdown Query & Skema/Transaksi:** Hanya deklarasi namespace PHP tanpa query database.

**b. Ganti grup rute placeholder `validator.*` dengan definisi rute Validator lengkap:**

```php
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile');
});

// + TAMBAHKAN (ganti grup placeholder validator.* dari Modul 01)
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
```

**Penjelasan Kode — `routes/web.php` (grup rute `validator.*`)**
- **Fungsi & Tujuan:** Menghubungkan seluruh 8 endpoint Panel Validator (`/validator/*`) ke controller produksi dengan penjagaan RBAC server.
- **Penjelasan Kode:**
  - Dilindungi middleware `['auth', 'role:validator']`, prefix `/validator`, dan nama rute `validator.`.
  - Mencakup antrean (`queue`), detail tinjauan (`reviews.show`), keputusan (`reviews.approve`, `reviews.request-changes`), riwayat (`history`), dan kamus referensi (`dictionary`, `dictionary.approve`, `dictionary.request-changes`).
- **Breakdown Query & Skema/Transaksi:** Middleware `EnsureUserHasRole` (`role:validator`) membaca `profiles.role` dan `profiles.is_active` sebelum request menyentuh controller; akses oleh `admin` maupun `learner` otomatis mengembalikan HTTP `403`.

**c. Ganti grup rute placeholder `preview.*` dengan definisi rute Mode Pratinjau lengkap:**

```php
    Route::post('/kamus/{vocabulary}/cancel-review', [AdminDictionaryController::class, 'cancelReview'])->name('dictionary.cancel-review');
});

// + TAMBAHKAN (ganti grup placeholder preview.* dari Modul 01)
Route::middleware(['auth', 'role:admin,validator'])->prefix('preview')->name('preview.')->group(function () {
    Route::get('/', [PreviewController::class, 'path'])->name('path');
    Route::get('/lessons/{lesson}', [PreviewController::class, 'showLesson'])->name('lessons.show');
    Route::post('/lessons/{lesson}/evaluate', [PreviewController::class, 'evaluateLesson'])->name('lessons.evaluate');
    Route::get('/quizzes/{unit}', [PreviewController::class, 'showQuiz'])->name('quizzes.show');
    Route::post('/quizzes/{unit}/evaluate', [PreviewController::class, 'evaluateQuiz'])->name('quizzes.evaluate');
});
```

**Penjelasan Kode — `routes/web.php` (grup rute `preview.*`)**
- **Fungsi & Tujuan:** Menghubungkan 5 endpoint Mode Pratinjau (`/preview/*`) ke `PreviewController` khusus bagi `admin` dan `validator`.
- **Penjelasan Kode:**
  - Middleware `['auth', 'role:admin,validator']` membuka akses simulasi untuk kedua peran pengelola konten sambil memblokir `learner` dengan HTTP `403`.
- **Breakdown Query & Skema/Transaksi:** Seluruh endpoint di grup ini bersifat *stateless*; tidak ada query `INSERT` maupun `UPDATE` ke tabel progres Pelajar.

#### 2. `tests/Feature/ContentValidationAndPreviewTest.php` `[BARU]`

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\ContentReview;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonAttempt;
use App\Models\QuizAttempt;
use App\Models\RemedialAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Models\XpTransaction;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;

test('content follows draft -> pending_review -> changes_requested -> approved -> published lifecycle', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $lesson = Lesson::firstOrFail();

    // Admin submits for review
    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/submit-review")
        ->assertRedirect();

    expect($lesson->fresh()->status)->toBe(ContentStatus::PendingReview);

    // Locked while pending_review
    $this->actingAs($admin)
        ->put("/admin/lessons/{$lesson->id}", ['title' => 'Tidak Boleh Ubah'])
        ->assertSessionHasErrors('status');

    // Admin cannot publish unapproved lesson
    $this->actingAs($admin)
        ->post("/admin/lessons/{$lesson->id}/publish")
        ->assertSessionHasErrors('status');

    // Validator cannot publish directly
    $this->actingAs($validator)
        ->post("/admin/lessons/{$lesson->id}/publish")
        ->assertForbidden();

    $review = ContentReview::where('lesson_id', $lesson->id)->firstOrFail();

    // Validator requests changes with note
    $this->actingAs($validator)
        ->post("/validator/reviews/{$review->id}/request-changes", ['review_note' => 'Perbaiki ejaan'])
        ->assertRedirect();

    expect($lesson->fresh()->status)->toBe(ContentStatus::ChangesRequested);

    // Admin resubmits, Validator approves, Admin publishes
    $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/submit-review")->assertRedirect();
    $review2 = ContentReview::where('lesson_id', $lesson->id)
        ->where('status', 'pending')
        ->firstOrFail();

    $this->actingAs($validator)->post("/validator/reviews/{$review2->id}/approve")->assertRedirect();
    expect($lesson->fresh()->status)->toBe(ContentStatus::Approved);

    $this->actingAs($admin)->post("/admin/lessons/{$lesson->id}/publish")->assertRedirect();
    expect($lesson->fresh()->status)->toBe(ContentStatus::Published);
});

test('preview mode is stateless and writes no learner progress, attempts, remedials, or xp', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $validator = User::where('username', 'validator')->firstOrFail();
    $lesson = Lesson::firstOrFail();
    $unit = Unit::findOrFail($lesson->unit_id);

    $activity = $lesson->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Pratinjau',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $question = $activity->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Pertanyaan Pratinjau',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Ya']]],
        'points' => 10,
        'order_number' => 1,
    ]);
    $question->answerKey()->create(['answer_key' => ['correct_option' => 'A']]);

    $this->actingAs($validator);

    $this->get('/preview')->assertOk();
    $this->get("/preview/lessons/{$lesson->id}")->assertOk();
    $this->post("/preview/lessons/{$lesson->id}/evaluate", [
        'responses' => [$question->id => ['selected_option' => 'A']],
    ])->assertSessionHas('preview_result');

    $this->post("/preview/quizzes/{$unit->id}/evaluate", ['responses' => []])
        ->assertSessionHas('preview_result');

    expect(LessonAttempt::count())->toBe(0);
    expect(QuizAttempt::count())->toBe(0);
    expect(LearnerLessonProgress::count())->toBe(0);
    expect(RemedialAssignment::count())->toBe(0);
    expect(XpTransaction::count())->toBe(0);
});
```

**Penjelasan Kode — `tests/Feature/ContentValidationAndPreviewTest.php`**
- **Fungsi & Tujuan:** Menguji siklus status penuh validasi konten (`draft` -> `pending_review` -> `changes_requested` -> `approved` -> `published`), penguncian edit, pemisahan wewenang Admin vs Validator, serta sifat *stateless* Mode Pratinjau.
- **Penjelasan Kode:**
  - Tes 1 memastikan konten `pending_review` terkunci dari edit (`assertSessionHasErrors('status')`), konten non-`approved` tidak dapat diterbitkan Admin, Validator ditolak `403` bila mencoba `publish`, revisi mengembalikan status ke `ChangesRequested`, serta pengajuan ulang hingga `Published`.
  - Tes 2 mengirim simulasi jawaban pelajaran dan kuis lewat `/preview` sebagai `validator`, memeriksa flash `preview_result`, lalu memverifikasi nol baris di tabel progres Pelajar.
- **Breakdown Query & Skema/Transaksi:**
  - Memverifikasi transisi database melalui `$lesson->fresh()->status` dan pencarian baris `ContentReview` berstatus `'pending'`.
  - Lima asersi `::count() === 0` (`LessonAttempt`, `QuizAttempt`, `LearnerLessonProgress`, `RemedialAssignment`, `XpTransaction`) membuktikan tidak ada transaksi tulis ke tabel belajar Pelajar selama evaluasi `/preview`.

#### 3. `tests/Feature/DictionaryManagementTest.php` `[BARU]`

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\User;
use App\Models\Vocabulary;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('admin inputs dictionary entry, validator approves it, and learner sees it alphabetically', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $learner = User::create(['email' => 'kamus@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $learner->id, 'full_name' => 'Pelajar Kamus', 'role' => UserRole::Learner, 'is_active' => true]);

    $this->actingAs($admin)
        ->post('/admin/kamus', ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat', 'source_note' => 'Tuturan umum'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->post('/admin/kamus', ['pasan_word' => 'Aya', 'indonesian_meaning' => 'Ayam'])->assertSessionHasNoErrors();

    $this->post('/admin/kamus', ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat'])
        ->assertSessionHasErrors('indonesian_meaning');

    $entry = Vocabulary::dictionary()->where('pasan_word', 'Tabea')->firstOrFail();
    expect($entry->validation_status)->toBe(ContentStatus::Draft);

    $this->actingAs($learner)->get('/learner/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 0));

    $this->actingAs($admin)->post("/admin/kamus/{$entry->id}/submit-review")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::PendingReview);

    $this->put("/admin/kamus/{$entry->id}", ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam'])
        ->assertSessionHasErrors('status');

    $this->actingAs($validator)->post("/validator/kamus/{$entry->id}/request-changes")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::ChangesRequested);

    $this->actingAs($admin)->post("/admin/kamus/{$entry->id}/submit-review");
    $this->actingAs($validator)->post("/validator/kamus/{$entry->id}/approve")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::Approved);

    $aya = Vocabulary::dictionary()->where('pasan_word', 'Aya')->firstOrFail();
    $this->actingAs($admin)->post("/admin/kamus/{$aya->id}/submit-review");
    $this->actingAs($validator)->post("/validator/kamus/{$aya->id}/approve");

    $this->actingAs($learner)->get('/learner/kamus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Dictionary')
        ->has('vocabularies', 2)
        ->where('vocabularies.0.pasan_word', 'Aya')
        ->where('vocabularies.1.pasan_word', 'Tabea')
        ->where('letters', ['A', 'T'])
    );

    $this->get('/learner/kamus?letter=T')->assertInertia(fn (Assert $page) => $page
        ->has('vocabularies', 1)
        ->where('vocabularies.0.pasan_word', 'Tabea')
    );

    // Mengubah entri yang sudah disetujui mengembalikannya ke Draf dan menyembunyikannya dari Pelajar.
    $this->actingAs($admin)->put("/admin/kamus/{$entry->id}", ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat bapak'])
        ->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::Draft);

    $this->actingAs($learner)->get('/learner/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 1));
});

test('lesson material vocabulary stays out of the dictionary and is removed with its lesson', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", ['activity_type' => 'material', 'title' => 'Materi'])->assertRedirect();
    $activity = $lesson->activities()->firstOrFail();

    $this->put("/admin/activities/{$activity->id}/material", [
        'content' => 'Isi materi',
        'vocabularies' => [['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat']],
    ])->assertSessionHasNoErrors();

    expect(Vocabulary::count())->toBe(1);
    expect(Vocabulary::dictionary()->count())->toBe(0);

    $this->get('/admin/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 0));

    $this->delete("/admin/lessons/{$lesson->id}")->assertSessionHasNoErrors();
    expect(Vocabulary::count())->toBe(0);
});
```

**Penjelasan Kode — `tests/Feature/DictionaryManagementTest.php`**
- **Fungsi & Tujuan:** Memverifikasi alur end-to-end kamus mandiri lintas 3 peran (Admin -> Validator -> Pelajar), pencegahan duplikat, penguncian saat `pending_review`, reset ke `draft` saat entri disetujui disunting ulang, dan isolasi kosakata materi pelajaran.
- **Penjelasan Kode:**
  - Tes 1 menguji penambahan entri (`Tabea`, `Aya`), penolakan duplikat, pengajuan ke Validator, penolakan revisi dan persetujuan oleh Validator, tampilan alfabetis + filter huruf di `/learner/kamus`, serta penyembunyian kembali saat entri disunting.
  - Tes 2 memastikan kosakata yang tersimpan di aktivitas materi tidak muncul di `Vocabulary::dictionary()` dan ikut terhapus saat pelajaran dihapus.
- **Breakdown Query & Skema/Transaksi:**
  - Menguji scope `Vocabulary::dictionary()` (`first_lesson_id IS NULL`) dibandingkan `Vocabulary::count()`, memverifikasi integritas *cascade delete* saat `DELETE /admin/lessons/{id}` dieksekusi, serta memastikan mutasi status tersimpan akurat via `->fresh()->validation_status`.

### Checkpoint Verifikasi

Jalankan kedua tes fitur dan build aset frontend produksi:

```bash
php artisan test --filter=ContentValidationAndPreviewTest
php artisan test --filter=DictionaryManagementTest
npm run build
```

**Penjelasan Kode — Eksekusi Tes Validasi, Kamus, dan Build Produksi**
- **Fungsi & Tujuan:** Memastikan seluruh alur validasi konten, kamus lintas peran, sifat *stateless* Mode Pratinjau, serta kompilasi React + Tailwind CSS v4 berjalan bersih tanpa galat.
- **Penjelasan Kode:**
  - `--filter=ContentValidationAndPreviewTest` dan `--filter=DictionaryManagementTest` menjalankan dua suite fitur baru di atas database SQLite `:memory:`.
  - `npm run build` mengompilasi `AppLayout.jsx`, 3 halaman `Validator/*`, dan 3 halaman `Preview/*` ke `public/build/`.
- **Breakdown Query & Skema/Transaksi:** Tes Pest berjalan di database `:memory:` terisolasi dan memastikan nol penulisan ke tabel belajar saat Mode Pratinjau dijalankan.

Setelah seluruh perintah di atas lulus, lakukan verifikasi manual di browser (`php artisan serve`):

1. **Panel Validator (`/validator` & `/validator/kamus`):**
   - Masuk sebagai `validator` (`password123`), buka `/validator`, lalu klik **Periksa Paket** pada pelajaran atau kuis yang diajukan Admin.
   - Pastikan tab **Materi & Kosakata** dan **Soal & Kunci Jawaban** tampil lengkap, uji **Minta Revisi** (tanpa catatan wajib memicu pesan validasi) dan **Setujui Konten**, lalu pastikan keputusan tercatat di `/validator/riwayat`.
   - Buka `/validator/kamus`, saring status `Menunggu Tinjauan`, lalu uji **Minta Revisi** dan **Setujui** pada entri kamus Admin.
2. **Mode Pratinjau Stateless (`/preview`):**
   - Klik **Mode Pratinjau** (baik dari akun `validator` maupun `admin`), coba filter **Semua Status** vs **Hanya Terbit**, jalankan simulasi pelajaran dan kuis hingga layar hasil, lalu klik **Keluar Pratinjau** untuk memastikan kembali ke beranda peran masing-masing tanpa meninggalkan data progres atau XP di database.

---

[Sebelumnya: Modul 08](./08-inc3b-panel-admin-kuis-kamus-dan-validator.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 10](./10-konsolidasi-pengujian-dan-deployment.md)
