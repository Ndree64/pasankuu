[Sebelumnya: Modul 02](./02-database-enum-model-dan-seeder.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 04](./04-engine-soal-dan-layanan-inti.md)

# Modul 03: Autentikasi, Middleware, dan RBAC

Modul ini membangun gerbang masuk dan lapisan otorisasi Pasanku secara menyeluruh: berbagi konteks autentikasi dan flash message melalui Inertia, menegakkan kontrol akses berbasis peran (*Role-Based Access Control* / RBAC) di server beserta pemeriksaan status aktif akun, mendefinisikan empat Policy otorisasi, membangun halaman landing publik serta alur registrasi, login multi-identitas (username dan email), dan logout, lalu memverifikasi seluruhnya dengan suite `AuthAndRbacTest`.

---

## Task 3.1: Konfigurasi `HandleInertiaRequests`, `EnsureUserHasRole`, dan `bootstrap/app.php`

### Tujuan dan Konsep

Pada arsitektur monolit Laravel + Inertia.js, frontend React menerima data global (seperti informasi user yang sedang login, role, total XP, dan pesan flash sesi) melalui middleware `HandleInertiaRequests`. Setiap request halaman akan otomatis membawa objek `auth.user` dan `flash` tanpa perlu dikirim ulang dari masing-masing controller.

Sementara itu, perlindungan akses antar-peran (*admin*, *validator*, *learner*) tidak boleh hanya mengandalkan penyembunyian menu di UI. Laravel menegakkan RBAC di sisi server melalui middleware `EnsureUserHasRole` (didaftarkan dengan alias `role`), yang memeriksa apakah user memiliki profil aktif (`is_active = true`) dan apakah `role` pada profilnya termasuk dalam daftar peran yang diizinkan pada rute tersebut.

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Http/Middleware/EnsureUserHasRole.php`
- `bootstrap/app.php`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Middleware/HandleInertiaRequests.php`

```php
<?php

namespace App\Http\Middleware;

use App\Models\XpTransaction;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user()?->loadMissing('profile');
        $profile = $user?->profile;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user && $profile ? [
                    'id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'full_name' => $profile->full_name,
                    'role' => $profile->role->value,
                    'is_active' => $profile->is_active,
                    'total_xp' => (int) XpTransaction::where('user_id', $profile->id)->sum('xp_amount'),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'lesson_feedback' => fn () => $request->session()->get('lesson_feedback'),
                'lesson_result' => fn () => $request->session()->get('lesson_result'),
                'quiz_result' => fn () => $request->session()->get('quiz_result'),
                'preview_result' => fn () => $request->session()->get('preview_result'),
            ],
        ];
    }
}
```

#### 2. `app/Http/Middleware/EnsureUserHasRole.php`

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $profile = $user->profile;
        if (! $profile || ! $profile->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'Akun Anda tidak aktif.');
        }

        if (! in_array($profile->role->value, $roles, true)) {
            abort(403, 'Anda tidak memiliki izin mengakses halaman ini.');
        }

        return $next($request);
    }
}
```

#### 3. `bootstrap/app.php`

```php
<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

### Bedah Kode Penting

1. **Lazy Evaluation pada `flash` di `HandleInertiaRequests`**: Seluruh key di dalam array `flash` (`success`, `error`, `lesson_feedback`, `lesson_result`, `quiz_result`, `preview_result`) dibungkus dalam closure `fn () => ...` sehingga nilainya hanya dievaluasi saat Inertia benar-benar merender respons ke browser.
2. **Proyeksi `auth.user` dan `total_xp`**: `HandleInertiaRequests` memakai `$user->loadMissing('profile')` untuk mencegah query duplikat jika relasi profil sudah dimuat sebelumnya. Nilai `total_xp` dihitung langsung dari jumlah `xp_amount` di tabel `xp_transactions`, menjamin angka XP di header selalu sinkron dengan transaksi yang tercatat.
3. **Invalidasi Sesi Akun Nonaktif pada `EnsureUserHasRole`**: Apabila seorang Validator dinonaktifkan oleh Admin saat masih memiliki sesi aktif, permintaan berikutnya akan langsung memicu `Auth::logout()`, menghancurkan sesi (`invalidate()`), meregenerasi token CSRF (`regenerateToken()`), dan mengembalikan status `403`.
4. **Dukungan Multi-Peran via Variadic Parameter**: Parameter `string ...$roles` pada `EnsureUserHasRole::handle` memungkinkan rute seperti `/preview` menggunakan `role:admin,validator` sehingga Admin maupun Validator sama-sama diizinkan.

### Checkpoint Verifikasi

Pastikan ketiga berkas di atas sudah tersimpan dan tidak ada syntax error dengan menjalankan perintah:

```bash
php -l app/Http/Middleware/HandleInertiaRequests.php
php -l app/Http/Middleware/EnsureUserHasRole.php
php -l bootstrap/app.php
```

---

## Task 3.2: Membuat 4 Policy Otorisasi

### Tujuan dan Konsep

Selain middleware rute per peran, controller di Pasanku juga memanfaatkan Laravel Policy untuk memverifikasi izin aksi pada level domain (misalnya pengelolaan lesson, pengelolaan kuis, proses review validator, manajemen akun validator, serta akses Mode Pratinjau `/preview`). Laravel secara otomatis melakukan auto-discovery untuk class Policy di direktori `app/Policies/` yang berpasangan dengan modelnya, atau bisa dipanggil langsung lewat `Gate::authorize` / `$this->authorize`.

Keempat Policy berikut memastikan hanya user dengan profil aktif (`is_active = true`) dan `UserRole` yang sesuai yang dapat menjalankan operasi sensitif.

### Berkas yang Dibuat atau Diubah

- `app/Policies/LessonPolicy.php`
- `app/Policies/QuizPolicy.php`
- `app/Policies/ReviewPolicy.php`
- `app/Policies/ValidatorPolicy.php`

### Langkah dan Kode Lengkap

Buat direktori `app/Policies/` jika belum ada, lalu buat empat file Policy berikut.

#### 1. `app/Policies/LessonPolicy.php`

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

#### 2. `app/Policies/QuizPolicy.php`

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

#### 3. `app/Policies/ReviewPolicy.php`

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

#### 4. `app/Policies/ValidatorPolicy.php`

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

### Bedah Kode Penting

1. **Konsistensi Enum `UserRole`**: Seluruh perbandingan peran menggunakan `UserRole::Admin` dan `UserRole::Validator` dengan operator identitas ketat (`===` atau `in_array(..., true)`), menghindari string mentah agar aman dari kesalahan pengetikan.
2. **Pemeriksaan Ganda `is_active`**: Setiap method policy memeriksa `$user->profile?->is_active` terlebih dahulu sebelum memeriksa `role`. Penggunaan null-safe operator (`?->`) mencegah error jika suatu akun user belum memiliki baris di tabel `profiles`.
3. **Pemisahan Wewenang Review dan Publikasi**: Perhatikan bahwa `ReviewPolicy::review` hanya mengizinkan `UserRole::Validator` (Admin tidak bisa menyetujui kontennya sendiri), sedangkan `LessonPolicy::manage` dan `QuizPolicy::manage` hanya mengizinkan `UserRole::Admin` (Validator tidak bisa mengubah atau menerbitkan kurikulum).

### Checkpoint Verifikasi

Verifikasi sintaks PHP keempat berkas Policy:

```bash
php -l app/Policies/LessonPolicy.php
php -l app/Policies/QuizPolicy.php
php -l app/Policies/ReviewPolicy.php
php -l app/Policies/ValidatorPolicy.php
```

---

## Task 3.3: Membangun Halaman Landing Publik (`WelcomeController` dan `Welcome.jsx`)

### Tujuan dan Konsep

Halaman utama (`/`) merupakan etalase publik Pasanku yang dapat diakses sebelum maupun sesudah login. Apabila pengunjung belum login (`auth.user` bernilai `null`), halaman menampilkan dua tombol aksi utama: "MULAI BELAJAR" menuju `/register` dan "SUDAH PUNYA AKUN" menuju `/login`. Apabila pengguna sudah login, tombol otomatis berubah menjadi "Lanjutkan sebagai {nama}" yang mengarahkan langsung ke beranda sesuai perannya (`/${user.role}`).

Dari sisi tampilan, `Welcome.jsx` memakai `GuestLayout`, token warna desain (`bg-surface`, `text-ink`, `text-brand`), komponen `TactileButton`, dan pembatas `WovenDivider` yang telah dibangun pada Modul 01.

### Berkas yang Dibuat atau Diubah

- `app/Http/Controllers/WelcomeController.php`
- `resources/js/Pages/Welcome.jsx`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Controllers/WelcomeController.php`

```php
<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Welcome');
    }
}
```

#### 2. `resources/js/Pages/Welcome.jsx`

```jsx
import React from 'react';
import { Head, usePage } from '@inertiajs/react';
import { BookOpen, Target, ShieldCheck } from 'lucide-react';
import GuestLayout from '../Layouts/GuestLayout';
import TactileButton from '../Components/UI/TactileButton';
import WovenDivider from '../Components/UI/WovenDivider';

export default function Welcome() {
    const { auth } = usePage().props;
    const user = auth?.user;

    return (
        <GuestLayout>
            <Head title="Belajar Bahasa Pasan" />

            <section className="max-w-4xl mx-auto px-4 sm:px-6 py-10 sm:py-14 w-full flex flex-col items-center text-center">
                <img
                    src="/images/pasanku_logo_cream.png"
                    alt="Logo dan maskot ayam jago merah Pasanku"
                    width={630}
                    height={593}
                    fetchPriority="high"
                    className="w-44 sm:w-52 h-auto mb-3"
                />

                <p className="text-xs font-bold uppercase tracking-[0.08em] text-brand">
                    Bahasa kita, warisan kita.
                </p>

                <h1 className="font-display text-[28px] sm:text-[34px] lg:text-[40px] font-bold leading-[1.2] text-ink max-w-2xl mt-3">
                    Belajar Bahasa Pasan Langkah demi Langkah
                </h1>

                <p className="text-[15px] sm:text-base text-ink-soft leading-relaxed max-w-xl mt-3">
                    Pelajaran singkat, latihan interaktif, evaluasi bagian, dan rekomendasi remedial adaptif untuk pemula Bahasa Pasan di Ratahan.
                </p>

                <div className="my-5">
                    <WovenDivider />
                </div>

                {user ? (
                    <div className="w-full max-w-md">
                        <TactileButton
                            variant="brand"
                            href={`/${user.role}`}
                            className="min-h-[50px] w-full text-base"
                        >
                            Lanjutkan sebagai {user.full_name}
                        </TactileButton>
                    </div>
                ) : (
                    <div className="w-full max-w-md flex flex-col sm:flex-row gap-3 justify-center">
                        <TactileButton
                            variant="brand"
                            href="/register"
                            className="min-h-[50px] flex-1 text-base"
                        >
                            MULAI BELAJAR
                        </TactileButton>
                        <TactileButton
                            variant="neutral"
                            href="/login"
                            className="min-h-[50px] flex-1 text-base"
                        >
                            SUDAH PUNYA AKUN
                        </TactileButton>
                    </div>
                )}

                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 w-full text-left mt-10">
                    <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-2">
                        <div className="w-10 h-10 rounded-[12px] bg-brand-tint border border-border-subtle flex items-center justify-center text-brand">
                            <BookOpen className="w-5 h-5" aria-hidden="true" />
                        </div>
                        <h2 className="font-display text-lg font-bold text-ink">Pembelajaran Bertahap</h2>
                        <p className="text-sm text-ink-soft leading-relaxed">
                            Materi per bagian dengan pelajaran singkat yang langsung dipraktikkan lewat latihan.
                        </p>
                    </div>

                    <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-2">
                        <div className="w-10 h-10 rounded-[12px] bg-accent-tint border border-border-subtle flex items-center justify-center text-accent-lip">
                            <Target className="w-5 h-5" aria-hidden="true" />
                        </div>
                        <h2 className="font-display text-lg font-bold text-ink">Remedial Adaptif</h2>
                        <p className="text-sm text-ink-soft leading-relaxed">
                            Analisis otomatis kesalahan kuis bagian untuk merekomendasikan pelajaran prioritas.
                        </p>
                    </div>

                    <div className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-2">
                        <div className="w-10 h-10 rounded-[12px] bg-success-tint border border-border-subtle flex items-center justify-center text-success">
                            <ShieldCheck className="w-5 h-5" aria-hidden="true" />
                        </div>
                        <h2 className="font-display text-lg font-bold text-ink">Tervalidasi Penutur</h2>
                        <p className="text-sm text-ink-soft leading-relaxed">
                            Kosakata dan kunci jawaban diperiksa Validator sebelum terbit ke Pelajar.
                        </p>
                    </div>
                </div>
            </section>
        </GuestLayout>
    );
}
```

### Bedah Kode Penting

1. **Pemanfaatan Shared Props `auth.user`**: `Welcome.jsx` membaca `usePage().props.auth` yang disuntikkan oleh `HandleInertiaRequests`. Berkat cara ini, `WelcomeController::index()` tetap ringkas tanpa perlu mengirim props tambahan.
2. **Optimasi LCP (*Largest Contentful Paint*)**: Gambar logo utama dilengkapi atribut eksplisit `width={630}`, `height={593}`, dan `fetchPriority="high"` agar peramban memprioritaskan pemuatannya serta menghindari pergeseran layout (*Cumulative Layout Shift*).
3. **Aksesibilitas Ikon Dekoratif**: Ikon Lucide (`BookOpen`, `Target`, `ShieldCheck`) diberi `aria-hidden="true"` karena sudah dijelaskan oleh judul `<h2>` tepat di bawahnya.

### Checkpoint Verifikasi

Pastikan file PHP valid dan tidak ada import yang hilang di JSX:

```bash
php -l app/Http/Controllers/WelcomeController.php
```

---

## Task 3.4: Membangun Fitur Registrasi Learner dan Pembukaan Otomatis Bagian 1

### Tujuan dan Konsep

Pendaftaran publik di `/register` dikhususkan hanya untuk peran `learner`. Sesuai aturan domain Pasanku:
1. Input `role` apa pun yang mungkin disisipkan lewat payload HTTP dari form atau curl **harus diabaikan** di server. Controller selalu mengisi `role => UserRole::Learner` dan `is_active => true`.
2. Pembuatan baris `users`, `profiles`, dan pembukaan Bagian 1 (`unit_unlocks`) dilakukan secara atomik di dalam `DB::transaction()` agar tidak pernah terjadi akun pelajar tanpa profil atau tanpa akses ke Bagian 1.
3. Setelah mendaftar, pengguna langsung masuk ke sesi (`Auth::login`), sesi diregenerasi untuk mencegah *session fixation*, lalu diarahkan ke rute `learner.home`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Requests/Auth/RegisterRequest.php`
- `app/Http/Controllers/Auth/RegisterController.php`
- `resources/js/Pages/Auth/Register.jsx`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Requests/Auth/RegisterRequest.php`

```php
<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }
}
```

#### 2. `app/Http/Controllers/Auth/RegisterController.php`

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Profile;
use App\Models\Unit;
use App\Models\UnitUnlock;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'email' => $request->string('email')->lower()->toString(),
                'password' => Hash::make($request->string('password')->toString()),
            ]);

            $profile = Profile::create([
                'id' => $user->id,
                'full_name' => $request->string('full_name')->trim()->toString(),
                'role' => UserRole::Learner,
                'is_active' => true,
            ]);

            $unitOne = Unit::where('order_number', 1)->first();
            if ($unitOne) {
                UnitUnlock::firstOrCreate(
                    [
                        'user_id' => $profile->id,
                        'unit_id' => $unitOne->id,
                    ],
                    ['unlocked_at' => now()]
                );
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('learner.home');
    }
}
```

#### 3. `resources/js/Pages/Auth/Register.jsx`

```jsx
import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import GuestLayout from '../../Layouts/GuestLayout';
import TactileButton from '../../Components/UI/TactileButton';

export default function Register() {
    const { data, setData, post, processing, errors } = useForm({
        full_name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/register');
    };

    return (
        <GuestLayout showAuthLinks={false}>
            <Head title="Daftar Akun Pelajar" />

            <div className="flex-1 flex items-center justify-center px-4 py-8 sm:py-12">
                <div className="w-full max-w-4xl grid grid-cols-1 md:grid-cols-12 gap-8 items-center">
                    <div className="md:col-span-5 flex flex-col items-center text-center space-y-3">
                        <img
                            src="/images/pasanku_logo_cream.png"
                            alt="Maskot Pasanku"
                            width={630}
                            height={593}
                            fetchPriority="high"
                            className="w-44 sm:w-56 md:w-64 h-auto"
                        />
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Mari Belajar Pasan!
                        </h1>
                        <p className="text-sm text-ink-soft max-w-xs">
                            Buat akun Pelajar gratis untuk langsung membuka Bagian 1 dan menyimpan progres XP belajarmu.
                        </p>
                    </div>

                    <div className="md:col-span-7">
                        <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8">
                            <h2 className="font-display text-xl font-bold text-ink mb-1">
                                Daftar Akun Baru
                            </h2>
                            <p className="text-sm text-ink-soft mb-6">
                                Pendaftaran publik membuat akun Pelajar secara otomatis.
                            </p>

                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div>
                                    <label htmlFor="full_name" className="block text-sm font-semibold text-ink mb-1.5">
                                        Nama Lengkap
                                    </label>
                                    <input
                                        id="full_name"
                                        type="text"
                                        autoComplete="name"
                                        placeholder="Masukkan nama lengkap"
                                        value={data.full_name}
                                        onChange={(e) => setData('full_name', e.target.value)}
                                        className="w-full h-12 px-3.5 rounded-[12px] border border-border-control bg-surface text-ink text-[15px]"
                                        required
                                    />
                                    {errors.full_name && (
                                        <p className="mt-1.5 flex items-center gap-1.5 text-xs font-semibold text-brand">
                                            <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>{errors.full_name}</span>
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label htmlFor="email" className="block text-sm font-semibold text-ink mb-1.5">
                                        Email
                                    </label>
                                    <input
                                        id="email"
                                        type="email"
                                        autoComplete="email"
                                        placeholder="nama@email.com"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        className="w-full h-12 px-3.5 rounded-[12px] border border-border-control bg-surface text-ink text-[15px]"
                                        required
                                    />
                                    {errors.email && (
                                        <p className="mt-1.5 flex items-center gap-1.5 text-xs font-semibold text-brand">
                                            <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>{errors.email}</span>
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label htmlFor="password" className="block text-sm font-semibold text-ink mb-1.5">
                                        Password (minimal 8 karakter)
                                    </label>
                                    <input
                                        id="password"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder="Minimal 8 karakter"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        className="w-full h-12 px-3.5 rounded-[12px] border border-border-control bg-surface text-ink text-[15px]"
                                        required
                                    />
                                    {errors.password && (
                                        <p className="mt-1.5 flex items-center gap-1.5 text-xs font-semibold text-brand">
                                            <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>{errors.password}</span>
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label
                                        htmlFor="password_confirmation"
                                        className="block text-sm font-semibold text-ink mb-1.5"
                                    >
                                        Konfirmasi Password
                                    </label>
                                    <input
                                        id="password_confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder="Ulangi password"
                                        value={data.password_confirmation}
                                        onChange={(e) => setData('password_confirmation', e.target.value)}
                                        className="w-full h-12 px-3.5 rounded-[12px] border border-border-control bg-surface text-ink text-[15px]"
                                        required
                                    />
                                </div>

                                <TactileButton
                                    type="submit"
                                    variant="brand"
                                    disabled={processing}
                                    className="w-full"
                                >
                                    {processing ? 'Mendaftarkan...' : 'Buat Akun Pelajar'}
                                </TactileButton>
                            </form>

                            <p className="mt-5 text-sm text-center text-ink-soft">
                                Sudah punya akun?{' '}
                                <Link href="/login" className="font-bold text-brand underline underline-offset-2">
                                    Masuk sekarang
                                </Link>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </GuestLayout>
    );
}
```

### Bedah Kode Penting

1. **Normalisasi Email dan Nama**: Pada `RegisterController::store`, email dinormalisasi menjadi huruf kecil (`->lower()`) untuk menghindari duplikasi akun akibat perbedaan huruf kapital, sementara `full_name` dibersihkan spasi berlebih di awal/akhir dengan `->trim()`.
2. **Keamanan Role Assignment**: `RegisterRequest` sama sekali tidak memvalidasi field `role`, dan `RegisterController` menuliskan `'role' => UserRole::Learner` secara hardcode. Jika penyerang mengirim `role: "admin"` lewat payload POST, nilai tersebut diabaikan total.
3. **Pembukaan Bagian 1 Idempoten**: Pencarian `Unit::where('order_number', 1)->first()` dipadukan dengan `UnitUnlock::firstOrCreate(...)` memastikan proses registrasi tetap aman walaupun bagian pertama belum ada (misalnya saat testing terisolasi) atau sudah pernah dibuka.
4. **Inertia `useForm` dan Target Sentuh**: Di `Register.jsx`, seluruh input menggunakan tinggi `h-12` (48px, melampaui standar target sentuh minimal 44px), menampilkan ikon `AlertCircle` di sebelah pesan error validasi Laravel sehingga error tidak hanya mengandalkan warna merah saja.

### Checkpoint Verifikasi

Jalankan pemeriksaan sintaks PHP pada FormRequest dan Controller:

```bash
php -l app/Http/Requests/Auth/RegisterRequest.php
php -l app/Http/Controllers/Auth/RegisterController.php
```

---

## Task 3.5: Membangun Fitur Login Multi-Identitas (Username/Email, Rate Limiting, Cek `is_active`) dan Logout

### Tujuan dan Konsep

Pasanku memiliki dua pola login dalam satu form:
- **Learner** mendaftar dan masuk menggunakan `email`.
- **Admin** dan **Validator** (yang dibuat dari seeder atau panel Admin) masuk menggunakan `username`.

`LoginController::store` mendeteksi otomatis apakah input `login` mengandung karakter `@`. Jika ada `@`, autentikasi mencocokkan kolom `email`; jika tidak ada, mencocokkan kolom `username`. Selain itu, login dilindungi oleh:
1. **Rate Limiting**: Maksimal 5 percobaan gagal per kombinasi `login|ip` dengan jeda kunci 60 detik.
2. **Pemeriksaan `is_active`**: Jika kredensial benar tetapi profil belum ada atau `is_active` bernilai `false`, sesi segera dilogout dan diinvalidasi sebelum redirect, lalu mengembalikan pesan error pada field `login`.
3. **Redirect Per Peran**: Setelah sukses dan `session()->regenerate()`, user diarahkan ke `admin.dashboard`, `validator.queue`, atau `learner.home` sesuai `UserRole`.

### Berkas yang Dibuat atau Diubah

- `app/Http/Requests/Auth/LoginRequest.php`
- `app/Http/Controllers/Auth/LoginController.php`
- `app/Http/Controllers/Auth/LogoutController.php`
- `resources/js/Pages/Auth/Login.jsx`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Requests/Auth/LoginRequest.php`

```php
<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }
}
```

#### 2. `app/Http/Controllers/Auth/LoginController.php`

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $loginInput = Str::lower(trim($request->string('login')->toString()));
        $throttleKey = Str::transliterate($loginInput.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'login' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $field = str_contains($loginInput, '@') ? 'email' : 'username';
        $credentials = [
            $field => $loginInput,
            'password' => $request->string('password')->toString(),
        ];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'login' => 'Email/username atau password tidak sesuai.',
            ]);
        }

        $user = Auth::user()->load('profile');
        $profile = $user->profile;

        if (! $profile || ! $profile->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'login' => 'Email/username atau password tidak sesuai, atau akun sedang dinonaktifkan.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return match ($profile->role) {
            UserRole::Admin => redirect()->route('admin.dashboard'),
            UserRole::Validator => redirect()->route('validator.queue'),
            UserRole::Learner => redirect()->route('learner.home'),
        };
    }
}
```

#### 3. `app/Http/Controllers/Auth/LogoutController.php`

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('welcome');
    }
}
```

#### 4. `resources/js/Pages/Auth/Login.jsx`

```jsx
import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import GuestLayout from '../../Layouts/GuestLayout';
import TactileButton from '../../Components/UI/TactileButton';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({
        login: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/login');
    };

    return (
        <GuestLayout showAuthLinks={false}>
            <Head title="Masuk" />

            <div className="flex-1 flex items-center justify-center px-4 py-8 sm:py-12">
                <div className="w-full max-w-4xl grid grid-cols-1 md:grid-cols-12 gap-8 items-center">
                    <div className="md:col-span-5 flex flex-col items-center text-center space-y-3">
                        <img
                            src="/images/pasanku_logo_cream.png"
                            alt="Maskot Pasanku"
                            width={630}
                            height={593}
                            fetchPriority="high"
                            className="w-44 sm:w-56 md:w-64 h-auto"
                        />
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Mari Belajar Pasan!
                        </h1>
                        <p className="text-sm text-ink-soft max-w-xs">
                            Masuk dengan email (Pelajar) atau username (Admin dan Validator).
                        </p>
                    </div>

                    <div className="md:col-span-7">
                        <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-6 sm:p-8">
                            <h2 className="font-display text-xl font-bold text-ink mb-1">
                                Masuk ke Akun Pasanku
                            </h2>
                            <p className="text-sm text-ink-soft mb-6">
                                Gunakan email atau username beserta password kamu.
                            </p>

                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div>
                                    <label htmlFor="login" className="block text-sm font-semibold text-ink mb-1.5">
                                        Email atau Username
                                    </label>
                                    <input
                                        id="login"
                                        type="text"
                                        autoComplete="username"
                                        placeholder="email@contoh.com atau username"
                                        value={data.login}
                                        onChange={(e) => setData('login', e.target.value)}
                                        className="w-full h-12 px-3.5 rounded-[12px] border border-border-control bg-surface text-ink text-[15px]"
                                        required
                                    />
                                    {errors.login && (
                                        <p className="mt-1.5 flex items-center gap-1.5 text-xs font-semibold text-brand">
                                            <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>{errors.login}</span>
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label htmlFor="password" className="block text-sm font-semibold text-ink mb-1.5">
                                        Password
                                    </label>
                                    <input
                                        id="password"
                                        type="password"
                                        autoComplete="current-password"
                                        placeholder="Masukkan password"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        className="w-full h-12 px-3.5 rounded-[12px] border border-border-control bg-surface text-ink text-[15px]"
                                        required
                                    />
                                    {errors.password && (
                                        <p className="mt-1.5 flex items-center gap-1.5 text-xs font-semibold text-brand">
                                            <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>{errors.password}</span>
                                        </p>
                                    )}
                                </div>

                                <div className="flex items-center gap-2.5">
                                    <input
                                        id="remember"
                                        type="checkbox"
                                        checked={data.remember}
                                        onChange={(e) => setData('remember', e.target.checked)}
                                        className="w-4 h-4 accent-brand rounded"
                                    />
                                    <label htmlFor="remember" className="text-sm text-ink-soft">
                                        Ingat saya di perangkat ini
                                    </label>
                                </div>

                                <TactileButton
                                    type="submit"
                                    variant="brand"
                                    disabled={processing}
                                    className="w-full"
                                >
                                    {processing ? 'Memproses...' : 'Masuk'}
                                </TactileButton>
                            </form>

                            <p className="mt-5 text-sm text-center text-ink-soft">
                                Belum punya akun Pelajar?{' '}
                                <Link href="/register" className="font-bold text-brand underline underline-offset-2">
                                    Daftar di sini
                                </Link>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </GuestLayout>
    );
}
```

### Bedah Kode Penting

1. **Deteksi Identitas Login**: Baris `$field = str_contains($loginInput, '@') ? 'email' : 'username';` membuat satu field input `login` bisa melayani email maupun username secara mulus tanpa menambah tombol pilih tipe akun di UI.
2. **Proteksi Brute Force dengan `RateLimiter`**: Kunci throttle menggabungkan `$loginInput` (sudah dinormalisasi huruf kecil dan transliterasi ASCII) serta `$request->ip()`. Setelah 5 kali gagal, percobaan ke-6 langsung ditolak sebelum menyentuh database/hashing password, dan counter direset (`RateLimiter::clear`) saat login sukses.
3. **Penanganan Akun Nonaktif Saat Login**: Berbeda dari `EnsureUserHasRole` yang mengembalikan `403` saat sesi sudah ada, saat mencoba login dengan akun nonaktif `LoginController` melakukan `Auth::logout()`, membersihkan sesi, dan melempar `ValidationException` pada field `login` agar form menampilkan pesan yang jelas tanpa membocorkan status internal akun secara berlebihan.
4. **Exhaustive `match` pada `UserRole`**: `match ($profile->role)` memastikan setiap kasus Enum `UserRole` (`Admin`, `Validator`, `Learner`) punya rute tujuan yang jelas.

### Checkpoint Verifikasi

Pastikan sintaks seluruh file PHP autentikasi bersih:

```bash
php -l app/Http/Requests/Auth/LoginRequest.php
php -l app/Http/Controllers/Auth/LoginController.php
php -l app/Http/Controllers/Auth/LogoutController.php
```

---

## Task 3.6: Menyusun Rute Awal `routes/web.php` (dengan Placeholder Sementara) dan Menguji `AuthAndRbacTest`

### Tujuan dan Konsep

Pada tahap Modul 03 ini, controller beranda untuk Learner (`LearningPathController`), Validator (`ReviewQueueController`), Admin (`DashboardController`), dan Mode Pratinjau (`PreviewController`) belum dibuat karena masing-masing akan dibangun pada modul berikutnya. Namun, `LoginController`, `RegisterController`, dan `AuthAndRbacTest` sudah membutuhkan nama rute `learner.home`, `validator.queue`, `admin.dashboard`, dan `preview.path` lengkap dengan proteksi middleware `auth` dan `role:*`.

Oleh karena itu, pada tahap ini kita menulis `routes/web.php` dengan **4 rute placeholder sementara** yang tetap terlindungi penuh oleh `['auth', 'role:...']`. Keempat rute placeholder ini bersifat sementara agar seluruh alur redirect dan pengujian RBAC langsung berjalan dan lulus pada tahap ini, lalu **akan diganti dengan Controller aslinya pada Modul 05 (Learner), Modul 07 (Validator & Preview), dan Modul 08 (Admin)**.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` (versi tahap awal dengan 4 placeholder sementara)
- `tests/Feature/AuthAndRbacTest.php`

### Langkah dan Kode Lengkap

#### 1. `routes/web.php` (Tahap Awal Modul 03)

Salin kode berikut ke `routes/web.php`. Catatan penting: 4 rute closure di dalam grup `learner.`, `validator.`, `admin.`, dan `preview.` adalah placeholder sementara yang akan diganti menjadi controller penuh pada Modul 05, 08, dan 09.

```php
<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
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

// Placeholder sementara (diganti Controller asli pada Modul 05, 08, dan 09)
Route::middleware(['auth', 'role:learner'])->prefix('learner')->name('learner.')->group(function () {
    Route::get('/', fn () => response('Learner Home Placeholder'))->name('home');
});

Route::middleware(['auth', 'role:validator'])->prefix('validator')->name('validator.')->group(function () {
    Route::get('/', fn () => response('Validator Queue Placeholder'))->name('queue');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => response('Admin Dashboard Placeholder'))->name('dashboard');
});

Route::middleware(['auth', 'role:admin,validator'])->prefix('preview')->name('preview.')->group(function () {
    Route::get('/', fn () => response('Preview Path Placeholder'))->name('path');
});
```

#### 2. `tests/Feature/AuthAndRbacTest.php`

```php
<?php

use App\Enums\UserRole;
use App\Models\Profile;
use App\Models\Unit;
use App\Models\UnitUnlock;
use App\Models\User;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('welcome, login, and register pages render via inertia', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Welcome'));
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
});

test('public registration always assigns learner role, ignores forged role input, and unlocks bagian 1', function () {
    $this->seed(InitialCurriculumSeeder::class);

    $response = $this->post('/register', [
        'full_name' => 'Peserta Baru',
        'email' => 'learner@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'admin',
    ]);

    $response->assertRedirect(route('learner.home'));

    $user = User::where('email', 'learner@example.com')->firstOrFail();
    $profile = $user->profile;

    expect($profile->role)->toBe(UserRole::Learner);
    expect($profile->is_active)->toBeTrue();

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    expect(UnitUnlock::where('user_id', $profile->id)->where('unit_id', $unit1->id)->exists())->toBeTrue();
});

test('login accepts username for admin/validator and email for learner, redirecting per role and rejecting inactive accounts', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $this->post('/login', [
        'login' => 'admin',
        'password' => 'password123',
    ])->assertRedirect(route('admin.dashboard'));

    $this->post('/logout')->assertRedirect(route('welcome'));

    $this->post('/login', [
        'login' => 'validator',
        'password' => 'password123',
    ])->assertRedirect(route('validator.queue'));

    $this->post('/logout');

    $validator = User::where('username', 'validator')->firstOrFail();
    $validator->profile->update(['is_active' => false]);

    $this->post('/login', [
        'login' => 'validator',
        'password' => 'password123',
    ])->assertSessionHasErrors('login');

    $this->assertGuest();

    // Learner registers with email and logs back in with email
    $this->post('/register', [
        'full_name' => 'Siswa Email',
        'email' => 'siswa_email@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect(route('learner.home'));

    $this->post('/logout');

    $this->post('/login', [
        'login' => 'siswa_email@example.com',
        'password' => 'password123',
    ])->assertRedirect(route('learner.home'));
});

test('cross-role routes return 403 forbidden', function () {
    $user = User::create([
        'email' => 'learner2@example.com',
        'password' => Hash::make('password123'),
    ]);
    Profile::create([
        'id' => $user->id,
        'full_name' => 'Learner Dua',
        'role' => UserRole::Learner,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    $this->get('/admin')->assertForbidden();
    $this->get('/validator')->assertForbidden();
    $this->get('/preview')->assertForbidden();
});
```

### Bedah Kode Penting

1. **Mengapa Rute Placeholder Tetap Menggunakan Middleware `role:*`**: Meskipun hanya mengembalikan `response('... Placeholder')`, grup rute sudah memasang `['auth', 'role:learner']`, `['auth', 'role:validator']`, `['auth', 'role:admin']`, dan `['auth', 'role:admin,validator']`. Dengan begitu, pengujian `cross-role routes return 403 forbidden` di `AuthAndRbacTest` benar-benar menguji middleware `EnsureUserHasRole` secara nyata.
2. **Transisi Rute pada Modul Berikutnya**: Nantinya, placeholder `learner.home` akan digantikan oleh `LearningPathController@index` (Modul 05), `validator.queue` oleh `ReviewQueueController@index` dan `preview.path` oleh `PreviewController@path` (Modul 07), serta `admin.dashboard` oleh `DashboardController@index` (Modul 08).
3. **Empat Skenario Kunci di `AuthAndRbacTest`**:
   - Halaman Inertia publik (`Welcome`, `Auth/Login`, `Auth/Register`) merender komponen yang tepat.
   - Registrasi publik mengabaikan `role => 'admin'`, menyimpan `UserRole::Learner`, dan membuka `Bagian 1`.
   - Login menerima `username` untuk Admin/Validator, menolak akun dengan `is_active = false`, dan menerima `email` untuk Learner.
   - Akses silang peran dari Learner ke `/admin`, `/validator`, dan `/preview` ditolak dengan HTTP `403`.

### Checkpoint Verifikasi

Jalankan pengujian fitur autentikasi dan RBAC beserta build aset frontend Vite:

```bash
php artisan test --filter=AuthAndRbacTest
npm run build
```

Pastikan keempat test di `AuthAndRbacTest` berstatus **PASS** dan `npm run build` selesai tanpa galat kompilasi JSX maupun CSS.

---

[Sebelumnya: Modul 02](./02-database-enum-model-dan-seeder.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 04](./04-engine-soal-dan-layanan-inti.md)

