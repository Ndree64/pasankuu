[Sebelumnya: Modul 02](./02-inc1b-kurikulum-soal-dan-seeder-awal.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 04](./04-inc1d-kuis-unit-dan-buka-bagian-berikutnya.md)

# Modul 03 (Increment 1C): Jalur Belajar dan Pelajaran Learner

Pada modul ini, kita menuntaskan irisan vertikal pertama (**Increment 1**) sehingga seorang Pelajar benar-benar bisa mendaftar, masuk ke halaman Jalur Belajar (`/learner`), membuka **Pelajaran 1.1**, membaca dua kartu materi, mengerjakan soal latihan terstruktur, menerima umpan balik langsung per soal, serta lulus atau mengulang pelajaran dengan penyimpanan progres ke database.

Seluruh pembangunan tetap mengikuti batasan **True Vertical Slice**:
1. **Komponen UI & Layout Belajar (`ProgressBar`, `StatusBadge`, `EmptyState`, `AppLayout` v1, `FocusLayout`):** `AppLayout` v1 difokuskan untuk Pelajar terlebih dahulu (hanya menu `Belajar` `/learner`, kartu identitas pengguna, dan tombol keluar — tanpa *pill* XP, tanpa tautan 404 ke Kamus/Profil, dan tanpa menu Admin/Validator maupun banner pratinjau).
2. **`LearningService` v1:** Mode belajar reguler tanpa kolom/logika remedial atau gamifikasi XP (`xp_awarded => 0`, `new_badges => []`).
3. **`LearningPathController` v1 & `LearningPath.jsx` v1:** Menampilkan banner Bagian, simpul zig-zag `LessonNode`, serta kartu `Progres Kurikulum` di `rightRail`.
4. **`LessonController` v1 & `LessonPlayer.jsx`:** Memutar aktivitas materi dan latihan dengan proyeksi kolom eksplisit anti-bocor kunci jawaban.
5. **Rute, Flash & `LessonLearningAndSecurityTest` v1:** Verifikasi otomatis anti-bocor kunci jawaban dan transaksi kelulusan, ditutup dengan uji coba langsung **Pelajaran 1.1** di browser.

Buat branch Git baru di atas `inc-1b-kurikulum-soal` sebelum memulai:

```powershell
git checkout -b inc-1c-lesson-learner
```

**Penjelasan Kode — Branch Git Increment 1C**
- **Fungsi & Tujuan:** Mengisolasi seluruh kode antarmuka dan alur belajar reguler Pelajar pada branch `inc-1c-lesson-learner`.
- **Penjelasan Kode:** `git checkout -b inc-1c-lesson-learner` membuat cabang baru dari posisi akhir Increment 1B agar riwayat perubahan tiap increment tetap bersih.
- **Breakdown Query & Skema/Transaksi:** Tidak ada interaksi database; perintah hanya membuat branch Git lokal.

---

## Task 3.1: Komponen UI & Layout Belajar `[BARU]`

### Tujuan dan Konsep

Untuk merender Jalur Belajar dan Pemutar Pelajaran dengan konsisten sesuai Design System Pasanku, kita menambahkan tiga komponen UI dasar (`ProgressBar`, `StatusBadge`, `EmptyState`) serta dua layout utama:

- **`AppLayout` (v1):** Layout aplikasi dengan *left sidebar* untuk tablet/desktop, *top bar* & *bottom navigation* untuk ponsel, serta slot `rightRail` opsional. Pada versi v1 ini, menu dibatasi khusus pada `Belajar` (`/learner`) dan tombol keluar agar tidak ada tautan buntu (`404`) sebelum Kamus, Profil, Admin, dan Validator dibangun pada increment berikutnya.
- **`FocusLayout`:** Layout sesi belajar bebas distraksi tanpa bilah navigasi samping/bawah; hanya menampilkan tombol tutup (`X`) menuju `closeHref`, bilah progres di bagian atas, serta area konten terpusat (`max-w-[960px]`).

### Berkas yang Dibuat atau Diubah

- `resources/js/Components/UI/ProgressBar.jsx` `[BARU]`
- `resources/js/Components/UI/StatusBadge.jsx` `[BARU]`
- `resources/js/Components/UI/EmptyState.jsx` `[BARU]`
- `resources/js/Layouts/AppLayout.jsx` `[BARU]` *(v1: khusus menu Learner `/learner`)*
- `resources/js/Layouts/FocusLayout.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `resources/js/Components/UI/ProgressBar.jsx` `[BARU]`

```jsx
import React from 'react';

export default function ProgressBar({
    value = 0,
    max = 100,
    tone = 'success',
    label = 'Progres belajar',
    className = '',
}) {
    const percentage = max > 0 ? Math.min(100, Math.max(0, Math.round((value / max) * 100))) : 0;
    const barColor = tone === 'accent' ? 'bg-accent' : 'bg-success';

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuenow={percentage}
            aria-valuemin={0}
            aria-valuemax={100}
            className={`w-full h-3.5 rounded-full bg-surface-soft border border-border-subtle overflow-hidden ${className}`}
        >
            <div
                className={`h-full rounded-full transition-all duration-200 ${barColor}`}
                style={{ width: `${percentage}%` }}
            />
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/ProgressBar.jsx`**
- **Fungsi & Tujuan:** Menampilkan bilah progres persentase yang aksesibel pada `FocusLayout` dan kartu `Progres Kurikulum`.
- **Penjelasan Kode:** Menghitung `percentage` terjepit di rentang `0–100` dengan pengaman `max > 0`, mendukung dua varian token warna (`bg-success` dan `bg-accent`), serta melampirkan atribut ARIA `role="progressbar"`, `aria-valuenow`, `aria-valuemin`, dan `aria-valuemax`.
- **Breakdown Query & Skema/Transaksi:** Komponen tampilan murni di sisi klien; tidak mengakses server atau database.

#### 2. `resources/js/Components/UI/StatusBadge.jsx` `[BARU]`

```jsx
import React from 'react';
import { CheckCircle2, Clock, Pencil, Lock, AlertTriangle, Globe } from 'lucide-react';

const STATUS_MAP = {
    draft: {
        label: 'Draf',
        classes: 'bg-surface-soft text-ink-soft border-border-control',
        Icon: Pencil,
    },
    pending_review: {
        label: 'Menunggu Tinjauan',
        classes: 'bg-accent-tint text-ink border-accent-border',
        Icon: Clock,
    },
    pending: {
        label: 'Menunggu Tinjauan',
        classes: 'bg-accent-tint text-ink border-accent-border',
        Icon: Clock,
    },
    changes_requested: {
        label: 'Perlu Revisi',
        classes: 'bg-brand-tint text-brand border-brand',
        Icon: AlertTriangle,
    },
    approved: {
        label: 'Disetujui',
        classes: 'bg-success-tint text-success border-success',
        Icon: CheckCircle2,
    },
    published: {
        label: 'Terbit',
        classes: 'bg-success text-white border-success-lip',
        Icon: Globe,
    },
    passed: {
        label: 'Lulus',
        classes: 'bg-success-tint text-success border-success',
        Icon: CheckCircle2,
    },
    failed: {
        label: 'Belum Lulus',
        classes: 'bg-brand-tint text-brand border-brand',
        Icon: AlertTriangle,
    },
    locked: {
        label: 'Terkunci',
        classes: 'bg-locked text-ink-soft border-border-control',
        Icon: Lock,
    },
};

export default function StatusBadge({ status, labelOverride = null, className = '' }) {
    const config = STATUS_MAP[status] ?? {
        label: status,
        classes: 'bg-surface-soft text-ink-soft border-border-control',
        Icon: Clock,
    };
    const Icon = config.Icon;

    return (
        <span
            className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[8px] border text-xs font-semibold leading-none whitespace-nowrap ${config.classes} ${className}`}
        >
            <Icon className="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>{labelOverride ?? config.label}</span>
        </span>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/StatusBadge.jsx`**
- **Fungsi & Tujuan:** Menampilkan badge status domain (kelulusan soal/pelajaran maupun status konten) dengan kombinasi warna, teks, dan ikon agar tidak bergantung pada warna saja.
- **Penjelasan Kode:** Memetakan key status di `STATUS_MAP` ke pasangan warna token `@theme`, label Bahasa Indonesia, dan ikon Lucide, serta mendukung `labelOverride` (misalnya `'Tersimpan: Benar'` atau `'Lulus Pelajaran'` pada `LessonPlayer`).
- **Breakdown Query & Skema/Transaksi:** Komponen presentasi murni tanpa panggilan jaringan.

#### 3. `resources/js/Components/UI/EmptyState.jsx` `[BARU]`

```jsx
import React from 'react';
import TactileButton from './TactileButton';

export default function EmptyState({
    title = 'Belum ada data',
    description = 'Data yang diminta belum tersedia saat ini.',
    actionLabel = null,
    actionHref = null,
    onAction = null,
}) {
    return (
        <div className="bg-surface border border-border-subtle rounded-[16px] p-8 text-center flex flex-col items-center gap-3">
            <img
                src="/images/pasanku_app_icon.png"
                alt="Ikon Pasanku"
                width={64}
                height={65}
                className="w-16 h-16 rounded-[12px] object-contain"
            />
            <div className="space-y-1 max-w-md">
                <h2 className="font-display text-lg font-bold text-ink">{title}</h2>
                <p className="text-sm text-ink-soft leading-relaxed">{description}</p>
            </div>
            {actionLabel && (actionHref || onAction) && (
                <div className="pt-2">
                    <TactileButton variant="brand" href={actionHref} onClick={onAction}>
                        {actionLabel}
                    </TactileButton>
                </div>
            )}
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/EmptyState.jsx`**
- **Fungsi & Tujuan:** Menyediakan tampilan kondisi kosong yang konsisten saat daftar unit kurikulum atau daftar aktivitas pelajaran belum tersedia.
- **Penjelasan Kode:** Menampilkan ikon aplikasi `/images/pasanku_app_icon.png`, judul `title`, deskripsi `description`, serta tombol `TactileButton` opsional ketika `actionLabel` dan `actionHref`/`onAction` diberikan.
- **Breakdown Query & Skema/Transaksi:** Komponen UI murni; menggunakan kembali `TactileButton` dari Modul 01.

#### 4. `resources/js/Layouts/AppLayout.jsx` `[BARU]` *(v1)*

```jsx
import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { BookOpen, LogOut, CheckCircle2, AlertCircle } from 'lucide-react';

const LEARNER_NAV_ITEMS = [
    { label: 'Belajar', href: '/learner', match: '/learner', exact: true, Icon: BookOpen },
];

const ROLE_LABELS = {
    learner: 'Pelajar',
    validator: 'Validator',
    admin: 'Admin',
};

function isRouteActive(url, item) {
    const cleanUrl = url.split('?')[0];
    if (item.exact) {
        return cleanUrl === item.match;
    }
    const prefixes = item.matches || [item.match];
    return prefixes.some((prefix) => cleanUrl === prefix || cleanUrl.startsWith(prefix + '/'));
}

export default function AppLayout({ children, rightRail = null }) {
    const { url, props } = usePage();
    const user = props.auth?.user;
    const flash = props.flash || {};
    const role = user?.role || 'learner';

    const handleLogout = () => {
        router.post('/logout');
    };

    return (
        <div className="min-h-screen bg-canvas text-ink flex flex-col md:flex-row">
            {/* Tablet & Desktop Left Sidebar */}
            <aside
                aria-label="Navigasi utama"
                className="hidden md:flex md:flex-col md:w-56 lg:w-[248px] shrink-0 bg-surface border-r border-border-subtle sticky top-0 h-screen"
            >
                <div className="h-16 px-5 flex items-center gap-2.5 border-b border-border-subtle">
                    <Link href="/learner" className="flex items-center gap-2.5 min-h-11">
                        <img
                            src="/images/pasanku_app_icon.png"
                            alt="Ikon Pasanku"
                            width={34}
                            height={35}
                            className="w-8 h-8 rounded-[8px] object-contain"
                        />
                        <span className="font-display font-bold text-xl text-ink">PASANKU</span>
                    </Link>
                </div>

                <div className="flex-1 overflow-y-auto px-3 py-4 space-y-1">
                    <p className="px-3 pb-2 text-[11px] font-bold uppercase tracking-[0.08em] text-ink-soft">
                        BELAJAR PASAN
                    </p>
                    {LEARNER_NAV_ITEMS.map((item) => {
                        const active = isRouteActive(url, item);
                        const Icon = item.Icon;
                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={`flex items-center gap-3 min-h-12 px-3 rounded-[12px] text-[15px] transition-colors ${
                                    active
                                        ? 'bg-surface-highlight text-brand font-bold border border-border-subtle'
                                        : 'text-ink-soft font-medium hover:bg-surface-soft hover:text-ink'
                                }`}
                            >
                                <Icon className="w-5 h-5 shrink-0" aria-hidden="true" />
                                <span>{item.label}</span>
                            </Link>
                        );
                    })}
                </div>

                <div className="p-3 border-t border-border-subtle space-y-2">
                    <div className="px-3 py-2 rounded-[12px] bg-surface-soft border border-border-subtle">
                        <p className="text-sm font-semibold text-ink truncate">{user?.full_name}</p>
                        <span className="text-xs uppercase font-semibold text-ink-soft">
                            {ROLE_LABELS[role] ?? role}
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={handleLogout}
                        className="w-full flex items-center gap-3 min-h-11 px-3 rounded-[12px] text-sm font-semibold text-ink-soft hover:bg-brand-tint hover:text-brand"
                    >
                        <LogOut className="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Keluar</span>
                    </button>
                </div>
            </aside>

            {/* Right Area (Mobile Top Bar + Main Content + Bottom Nav) */}
            <div className="flex-1 flex flex-col min-w-0">
                {/* Mobile Top Bar (< 768px) */}
                <header className="md:hidden sticky top-0 z-20 h-14 px-4 bg-surface border-b border-border-subtle shadow-focal flex items-center justify-between gap-2">
                    <Link href="/learner" className="flex items-center gap-2 min-h-11">
                        <img
                            src="/images/pasanku_app_icon.png"
                            alt="Ikon Pasanku"
                            width={30}
                            height={31}
                            className="w-7 h-7 rounded-[8px] object-contain"
                        />
                        <span className="font-display font-bold text-lg text-ink">PASANKU</span>
                    </Link>

                    <button
                        type="button"
                        onClick={handleLogout}
                        className="inline-flex items-center gap-1 min-h-11 px-2.5 rounded-[12px] text-xs font-semibold text-brand hover:bg-brand-tint"
                    >
                        <LogOut className="w-4 h-4" aria-hidden="true" />
                        <span>Keluar</span>
                    </button>
                </header>

                {/* Main Content Container */}
                <main className="flex-1 w-full max-w-[1280px] mx-auto px-4 md:px-7 py-5 md:py-7 pb-24 md:pb-8">
                    {(flash.success || flash.error) && (
                        <div className={`mb-5 space-y-2 ${rightRail ? 'max-w-[896px]' : 'max-w-[1120px] mx-auto'}`}>
                            {flash.success && (
                                <div
                                    role="status"
                                    className="flex items-center gap-2.5 px-4 py-3 rounded-[12px] bg-success-tint border border-success text-success text-sm font-semibold"
                                >
                                    <CheckCircle2 className="w-5 h-5 shrink-0" aria-hidden="true" />
                                    <span>{flash.success}</span>
                                </div>
                            )}
                            {flash.error && (
                                <div
                                    role="alert"
                                    className="flex items-center gap-2.5 px-4 py-3 rounded-[12px] bg-brand-tint border border-brand text-brand text-sm font-semibold"
                                >
                                    <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                                    <span>{flash.error}</span>
                                </div>
                            )}
                        </div>
                    )}

                    {rightRail ? (
                        <div className="flex flex-col xl:flex-row gap-6 items-start">
                            <div className="w-full max-w-[896px] min-w-0 flex-1">{children}</div>
                            <aside className="w-full xl:w-[360px] shrink-0 space-y-4">
                                {rightRail}
                            </aside>
                        </div>
                    ) : (
                        <div className="w-full max-w-[1120px] mx-auto min-w-0">{children}</div>
                    )}
                </main>
            </div>

            {/* Mobile Bottom Navigation */}
            <nav
                aria-label="Navigasi bawah"
                className="md:hidden fixed bottom-0 inset-x-0 z-30 h-[68px] bg-surface border-t border-border-subtle shadow-focal grid grid-cols-1"
            >
                {LEARNER_NAV_ITEMS.map((item) => {
                    const active = isRouteActive(url, item);
                    const Icon = item.Icon;
                    return (
                        <Link
                            key={item.href}
                            href={item.href}
                            aria-current={active ? 'page' : undefined}
                            className={`flex flex-col items-center justify-center gap-1 min-h-11 px-1 text-[11px] leading-tight ${
                                active ? 'text-brand font-bold bg-surface-highlight' : 'text-ink-soft font-medium'
                            }`}
                        >
                            <Icon className="w-5 h-5 shrink-0" aria-hidden="true" />
                            <span className="truncate max-w-full">{item.label}</span>
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Layouts/AppLayout.jsx` (v1)**
- **Fungsi & Tujuan:** Menyediakan kerangka halaman utama Pelajar yang responsif (sidebar kiri di desktop/tablet, header & bilah navigasi bawah di ponsel, serta slot `rightRail` dan banner flash global).
- **Penjelasan Kode:**
  - Sesuai **Increment 1C**, `LEARNER_NAV_ITEMS` sengaja hanya memuat tautan `Belajar` (`/learner`) tanpa tautan `Kamus` atau `Profil` agar tidak ada menu yang mengarah ke `404` sebelum modulnya dibangun; kartu profil sidebar juga belum menampilkan *pill* `total_xp`, serta konfigurasi menu Admin/Validator dan banner Mode Pratinjau baru ditambahkan pada increment selanjutnya.
  - `handleLogout()` memicu `router.post('/logout')` sesuai rute `POST /logout` Laravel.
- **Breakdown Query & Skema/Transaksi:** Membaca shared props Inertia (`auth.user` dan `flash`) yang dibagikan oleh `HandleInertiaRequests` tanpa query tambahan.

#### 5. `resources/js/Layouts/FocusLayout.jsx` `[BARU]`

```jsx
import React from 'react';
import { Link } from '@inertiajs/react';
import { X, Eye } from 'lucide-react';
import ProgressBar from '../Components/UI/ProgressBar';

export default function FocusLayout({
    children,
    closeHref = '/learner',
    progressValue = 0,
    progressMax = 100,
    progressTone = 'success',
    progressLabel = '',
    isPreview = false,
}) {
    return (
        <div className="min-h-screen bg-canvas text-ink flex flex-col">
            {isPreview && (
                <div
                    role="region"
                    aria-label="Mode Pratinjau"
                    className="sticky top-0 z-30 bg-accent-tint border-b-2 border-accent-border px-4 py-2"
                >
                    <div className="max-w-[960px] mx-auto flex items-center justify-between gap-3">
                        <span className="inline-flex items-center gap-2 text-xs sm:text-sm font-bold text-ink">
                            <Eye className="w-4 h-4 shrink-0" aria-hidden="true" />
                            Mode Pratinjau: progres tidak disimpan
                        </span>
                        <Link
                            href="/preview"
                            className="inline-flex items-center min-h-11 px-3 rounded-[12px] bg-surface border border-accent-border text-xs font-bold text-ink"
                        >
                            Kembali ke Pratinjau
                        </Link>
                    </div>
                </div>
            )}

            <header className="sticky top-0 z-20 bg-surface border-b border-border-subtle shadow-focal">
                <div className="max-w-[960px] mx-auto px-4 py-3 flex items-center gap-3 sm:gap-4">
                    <Link
                        href={closeHref}
                        aria-label="Tutup sesi belajar"
                        className="inline-flex items-center justify-center w-11 h-11 rounded-[12px] border border-border-control bg-surface text-ink hover:bg-surface-soft shrink-0"
                    >
                        <X className="w-5 h-5" aria-hidden="true" />
                    </Link>

                    <div className="flex-1 min-w-0">
                        <ProgressBar
                            value={progressValue}
                            max={progressMax}
                            tone={progressTone}
                            label={progressLabel || 'Progres sesi'}
                        />
                    </div>

                    {progressLabel && (
                        <span className="text-xs sm:text-sm font-bold text-ink-soft whitespace-nowrap shrink-0">
                            {progressLabel}
                        </span>
                    )}
                </div>
            </header>

            <main className="flex-1 w-full max-w-[960px] mx-auto px-4 py-6 sm:py-8">
                {children}
            </main>
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Layouts/FocusLayout.jsx`**
- **Fungsi & Tujuan:** Menyediakan bingkai belajar terfokus tanpa sidebar maupun bilah navigasi bawah saat Pelajar mengerjakan langkah materi dan soal latihan.
- **Penjelasan Kode:** Menampilkan tombol tutup `X` berdimensi `44x44px` (`w-11 h-11`) ke `closeHref`, `<ProgressBar />` di tengah header, label progres opsional di kanan, serta wadah konten terpusat `max-w-[960px]`. Prop `isPreview` sudah disiapkan langsung di layout agar `FocusLayout` tidak perlu diedit ulang saat Mode Pratinjau dibangun di Increment 3.
- **Breakdown Query & Skema/Transaksi:** Komponen layout statis di browser; tidak berinteraksi dengan database.

---

## Task 3.2: `LearningService` v1 (Mode Reguler) `[BARU]`

### Tujuan dan Konsep

Seluruh aturan bisnis ketika Pelajar membuka, menjawab soal, dan mengakhiri sebuah pelajaran dipusatkan di `App\Services\LearningService`. Pada versi awal (`v1`) ini:

1. **Hanya menyuntikkan `ScoringService`:** `GamificationService` dan logika remedial belum diaktifkan.
2. **`startOrResumeAttempt(Profile $profile, Lesson $lesson): LessonAttempt`:** Mencari `LessonAttempt` yang masih `AttemptStatus::InProgress` untuk `(user_id, lesson_id)`. Jika belum ada, membuat baris baru di dalam `DB::transaction()` tanpa kolom `attempt_type` atau `remedial_assignment_id` (sesuai migrasi v1).
3. **`completeActivity(Profile $profile, Lesson $lesson, LessonActivity $activity, LessonAttempt $attempt): void`:** Memperbarui atau membuat baris `LessonActivityProgress` dengan kunci `(user_id, lesson_id, activity_id)` saja.
4. **`submitResponse(...)` & `finishAttempt(...)`:** Menilai setiap soal di server lewat `ScoringService`, memastikan seluruh aktivitas materi wajib (`is_required`) selesai dan seluruh soal latihan terjawab, menghitung skor akhir, menentukan kelulusan (`>= 75.0`), mencatat `LearnerLessonProgress` (`best_score = max(...)`), serta mengembalikan `xp_awarded => 0` dan `new_badges => []`.

### Berkas yang Dibuat atau Diubah

- `app/Services/LearningService.php` `[BARU]` *(v1)*

### Langkah dan Kode Lengkap

#### 1. `app/Services/LearningService.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\AttemptStatus;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonActivityProgress;
use App\Models\LessonAttempt;
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
use App\Models\Profile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LearningService
{
    public function __construct(
        private ScoringService $scoringService,
    ) {
    }

    public function startOrResumeAttempt(Profile $profile, Lesson $lesson): LessonAttempt
    {
        return DB::transaction(function () use ($profile, $lesson) {
            $existing = LessonAttempt::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->where('status', AttemptStatus::InProgress)
                ->first();

            if ($existing) {
                return $existing;
            }

            $nextAttemptNumber = (int) LessonAttempt::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->max('attempt_number') + 1;

            return LessonAttempt::create([
                'user_id' => $profile->id,
                'lesson_id' => $lesson->id,
                'attempt_number' => $nextAttemptNumber,
                'status' => AttemptStatus::InProgress,
                'content_version' => $lesson->content_version,
                'started_at' => now(),
            ]);
        });
    }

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
            ],
            [
                'status' => 'completed',
                'completed_at' => now(),
            ]
        );
    }

    public function submitResponse(LessonAttempt $attempt, LessonQuestion $question, array $responseData): array
    {
        if ($attempt->status !== AttemptStatus::InProgress) {
            throw ValidationException::withMessages([
                'attempt' => 'Percobaan pelajaran ini sudah selesai.',
            ]);
        }

        $result = $this->scoringService->gradeQuestion($question, $responseData);

        DB::transaction(function () use ($attempt, $question, $responseData, $result) {
            LessonResponse::updateOrCreate(
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                ],
                [
                    'response_data' => $responseData,
                    'is_correct' => $result['is_correct'],
                    'earned_points' => $result['earned_points'],
                    'submitted_at' => now(),
                ]
            );

            $activity = $question->activity;
            $totalQuestionsInActivity = $activity->questions()->count();
            $answeredCount = LessonResponse::where('attempt_id', $attempt->id)
                ->whereIn('question_id', $activity->questions()->pluck('id'))
                ->count();

            if ($answeredCount >= $totalQuestionsInActivity) {
                $this->completeActivity($attempt->profile, $attempt->lesson, $activity, $attempt);
            }
        });

        return [
            'is_correct' => $result['is_correct'],
            'earned_points' => $result['earned_points'],
            'max_points' => (float) $question->points,
            'explanation' => $question->explanation,
        ];
    }

    public function finishAttempt(LessonAttempt $attempt): array
    {
        return DB::transaction(function () use ($attempt) {
            $lesson = $attempt->lesson()->with(['activities.questions'])->firstOrFail();
            $profile = $attempt->profile;

            $requiredMaterials = $lesson->activities
                ->where('activity_type', ActivityType::Material)
                ->where('is_required', true);

            $completedActivityIds = LessonActivityProgress::where('user_id', $profile->id)
                ->where('lesson_id', $lesson->id)
                ->where('status', 'completed')
                ->pluck('activity_id');

            foreach ($requiredMaterials as $materialActivity) {
                if (! $completedActivityIds->contains($materialActivity->id)) {
                    throw ValidationException::withMessages([
                        'materials' => 'Selesaikan seluruh aktivitas materi terlebih dahulu sebelum mengakhiri pelajaran.',
                    ]);
                }
            }

            $allQuestions = $lesson->activities
                ->where('activity_type', ActivityType::Exercise)
                ->flatMap(fn (LessonActivity $act) => $act->questions);

            $responses = LessonResponse::where('attempt_id', $attempt->id)->get()->keyBy('question_id');

            if ($allQuestions->isNotEmpty() && $responses->count() < $allQuestions->count()) {
                throw ValidationException::withMessages([
                    'questions' => 'Seluruh soal latihan wajib dijawab sebelum menyelesaikan pelajaran.',
                ]);
            }

            $maxPoints = (float) $allQuestions->sum('points');
            $earnedPoints = (float) $responses->sum('earned_points');
            $score = $allQuestions->isEmpty()
                ? 100.0
                : $this->scoringService->calculatePercentage($earnedPoints, $maxPoints);

            $passed = $score >= 75.0;
            $status = $passed ? AttemptStatus::Passed : AttemptStatus::Failed;

            $attempt->update([
                'score' => $score,
                'status' => $status,
                'completed_at' => now(),
            ]);

            if ($passed) {
                $existingProgress = LearnerLessonProgress::where('user_id', $profile->id)
                    ->where('lesson_id', $lesson->id)
                    ->first();

                $bestScore = $existingProgress
                    ? max((float) ($existingProgress->best_score ?? 0), $score)
                    : $score;

                LearnerLessonProgress::updateOrCreate(
                    [
                        'user_id' => $profile->id,
                        'lesson_id' => $lesson->id,
                    ],
                    [
                        'completed_content_version' => $lesson->content_version,
                        'best_score' => $bestScore,
                        'status' => 'completed',
                        'completed_at' => $existingProgress?->completed_at ?? now(),
                    ]
                );
            }

            $reviewItems = $allQuestions->map(function (LessonQuestion $q) use ($responses) {
                $resp = $responses->get($q->id);
                return [
                    'question_id' => $q->id,
                    'question_text' => $q->question_text,
                    'is_correct' => (bool) ($resp?->is_correct ?? false),
                    'earned_points' => (float) ($resp?->earned_points ?? 0),
                    'max_points' => (float) $q->points,
                    'explanation' => $q->explanation,
                ];
            })->values();

            return [
                'score' => $score,
                'status' => $status->value,
                'xp_awarded' => 0,
                'new_badges' => [],
                'review_items' => $reviewItems,
            ];
        });
    }
}
```

**Penjelasan Kode — `app/Services/LearningService.php` (v1)**
- **Fungsi & Tujuan:** Mengelola siklus hidup percobaan belajar reguler Pelajar secara atomik di sisi server (memulai/melanjutkan sesi, menandai aktivitas selesai, menilai jawaban per soal, dan mengesahkan kelulusan ≥ 75).
- **Penjelasan Kode:**
  - `startOrResumeAttempt(Profile $profile, Lesson $lesson)`: Mengembalikan sesi `AttemptStatus::InProgress` yang masih terbuka jika ada, atau membuat `LessonAttempt` baru dengan `attempt_number` berurutan. Tidak menyentuh kolom `attempt_type` maupun `remedial_assignment_id` karena belum ada pada migrasi v1.
  - `completeActivity(...)`: Memanggil `LessonActivityProgress::updateOrCreate` dengan kunci `(user_id, lesson_id, activity_id)` agar penandaan ulang tidak pernah menggandakan baris progres.
  - `submitResponse(...)`: Menolak percobaan yang sudah selesai (`ValidationException`), menilai jawaban via `ScoringService::gradeQuestion()`, menyimpan ke `lesson_responses`, lalu menandai aktivitas latihan selesai otomatis begitu seluruh soal di aktivitas itu terjawab.
  - `finishAttempt(...)`: Memverifikasi seluruh materi wajib (`is_required = true`) dan seluruh soal latihan sudah terisi, menghitung persentase skor dengan ambang lulus `75.0`, serta memperbarui `LearnerLessonProgress` (`best_score` tidak pernah turun). Nilai kembalian menyertakan `'xp_awarded' => 0` dan `'new_badges' => []` sebagai placeholder kompatibel hingga `GamificationService` diintegrasikan di Modul 05.
- **Breakdown Query & Skema/Transaksi:**
  - `startOrResumeAttempt`, `submitResponse`, dan `finishAttempt` masing-masing dibungkus `DB::transaction(...)` sehingga pembaruan `lesson_attempts`, `lesson_responses`, `lesson_activity_progress`, dan `learner_lesson_progress` bersifat atomik (tidak pernah tercatat lulus tanpa pembaruan `learner_lesson_progress`, atau sebaliknya).

### Checkpoint Verifikasi

Pastikan sintaks `LearningService.php` bersih sebelum melanjutkan ke controller dan halaman React:

```powershell
php -l app/Services/LearningService.php
```

**Penjelasan Kode — Verifikasi `LearningService.php`**
- **Fungsi & Tujuan:** Memastikan tidak ada kesalahan sintaks PHP pada layanan pembelajaran inti v1.
- **Penjelasan Kode:** `php -l` memeriksa berkas secara statis.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query DB.

---

## Task 3.3: `LearningPathController` v1 & `LearningPath.jsx` v1 `[BARU]`

### Tujuan dan Konsep

`LearningPathController` v1 menyiapkan data jalur belajar untuk halaman `/learner`:
- Hanya menyuntikkan `AccessControlService` (belum menyuntikkan `GamificationService`).
- Hanya memuat unit berstatus `ContentStatus::Published` beserta daftar `lessons` terurut.
- Memetakan setiap simpul pelajaran ke empat status visual (`completed`, `active`, `unpublished`, `locked`) dengan memeriksa `completed_content_version === content_version`.
- Mengirim `'quiz' => null`, `'active_remedials' => []`, serta `'summary' => ['completed_lessons' => ..., 'total_lessons' => ...]` agar struktur props sudah serasi ketika Kuis Bagian dan Gamifikasi ditambahkan pada modul berikutnya.

Di sisi antarmuka, `LearningPath.jsx` v1 merender banner tiap Bagian, simpul zig-zag `LessonNode`, serta kartu `Progres Kurikulum` di `rightRail` (tanpa kartu Level/XP, tombol Kamus, `QuizNode`, maupun kartu Remedial).

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LearningPathController.php` `[BARU]` *(v1)*
- `resources/js/Pages/Learner/LearningPath.jsx` `[BARU]` *(v1)*

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Learner/LearningPathController.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\Unit;
use App\Services\AccessControlService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LearningPathController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
    ) {
    }

    public function index(Request $request): Response
    {
        $profile = $request->user()->profile;

        $units = Unit::with([
            'lessons' => fn ($q) => $q->orderBy('order_number'),
        ])
            ->where('status', ContentStatus::Published)
            ->orderBy('order_number')
            ->get();

        $completedProgress = LearnerLessonProgress::where('user_id', $profile->id)
            ->where('status', 'completed')
            ->get()
            ->keyBy('lesson_id');

        $totalPublishedLessons = 0;
        $completedPublishedLessons = 0;

        $unitsPayload = $units->map(function (Unit $unit) use (
            $profile,
            $completedProgress,
            &$totalPublishedLessons,
            &$completedPublishedLessons
        ) {
            $unitUnlocked = $this->accessControlService->isUnitUnlocked($profile, $unit);

            $lessonsPayload = $unit->lessons->map(function (Lesson $lesson) use (
                $profile,
                $unitUnlocked,
                $completedProgress,
                &$totalPublishedLessons,
                &$completedPublishedLessons
            ) {
                $isPublished = $lesson->status === ContentStatus::Published;
                if ($isPublished) {
                    $totalPublishedLessons++;
                }

                $progress = $completedProgress->get($lesson->id);
                $isCompleted = $isPublished
                    && $progress
                    && (int) $progress->completed_content_version === (int) $lesson->content_version;

                if ($isCompleted) {
                    $completedPublishedLessons++;
                }

                $nodeStatus = 'locked';
                if (! $isPublished) {
                    $nodeStatus = 'unpublished';
                } elseif ($isCompleted) {
                    $nodeStatus = 'completed';
                } elseif ($unitUnlocked && $this->accessControlService->isLessonUnlocked($profile, $lesson)) {
                    $nodeStatus = 'active';
                }

                return [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'order_number' => $lesson->order_number,
                    'node_status' => $nodeStatus,
                    'best_score' => $progress?->best_score,
                ];
            })->values();

            return [
                'id' => $unit->id,
                'title' => $unit->title,
                'description' => $unit->description,
                'order_number' => $unit->order_number,
                'is_unlocked' => $unitUnlocked,
                'lessons' => $lessonsPayload,
                'quiz' => null,
                'active_remedials' => [],
            ];
        })->values();

        return Inertia::render('Learner/LearningPath', [
            'units' => $unitsPayload,
            'summary' => [
                'completed_lessons' => $completedPublishedLessons,
                'total_lessons' => $totalPublishedLessons,
            ],
        ]);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LearningPathController.php` (v1)**
- **Fungsi & Tujuan:** Mengumpulkan peta bagian, status simpul pelajaran, dan ringkasan progres kurikulum Pelajar untuk halaman `/learner`.
- **Penjelasan Kode:**
  - Controller tetap tipis (*thin controller*) karena aturan pembukaan unit dan urutan pelajaran didelegasikan ke `AccessControlService`.
  - Pelajaran yang masih `draft` tetap ditampilkan sebagai simpul non-interaktif `unpublished` (*Segera hadir*) agar pelajar melihat struktur jalur belajar tanpa bisa membukanya; pelajaran yang sudah lulus di versi sebelumnya otomatis dicek terhadap `$lesson->content_version`.
  - Mengirim `'quiz' => null` dan `'active_remedials' => []` sebagai kontrak awal sebelum modul kuis bagian dan remedial ditambahkan.
- **Breakdown Query & Skema/Transaksi:**
  - `Unit::with(['lessons' => ...])->where('status', ContentStatus::Published)`: Eager-load semua unit terbit beserta pelajarannya dalam 2 query tanpa N+1, sekaligus menyaring unit yang belum terbit.
  - `LearnerLessonProgress::where('user_id', $profile->id)->where('status', 'completed')->get()->keyBy('lesson_id')`: Mengambil seluruh kelulusan Pelajar dalam satu query dan mengindeksnya di memori.

#### 2. `resources/js/Pages/Learner/LearningPath.jsx` `[BARU]` *(v1)*

```jsx
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { Play, Check, Lock, Clock, Star } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import ProgressBar from '../../Components/UI/ProgressBar';
import EmptyState from '../../Components/UI/EmptyState';

const ZIGZAG_OFFSETS = ['translate-x-0', 'sm:translate-x-10', 'sm:-translate-x-8', 'sm:translate-x-8', 'translate-x-0'];

function LessonNode({ unitOrder, lesson, index }) {
    const offset = ZIGZAG_OFFSETS[index % ZIGZAG_OFFSETS.length];
    const status = lesson.node_status;

    const circleContent = () => {
        if (status === 'completed') {
            return (
                <Link
                    href={`/learner/lessons/${lesson.id}`}
                    aria-label={`Ulangi Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title} (Selesai)`}
                    className="w-[72px] h-[72px] rounded-full tactile-success flex items-center justify-center"
                >
                    <Check className="w-8 h-8 text-white stroke-[2.75]" aria-hidden="true" />
                </Link>
            );
        }

        if (status === 'active') {
            return (
                <div className="flex flex-col items-center gap-2">
                    <span className="px-3 py-1 rounded-[8px] bg-surface border border-accent-border text-[11px] font-bold uppercase tracking-wider text-ink shadow-focal">
                        MULAI
                    </span>
                    <Link
                        href={`/learner/lessons/${lesson.id}`}
                        aria-label={`Mulai Pelajaran ${unitOrder}.${lesson.order_number}: ${lesson.title}`}
                        className="w-[84px] h-[84px] rounded-full tactile-accent border-2 border-accent-border flex items-center justify-center"
                    >
                        <Play className="w-8 h-8 text-ink fill-ink ml-0.5" aria-hidden="true" />
                    </Link>
                </div>
            );
        }

        if (status === 'unpublished') {
            return (
                <div
                    aria-label={`Pelajaran ${unitOrder}.${lesson.order_number}: Segera hadir (dalam validasi)`}
                    className="w-[72px] h-[72px] rounded-full bg-surface-soft border-2 border-dashed border-border-control flex items-center justify-center text-ink-soft"
                >
                    <Clock className="w-6 h-6" aria-hidden="true" />
                </div>
            );
        }

        return (
            <div
                aria-label={`Pelajaran ${unitOrder}.${lesson.order_number}: Terkunci`}
                className="w-[72px] h-[72px] rounded-full tactile-locked flex items-center justify-center"
            >
                <Lock className="w-6 h-6 text-ink-soft" aria-hidden="true" />
            </div>
        );
    };

    return (
        <div className={`flex flex-col items-center text-center max-w-[240px] ${offset}`}>
            {circleContent()}
            <p className="mt-2.5 text-xs font-bold text-ink-soft">
                Pelajaran {unitOrder}.{lesson.order_number}
            </p>
            <p className="text-sm font-bold text-ink leading-snug">{lesson.title}</p>
            {status === 'unpublished' && (
                <span className="mt-1 text-xs font-medium text-ink-soft">
                    Segera hadir (dalam validasi)
                </span>
            )}
        </div>
    );
}

export default function LearningPath({ units, summary }) {
    const rightRail = (
        <div className="space-y-4">
            <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                <h2 className="font-display text-base font-bold text-ink">Progres Kurikulum</h2>
                <ProgressBar
                    value={summary.completed_lessons}
                    max={Math.max(1, summary.total_lessons)}
                    tone="success"
                    label="Pelajaran terbit yang sudah lulus"
                />
                <p className="text-xs text-ink-soft">
                    {summary.completed_lessons} dari {summary.total_lessons} pelajaran terbit selesai.
                </p>
            </div>
        </div>
    );

    return (
        <AppLayout rightRail={rightRail}>
            <Head title="Jalur Belajar Bahasa Pasan" />

            <div className="space-y-8">
                <div>
                    <h1 className="font-display text-[24px] sm:text-[26px] lg:text-[28px] font-bold text-ink">
                        Jalur Belajar Bahasa Pasan
                    </h1>
                    <p className="text-sm sm:text-[15px] text-ink-soft mt-1">
                        Ikuti pelajaran secara berurutan, lalu taklukkan Kuis Bagian untuk membuka bagian berikutnya.
                    </p>
                </div>

                {units.length === 0 ? (
                    <EmptyState
                        title="Kurikulum belum tersedia"
                        description="Materi pembelajaran sedang disiapkan oleh Admin dan Validator."
                    />
                ) : (
                    <div className="space-y-10">
                        {units.map((unit) => (
                            <section key={unit.id} className="space-y-6">
                                {/* Bagian Banner */}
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
                                            {unit.is_unlocked ? (
                                                <>
                                                    <Star className="w-3.5 h-3.5" aria-hidden="true" />
                                                    <span>Aktif</span>
                                                </>
                                            ) : (
                                                <>
                                                    <Lock className="w-3.5 h-3.5" aria-hidden="true" />
                                                    <span>Terkunci</span>
                                                </>
                                            )}
                                        </span>
                                    </div>
                                </div>

                                {/* Vertical Zig-Zag Nodes */}
                                <div className="flex flex-col items-center gap-7 py-2">
                                    {unit.lessons.map((lesson, idx) => (
                                        <LessonNode
                                            key={lesson.id}
                                            unitOrder={unit.order_number}
                                            lesson={lesson}
                                            index={idx}
                                        />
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

**Penjelasan Kode — `resources/js/Pages/Learner/LearningPath.jsx` (v1)**
- **Fungsi & Tujuan:** Menampilkan jalur belajar zig-zag Bahasa Pasan bagi Pelajar dengan status visual jelas pada setiap simpul pelajaran dan panel progres kurikulum.
- **Penjelasan Kode:**
  - `ZIGZAG_OFFSETS` memakai prefix `sm:` agar pada layar mobile seluruh simpul tetap terpusat tanpa *horizontal scroll*.
  - `LessonNode` merender lingkaran interaktif `<Link>` berukuran `84px` (`tactile-accent`, teks `text-ink` di atas `--color-accent`) untuk pelajaran aktif (`MULAI`), `72px` (`tactile-success`) untuk pelajaran selesai, atau elemen statis untuk status `unpublished` dan `locked`.
  - `rightRail` pada v1 hanya berisi kartu **Progres Kurikulum** (`ProgressBar` tone `success`).
- **Breakdown Query & Skema/Transaksi:** Komponen UI murni yang merender props `units` dan `summary` dari `LearningPathController`.

### Checkpoint Verifikasi

Periksa sintaks `LearningPathController.php` dan uji kompilasi Vite sementara:

```powershell
php -l app/Http/Controllers/Learner/LearningPathController.php
npm run build
```

**Penjelasan Kode — Verifikasi `LearningPath`**
- **Fungsi & Tujuan:** Memastikan controller bebas kesalahan sintaks PHP dan `LearningPath.jsx` terkompilasi bersama `AppLayout.jsx` v1.
- **Penjelasan Kode:** `php -l` memeriksa sintaks PHP, dan `npm run build` menjalankan bundler Vite.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query database.

---

## Task 3.4: `LessonController` v1 & `LessonPlayer.jsx` `[BARU]`

### Tujuan dan Konsep

`LessonController` (v1) melayani pembukaan pelajaran reguler, penyelesaian aktivitas materi, pengiriman jawaban soal latihan, serta penyelesaian percobaan:

1. **Penegakan akses di server:** Mengembalikan `404` apabila `$lesson->status !== ContentStatus::Published`, dan mengembalikan `403` apabila `! $this->accessControlService->isLessonUnlocked($profile, $lesson)`.
2. **Keamanan kunci jawaban mutlak:** Query relasi `activities.questions` **wajib** memakai proyeksi kolom eksplisit `['id', 'activity_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number']`, tanpa `explanation`, dan dilarang keras memanggil `answerKey`.
3. **Pemutar pelajaran (`LessonPlayer.jsx`):** Menggunakan `FocusLayout`, menavigasi langkah satu per satu (`stepIndex`), mewajibkan penyelesaian materi & seluruh soal latihan, serta menampilkan umpan balik `flash.lesson_feedback` dan layar hasil `flash.lesson_result`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/LessonController.php` `[BARU]` *(v1)*
- `resources/js/Pages/Learner/LessonPlayer.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/Learner/LessonController.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonActivityProgress;
use App\Models\LessonAttempt;
use App\Models\LessonQuestion;
use App\Models\LessonResponse;
use App\Services\AccessControlService;
use App\Services\LearningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LessonController extends Controller
{
    public function __construct(
        private AccessControlService $accessControlService,
        private LearningService $learningService,
    ) {
    }

    public function show(Request $request, Lesson $lesson): Response
    {
        if ($lesson->status !== ContentStatus::Published) {
            abort(404, 'Lesson ini belum diterbitkan.');
        }

        $profile = $request->user()->profile;

        if (! $this->accessControlService->isLessonUnlocked($profile, $lesson)) {
            abort(403, 'Selesaikan lesson sebelumnya terlebih dahulu.');
        }

        $attempt = $this->learningService->startOrResumeAttempt($profile, $lesson);

        $lesson->load([
            'unit:id,title,order_number',
            'activities' => fn ($q) => $q->orderBy('order_number'),
            'activities.material.vocabularies:id,pasan_word,indonesian_meaning,category',
            'activities.material.examples:id,material_id,pasan_text,indonesian_translation,order_number',
            'activities.questions' => fn ($q) => $q->select([
                'id',
                'activity_id',
                'question_type',
                'question_text',
                'question_data',
                'points',
                'order_number',
            ])->orderBy('order_number'),
        ]);

        $completedActivityIds = LessonActivityProgress::where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', 'completed')
            ->pluck('activity_id')
            ->values();

        $submittedResponses = LessonResponse::where('attempt_id', $attempt->id)
            ->get(['question_id', 'response_data', 'is_correct', 'earned_points'])
            ->keyBy('question_id');

        $activitiesPayload = $lesson->activities->map(fn (LessonActivity $act) => [
            'id' => $act->id,
            'activity_type' => $act->activity_type->value,
            'title' => $act->title,
            'instruction' => $act->instruction,
            'order_number' => $act->order_number,
            'is_required' => $act->is_required,
            'material' => $act->activity_type === ActivityType::Material && $act->material ? [
                'id' => $act->material->id,
                'content' => $act->material->content,
                'explanation' => $act->material->explanation,
                'vocabularies' => $act->material->vocabularies->map(fn ($v) => [
                    'id' => $v->id,
                    'pasan_word' => $v->pasan_word,
                    'indonesian_meaning' => $v->indonesian_meaning,
                    'category' => $v->category,
                ])->values(),
                'examples' => $act->material->examples->map(fn ($ex) => [
                    'id' => $ex->id,
                    'pasan_text' => $ex->pasan_text,
                    'indonesian_translation' => $ex->indonesian_translation,
                ])->values(),
            ] : null,
            'questions' => $act->activity_type === ActivityType::Exercise ? $act->questions->map(fn (LessonQuestion $q) => [
                'id' => $q->id,
                'question_type' => $q->question_type->value,
                'question_text' => $q->question_text,
                'question_data' => $q->question_data,
                'points' => $q->points,
                'order_number' => $q->order_number,
            ])->values() : [],
        ])->values();

        return Inertia::render('Learner/LessonPlayer', [
            'lesson' => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'description' => $lesson->description,
                'objective' => $lesson->objective,
                'order_number' => $lesson->order_number,
                'unit_title' => $lesson->unit?->title,
                'unit_order' => $lesson->unit?->order_number,
            ],
            'attempt' => [
                'id' => $attempt->id,
                'attempt_number' => $attempt->attempt_number,
            ],
            'activities' => $activitiesPayload,
            'completed_activity_ids' => $completedActivityIds,
            'submitted_responses' => $submittedResponses,
            'mode' => 'regular',
        ]);
    }

    public function completeActivity(Request $request, Lesson $lesson, LessonActivity $activity): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
        ]);

        $profile = $request->user()->profile;
        $attempt = LessonAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();

        if ($activity->lesson_id !== $lesson->id) {
            abort(404);
        }

        $this->learningService->completeActivity($profile, $lesson, $activity, $attempt);

        return back();
    }

    public function storeResponse(Request $request, Lesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
            'question_id' => ['required', 'uuid'],
            'response_data' => ['required', 'array'],
        ]);

        $profile = $request->user()->profile;
        $attempt = LessonAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();

        $question = LessonQuestion::where('id', $validated['question_id'])
            ->whereHas('activity', fn ($q) => $q->where('lesson_id', $lesson->id))
            ->firstOrFail();

        $feedback = $this->learningService->submitResponse($attempt, $question, $validated['response_data']);

        return back()->with('lesson_feedback', [
            'question_id' => $question->id,
            ...$feedback,
        ]);
    }

    public function finish(Request $request, Lesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_id' => ['required', 'uuid'],
        ]);

        $profile = $request->user()->profile;
        $attempt = LessonAttempt::where('id', $validated['attempt_id'])
            ->where('user_id', $profile->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();

        $result = $this->learningService->finishAttempt($attempt);

        return back()->with('lesson_result', $result);
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Learner/LessonController.php` (v1)**
- **Fungsi & Tujuan:** Menjadi pengontrol HTTP tipis untuk pemutaran pelajaran reguler, penyelesaian materi, evaluasi jawaban per soal, dan penuntasan pelajaran.
- **Penjelasan Kode:**
  - `show()`: Memeriksa status `Published` (`404`) dan `isLessonUnlocked()` (`403`), memulai/melanjutkan `LessonAttempt` melalui `LearningService`, dan memproyeksikan kolom soal secara eksplisit tanpa `explanation` maupun relasi `answerKey`.
  - `completeActivity()`, `storeResponse()`, dan `finish()`: Memvalidasi UUID kepemilikan `attempt` terhadap `($profile->id, $lesson->id)` serta kepemilikan `$activity` / `$question` terhadap `$lesson->id`, memanggil `LearningService`, lalu mengembalikan `back()` dengan flash `lesson_feedback` atau `lesson_result`.
- **Breakdown Query & Skema/Transaksi:**
  - `$lesson->load([... 'activities.questions' => fn ($q) => $q->select(['id', 'activity_id', 'question_type', 'question_text', 'question_data', 'points', 'order_number'])])`: Menjamin kolom `explanation` tidak ikut diselect dan tabel `lesson_question_answer_keys` tidak pernah di-query saat halaman dirender.
  - `LessonAttempt::where('id', ...)->where('user_id', $profile->id)->where('lesson_id', $lesson->id)->firstOrFail()`: Mencegah IDOR antar-pelajar maupun antar-pelajaran saat mengirimkan jawaban.

#### 2. `resources/js/Pages/Learner/LessonPlayer.jsx` `[BARU]`

```jsx
import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, AlertCircle, Sparkles, BookOpen, RotateCcw } from 'lucide-react';
import FocusLayout from '../../Layouts/FocusLayout';
import TactileButton from '../../Components/UI/TactileButton';
import StatusBadge from '../../Components/UI/StatusBadge';
import MultipleChoice from '../../Components/Questions/MultipleChoice';
import WordOrder from '../../Components/Questions/WordOrder';
import MatchingPairs from '../../Components/Questions/MatchingPairs';
import FillBlank from '../../Components/Questions/FillBlank';
import EmptyState from '../../Components/UI/EmptyState';

export default function LessonPlayer({
    lesson,
    attempt,
    activities,
    completed_activity_ids,
    submitted_responses,
    mode,
}) {
    const { flash } = usePage().props;
    const lessonFeedback = flash?.lesson_feedback;
    const lessonResult = flash?.lesson_result;

    const [stepIndex, setStepIndex] = useState(0);
    const [answers, setAnswers] = useState(() => {
        const init = {};
        Object.entries(submitted_responses || {}).forEach(([qId, r]) => {
            init[qId] = r.response_data;
        });
        return init;
    });
    const [submitting, setSubmitting] = useState(false);

    const totalSteps = activities.length;
    const current = activities[stepIndex];

    const handleCompleteMaterial = () => {
        setSubmitting(true);
        router.post(
            `/learner/lessons/${lesson.id}/activities/${current.id}/complete`,
            { attempt_id: attempt.id },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
                onSuccess: () => {
                    if (stepIndex < totalSteps - 1) {
                        setStepIndex(stepIndex + 1);
                    }
                },
            }
        );
    };

    const handleSubmitQuestion = (questionId) => {
        const responseData = answers[questionId];
        if (!responseData) return;

        setSubmitting(true);
        router.post(
            `/learner/lessons/${lesson.id}/responses`,
            {
                attempt_id: attempt.id,
                question_id: questionId,
                response_data: responseData,
            },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const handleFinishLesson = () => {
        setSubmitting(true);
        router.post(
            `/learner/lessons/${lesson.id}/finish`,
            { attempt_id: attempt.id },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const renderQuestion = (q) => {
        const saved = submitted_responses?.[q.id];
        const props = {
            question: q,
            value: answers[q.id],
            disabled: submitting,
            onChange: (val) => setAnswers({ ...answers, [q.id]: val }),
        };

        return (
            <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold text-ink-soft">
                        Soal {q.order_number} ({q.points} poin)
                    </span>
                    {saved && (
                        <StatusBadge
                            status={saved.is_correct ? 'passed' : 'failed'}
                            labelOverride={saved.is_correct ? 'Tersimpan: Benar' : 'Tersimpan: Periksa Lagi'}
                        />
                    )}
                </div>

                <p className="font-semibold text-base text-ink">{q.question_text}</p>

                {q.question_type === 'word_order' ? (
                    <WordOrder {...props} />
                ) : q.question_type === 'matching' ? (
                    <MatchingPairs {...props} />
                ) : q.question_type === 'fill_blank' ? (
                    <FillBlank {...props} />
                ) : (
                    <MultipleChoice {...props} />
                )}

                {lessonFeedback && lessonFeedback.question_id === q.id && (
                    <div
                        className={`p-3.5 rounded-[12px] border text-sm space-y-1 animate-slide-up ${
                            lessonFeedback.is_correct
                                ? 'bg-success-tint border-success text-ink'
                                : 'bg-brand-tint border-brand text-ink'
                        }`}
                    >
                        <p className="font-bold flex items-center gap-1.5">
                            {lessonFeedback.is_correct ? (
                                <CheckCircle2 className="w-4 h-4 text-success" aria-hidden="true" />
                            ) : (
                                <AlertCircle className="w-4 h-4 text-brand" aria-hidden="true" />
                            )}
                            <span>
                                {lessonFeedback.is_correct ? 'Jawaban tepat!' : 'Belum tepat.'} ({lessonFeedback.earned_points} / {lessonFeedback.max_points} poin)
                            </span>
                        </p>
                        {lessonFeedback.explanation && (
                            <p className="text-ink-soft">{lessonFeedback.explanation}</p>
                        )}
                    </div>
                )}

                <div className="flex justify-end">
                    <TactileButton
                        variant="accent"
                        disabled={submitting || !answers[q.id]}
                        onClick={() => handleSubmitQuestion(q.id)}
                        className="min-h-11 px-4 text-sm"
                    >
                        Periksa Jawaban
                    </TactileButton>
                </div>
            </div>
        );
    };

    const allQuestionsInCurrent = current?.questions || [];
    const allCurrentQuestionsSubmitted = allQuestionsInCurrent.every(
        (q) => Boolean(submitted_responses?.[q.id])
    );

    return (
        <FocusLayout
            closeHref="/learner"
            progressValue={lessonResult ? totalSteps : stepIndex + 1}
            progressMax={Math.max(1, totalSteps)}
            progressTone={mode === 'remedial' ? 'accent' : 'success'}
            progressLabel={
                totalSteps > 0
                    ? `${mode === 'remedial' ? 'Remedial ' : ''}${stepIndex + 1} / ${totalSteps}`
                    : 'Kosong'
            }
        >
            <Head title={lesson.title} />

            {totalSteps === 0 ? (
                <EmptyState
                    title="Materi pelajaran belum tersedia"
                    description="Pelajaran ini belum memiliki aktivitas materi maupun latihan."
                    actionLabel="Kembali ke Jalur Belajar"
                    actionHref="/learner"
                />
            ) : lessonResult ? (
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8 space-y-6 animate-slide-up">
                    <div className="text-center space-y-3">
                        <StatusBadge
                            status={lessonResult.status}
                            labelOverride={lessonResult.status === 'passed' ? 'Lulus Pelajaran' : 'Belum Lulus (Min. 75)'}
                        />
                        <h1 className="font-display text-4xl font-bold text-ink">
                            {lessonResult.score} / 100
                        </h1>
                        {lessonResult.xp_awarded > 0 && (
                            <span className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-[10px] bg-accent text-ink text-sm font-bold">
                                <Sparkles className="w-4 h-4" aria-hidden="true" />
                                +{lessonResult.xp_awarded} XP
                            </span>
                        )}
                    </div>

                    {lessonResult.new_badges?.length > 0 && (
                        <div className="p-4 rounded-[16px] bg-accent-tint border border-accent-border text-sm text-ink">
                            <p className="font-bold">Lencana Baru Diraih:</p>
                            <ul className="list-disc pl-5 mt-1">
                                {lessonResult.new_badges.map((b) => (
                                    <li key={b.code}>{b.name}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {lessonResult.review_items?.length > 0 && (
                        <div className="space-y-2.5">
                            <h2 className="font-display text-lg font-bold text-ink">Pembahasan Soal</h2>
                            {lessonResult.review_items.map((item, idx) => (
                                <div key={item.question_id} className="p-3.5 rounded-[12px] bg-surface-soft border border-border-subtle space-y-1">
                                    <p className="font-semibold text-sm text-ink">
                                        {idx + 1}. {item.question_text}
                                    </p>
                                    <p className={`text-xs font-bold ${item.is_correct ? 'text-success' : 'text-brand'}`}>
                                        {item.is_correct ? 'Benar' : 'Perlu diperbaiki'} ({item.earned_points} / {item.max_points} poin)
                                    </p>
                                    {item.explanation && <p className="text-xs text-ink-soft">{item.explanation}</p>}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="flex flex-wrap justify-center gap-3 pt-2">
                        {lessonResult.status !== 'passed' && (
                            <TactileButton
                                variant="accent"
                                onClick={() => router.visit(window.location.href)}
                            >
                                <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                <span>Ulangi Latihan</span>
                            </TactileButton>
                        )}
                        <TactileButton variant="brand" href="/learner">
                            Kembali ke Jalur Belajar
                        </TactileButton>
                    </div>
                </div>
            ) : (
                <div className="space-y-6">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            Bagian {lesson.unit_order}: {lesson.unit_title} | Pelajaran {lesson.unit_order}.{lesson.order_number}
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
                            {current.questions.map((q) => renderQuestion(q))}
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                        <TactileButton
                            variant="neutral"
                            disabled={stepIndex === 0 || submitting}
                            onClick={() => setStepIndex(Math.max(0, stepIndex - 1))}
                        >
                            Sebelumnya
                        </TactileButton>

                        {current.activity_type === 'material' ? (
                            stepIndex < totalSteps - 1 ? (
                                <TactileButton variant="success" disabled={submitting} onClick={handleCompleteMaterial}>
                                    Tandai Selesai & Lanjut
                                </TactileButton>
                            ) : (
                                <TactileButton
                                    variant="success"
                                    disabled={submitting}
                                    onClick={() => {
                                        router.post(
                                            `/learner/lessons/${lesson.id}/activities/${current.id}/complete`,
                                            { attempt_id: attempt.id },
                                            { onSuccess: () => handleFinishLesson() }
                                        );
                                    }}
                                >
                                    Tandai Selesai & Akhiri
                                </TactileButton>
                            )
                        ) : stepIndex < totalSteps - 1 ? (
                            <TactileButton
                                variant="brand"
                                disabled={!allCurrentQuestionsSubmitted || submitting}
                                onClick={() => setStepIndex(stepIndex + 1)}
                            >
                                Lanjut ke Aktivitas Berikutnya
                            </TactileButton>
                        ) : (
                            <TactileButton
                                variant="success"
                                disabled={!allCurrentQuestionsSubmitted || submitting}
                                onClick={handleFinishLesson}
                            >
                                Selesaikan Pelajaran
                            </TactileButton>
                        )}
                    </div>
                </div>
            )}
        </FocusLayout>
    );
}
```

**Penjelasan Kode — `resources/js/Pages/Learner/LessonPlayer.jsx`**
- **Fungsi & Tujuan:** Menyediakan antarmuka pemutar pelajaran terfokus (`FocusLayout`) untuk membaca kartu materi, menjawab 4 jenis soal latihan, melihat umpan balik instan per soal, serta melihat hasil skor akhir pelajaran.
- **Penjelasan Kode:**
  - State `answers` diinisialisasi dari `submitted_responses` agar jawaban yang sudah dikirim tetap terisi bila sesi dilanjutkan ulang (*resume*).
  - `renderQuestion(q)` memilih komponen `WordOrder`, `MatchingPairs`, `FillBlank`, atau `MultipleChoice` berdasarkan `q.question_type`, menampilkan badge status tersimpan (`StatusBadge`), umpan balik `flash.lesson_feedback`, serta tombol **Periksa Jawaban**.
  - Blok `+XP` (`lessonResult.xp_awarded > 0`) dan daftar lencana baru (`lessonResult.new_badges?.length > 0`) aman tetap di komponen karena hanya dirender ketika nilainya lebih dari nol (aktif di Increment 2).
- **Breakdown Query & Skema/Transaksi:** Mengirim permintaan Inertia `POST` ke `/activities/{id}/complete`, `/responses`, dan `/finish` yang diproses oleh `LessonController` dan `LearningService` di server.

### Checkpoint Verifikasi

Pastikan `LessonController.php` valid dan `LessonPlayer.jsx` terkompilasi tanpa error:

```powershell
php -l app/Http/Controllers/Learner/LessonController.php
npm run build
```

**Penjelasan Kode — Verifikasi `LessonPlayer`**
- **Fungsi & Tujuan:** Memastikan controller pelajaran bebas kesalahan sintaks dan halaman `LessonPlayer.jsx` berhasil dibundel bersama keempat komponen soalnya.
- **Penjelasan Kode:** `php -l` melakukan pemeriksaan sintaks PHP, sedangkan `npm run build` mengompilasi JSX dan Tailwind CSS v4.
- **Breakdown Query & Skema/Transaksi:** Tidak mengeksekusi query database.

---

## Task 3.5: Rute, Flash & Verifikasi `LessonLearningAndSecurityTest` v1

### Tujuan dan Konsep

Untuk menghubungkan seluruh alur belajar reguler dari awal hingga akhir:
1. **`HandleInertiaRequests.php` `[UBAH]`:** Menambahkan kunci flash `lesson_feedback` dan `lesson_result` agar `LessonPlayer.jsx` menerima hasil penilaian per soal dan skor akhir pelajaran.
2. **`routes/web.php` `[UBAH]`:** Mengganti rute placeholder `/learner` dari Modul 01 dengan `LearningPathController@index` serta mendaftarkan keempat endpoint pemutar pelajaran pada `LessonController`.
3. **`tests/Feature/LessonLearningAndSecurityTest.php` `[BARU]` (v1):** Menguji secara otomatis kontrak keamanan (pelajaran `draft` mengembalikan `404`; `answer_key`, `explanation`, `DO_NOT_LEAK`, `correct_option`, dan `correct_order` tidak pernah bocor ke props Inertia maupun HTML `data-page`) serta alur gagal (`< 75`) dan lulus (`>= 75` + pencatatan `LearnerLessonProgress`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`
- `routes/web.php` `[UBAH]`
- `tests/Feature/LessonLearningAndSecurityTest.php` `[BARU]` *(v1)*

### Langkah dan Kode Lengkap

#### 1. `app/Http/Middleware/HandleInertiaRequests.php` `[UBAH]`

Buka `app/Http/Middleware/HandleInertiaRequests.php` lalu tambahkan `lesson_feedback` dan `lesson_result` di dalam blok `'flash'` pada metode `share()`:

```php
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                // + TAMBAHKAN: flash umpan balik per soal dan hasil akhir pelajaran
                'lesson_feedback' => fn () => $request->session()->get('lesson_feedback'),
                'lesson_result' => fn () => $request->session()->get('lesson_result'),
            ],
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php`**
- **Fungsi & Tujuan:** Membagikan data sesi sementara `lesson_feedback` dan `lesson_result` ke komponen `LessonPlayer.jsx` melalui `usePage().props.flash`.
- **Penjelasan Kode:** Pembungkusan dengan closure `fn () => $request->session()->get(...)` membuat pengambilan data flash bersifat *lazy* hanya ketika respons Inertia dikirim.
- **Breakdown Query & Skema/Transaksi:** Membaca session Laravel tanpa query database tambahan.

#### 2. `routes/web.php` `[UBAH]`

Tambahkan impor `LearningPathController` dan `LessonController` pada bagian atas `routes/web.php`:

```php
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
// + TAMBAHKAN: controller jalur belajar dan pemutar pelajaran Learner
use App\Http\Controllers\Learner\LearningPathController;
use App\Http\Controllers\Learner\LessonController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;
```

**Penjelasan Kode — Impor Controller di `routes/web.php`**
- **Fungsi & Tujuan:** Mengimpor kedua controller Learner agar dapat direferensikan oleh definisi rute di grup `learner.`.
- **Penjelasan Kode:** Menyisipkan dua baris `use` di antara controller Auth dan `WelcomeController` tanpa menyentuh rute grup lain.
- **Breakdown Query & Skema/Transaksi:** Tidak ada akses database; deklarasi namespace PHP saja.

Selanjutnya, masih di `routes/web.php`, ganti rute placeholder `learner` dari Modul 01 dengan kelima rute jalur belajar dan pemutar pelajaran berikut:

```php
Route::post('/logout', [LogoutController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// ~ UBAH: ganti rute placeholder learner dengan LearningPathController & LessonController
Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', [LearningPathController::class, 'index'])->name('home');
    Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('/lessons/{lesson}/activities/{activity}/complete', [LessonController::class, 'completeActivity'])->name('lessons.activities.complete');
    Route::post('/lessons/{lesson}/responses', [LessonController::class, 'storeResponse'])->name('lessons.responses.store');
    Route::post('/lessons/{lesson}/finish', [LessonController::class, 'finish'])->name('lessons.finish');
});

Route::middleware(['auth', 'role:validator'])->prefix('validator')->name('validator.')->group(function () {
```

**Penjelasan Kode — Grup Rute `learner` di `routes/web.php`**
- **Fungsi & Tujuan:** Mengaktifkan endpoint beranda jalur belajar (`learner.home`) dan empat endpoint pemutar pelajaran (`learner.lessons.*`) di bawah middleware `['auth', 'role:learner']`.
- **Penjelasan Kode:** Route model binding `{lesson}` dan `{activity}` secara otomatis mengikat UUID ke model `Lesson` dan `LessonActivity`, sedangkan grup `validator`, `admin`, dan `preview` tetap mempertahankan placeholder-nya hingga dibangun pada Increment 2–3.
- **Breakdown Query & Skema/Transaksi:** Middleware `role:learner` mengecek `profiles.role` dan `profiles.is_active` sebelum masuk ke controller.

#### 3. `tests/Feature/LessonLearningAndSecurityTest.php` `[BARU]` *(v1)*

```php
<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\LearnerLessonProgress;
use App\Models\Lesson;
use App\Models\LessonAttempt;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\InitialCurriculumSeeder;
use Inertia\Testing\AssertableInertia as Assert;

function registerLearner($test, string $email = 'siswa@example.com'): User
{
    $test->post('/register', [
        'full_name' => 'Siswa Uji',
        'email' => $email,
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect('/learner');

    return User::where('email', $email)->firstOrFail();
}

test('unpublished lessons are hidden from learner and answer keys never appear in learner inertia props', function () {
    $this->seed(InitialCurriculumSeeder::class);
    $learner = registerLearner($this);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $lesson1 = Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail();

    // Draft lesson cannot be opened
    $this->get("/learner/lessons/{$lesson1->id}")->assertNotFound();

    // Add material + exercise with secret answer_key and publish
    $matAct = $lesson1->activities()->create([
        'activity_type' => ActivityType::Material,
        'title' => 'Materi 1',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $matAct->material()->create(['content' => 'Konten materi']);

    $exAct = $lesson1->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan 1',
        'order_number' => 2,
        'is_required' => true,
    ]);
    $question = $exAct->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Pilih opsi rahasia',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Salah'], ['id' => 'B', 'label' => 'Benar']]],
        'explanation' => 'Pembahasan rahasia',
        'points' => 10,
        'order_number' => 1,
    ]);
    $question->answerKey()->create(['answer_key' => ['correct_option' => 'B', 'secret_marker' => 'DO_NOT_LEAK']]);

    $wordOrderQuestion = $exAct->questions()->create([
        'question_type' => QuestionType::WordOrder,
        'question_text' => 'Susun kata rahasia',
        'question_data' => [
            'words' => [
                ['id' => 'W1', 'text' => 'ren'],
                ['id' => 'W2', 'text' => "ya'"],
                ['id' => 'W3', 'text' => 'kumu'],
            ],
        ],
        'explanation' => 'Pembahasan susun kata',
        'points' => 10,
        'order_number' => 2,
    ]);
    $wordOrderQuestion->answerKey()->create(['answer_key' => ['correct_order' => ['W2', 'W1']]]);
    $lesson1->update(['status' => ContentStatus::Published]);

    $response = $this->get("/learner/lessons/{$lesson1->id}");
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/LessonPlayer')
        ->missing('activities.0.questions.0.answer_key')
        ->missing('activities.1.questions.0.answer_key')
        ->missing('activities.1.questions.0.explanation')
        ->missing('activities.1.questions.1.answer_key')
        ->missing('activities.1.questions.1.explanation')
    );

    expect($response->getContent())->not->toContain('DO_NOT_LEAK');
    expect($response->getContent())->not->toContain('correct_option');
    expect($response->getContent())->not->toContain('correct_order');

    // Attempt 1: fail (< 75) -> status failed
    $attemptId = LessonAttempt::firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/activities/{$matAct->id}/complete", ['attempt_id' => $attemptId]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attemptId,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'A'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attemptId,
        'question_id' => $wordOrderQuestion->id,
        'response_data' => ['ordered_words' => ['W1', 'W2']],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attemptId])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'failed');

    // Attempt 2: pass (>= 75) -> status passed & LearnerLessonProgress tercatat
    $this->get("/learner/lessons/{$lesson1->id}")->assertOk();
    $attempt2Id = LessonAttempt::orderByDesc('attempt_number')->firstOrFail()->id;
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt2Id,
        'question_id' => $question->id,
        'response_data' => ['selected_option' => 'B'],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/responses", [
        'attempt_id' => $attempt2Id,
        'question_id' => $wordOrderQuestion->id,
        'response_data' => ['ordered_words' => ['W2', 'W1']],
    ]);
    $this->post("/learner/lessons/{$lesson1->id}/finish", ['attempt_id' => $attempt2Id])
        ->assertSessionHas('lesson_result', fn ($res) => $res['status'] === 'passed');

    $progress = LearnerLessonProgress::where('user_id', $learner->id)
        ->where('lesson_id', $lesson1->id)
        ->firstOrFail();

    expect($progress->status)->toBe('completed');
    expect((float) $progress->best_score)->toBe(100.0);
});
```

**Penjelasan Kode — `tests/Feature/LessonLearningAndSecurityTest.php` (v1)**
- **Fungsi & Tujuan:** Memverifikasi secara *end-to-end* bahwa pelajaran `draft` tersembunyi (`404`), kunci jawaban dan pembahasan tidak pernah bocor ke props Inertia maupun HTML mentah, serta alur percobaan gagal (`< 75`) dan lulus (`>= 75`) tercatat sah di `learner_lesson_progress`.
- **Penjelasan Kode:**
  - Memakai `InitialCurriculumSeeder::class` (belum menyertakan `BadgeSeeder` maupun asersi `xp_awarded` karena sistem XP dan Lencana dibangun di Increment 2).
  - Mengaudit dua lapis pada `GET /learner/lessons/{lesson}`: `assertInertia()->missing(...)` untuk struktur JSON props serta `expect($response->getContent())->not->toContain(...)` untuk memastikan token rahasia `DO_NOT_LEAK`, `correct_option`, dan `correct_order` absen total dari HTML `data-page`.
  - Menguji dua percobaan berurutan: percobaan ke-1 gagal (`status === 'failed'`), lalu percobaan ke-2 lulus (`status === 'passed'`) dengan `LearnerLessonProgress.status === 'completed'` dan `best_score === 100.0`.
- **Breakdown Query & Skema/Transaksi:**
  - `LessonAttempt::firstOrFail()` dan `LessonAttempt::orderByDesc('attempt_number')->firstOrFail()` memverifikasi pembuatan baris percobaan oleh `LearningService::startOrResumeAttempt()`.
  - `LearnerLessonProgress::where('user_id', $learner->id)->where('lesson_id', $lesson1->id)->firstOrFail()` memverifikasi hasil transaksi kelulusan pada tabel `learner_lesson_progress`.

---

### Checkpoint Verifikasi Akhir Modul 03 (Increment 1C)

#### 1. Jalankan Feature Test & Build Frontend

```powershell
php artisan test --filter=LessonLearningAndSecurityTest
npm run build
```

**Penjelasan Kode — Verifikasi Otomatis Increment 1C**
- **Fungsi & Tujuan:** Memastikan seluruh skenario keamanan kunci jawaban, akses pelajaran `draft`/`published`, kelulusan pelajaran reguler, serta kompilasi React/Vite lulus tanpa galat.
- **Penjelasan Kode:** `php artisan test --filter=LessonLearningAndSecurityTest` mengeksekusi feature test di atas SQLite `:memory:`, lalu `npm run build` memverifikasi bundling aset frontend.
- **Breakdown Query & Skema/Transaksi:** Menjalankan seluruh migrasi increment 1A–1B pada memori uji lalu memverifikasi transaksi belajar.

#### 2. Mainkan Langsung **Pelajaran 1.1** di Browser

Setelah test lulus, buka **dua jendela terminal PowerShell** di folder proyek untuk menjalankan server Laravel dan Vite dev server secara bersamaan:

```powershell
# Terminal 1: Jalankan server Laravel
php artisan serve
```

**Penjelasan Kode — Menjalankan Server Laravel Lokal**
- **Fungsi & Tujuan:** Menjalankan backend HTTP Laravel pada `http://127.0.0.1:8000`.
- **Penjelasan Kode:** `php artisan serve` melayani rute autentikasi, Inertia, dan API internal `/learner/*`.
- **Breakdown Query & Skema/Transaksi:** Terhubung ke database MySQL lokal sesuai konfigurasi `.env` yang sudah dimigrasi dan di-seed dengan `SectionOneContentSeeder` (v1).

```powershell
# Terminal 2: Jalankan Vite Dev Server (HMR React & Tailwind CSS v4)
npm run dev
```

**Penjelasan Kode — Menjalankan Vite Dev Server**
- **Fungsi & Tujuan:** Mengompilasi dan menyajikan aset JSX React serta Tailwind CSS v4 secara *live* untuk `php artisan serve`.
- **Penjelasan Kode:** `npm run dev` menyediakan Hot Module Replacement selama proses uji coba di browser.
- **Breakdown Query & Skema/Transaksi:** Beroperasi di lapisan aset frontend tanpa akses database.

Langkah uji coba di browser:
1. Buka `http://127.0.0.1:8000/register`, daftarkan akun Pelajar baru, dan pastikan langsung diarahkan ke `/learner`.
2. Di halaman **Jalur Belajar Bahasa Pasan**, pastikan **Bagian 1** berstatus **Aktif** dan simpul **Pelajaran 1.1: Kata Ganti Tunggal & Jamak Awal** berlabel **MULAI** (sementara Pelajaran 1.2–1.5 berikon jam **Segera hadir (dalam validasi)**).
3. Klik simpul **MULAI** pada **Pelajaran 1.1**, baca **Kartu Materi 1** dan **Kartu Materi 2**, tekan **Tandai Selesai & Lanjut**, jawab seluruh 6 soal pada **Latihan 1.1A** dan **Latihan 1.1B** menggunakan **Periksa Jawaban**, lalu klik **Selesaikan Pelajaran** untuk melihat skor akhir dan kembali ke Jalur Belajar dengan simpul Pelajaran 1.1 berubah menjadi hijau (**Selesai**).

---

[Sebelumnya: Modul 02](./02-inc1b-kurikulum-soal-dan-seeder-awal.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 04](./04-inc1d-kuis-unit-dan-buka-bagian-berikutnya.md)
