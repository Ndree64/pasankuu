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

#### 1. `app/Http/Middleware/HandleInertiaRequests.php`
- **Fungsi & Tujuan:** Menjadi middleware jembatan Inertia.js yang menyuntikkan *shared props* global (`auth.user` dan `flash`) ke seluruh halaman React secara otomatis pada setiap permintaan web.
- **Penjelasan Kode:**
  - Properti `$rootView = 'app'` mengarahkan Inertia memakai template root `resources/views/app.blade.php`; method `version()` mewarisi deteksi versi aset bawaan Inertia agar halaman otomatis dimuat ulang saat bundel Vite berubah.
  - Di `share(Request $request)`, data `auth.user` hanya dikirim bila `$user` dan `$profile` keduanya ada, dengan proyeksi kolom eksplisit (`id`, `username`, `email`, `full_name`, `role` sebagai string `$profile->role->value`, `is_active`, dan `total_xp`). Proyeksi eksplisit mencegah kolom sensitif seperti `password` atau `remember_token` ikut bocor ke payload `data-page`.
  - Seluruh kunci `flash` (`success`, `error`, `lesson_feedback`, `lesson_result`, `quiz_result`, `preview_result`) dibungkus dalam *closure* `fn () => $request->session()->get(...)` agar dievaluasi secara *lazy* hanya ketika respons Inertia benar-benar dirender.
- **Breakdown Query & Database:**
  - `$request->user()?->loadMissing('profile')`: memuat relasi `profile` hanya jika belum dimuat di request ini, sehingga menghindari query duplikat (`SELECT * FROM profiles WHERE id = ? LIMIT 1`).
  - `(int) XpTransaction::where('user_id', $profile->id)->sum('xp_amount')`: menjalankan agregasi `SELECT SUM(xp_amount) FROM xp_transactions WHERE user_id = ?` untuk menghitung total XP langsung dari buku besar transaksi (`xp_transactions`), menjamin angka XP di header/sidebar selalu akurat dan tidak pernah menyimpang dari sumber kebenaran database.

#### 2. `app/Http/Middleware/EnsureUserHasRole.php`
- **Fungsi & Tujuan:** Menegakkan kontrol akses berbasis peran (RBAC) dan status aktif akun di sisi server sehingga akses lintas peran atau akun yang dinonaktifkan selalu diblokir sebelum mencapai controller.
- **Penjelasan Kode:**
  - Signature `handle(Request $request, Closure $next, string ...$roles)` memanfaatkan parameter variadik `...$roles` agar satu middleware bisa menerima satu peran (`role:admin`) maupun banyak peran sekaligus (`role:admin,validator` pada rute `/preview`).
  - Jika `$request->user()` kosong, middleware langsung mengarahkan ke rute `login`.
  - Jika `$profile` tidak ada atau `! $profile->is_active`, middleware langsung mengeksekusi pencabutan sesi penuh (`Auth::logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`) lalu menghentikan permintaan dengan `abort(403, 'Akun Anda tidak aktif.')`. Mekanisme ini memastikan Validator yang dinonaktifkan Admin langsung terputus pada request berikutnya tanpa menunggu sesi kedaluwarsa.
  - Pemeriksaan `! in_array($profile->role->value, $roles, true)` memakai perbandingan ketat (`strict: true`) dan mengembalikan HTTP `403` untuk setiap percobaan akses silang peran.
- **Breakdown Query & Database:**
  - `$profile = $user->profile`: mengambil baris profil 1-ke-1 dari tabel `profiles` (atau memakai relasi yang sudah di-cache pada instance `$user`) guna memverifikasi kolom `is_active` dan `role` langsung terhadap state database terkini.

#### 3. `bootstrap/app.php`
- **Fungsi & Tujuan:** Menjadi titik konfigurasi inti aplikasi Laravel 13 untuk mendaftarkan rute, middleware web, alias middleware RBAC, dan format penanganan pengecualian.
- **Penjelasan Kode:**
  - `withRouting(...)` menghubungkan `routes/web.php`, `routes/console.php`, dan endpoint pengecekan kesehatan `/up`.
  - `withMiddleware(...)` menambahkan `HandleInertiaRequests::class` ke akhir tumpukan middleware `web` agar *shared props* selalu tersedia setelah sesi dan autentikasi aktif, serta mendaftarkan alias `'role' => EnsureUserHasRole::class` agar mudah dipakai di deklarasi rute.
  - `withExceptions(...)` memastikan request ke `api/*` atau yang mengharapkan JSON (`$request->expectsJson()`) merender respons error dalam format JSON.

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

#### 1. `app/Policies/LessonPolicy.php`
- **Fungsi & Tujuan:** Mengatur otorisasi level domain untuk pengelolaan konten pelajaran (CRUD, kirim tinjauan, terbitkan) dan akses pratinjau pelajaran.
- **Penjelasan Kode:**
  - Method `manage(User $user): bool` mengizinkan aksi hanya jika `$user->profile?->is_active` bernilai benar dan `$user->profile->role === UserRole::Admin` (menggunakan Enum `UserRole` dengan perbandingan ketat `===`, bukan string mentah).
  - Method `preview(User $user): bool` mengizinkan `UserRole::Admin` dan `UserRole::Validator` aktif melalui `in_array(..., true)` untuk mengakses Mode Pratinjau `/preview`, sambil tetap menolak `Learner` atau akun nonaktif.
  - Operator null-safe `?->` mencegah galat fatal apabila objek `User` belum memiliki baris relasi `profile`.

#### 2. `app/Policies/QuizPolicy.php`
- **Fungsi & Tujuan:** Mengatur otorisasi level domain untuk pengelolaan kuis unit beserta soalnya serta pratinjau kuis di `/preview`.
- **Penjelasan Kode:**
  - Method `manage(User $user): bool` membatasi pembuatan, pengeditan, dan publikasi kuis khusus bagi `UserRole::Admin` yang aktif (`is_active = true`), mencegah Validator mengubah atau menerbitkan kuis.
  - Method `preview(User $user): bool` membuka akses pratinjau kuis tanpa penyimpanan progres untuk `UserRole::Admin` dan `UserRole::Validator` yang aktif.

#### 3. `app/Policies/ReviewPolicy.php`
- **Fungsi & Tujuan:** Menegakkan pemisahan wewenang (*separation of duties*) pada proses validasi konten agar hanya Validator yang boleh menyetujui atau meminta revisi materi/kuis.
- **Penjelasan Kode:**
  - Method `review(User $user): bool` memeriksa `$user->profile?->is_active && $user->profile->role === UserRole::Validator`. Admin sengaja tidak diizinkan di sini sehingga Admin tidak pernah dapat menyetujui konten buatannya sendiri.

#### 4. `app/Policies/ValidatorPolicy.php`
- **Fungsi & Tujuan:** Melindungi operasi manajemen akun Validator (membuat akun Validator baru, menonaktifkan/mengaktifkan kembali, mereset akses).
- **Penjelasan Kode:**
  - Method `manage(User $user): bool` hanya mengembalikan `true` bagi `UserRole::Admin` dengan profil aktif (`$user->profile?->is_active`), memastikan Validator maupun Learner tidak bisa memodifikasi akun Validator lain.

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

#### 1. `app/Http/Controllers/WelcomeController.php`
- **Fungsi & Tujuan:** Menjadi *thin controller* untuk rute publik `/` yang langsung merender halaman depan `Welcome` melalui Inertia.js.
- **Penjelasan Kode:**
  - Method `index(): Response` hanya memanggil `Inertia::render('Welcome')` tanpa query database tambahan karena status login (`auth.user`) sudah otomatis disuntikkan oleh `HandleInertiaRequests`.

#### 2. `resources/js/Pages/Welcome.jsx`
- **Fungsi & Tujuan:** Menampilkan etalase publik PASANKU yang memperkenalkan alur belajar Bahasa Pasan sekaligus mengarahkan pengunjung ke registrasi, login, atau dasbor perannya masing-masing.
- **Penjelasan Kode:**
  - Membaca `const { auth } = usePage().props` dan `const user = auth?.user` untuk mengganti blok CTA secara kondisional: jika sudah login tampil satu `TactileButton` "Lanjutkan sebagai `{user.full_name}`" menuju `/${user.role}`; jika tamu tampil dua tombol sejajar (`MULAI BELAJAR` ke `/register` dan `SUDAH PUNYA AKUN` ke `/login`).
  - Gambar maskot `/images/pasanku_logo_cream.png` dilengkapi dimensi eksplisit `width={630}`, `height={593}`, dan `fetchPriority="high"` untuk mengoptimalkan *Largest Contentful Paint* (LCP) dan mencegah pergeseran tata letak (CLS).
  - Tiga kartu keunggulan di bagian bawah memakai grid responsif `grid-cols-1 md:grid-cols-3`, token warna semantik (`bg-brand-tint`, `bg-accent-tint`, `bg-success-tint`), dan ikon Lucide dengan `aria-hidden="true"` karena maknanya sudah diwakili judul `<h2>`.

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

#### 1. `app/Http/Requests/Auth/RegisterRequest.php`
- **Fungsi & Tujuan:** Memvalidasi payload pendaftaran publik di lapisan batas kepercayaan sebelum data diproses oleh `RegisterController`.
- **Penjelasan Kode:**
  - `authorize()` mengembalikan `true` karena rute ini memang terbuka untuk pengunjung tamu (`guest`).
  - `rules()` mewajibkan `full_name` (string maks. 150 karakter), `email` (format email valid, maks. 255 karakter), dan `password` (minimal 8 karakter lewat `Password::min(8)` serta cocok dengan `password_confirmation` lewat `confirmed`).
  - Field `role` sengaja tidak dimasukkan ke `rules()` sehingga tidak pernah diterima atau diteruskan sebagai input yang sah.
- **Breakdown Query & Database:**
  - Aturan `'unique:users,email'` memicu query `SELECT COUNT(*) FROM users WHERE email = ?` di server sebelum transaksi berjalan, mencegah pendaftaran email duplikat sebelum menyentuh constraint unik database.

#### 2. `app/Http/Controllers/Auth/RegisterController.php`
- **Fungsi & Tujuan:** Menangani tampilan form registrasi (`create`) serta pembuatan akun Pelajar baru lengkap dengan profil dan pembukaan otomatis Bagian 1 (`store`).
- **Penjelasan Kode:**
  - `create()` merender komponen Inertia `Auth/Register`.
  - Di `store(RegisterRequest $request)`, email dinormalisasi huruf kecil (`->lower()`) agar tidak terjadi duplikasi akibat perbedaan kapitalisasi, `full_name` dibersihkan spasi berlebih (`->trim()`), dan password di-hash eksplisit dengan `Hash::make(...)`.
  - Setelah transaksi selesai, `Auth::login($user)` memulai sesi autentikasi, `$request->session()->regenerate()` meregenerasi ID sesi untuk mencegah serangan *session fixation*, lalu mengarahkan ke `route('learner.home')`.
- **Breakdown Query & Database:**
  - **`DB::transaction(function () { ... })`:** Membungkus seluruh proses `INSERT` ke `users`, `profiles`, dan `unit_unlocks` dalam satu transaksi atomik. Jika salah satu langkah gagal, seluruh perubahan di-rollback sehingga tidak pernah ada akun tanpa profil atau tanpa akses Bagian 1.
  - **`User::create([...])` & `Profile::create([...])`:** Membuat baris akun dan profil 1-ke-1 (`'id' => $user->id`) dengan `'role' => UserRole::Learner` dan `'is_active' => true` yang di-hardcode di server. Upaya manipulasi payload (mis. mengirim `role: "admin"`) diabaikan total.
  - **`Unit::where('order_number', 1)->first()`:** Mencari Bagian pertama kurikulum berdasarkan urutan (`order_number = 1`); pengecekan `if ($unitOne)` menjaga registrasi tidak gagal pada skenario pengujian terisolasi yang belum menjalankan seeder kurikulum.
  - **`UnitUnlock::firstOrCreate(['user_id' => $profile->id, 'unit_id' => $unitOne->id], ['unlocked_at' => now()])`:** Memastikan pembukaan Bagian 1 bersifat idempoten—memeriksa keberadaan baris terlebih dahulu lalu hanya melakukan `INSERT` bila belum ada, menjaga konsistensi constraint unik `(user_id, unit_id)`.

#### 3. `resources/js/Pages/Auth/Register.jsx`
- **Fungsi & Tujuan:** Menyediakan antarmuka formulir pendaftaran Pelajar responsif (2 kolom di desktop, 1 kolom di mobile) dengan umpan balik validasi yang aksesibel.
- **Penjelasan Kode:**
  - Hook `useForm` milik `@inertiajs/react` mengelola state `full_name`, `email`, `password`, `password_confirmation`, status `processing`, dan objek `errors` dari Laravel.
  - `handleSubmit` mencegah submit browser bawaan (`e.preventDefault()`) dan mengirim `post('/register')`; selama `processing` aktif, tombol `TactileButton` dinonaktifkan dengan label `'Mendaftarkan...'` untuk mencegah klik ganda.
  - Setiap input memakai tinggi `h-12` (48px ≥ 44px), atribut `autoComplete` standar (`name`, `email`, `new-password`), dan menampilkan pesan error validasi bersama ikon `AlertCircle` sehingga indikasi kesalahan tidak hanya mengandalkan warna merah.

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

#### 1. `app/Http/Requests/Auth/LoginRequest.php`
- **Fungsi & Tujuan:** Memvalidasi struktur input login multi-identitas sebelum autentikasi dijalankan oleh `LoginController`.
- **Penjelasan Kode:**
  - Field `login` divalidasi sebagai `['required', 'string', 'max:255']` (bukan aturan `email`) agar mampu menerima baik email Pelajar maupun username Admin/Validator.
  - Field `password` wajib diisi sebagai string, dan `remember` divalidasi sebagai `boolean` opsional untuk fitur "Ingat saya".

#### 2. `app/Http/Controllers/Auth/LoginController.php`
- **Fungsi & Tujuan:** Mengelola tampilan form masuk (`create`) serta proses autentikasi multi-identitas dengan proteksi *brute force*, verifikasi status aktif akun, regenerasi sesi, dan pengalihan berbasis peran (`store`).
- **Penjelasan Kode:**
  - **Normalisasi & Rate Limiting:** `$loginInput` diubah ke huruf kecil dan di-trim, lalu digabung dengan `$request->ip()` melalui `Str::transliterate(...)` menjadi `$throttleKey`. `RateLimiter::tooManyAttempts($throttleKey, 5)` langsung menolak percobaan ke-6 sebelum menyentuh database atau bcrypt, dan menampilkan sisa detik dari `RateLimiter::availableIn($throttleKey)`. Saat gagal, `RateLimiter::hit($throttleKey, 60)` mencatat kegagalan dengan jendela 60 detik; saat sukses, `RateLimiter::clear($throttleKey)` mereset penghitung.
  - **Deteksi Identitas Otomatis:** `$field = str_contains($loginInput, '@') ? 'email' : 'username';` memilih kolom autentikasi otomatis tanpa perlu tab/toggle peran di UI.
  - **Regenerasi Sesi & Redirect Exhaustive:** `$request->session()->regenerate()` mencegah *session fixation*, lalu ekspresi `match ($profile->role)` mengarahkan setiap kasus Enum `UserRole` (`Admin` → `admin.dashboard`, `Validator` → `validator.queue`, `Learner` → `learner.home`).
- **Breakdown Query & Database:**
  - **`Auth::attempt($credentials, $request->boolean('remember'))`:** Menjalankan query `SELECT * FROM users WHERE email = ? LIMIT 1` atau `WHERE username = ? LIMIT 1` sesuai `$field`, lalu memverifikasi hash bcrypt password di server dan menyimpan token `remember_token` bila `remember` dicentang.
  - **`Auth::user()->load('profile')`:** Melakukan *eager-load* relasi `profile` (`SELECT * FROM profiles WHERE id = ?`) tepat setelah kredensial cocok untuk memeriksa kolom `is_active` dan `role`.
  - **Pencabutan Sesi Akun Nonaktif (`! $profile || ! $profile->is_active`):** Jika akun dinonaktifkan, sesi segera ditutup (`Auth::logout()`, `invalidate()`, `regenerateToken()`) dan melempar `ValidationException` pada field `login` dengan pesan generik agar status internal akun tidak terekspos berlebihan sekaligus menjaga pengguna tetap berstatus tamu (*guest*).

#### 3. `app/Http/Controllers/Auth/LogoutController.php`
- **Fungsi & Tujuan:** Mengakhiri sesi pengguna terautentikasi secara bersih dan aman.
- **Penjelasan Kode:**
  - Method `destroy(Request $request)` menjalankan tiga langkah keamanan standar Laravel secara berurutan: `Auth::logout()` (menghapus state autentikasi), `$request->session()->invalidate()` (menghapus seluruh data sesi di server), dan `$request->session()->regenerateToken()` (mencegah penyalahgunaan token CSRF lama), lalu mengarahkan ke rute `welcome`.

#### 4. `resources/js/Pages/Auth/Login.jsx`
- **Fungsi & Tujuan:** Menampilkan halaman masuk dua kolom responsif untuk seluruh peran (Pelajar, Validator, Admin) dalam satu formulir terpadu.
- **Penjelasan Kode:**
  - Menggunakan `useForm({ login: '', password: '', remember: false })` dari Inertia dan `handleSubmit` yang mengeksekusi `post('/login')`.
  - Membungkus halaman dengan `<GuestLayout showAuthLinks={false}>` agar header tidak mendistraksi proses login.
  - Input `login` (`type="text"`, `autoComplete="username"`) dan `password` (`autoComplete="current-password"`) memakai tinggi `h-12` (48px), menampilkan galat per field dengan ikon `AlertCircle`, menyediakan checkbox `remember`, serta menonaktifkan `TactileButton` selama `processing` (`'Memproses...'`).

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

#### 1. `routes/web.php` (Tahap Awal Modul 03)
- **Fungsi & Tujuan:** Menetapkan seluruh rute autentikasi publik dan kerangka awal empat grup rute berproteksi peran (`learner`, `validator`, `admin`, `preview`) agar redirect login/registrasi dan pengujian RBAC dapat diverifikasi penuh sejak Modul 03.
- **Penjelasan Kode:**
  - Rute publik `GET /` (`welcome`) dapat diakses semua pengguna.
  - Grup `Route::middleware('guest')` melindungi `GET/POST /login` dan `GET/POST /register` agar pengguna yang sudah masuk tidak mengakses ulang halaman autentikasi; sebaliknya `POST /logout` dilindungi middleware `auth` dan wajib metode `POST`.
  - Empat grup rute placeholder (`learner.home`, `validator.queue`, `admin.dashboard`, `preview.path`) tetap memasang middleware nyata `['auth', 'role:learner']`, `['auth', 'role:validator']`, `['auth', 'role:admin']`, dan `['auth', 'role:admin,validator']`. Keempat closure sementara ini akan diganti oleh controller penuh pada Modul 05 (`LearningPathController`), Modul 07 (`ReviewQueueController` & `PreviewController`), dan Modul 08 (`DashboardController`).

#### 2. `tests/Feature/AuthAndRbacTest.php`
- **Fungsi & Tujuan:** Memverifikasi secara otomatis seluruh aturan domain autentikasi dan RBAC pada database SQLite `:memory:` menggunakan Pest dan helper `assertInertia`.
- **Penjelasan Kode:**
  - **Test 1 (`welcome, login, and register pages render via inertia`):** Memastikan `GET /`, `/login`, dan `/register` mengembalikan HTTP `200` dan merender komponen React yang tepat (`Welcome`, `Auth/Login`, `Auth/Register`).
  - **Test 2 (`public registration always assigns learner role...`):** Mengirim payload `POST /register` yang sengaja menyisipkan `'role' => 'admin'`, lalu memastikan redirect ke `learner.home`, peran tersimpan tetap `UserRole::Learner`, `is_active` bernilai `true`, dan Bagian 1 terbuka.
  - **Test 3 (`login accepts username for admin/validator and email for learner...`):** Menguji login `username` untuk Admin & Validator beserta redirect per peran, penolakan akun Validator nonaktif (`assertSessionHasErrors('login')` + `assertGuest()`), serta siklus register–logout–login ulang menggunakan `email` untuk Learner.
  - **Test 4 (`cross-role routes return 403 forbidden`):** Masuk sebagai Learner via `$this->actingAs($user)` lalu memastikan permintaan ke `/admin`, `/validator`, dan `/preview` seluruhnya ditolak dengan `403 Forbidden` oleh middleware `EnsureUserHasRole`.
- **Breakdown Query & Database:**
  - `$this->seed(InitialCurriculumSeeder::class)` & `$this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class])`: mengisi akun awal (`admin`, `validator`) dan data Bagian 1 ke database memori sebelum skenario uji berjalan.
  - `User::where('email', 'learner@example.com')->firstOrFail()` dan `Unit::where('order_number', 1)->firstOrFail()`: memverifikasi baris hasil registrasi benar-benar tersimpan di tabel `users` dan menemukan ID Bagian 1.
  - `UnitUnlock::where('user_id', $profile->id)->where('unit_id', $unit1->id)->exists()`: menjalankan query `SELECT EXISTS(...)` ringan untuk memastikan transaksi registrasi otomatis membuka Bagian 1 di tabel `unit_unlocks`.
  - `User::where('username', 'validator')->firstOrFail()` diikuti `$validator->profile->update(['is_active' => false])`: mensimulasikan penonaktifan akun Validator di tabel `profiles` guna membuktikan `LoginController` menolak akun nonaktif.
  - `User::create(...)` dan `Profile::create(...)` di Test 4 membentuk akun Learner terisolasi langsung di database tes tanpa bergantung pada seeder.

### Checkpoint Verifikasi

Jalankan pengujian fitur autentikasi dan RBAC beserta build aset frontend Vite:

```bash
php artisan test --filter=AuthAndRbacTest
npm run build
```

Pastikan keempat test di `AuthAndRbacTest` berstatus **PASS** dan `npm run build` selesai tanpa galat kompilasi JSX maupun CSS.

---

[Sebelumnya: Modul 02](./02-database-enum-model-dan-seeder.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 04](./04-engine-soal-dan-layanan-inti.md)

