[Sebelumnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 08](./08-panel-admin-kurikulum-dan-validator.md)

# Modul 07: Profil, Gamifikasi, Papan Skor, dan Kamus Pelajar

Pada modul ini kita melengkapi seluruh sisi Pelajar sebelum masuk ke panel pengelola konten. Kita membangun halaman **Profil Belajar** yang menyatukan tingkat (*level*), total XP, koleksi 5 lencana (*badge*), riwayat Kuis Bagian, riwayat transaksi XP, dan **Papan Skor Top 5**, diikuti oleh `DictionaryService` serta halaman **Kamus Bahasa Pasan** *real-time* (`/learner/kamus`).

---

## Task 7.1: Membangun Halaman Profil, Lencana, Riwayat, dan Papan Skor Top 5 Terintegrasi

### Tujuan dan Konsep

Di PASANKU, fitur Papan Skor tidak dipisahkan menjadi halaman terpisah yang rawan sepi informasi, melainkan disematkan langsung sebagai `rightRail` pada halaman **Profil Belajar** (`/learner/profil`), sementara rute lama `/learner/papan-skor` diarahkan (*redirect*) ke `/learner/profil`. Pendekatan ini memastikan Pelajar langsung melihat tingkat kemajuannya, daftar lencana pencapaian yang sudah diraih maupun yang masih terkunci, catatan riwayat kuis dan perolehan XP, sekaligus posisinya di papan peringkat.

Seluruh perhitungan XP dan tingkat dilayani oleh `GamificationService` yang sudah dibangun sebelumnya:
- `totalXp()` menjumlahkan kolom `xp_amount` dari `xp_transactions` milik profil terkait.
- `calculateLevelInfo()` memetakan total XP ke salah satu dari 5 tingkatan (`Pemula Pasan`, `Penjelajah Kata`, `Perangkai Kalimat`, `Penutur Muda`, dan `Penjaga Warisan`) beserta persentase progres menuju tingkat berikutnya.
- Peringkat Papan Skor dihitung dari seluruh profil berstatus `learner` dan `is_active = true`, diurutkan dari `total_xp` tertinggi lalu alfabet `full_name`. Hanya 5 peringkat teratas (`take(5)`) yang dikirim ke daftar `leaderboard`, sedangkan posisi Pelajar yang berada di peringkat lebih dari 5 tetap ditampilkan melalui `current_user_rank`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/Learner/ProfileController.php` (baru)
- `resources/js/Pages/Learner/Profile.jsx` (baru)

### Langkah dan Kode Lengkap

1. Buat berkas `app/Http/Controllers/Learner/ProfileController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Badge;
use App\Models\Profile;
use App\Models\QuizAttempt;
use App\Models\UserBadge;
use App\Models\XpTransaction;
use App\Services\GamificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private GamificationService $gamificationService)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->profile;
        $totalXp = $this->gamificationService->totalXp($profile);
        $levelInfo = $this->gamificationService->calculateLevelInfo($totalXp);

        $awardedBadges = UserBadge::where('user_id', $profile->id)
            ->get()
            ->keyBy('badge_id');

        $badges = Badge::all()->map(function (Badge $badge) use ($awardedBadges) {
            $userBadge = $awardedBadges->get($badge->id);

            return [
                'id' => $badge->id,
                'code' => $badge->code,
                'name' => $badge->name,
                'description' => $badge->description,
                'icon' => $badge->icon,
                'earned' => $userBadge !== null,
                'awarded_at' => $userBadge?->awarded_at?->toDateTimeString(),
            ];
        })->values();

        $quizHistory = QuizAttempt::with('quiz.unit:id,title,order_number')
            ->where('user_id', $profile->id)
            ->where('status', '!=', AttemptStatus::InProgress)
            ->orderByDesc('completed_at')
            ->limit(20)
            ->get()
            ->map(fn (QuizAttempt $attempt) => [
                'id' => $attempt->id,
                'quiz_title' => $attempt->quiz?->title,
                'unit_order' => $attempt->quiz?->unit?->order_number,
                'attempt_number' => $attempt->attempt_number,
                'score' => $attempt->score,
                'status' => $attempt->status->value,
                'completed_at' => $attempt->completed_at?->toDateTimeString(),
            ])->values();

        $xpHistory = XpTransaction::where('user_id', $profile->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get()
            ->map(fn (XpTransaction $tx) => [
                'id' => $tx->id,
                'activity_type' => $tx->activity_type->value,
                'xp_amount' => $tx->xp_amount,
                'created_at' => $tx->created_at?->toDateTimeString(),
            ])->values();

        $rankings = Profile::withSum('xpTransactions as total_xp', 'xp_amount')
            ->where('role', UserRole::Learner)
            ->where('is_active', true)
            ->get()
            ->sort(function (Profile $a, Profile $b) {
                $xpA = (int) ($a->total_xp ?? 0);
                $xpB = (int) ($b->total_xp ?? 0);
                if ($xpA !== $xpB) {
                    return $xpB <=> $xpA;
                }

                return strcmp($a->full_name, $b->full_name);
            })
            ->values()
            ->map(function (Profile $learnerProfile, int $index) use ($profile) {
                $learnerXp = (int) ($learnerProfile->total_xp ?? 0);
                $learnerLevel = $this->gamificationService->calculateLevelInfo($learnerXp);

                return [
                    'rank' => $index + 1,
                    'user_id' => $learnerProfile->id,
                    'full_name' => $learnerProfile->full_name,
                    'total_xp' => $learnerXp,
                    'level' => $learnerLevel['level'],
                    'level_title' => $learnerLevel['title'],
                    'is_current_user' => $learnerProfile->id === $profile->id,
                ];
            })
            ->values();

        return Inertia::render('Learner/Profile', [
            'profile' => [
                'id' => $profile->id,
                'full_name' => $profile->full_name,
                'email' => $user->email,
                'role' => $profile->role->value,
            ],
            'level_info' => $levelInfo,
            'badges' => $badges,
            'quiz_history' => $quizHistory,
            'xp_history' => $xpHistory,
            'leaderboard' => $rankings->take(5)->values(),
            'current_user_rank' => $rankings->firstWhere('is_current_user', true),
        ]);
    }
}
```

2. Buat berkas `resources/js/Pages/Learner/Profile.jsx` dengan isi lengkap berikut:

```jsx
import React from 'react';
import { Head, router } from '@inertiajs/react';
import { Award, LogOut, Sparkles, Lock, Trophy } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import ProgressBar from '../../Components/UI/ProgressBar';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';

const ACTIVITY_TYPE_LABELS = {
    lesson: 'Pelajaran',
    remedial: 'Remedial',
    quiz: 'Kuis',
};

function getRankBadgeClass(rank) {
    if (rank === 1) {
        return 'bg-accent text-ink border border-accent-border';
    }
    if (rank <= 3) {
        return 'bg-accent-tint text-ink border border-accent-border';
    }

    return 'bg-surface-soft text-ink-soft border border-border-subtle';
}

export default function Profile({
    profile,
    level_info,
    badges,
    quiz_history,
    xp_history,
    leaderboard = [],
    current_user_rank = null,
}) {
    const leaderboardRail = (
        <aside className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4">
            <div className="flex items-start gap-3">
                <div className="w-10 h-10 rounded-[12px] bg-accent-tint border border-accent-border flex items-center justify-center shrink-0">
                    <Trophy className="w-5 h-5 text-ink" aria-hidden="true" />
                </div>
                <div>
                    <h2 className="font-display text-lg font-bold text-ink leading-tight">
                        Papan Skor
                    </h2>
                    <p className="text-xs text-ink-soft mt-0.5">
                        5 teratas berdasarkan Total XP
                    </p>
                </div>
            </div>

            {leaderboard.length === 0 ? (
                <p className="text-sm text-ink-soft">
                    Belum ada peserta di papan skor.
                </p>
            ) : (
                <div className="space-y-2">
                    {leaderboard.map((entry) => (
                        <div
                            key={entry.user_id}
                            className={`px-3 py-2.5 rounded-[12px] flex items-center justify-between gap-2.5 ${
                                entry.is_current_user
                                    ? 'bg-surface-highlight border border-border-subtle'
                                    : 'bg-surface-soft border border-border-subtle/70'
                            }`}
                        >
                            <div className="flex items-center gap-2.5 min-w-0">
                                <span
                                    className={`w-7 h-7 rounded-[8px] flex items-center justify-center text-xs font-bold shrink-0 ${getRankBadgeClass(entry.rank)}`}
                                >
                                    #{entry.rank}
                                </span>
                                <div className="min-w-0">
                                    <p className="text-sm font-semibold text-ink truncate">
                                        {entry.full_name} {entry.is_current_user ? '(Kamu)' : ''}
                                    </p>
                                    <p className="text-[11px] text-ink-soft truncate">
                                        Tingkat {entry.level}: {entry.level_title}
                                    </p>
                                </div>
                            </div>
                            <span className="inline-flex items-center gap-1 px-2 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold shrink-0">
                                {entry.total_xp} XP
                            </span>
                        </div>
                    ))}
                </div>
            )}

            {current_user_rank && current_user_rank.rank > 5 && (
                <div className="pt-3 border-t border-border-subtle flex items-center justify-between gap-2 text-xs">
                    <span className="font-semibold text-ink-soft">
                        Peringkat kamu
                    </span>
                    <div className="flex items-center gap-2">
                        <span className="font-bold text-ink">#{current_user_rank.rank}</span>
                        <span className="px-2 py-0.5 rounded-[8px] bg-accent text-ink font-bold">
                            {current_user_rank.total_xp} XP
                        </span>
                    </div>
                </div>
            )}
        </aside>
    );

    return (
        <AppLayout rightRail={leaderboardRail}>
            <Head title="Profil Belajar" />

            <div className="space-y-6">
                <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold text-ink">{profile.full_name}</h1>
                        <p className="text-sm text-ink-soft">{profile.email}</p>
                    </div>
                    <TactileButton variant="neutral" onClick={() => router.post('/logout')}>
                        <LogOut className="w-4 h-4" aria-hidden="true" />
                        <span>Keluar</span>
                    </TactileButton>
                </div>

                {/* Tingkat & XP */}
                <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                                Tingkat {level_info.level}
                            </p>
                            <h2 className="font-display text-xl font-bold text-ink">{level_info.title}</h2>
                        </div>
                        <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] bg-accent text-ink text-sm font-bold">
                            <Sparkles className="w-4 h-4" aria-hidden="true" />
                            {level_info.total_xp} XP
                        </span>
                    </div>
                    <ProgressBar value={level_info.progress_percent} max={100} tone="accent" label="Progres XP tingkat" />
                    <p className="text-xs text-ink-soft">
                        {level_info.next_level_xp
                            ? `${level_info.total_xp} / ${level_info.next_level_xp} XP menuju tingkat berikutnya`
                            : 'Selamat, kamu berada di tingkat tertinggi!'}
                    </p>
                </div>

                {/* Lencana */}
                <section className="space-y-3">
                    <h2 className="font-display text-lg font-bold text-ink">Lencana Pencapaian</h2>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        {badges.map((badge) => (
                            <div
                                key={badge.id}
                                className={`rounded-[16px] border p-4 space-y-1.5 ${
                                    badge.earned
                                        ? 'bg-accent-tint border-accent-border'
                                        : 'bg-surface-soft border-border-subtle opacity-75'
                                }`}
                            >
                                <div className="flex items-center gap-2 font-bold text-ink">
                                    {badge.earned ? (
                                        <Award className="w-5 h-5 text-accent-lip shrink-0" aria-hidden="true" />
                                    ) : (
                                        <Lock className="w-4 h-4 text-ink-soft shrink-0" aria-hidden="true" />
                                    )}
                                    <span>{badge.name}</span>
                                </div>
                                <p className="text-xs text-ink-soft">{badge.description}</p>
                            </div>
                        ))}
                    </div>
                </section>

                {/* Riwayat Kuis & XP */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <section className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                        <h2 className="font-display text-lg font-bold text-ink">Riwayat Kuis Bagian</h2>
                        {quiz_history.length === 0 ? (
                            <p className="text-sm text-ink-soft">Belum ada percobaan Kuis Bagian.</p>
                        ) : (
                            <div className="divide-y divide-border-subtle">
                                {quiz_history.map((item) => (
                                    <div key={item.id} className="py-2.5 flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-ink">{item.quiz_title}</p>
                                            <p className="text-xs text-ink-soft">
                                                Percobaan #{item.attempt_number} | Nilai: {item.score}
                                            </p>
                                        </div>
                                        <StatusBadge status={item.status} />
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                        <h2 className="font-display text-lg font-bold text-ink">Riwayat XP</h2>
                        {xp_history.length === 0 ? (
                            <p className="text-sm text-ink-soft">Belum ada transaksi XP.</p>
                        ) : (
                            <div className="divide-y divide-border-subtle">
                                {xp_history.map((tx) => (
                                    <div key={tx.id} className="py-2.5 flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-ink">
                                                {ACTIVITY_TYPE_LABELS[tx.activity_type] ?? tx.activity_type}
                                            </p>
                                            <p className="text-xs text-ink-soft">{tx.created_at}</p>
                                        </div>
                                        <span className="px-2.5 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                            +{tx.xp_amount} XP
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
```

### Bedah Kode Penting

1. **Agregasi XP efisien dengan `withSum` dan pengurutan deterministik (`ProfileController@index`)**:
   - Query peringkat memanggil `Profile::withSum('xpTransactions as total_xp', 'xp_amount')` hanya untuk profil `UserRole::Learner` dengan `is_active = true`.
   - Jika terdapat dua Pelajar dengan total XP sama, `strcmp($a->full_name, $b->full_name)` menjamin urutan peringkat tetap deterministik berdasarkan abjad nama.
   - Daftar `leaderboard` dipotong dengan `$rankings->take(5)->values()`, namun `current_user_rank` tetap mencari posisi Pelajar yang sedang login dari koleksi penuh `$rankings`.
2. **Pemetaan status lencana dan riwayat (`ProfileController@index`)**:
   - Seluruh 5 lencana master dari tabel `badges` selalu dikirim ke React, lalu ditandai `earned: true` jika ada baris yang cocok di `user_badges` milik Pelajar tersebut.
   - Riwayat Kuis Bagian dibatasi maksimal 20 percobaan terakhir (`where('status', '!=', AttemptStatus::InProgress)`), dan riwayat XP dibatasi 30 transaksi terbaru agar payload halaman tetap ringan.
3. **Tata letak 2 kolom dan kontras tombol aksesibel (`Profile.jsx`)**:
   - `Profile.jsx` menyerahkan komponen `leaderboardRail` ke prop `rightRail` milik `AppLayout` sehingga papan skor tampil sejajar di sisi kanan pada layar desktop dan tersusun rapi di bawah pada layar kecil.
   - Seluruh lencana XP (`bg-accent text-ink`) menjaga keterbacaan teks gelap `--color-ink` di atas warna aksen kuning-emas sesuai standar desain.
   - Lencana yang belum diraih tidak hanya dibedakan lewat opasitas, tetapi juga ikon gembok (`Lock`) sehingga status tetap jelas tanpa mengandalkan warna saja.

### Checkpoint Verifikasi

```powershell
php -l app/Http/Controllers/Learner/ProfileController.php
npm run build
```

---

## Task 7.2: Membangun `DictionaryService` dan Halaman Kamus Pelajar (`/learner/kamus`)

### Tujuan dan Konsep

Tabel `vocabularies` di PASANKU menampung dua jenis kosakata yang memiliki siklus hidup berbeda:

1. **Kosakata materi pelajaran (`first_lesson_id` terisi UUID pelajaran):** Kosakata yang muncul saat Admin menyusun materi pelajaran melalui `LessonBuilder`. Status validasinya mengikuti siklus pelajaran terkait, dan jika pelajaran tersebut dihapus atau kosakata materi diganti, entri tersebut tidak boleh mengotori kamus utama.
2. **Kosakata kamus mandiri (`first_lesson_id = null`, atau tanpa ikatan `lesson_id`):** Entri kamus yang diinput langsung oleh Admin melalui menu Kelola Kamus. Model `Vocabulary` menyediakan *query scope* `scopeDictionary()` yang menyaring `whereNull('first_lesson_id')` sehingga seluruh fitur kamus lintas peran hanya beroperasi pada entri mandiri ini.

Untuk menjaga aturan domain tetap konsisten, `DictionaryService` memusatkan seluruh logika pembuatan, pembaruan, penghapusan, pengajuan tinjauan, pembatalan pengajuan, persetujuan, dan permintaan revisi entri kamus. Di bagian pengaman paling depan, `ensureEntry()` memblokir akses dengan HTTP `404` apabila seseorang mencoba memodifikasi entri kosakata materi pelajaran (`$entry->first_lesson_id !== null`) melalui endpoint kamus. Selain itu, entri yang berstatus `pending_review` dikunci oleh `ensureEditable()` agar tidak berubah saat sedang diperiksa Validator, sedangkan perubahan pada entri yang sudah `approved` otomatis mengembalikan `validation_status` ke `draft` agar penutur/Validator meninjau ulang perubahan tersebut sebelum tampil kembali ke Pelajar.

Di sisi validasi input, `SaveVocabularyRequest` membersihkan spasi berlebih pada `pasan_word` dan `indonesian_meaning` lewat `prepareForValidation()`, lalu menerapkan aturan `Rule::unique` komposit khusus pada baris dengan `first_lesson_id` bernilai `null`. Dengan cara ini, kombinasi kata Bahasa Pasan dan arti Bahasa Indonesia yang sama tidak dapat didaftarkan ganda di kamus mandiri, tetapi tidak berbenturan dengan kosakata materi pelajaran.

### Berkas yang Dibuat atau Diubah

- `app/Services/DictionaryService.php` (baru)
- `app/Http/Controllers/Learner/DictionaryController.php` (baru)
- `resources/js/Pages/Learner/Dictionary.jsx` (baru)

### Langkah dan Kode Lengkap

#### 1. `app/Services/DictionaryService.php`

Buat berkas `app/Services/DictionaryService.php` dengan isi lengkap berikut:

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

#### 2. `app/Http/Controllers/Learner/DictionaryController.php`

Buat berkas `app/Http/Controllers/Learner/DictionaryController.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Learner;

use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Vocabulary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DictionaryController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $letter = mb_strtoupper(trim((string) $request->query('letter', '')));

        $approved = Vocabulary::dictionary()
            ->where('validation_status', ContentStatus::Approved)
            ->get();

        $letters = $approved
            ->map(fn (Vocabulary $v) => mb_strtoupper(mb_substr($v->pasan_word, 0, 1)))
            ->unique()
            ->sort()
            ->values();

        $vocabularies = $approved
            ->filter(function (Vocabulary $v) use ($q, $letter) {
                if ($letter !== '' && mb_strtoupper(mb_substr($v->pasan_word, 0, 1)) !== $letter) {
                    return false;
                }

                return $q === ''
                    || mb_stripos($v->pasan_word, $q) !== false
                    || mb_stripos($v->indonesian_meaning, $q) !== false;
            })
            ->sortBy(fn (Vocabulary $v) => mb_strtolower($v->pasan_word))
            ->map(fn (Vocabulary $v) => [
                'id' => $v->id,
                'pasan_word' => $v->pasan_word,
                'indonesian_meaning' => $v->indonesian_meaning,
                'source_note' => $v->source_note,
            ])
            ->values();

        return Inertia::render('Learner/Dictionary', [
            'vocabularies' => $vocabularies,
            'letters' => $letters,
            'filters' => [
                'q' => $q,
                'letter' => $letter,
            ],
        ]);
    }
}
```

#### 3. `resources/js/Pages/Learner/Dictionary.jsx`

Buat berkas `resources/js/Pages/Learner/Dictionary.jsx` dengan isi lengkap berikut:

```jsx
import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Search, CheckCircle2 } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import EmptyState from '../../Components/UI/EmptyState';

export default function Dictionary({ vocabularies, letters, filters }) {
    const [q, setQ] = useState(filters.q || '');

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get(
                    '/learner/kamus',
                    { q, letter: filters.letter },
                    { preserveState: true, replace: true }
                );
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const chips = [{ key: '', label: 'Semua' }, ...letters.map((l) => ({ key: l, label: l }))];

    return (
        <AppLayout>
            <Head title="Kamus Bahasa Pasan" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Kamus Bahasa Pasan
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Cari kosakata Bahasa Pasan yang sudah divalidasi oleh penutur, diurutkan sesuai abjad.
                    </p>
                </div>

                <div className="space-y-3">
                    <div className="relative">
                        <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <label htmlFor="dict_search" className="sr-only">
                            Cari kosakata Bahasa Pasan atau arti Indonesia
                        </label>
                        <input
                            id="dict_search"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari kata Bahasa Pasan atau arti Indonesia..."
                            className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2" role="group" aria-label="Filter huruf awal">
                        {chips.map((chip) => (
                            <button
                                key={chip.key || 'semua'}
                                type="button"
                                onClick={() =>
                                    router.get(
                                        '/learner/kamus',
                                        { q, letter: chip.key },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className={`min-h-11 min-w-11 px-4 rounded-[10px] text-sm font-bold border ${
                                    (filters.letter || '') === chip.key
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
                        title="Belum ada kosakata ditemukan"
                        description="Kosakata akan muncul di sini setelah ditambahkan Admin dan disetujui Validator."
                    />
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        {vocabularies.map((v) => (
                            <article key={v.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-2">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h2 className="font-bold text-lg text-ink">{v.pasan_word}</h2>
                                        <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                    </div>
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-[8px] bg-success-tint border border-success text-success text-xs font-semibold shrink-0">
                                        <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                        <span>Tervalidasi</span>
                                    </span>
                                </div>
                                {v.source_note && <p className="text-xs text-ink-soft">{v.source_note}</p>}
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
```

### Bedah Kode Penting

1. **Isolasi entri kamus mandiri lewat `first_lesson_id = null`:**
   - Pada `DictionaryService::ensureEntry()`, sistem memanggil `abort_if($entry->first_lesson_id !== null, 404)`. Hal ini memastikan kosakata milik materi pelajaran tidak dapat disunting, dihapus, atau divalidasi lewat rute kamus.
   - Karena `save()` hanya mengisi `pasan_word`, `indonesian_meaning`, `source_note`, dan `validation_status`, kolom `first_lesson_id` secara alami tetap `null` dan langsung cocok dengan scope `Vocabulary::dictionary()`.
2. **Penguncian status dan reset ke `Draft` saat revisi:**
   - `ensureEditable()` melempar `ValidationException` dengan kunci `status` jika entri sedang `PendingReview`, sehingga Admin harus membatalkan pengajuan lebih dulu jika ingin mengubahnya.
   - Setiap kali `save()` memperbarui entri yang sudah ada (termasuk yang sudah `Approved`), `validation_status` selalu disetel kembali ke `ContentStatus::Draft` agar entri yang telah disunting tidak tampil ke Pelajar sebelum disetujui ulang.
3. **Validasi unik terlingkup di `SaveVocabularyRequest`:**
   - `prepareForValidation()` men-trim `pasan_word` dan `indonesian_meaning` sebelum pemeriksaan `Rule::unique`, sehingga input dengan spasi di awal atau akhir tidak lolos sebagai entri berbeda.
   - Klausa `->whereNull('first_lesson_id')` memastikan pengecekan duplikat hanya membandingkan sesama entri kamus mandiri, bukan kosakata dari materi pelajaran. Klausa `->ignore($current?->id)` mengizinkan pembaruan catatan sumber pada entri yang sama saat proses `update`.

### Checkpoint Verifikasi

Pastikan kedua berkas tersimpan tanpa error sintaks PHP dengan menjalankan pemeriksaan lint di terminal:

```bash
php -l app/Services/DictionaryService.php
php -l app/Http/Controllers/Learner/DictionaryController.php
```

---

## Task 7.3: Mendaftarkan Rute Profil, Papan Skor, dan Kamus Pelajar serta `GamificationAndLearnerPagesTest`

### Tujuan dan Konsep

Seluruh fitur sisi Pelajar kini lengkap: jalur belajar, pemutar pelajaran, kuis bagian, remedial adaptif, halaman profil/gamifikasi, dan kamus Bahasa Pasan. Pada task ini kita mendaftarkan `/learner/kamus`, `/learner/papan-skor` (*redirect* ke profil), dan `/learner/profil` ke grup rute `learner` di `routes/web.php`, lalu memverifikasinya dengan `tests/Feature/GamificationAndLearnerPagesTest.php`.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` (diubah: menambahkan rute `learner.dictionary`, `learner.leaderboard`, `learner.profile`)
- `tests/Feature/GamificationAndLearnerPagesTest.php` (baru)

### Langkah dan Kode Lengkap

1. Buka `routes/web.php`, impor `DictionaryController` dan `ProfileController` di bagian atas berkas:

```php
use App\Http\Controllers\Learner\DictionaryController;
use App\Http\Controllers\Learner\ProfileController;
```

2. Lengkapi grup rute `learner` pada `routes/web.php` menjadi utuh seperti berikut:

```php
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
```

3. Buat berkas `tests/Feature/GamificationAndLearnerPagesTest.php` dengan isi lengkap berikut:

```php
<?php

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Enums\XpActivityType;
use App\Models\Profile;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vocabulary;
use App\Models\XpTransaction;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('dictionary only exposes approved vocabularies to learner and leaderboard/profile render xp accurately', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();

    Vocabulary::create([
        'unit_id' => $unit1->id,
        'pasan_word' => 'KataTervalidasi',
        'indonesian_meaning' => 'Arti tervalidasi',
        'validation_status' => ContentStatus::Approved,
    ]);
    Vocabulary::create([
        'unit_id' => $unit1->id,
        'pasan_word' => 'KataDrafRahasia',
        'indonesian_meaning' => 'Belum tervalidasi',
        'validation_status' => ContentStatus::Draft,
    ]);

    $user1 = User::create(['email' => 'top@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $user1->id, 'full_name' => 'Juara Satu', 'role' => UserRole::Learner, 'is_active' => true]);
    XpTransaction::create([
        'user_id' => $user1->id,
        'activity_type' => XpActivityType::Quiz,
        'reference_id' => Str::uuid()->toString(),
        'xp_amount' => 25,
        'created_at' => now(),
    ]);

    $user2 = User::create(['email' => 'me@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $user2->id, 'full_name' => 'Saya Belajar', 'role' => UserRole::Learner, 'is_active' => true]);
    XpTransaction::create([
        'user_id' => $user2->id,
        'activity_type' => XpActivityType::Lesson,
        'reference_id' => Str::uuid()->toString(),
        'xp_amount' => 10,
        'created_at' => now(),
    ]);

    $this->actingAs($user2);

    $this->get('/learner/kamus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Dictionary')
        ->has('vocabularies', 1)
        ->where('vocabularies.0.pasan_word', 'KataTervalidasi')
    );

    $this->get('/learner/papan-skor')->assertRedirect('/learner/profil');

    $this->get('/learner/profil')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Profile')
        ->where('level_info.total_xp', 10)
        ->has('badges', 5)
        ->has('leaderboard', 2)
        ->where('leaderboard.0.full_name', 'Juara Satu')
        ->where('leaderboard.1.is_current_user', true)
        ->where('current_user_rank.rank', 2)
    );
});

test('profile leaderboard is capped at top 5 while exposing current user rank outside top 5', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class]);

    $learners = [];
    for ($i = 1; $i <= 7; $i++) {
        $user = User::create([
            'email' => "learner{$i}@example.com",
            'password' => Hash::make('password123'),
        ]);
        Profile::create([
            'id' => $user->id,
            'full_name' => "Learner {$i}",
            'role' => UserRole::Learner,
            'is_active' => true,
        ]);
        XpTransaction::create([
            'user_id' => $user->id,
            'activity_type' => XpActivityType::Lesson,
            'reference_id' => Str::uuid()->toString(),
            'xp_amount' => (8 - $i) * 10,
            'created_at' => now(),
        ]);
        $learners[$i] = $user;
    }

    $this->actingAs($learners[7]);

    $this->get('/learner/profil')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Profile')
        ->has('leaderboard', 5)
        ->where('leaderboard.0.full_name', 'Learner 1')
        ->where('leaderboard.4.full_name', 'Learner 5')
        ->where('current_user_rank.rank', 7)
        ->where('current_user_rank.total_xp', 10)
    );
});
```

### Bedah Kode Penting

1. **Penghitungan daftar huruf sebelum penyaringan (`Learner\DictionaryController@index`)**: variabel `$letters` dihitung dari seluruh kosakata berstatus `approved` sebelum filter `q` dan `letter` diterapkan, sehingga chip abjad tetap utuh untuk berpindah huruf.
2. **Validasi menyeluruh di `GamificationAndLearnerPagesTest`**: memastikan kamus Pelajar hanya menampilkan kosakata `approved`, `/learner/papan-skor` mengarah ke `/learner/profil`, Papan Skor dibatasi 5 besar, dan pengguna di peringkat ke-7 tetap memperoleh `current_user_rank`.

### Checkpoint Verifikasi

Jalankan tes fitur gamifikasi & halaman Pelajar serta build aset frontend:

```powershell
php artisan test --filter=GamificationAndLearnerPagesTest
npm run build
```

Pastikan seluruh tes pada `GamificationAndLearnerPagesTest` lulus (`2 passed`) tanpa error.

---

[Sebelumnya: Modul 06](./06-kuis-bagian-dan-remedial-adaptif.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 08](./08-panel-admin-kurikulum-dan-validator.md)
