[Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 02](./02-inc1b-kurikulum-soal-dan-seeder-awal.md)

# Modul 01 (Increment 1A): Setup Proyek, Autentikasi, dan RBAC

Modul pertama ini merupakan irisan vertikal pembuka (**Increment 1A**). Anda akan menyiapkan proyek Laravel 13 + Inertia.js + React 19 + Tailwind CSS v4 + Pest dari nol, membangun komponen antarmuka tamu minimal (`TactileButton`, `WovenDivider`, `GuestLayout`), menyusun fondasi data pengguna (`UserRole`, migrasi UUID `users` & `profiles`, model `User` & `Profile` v1, seeder akun `admin` dan `validator`), memasang middleware RBAC (`HandleInertiaRequests` v1 & `EnsureUserHasRole`), serta menghadirkan halaman `Welcome`, `Register`, `Login`, `Logout`, rute v1, dan tes `AuthAndRbacTest` yang langsung bisa diuji di browser.

> **Rekomendasi Branch Git:** Sebelum mulai menulis kode untuk Increment 1A, buat branch kerja terisolasi dari repositori Anda:
>
> ```powershell
> git checkout -b inc-1a-auth-rbac
> ```
>
> **Penjelasan Kode — Branch Git `inc-1a-auth-rbac`**
> - **Fungsi & Tujuan:** Memisahkan seluruh perubahan Increment 1A (setup proyek, desain sistem dasar, autentikasi, dan RBAC) ke dalam satu branch fitur yang bersih.
> - **Penjelasan Kode:** Perintah `git checkout -b inc-1a-auth-rbac` membuat branch baru bernama `inc-1a-auth-rbac` sekaligus berpindah ke branch tersebut (jika repo Git belum diinisialisasi, jalankan `git init` terlebih dahulu setelah proyek Laravel dibuat).

---

## Task 1.1: Inisialisasi Proyek, Konfigurasi Lingkungan, Aset Maskot, dan Design System (`app.css`)

### Tujuan dan Konsep

PASANKU menggabungkan backend Laravel 13 dengan antarmuka React 19 dalam satu repositori menggunakan Inertia.js dan Ziggy. Pada task ini Anda:
1. Membuat kerangka proyek Laravel, memasang paket backend (`inertiajs/inertia-laravel`, `tightenco/ziggy`, `pestphp/pest`) dan frontend (`react`, `@inertiajs/react`, `lucide-react`, `tailwindcss`, `@tailwindcss/vite`), serta membersihkan berkas sisa bawaan Laravel.
2. Mengonfigurasi `.env.example`, `.env`, database MySQL `pasanku`, `phpunit.xml` + `tests/Pest.php` (SQLite `:memory:` untuk tes), `vite.config.js`, template root `resources/views/app.blade.php`, dan entrypoint `resources/js/app.jsx`.
3. Menyiapkan tiga berkas logo/maskot di `public/images/` dan menulis token desain hangat (*warm cream*) beserta kelas tombol taktil 3D di `resources/css/app.css`.

### Berkas yang Dibuat atau Diubah

- `composer.json` `[UBAH]`
- `package.json` `[UBAH]`
- Penghapusan berkas sisa bawaan: `resources/js/app.js` dan `resources/views/welcome.blade.php`
- `.env.example` `[UBAH]` dan `.env` `[BARU]`
- `phpunit.xml` `[UBAH]`
- `tests/Pest.php` `[UBAH]`
- `vite.config.js` `[UBAH]`
- `resources/views/app.blade.php` `[BARU]`
- `resources/js/app.jsx` `[BARU]`
- `public/images/pasanku_app_icon.png`, `public/images/pasanku_logo_cream.png`, `public/images/pasanku_logo_full.png` `[BARU]`
- `resources/css/app.css` `[UBAH]`

### Langkah dan Kode Lengkap

Jalankan perintah inisialisasi proyek dan instalasi paket berikut di PowerShell pada folder kerja Anda (misalnya `D:\Projects\`):

```powershell
# 1. Buat proyek Laravel baru bernama pasanku-clone dan masuk ke direktori proyek
composer create-project laravel/laravel pasanku-clone
cd pasanku-clone

# 2. Pasang adapter Inertia.js sisi server dan Ziggy untuk named routes
composer require inertiajs/inertia-laravel tightenco/ziggy

# 3. Pasang Pest PHP dan plugin Laravel untuk pengujian otomatis
composer require --dev pestphp/pest pestphp/pest-plugin-laravel

# 4. Pasang React 19, adapter Inertia React, dan ikon Lucide React
npm install react react-dom @inertiajs/react lucide-react

# 5. Pasang Tailwind CSS v4, plugin Vite React, dan concurrently
npm install -D tailwindcss @tailwindcss/vite @vitejs/plugin-react concurrently

# 6. Hapus berkas sisa bawaan instalasi Laravel (jika ada)
Remove-Item -Path resources/js/app.js -ErrorAction SilentlyContinue
Remove-Item -Path resources/views/welcome.blade.php -ErrorAction SilentlyContinue
```

**Penjelasan Kode — Perintah Inisialisasi Proyek & Pembersihan Berkas Bawaan (PowerShell)**
- **Fungsi & Tujuan:** Membentuk kerangka Laravel baru, memasang seluruh dependensi backend/frontend inti PASANKU, dan menghapus berkas bawaan yang digantikan oleh Inertia + React JSX.
- **Penjelasan Kode:**
  - `composer require inertiajs/inertia-laravel tightenco/ziggy` memasang jembatan respons server-ke-React (Inertia) serta generator *named routes* sisi klien (`route(...)` dari Ziggy).
  - `composer require --dev pestphp/pest pestphp/pest-plugin-laravel` memasang Pest sebagai *test runner* utama lengkap dengan helper `assertInertia()`.
  - `npm install react react-dom @inertiajs/react lucide-react` dan paket `-D tailwindcss @tailwindcss/vite @vitejs/plugin-react concurrently` menyiapkan React 19, Tailwind CSS v4 (berbasis plugin Vite tanpa `tailwind.config.js`), dan Fast Refresh.
  - `Remove-Item ... -ErrorAction SilentlyContinue` menghapus `resources/js/app.js` dan `resources/views/welcome.blade.php` karena PASANKU memakai `resources/js/app.jsx` dan root view `resources/views/app.blade.php`.

Selanjutnya, pastikan isi `composer.json` dan `package.json` di root proyek sesuai dengan manifes berikut:

#### 1. `composer.json` `[UBAH]`

```json
{
    "$schema": "https://getcomposer.org/schema.json",
    "name": "laravel/laravel",
    "type": "project",
    "description": "The skeleton application for the Laravel framework.",
    "keywords": ["laravel", "framework"],
    "license": "MIT",
    "require": {
        "php": "^8.3",
        "inertiajs/inertia-laravel": "^3.8",
        "laravel/framework": "^13.17",
        "laravel/tinker": "^3.0",
        "tightenco/ziggy": "^2.7"
    },
    "require-dev": {
        "fakerphp/faker": "^1.23",
        "laravel/pail": "^1.2.5",
        "laravel/pao": "^1.0.6",
        "laravel/pint": "^1.27",
        "mockery/mockery": "^1.6",
        "nunomaduro/collision": "^8.6",
        "pestphp/pest": "^4.7",
        "pestphp/pest-plugin-laravel": "^4.1",
        "phpunit/phpunit": "^12.5.12"
    },
    "autoload": {
        "psr-4": {
            "App\\": "app/",
            "Database\\Factories\\": "database/factories/",
            "Database\\Seeders\\": "database/seeders/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "Tests\\": "tests/"
        }
    },
    "scripts": {
        "setup": [
            "composer install",
            "@php -r \"file_exists('.env') || copy('.env.example', '.env');\"",
            "@php artisan key:generate",
            "@php artisan migrate --force",
            "npm install --ignore-scripts",
            "npm run build"
        ],
        "dev": [
            "Composer\\Config::disableProcessTimeout",
            "@php artisan dev"
        ],
        "test": [
            "@php artisan config:clear --ansi @no_additional_args",
            "@php artisan test"
        ],
        "post-autoload-dump": [
            "Illuminate\\Foundation\\ComposerScripts::postAutoloadDump",
            "@php artisan package:discover --ansi"
        ],
        "post-update-cmd": [
            "@php artisan vendor:publish --tag=laravel-assets --ansi --force"
        ],
        "post-root-package-install": [
            "@php -r \"file_exists('.env') || copy('.env.example', '.env');\""
        ],
        "post-create-project-cmd": [
            "@php artisan key:generate --ansi",
            "@php -r \"file_exists('database/database.sqlite') || touch('database/database.sqlite');\"",
            "@php artisan migrate --graceful --ansi"
        ],
        "pre-package-uninstall": [
            "Illuminate\\Foundation\\ComposerScripts::prePackageUninstall"
        ]
    },
    "extra": {
        "laravel": {
            "dont-discover": []
        }
    },
    "config": {
        "optimize-autoloader": true,
        "preferred-install": "dist",
        "sort-packages": true,
        "allow-plugins": {
            "pestphp/pest-plugin": true,
            "php-http/discovery": true
        }
    },
    "minimum-stability": "stable",
    "prefer-stable": true
}
```

**Penjelasan Kode — `composer.json`**
- **Fungsi & Tujuan:** Menjadi manifes resmi dependensi PHP, pemetaan *autoloading* PSR-4, skrip Composer, dan izin plugin backend.
- **Penjelasan Kode:**
  - Blok `require` mengunci versi minimum `php: ^8.3`, `laravel/framework: ^13.17`, `inertiajs/inertia-laravel: ^3.8`, dan `tightenco/ziggy: ^2.7`; `require-dev` memuat `pestphp/pest: ^4.7`, `pestphp/pest-plugin-laravel: ^4.1`, dan `phpunit/phpunit: ^12.5.12`.
  - Blok `autoload` & `autoload-dev` memetakan `App\\` ke `app/`, `Database\\Factories\\` & `Database\\Seeders\\` ke `database/`, serta `Tests\\` ke `tests/`.
  - Blok `config.allow-plugins` mengaktifkan `"pestphp/pest-plugin": true` agar instalasi dan pengujian Pest berjalan tanpa prompt interaktif.

#### 2. `package.json` `[UBAH]`

```json
{
    "$schema": "https://www.schemastore.org/package.json",
    "private": true,
    "type": "module",
    "scripts": {
        "build": "vite build",
        "dev": "vite"
    },
    "devDependencies": {
        "@tailwindcss/vite": "^4.0.0",
        "@vitejs/plugin-react": "^6.3.0",
        "concurrently": "^10.0.3",
        "laravel-vite-plugin": "^3.1",
        "tailwindcss": "^4.0.0",
        "vite": "^8.0.0"
    },
    "optionalDependencies": {
        "@laravel/multiplex": "^0.4.1"
    },
    "dependencies": {
        "@inertiajs/react": "^3.11.0",
        "lucide-react": "^1.82.0",
        "react": "^19.3.1",
        "react-dom": "^19.3.1"
    }
}
```

**Penjelasan Kode — `package.json`**
- **Fungsi & Tujuan:** Mendefinisikan paket runtime React/Inertia dan toolchain kompilasi Vite + Tailwind CSS v4.
- **Penjelasan Kode:**
  - `"type": "module"` mengaktifkan sintaks ES Modules pada `vite.config.js`.
  - `scripts` menyediakan `npm run dev` (server HMR Vite) dan `npm run build` (bundel produksi di `public/build/`).
  - `dependencies` mengunci `react` & `react-dom` (`^19.3.1`), `@inertiajs/react` (`^3.11.0`), dan `lucide-react` (`^1.82.0`).

#### 3. `.env.example` `[UBAH]`

```env
APP_NAME="Pasanku"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID

APP_MAINTENANCE_DRIVER=file

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=debug

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pasanku
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database

CACHE_STORE=database

MAIL_MAILER=log
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="hello@pasanku.test"
MAIL_FROM_NAME="${APP_NAME}"

VITE_APP_NAME="${APP_NAME}"
```

**Penjelasan Kode — `.env.example`**
- **Fungsi & Tujuan:** Templat konfigurasi lingkungan lokal yang aman masuk ke Git sebagai acuan pembentukan berkas `.env` pada Laragon.
- **Penjelasan Kode:**
  - `APP_NAME="Pasanku"`, `APP_LOCALE=id`, dan `APP_FAKER_LOCALE=id_ID` menyetel bahasa default aplikasi ke Bahasa Indonesia.
  - `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=pasanku`, `DB_USERNAME=root` mengarahkan koneksi utama ke MySQL lokal.
  - `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, dan `CACHE_STORE=database` menyimpan sesi, antrean, dan cache di MySQL.

#### 4. `phpunit.xml` `[UBAH]`

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
>
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>app</directory>
        </include>
    </source>
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="APP_MAINTENANCE_DRIVER" value="file"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
        <env name="BROADCAST_CONNECTION" value="null"/>
        <env name="CACHE_STORE" value="array"/>
        <env name="DB_CONNECTION" value="sqlite"/>
        <env name="DB_DATABASE" value=":memory:"/>
        <env name="DB_URL" value=""/>
        <env name="MAIL_MAILER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="PULSE_ENABLED" value="false"/>
        <env name="TELESCOPE_ENABLED" value="false"/>
        <env name="NIGHTWATCH_ENABLED" value="false"/>
    </php>
</phpunit>
```

**Penjelasan Kode — `phpunit.xml`**
- **Fungsi & Tujuan:** Mengonfigurasi suite pengujian `Unit` dan `Feature` serta mengisolasi lingkungan test dari database MySQL pengembangan.
- **Penjelasan Kode:**
  - `<env name="DB_CONNECTION" value="sqlite"/>` dan `<env name="DB_DATABASE" value=":memory:"/>` menjalankan seluruh test suite di SQLite memori.
  - `<env name="BCRYPT_ROUNDS" value="4"/>` mempercepat hashing password di skenario autentikasi, sementara `SESSION_DRIVER=array` dan `CACHE_STORE=array` meniadakan ketergantungan I/O eksternal.

#### 5. `tests/Pest.php` `[UBAH]`

```php
<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
```

**Penjelasan Kode — `tests/Pest.php`**
- **Fungsi & Tujuan:** Berkas bootstrap global Pest agar seluruh pengujian di `tests/Feature` mewarisi `Tests\TestCase` dan otomatis me-reset database per kasus uji.
- **Penjelasan Kode:**
  - `->use(RefreshDatabase::class)->in('Feature')` memastikan setiap berkas test fitur menjalankan migrasi bersih di SQLite `:memory:` tanpa sisa data antar-test.

#### 6. `vite.config.js` `[UBAH]`

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.jsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
```

**Penjelasan Kode — `vite.config.js`**
- **Fungsi & Tujuan:** Mengatur bundler Vite untuk mengompilasi CSS Tailwind v4 dan entrypoint React JSX.
- **Penjelasan Kode:**
  - `laravel({ input: ['resources/css/app.css', 'resources/js/app.jsx'], refresh: true })` mendaftarkan dua titik masuk aset utama.
  - `react()` mengaktifkan transformasi JSX dan React Fast Refresh, sedangkan `tailwindcss()` (`@tailwindcss/vite`) memproses direktif `@theme` tanpa `tailwind.config.js`.
  - `server.watch.ignored` mengabaikan folder cache view Blade agar file watcher tidak memicu reload berulang.

#### 7. `resources/views/app.blade.php` `[BARU]`

```blade
<!DOCTYPE html>
<html lang="id" style="color-scheme: light;">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title inertia>{{ config('app.name', 'Pasanku') }}</title>
    <link rel="icon" type="image/png" href="/images/pasanku_app_icon.png" />
    @routes
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="bg-canvas text-ink font-body antialiased selection:bg-accent/30 selection:text-ink">
    @inertia
</body>
</html>
```

**Penjelasan Kode — `resources/views/app.blade.php`**
- **Fungsi & Tujuan:** Satu-satunya *root template* HTML tempat seluruh halaman Inertia + React dirender di browser.
- **Penjelasan Kode:**
  - `<html lang="id" style="color-scheme: light;">` menetapkan bahasa Indonesia dan mengunci skema warna terang agar sesuai palet hangat PASANKU.
  - `@routes` (Ziggy) wajib dimuat sebelum `@viteReactRefresh` dan `@vite(...)` agar fungsi `route()` tersedia saat skrip React dieksekusi; `@inertiaHead` menyuntikkan tag `<Head>` dinamis tiap halaman.
  - `@inertia` di dalam `<body>` merender elemen root `<div id="app" data-page="...">`.

#### 8. `resources/js/app.jsx` `[BARU]`

```jsx
import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

const appName = import.meta.env.VITE_APP_NAME || 'Pasanku';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);
        root.render(<App {...props} />);
    },
    progress: {
        color: '#C92A2A',
    },
});
```

**Penjelasan Kode — `resources/js/app.jsx`**
- **Fungsi & Tujuan:** Titik masuk JavaScript sisi klien yang menghubungkan nama halaman dari `Inertia::render(...)` ke berkas JSX di `resources/js/Pages/`.
- **Penjelasan Kode:**
  - `resolvePageComponent('./Pages/' + name + '.jsx', import.meta.glob('./Pages/**/*.jsx'))` memuat komponen halaman React secara dinamis.
  - `setup({ el, App, props })` menggunakan `createRoot(el).render(<App {...props} />)` milik React 19, dan `progress: { color: '#C92A2A' }` menyelaraskan indikator loading navigasi dengan warna merek `--color-brand`.

Buat database MySQL `pasanku`, salin `.env.example` menjadi `.env`, buat kunci aplikasi, dan siapkan folder aset `public/images/` dengan ketiga gambar resmi (`pasanku_app_icon.png`, `pasanku_logo_cream.png`, `pasanku_logo_full.png`):

```powershell
# 1. Buat database MySQL 'pasanku' (pastikan MySQL Laragon sedang berjalan)
mysql -u root -e "CREATE DATABASE IF NOT EXISTS pasanku CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Salin .env.example menjadi .env (JANGAN pernah commit .env ke Git)
Copy-Item .env.example .env

# 3. Hasilkan APP_KEY secara otomatis ke dalam .env
php artisan key:generate

# 4. Siapkan direktori aset maskot dan salin ketiga berkas PNG resmi PASANKU ke public/images/
New-Item -ItemType Directory -Force -Path public/images
```

**Penjelasan Kode — Setup Database MySQL, `.env`, dan Direktori Aset (PowerShell)**
- **Fungsi & Tujuan:** Menyiapkan database fisik MySQL `pasanku`, berkas konfigurasi lokal `.env` lengkap dengan `APP_KEY`, serta folder tujuan ketiga aset maskot (`pasanku_app_icon.png`, `pasanku_logo_cream.png`, `pasanku_logo_full.png`).
- **Penjelasan Kode:**
  - `Copy-Item .env.example .env` dan `php artisan key:generate` memastikan aplikasi memiliki kunci enkripsi cookie/sesi yang valid sambil menjaga `.env` tetap terisolasi di luar Git (Aturan Domain 12).
  - Folder `public/images/` menampung `pasanku_app_icon.png` (favicon & header), `pasanku_logo_cream.png` (maskot berlatar `#FFF9F0` untuk `Welcome`, `Login`, `Register`), dan `pasanku_logo_full.png` (latar putih).
- **Breakdown Query & Skema/Transaksi:**
  - `CREATE DATABASE IF NOT EXISTS pasanku CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`: membuat skema database MySQL secara idempoten (`IF NOT EXISTS`) dengan dukungan karakter Unicode penuh (`utf8mb4`).

#### 9. `resources/css/app.css` `[UBAH]`

```css
@import "tailwindcss";

@source "../../vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php";
@source "../../storage/framework/views/*.php";
@source "../js/**/*.jsx";

@theme {
    --color-canvas: #FFF9F0;
    --color-surface: #FFFFFF;
    --color-surface-soft: #FAF2E6;
    --color-surface-highlight: #FDF3E3;
    --color-border-subtle: #EFE4D4;
    --color-border-control: #D9C5AD;
    --color-ink: #4A1F0C;
    --color-ink-soft: #6E4735;
    --color-brand: #C92A2A;
    --color-brand-lip: #9E1F1F;
    --color-brand-tint: #FDF0F0;
    --color-accent: #F5A623;
    --color-accent-lip: #B36B00;
    --color-accent-border: #C97E0A;
    --color-accent-tint: #FFF4DE;
    --color-success: #2B7A4B;
    --color-success-lip: #1E5C37;
    --color-success-tint: #EEF7F1;
    --color-locked: #E5DACB;

    --font-display: "Candara", "Trebuchet MS", "Segoe UI", sans-serif;
    --font-body: "Segoe UI", system-ui, -apple-system, sans-serif;

    --radius-chip: 8px;
    --radius-control: 12px;
    --radius-card: 16px;
    --radius-panel: 20px;

    --shadow-focal: 0 4px 12px rgb(74 31 12 / 0.07);
}

@layer base {
    html {
        color-scheme: light;
    }

    body {
        background-color: var(--color-canvas);
        color: var(--color-ink);
        font-family: var(--font-body);
    }

    h1, h2, h3, .font-display {
        font-family: var(--font-display);
    }

    a[href],
    button:not(:disabled),
    summary,
    select:not(:disabled),
    label[for],
    input[type="checkbox"]:not(:disabled),
    input[type="radio"]:not(:disabled),
    [role="button"]:not([aria-disabled="true"]),
    [role="tab"]:not([aria-disabled="true"]) {
        cursor: pointer;
    }

    button:disabled,
    select:disabled,
    input:disabled,
    [aria-disabled="true"] {
        cursor: not-allowed;
    }

    :is(a, button, input, select, textarea, summary, [tabindex]):focus-visible {
        outline: 2px solid var(--color-brand);
        outline-offset: 2px;
    }
}

.tactile-brand {
    background-color: var(--color-brand);
    color: #FFFFFF;
    box-shadow: 0 4px 0 var(--color-brand-lip);
    transition: transform 80ms ease, box-shadow 80ms ease;
}
.tactile-brand:hover:not(:disabled) {
    filter: brightness(1.03);
}
.tactile-brand:active:not(:disabled) {
    transform: translateY(4px);
    box-shadow: 0 0 0 var(--color-brand-lip);
}

.tactile-accent {
    background-color: var(--color-accent);
    color: var(--color-ink);
    box-shadow: 0 4px 0 var(--color-accent-lip);
    transition: transform 80ms ease, box-shadow 80ms ease;
}
.tactile-accent:hover:not(:disabled) {
    filter: brightness(1.03);
}
.tactile-accent:active:not(:disabled) {
    transform: translateY(4px);
    box-shadow: 0 0 0 var(--color-accent-lip);
}

.tactile-success {
    background-color: var(--color-success);
    color: #FFFFFF;
    box-shadow: 0 4px 0 var(--color-success-lip);
    transition: transform 80ms ease, box-shadow 80ms ease;
}
.tactile-success:hover:not(:disabled) {
    filter: brightness(1.03);
}
.tactile-success:active:not(:disabled) {
    transform: translateY(4px);
    box-shadow: 0 0 0 var(--color-success-lip);
}

.tactile-neutral {
    background-color: var(--color-surface);
    color: var(--color-ink);
    border: 1px solid var(--color-border-control);
    box-shadow: 0 4px 0 var(--color-border-control);
    transition: transform 80ms ease, box-shadow 80ms ease;
}
.tactile-neutral:hover:not(:disabled) {
    background-color: var(--color-surface-soft);
}
.tactile-neutral:active:not(:disabled) {
    transform: translateY(4px);
    box-shadow: 0 0 0 var(--color-border-control);
}

.tactile-locked {
    background-color: var(--color-locked);
    color: var(--color-ink-soft);
    box-shadow: 0 4px 0 var(--color-border-control);
}

@keyframes slideUpFeedback {
    from {
        opacity: 0;
        transform: translateY(16px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-slide-up {
    animation: slideUpFeedback 200ms ease-out both;
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
}
```

**Penjelasan Kode — `resources/css/app.css`**
- **Fungsi & Tujuan:** Sumber kebenaran tunggal *design system* PASANKU pada Tailwind CSS v4, memuat pemindaian kelas, token `@theme`, gaya dasar aksesibilitas, tombol taktil 3D, animasi umpan balik, dan dukungan *reduced motion*.
- **Penjelasan Kode:**
  - Blok `@theme` mendefinisikan token semantik (`--color-canvas`, `--color-surface`, `--color-ink`, `--color-brand`, `--color-accent`, `--color-success`, `--font-display`, `--font-body`, radius, dan `--shadow-focal`).
  - Blok `@layer base` menetapkan kursor `pointer` bagi elemen interaktif, `not-allowed` saat nonaktif, dan `:focus-visible` `2px solid var(--color-brand)` untuk aksesibilitas papan ketik.
  - Kelas `.tactile-brand`, `.tactile-accent`, `.tactile-success`, `.tactile-neutral`, dan `.tactile-locked` memberi bayangan bawah `4px` yang menyusut ke `0` dengan `translateY(4px)` saat `:active`. Khusus `.tactile-accent` selalu memakai warna teks `var(--color-ink)` agar kontras di atas warna aksen emas tetap tinggi.
  - `@media (prefers-reduced-motion: reduce)` memangkas animasi dan transisi menjadi `0.01ms` bagi pengguna yang sensitif terhadap gerak.

### Checkpoint Verifikasi Task 1.1

Pastikan paket PHP/JS, `.env`, database MySQL `pasanku`, dan ketiga aset PNG sudah siap:

```powershell
php artisan about --only=environment
mysql -u root -e "SHOW DATABASES LIKE 'pasanku';"
Get-ChildItem public/images/*.png | Select-Object Name, Length
```

**Penjelasan Kode — Verifikasi Lingkungan Task 1.1**
- **Fungsi & Tujuan:** Memastikan Laravel membaca `.env` (`Pasanku`), database `pasanku` tersedia di MySQL, dan ketiga file gambar di `public/images/` berukuran lebih dari 0 byte.
- **Penjelasan Kode:** `php artisan about --only=environment` menampilkan ringkasan environment aktif, sedangkan `SHOW DATABASES` dan `Get-ChildItem` memverifikasi keberadaan database serta aset statis.

---

## Task 1.2: Membangun UI Minimal Autentikasi (`TactileButton`, `WovenDivider`, `GuestLayout`)

### Tujuan dan Konsep

Sesuai prinsip *just-in-time*, pada Increment 1A ini Anda hanya membangun tiga komponen UI yang langsung dipakai oleh halaman `Welcome`, `Register`, dan `Login`: `TactileButton`, `WovenDivider`, dan `GuestLayout`. Layout aplikasi internal (`AppLayout`, `FocusLayout`) serta komponen progres/status lainnya (`ProgressBar`, `StatusBadge`, `PageSkeleton`, `EmptyState`, `ErrorState`, `QuestionSummary`) baru akan dibuat pada modul Increment 1C ketika halaman belajar dibangun.

### Berkas yang Dibuat atau Diubah

- `resources/js/Components/UI/TactileButton.jsx` `[BARU]`
- `resources/js/Components/UI/WovenDivider.jsx` `[BARU]`
- `resources/js/Layouts/GuestLayout.jsx` `[BARU]`

### Langkah dan Kode Lengkap

Buat direktori `resources/js/Components/UI/` dan `resources/js/Layouts/`, lalu buat ketiga berkas React berikut secara utuh.

#### 1. `resources/js/Components/UI/TactileButton.jsx` `[BARU]`

```jsx
import React from 'react';
import { Link } from '@inertiajs/react';

const VARIANT_CLASSES = {
    brand: 'tactile-brand',
    accent: 'tactile-accent',
    success: 'tactile-success',
    neutral: 'tactile-neutral',
};

export default function TactileButton({
    variant = 'brand',
    href = null,
    type = 'button',
    disabled = false,
    className = '',
    children,
    ...props
}) {
    const base =
        'inline-flex items-center justify-center gap-2 min-h-12 px-5 py-2.5 rounded-[12px] font-semibold text-[15px] leading-snug select-none disabled:opacity-60';
    const classes = `${base} ${VARIANT_CLASSES[variant] ?? VARIANT_CLASSES.brand} ${className}`;

    if (href && !disabled) {
        return (
            <Link href={href} className={classes} {...props}>
                {children}
            </Link>
        );
    }

    return (
        <button type={type} disabled={disabled} className={classes} {...props}>
            {children}
        </button>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/TactileButton.jsx`**
- **Fungsi & Tujuan:** Menyediakan komponen tombol standar dengan gaya 3D taktil dan tinggi minimum 48px (`min-h-12` ≥ 44px target sentuh).
- **Penjelasan Kode:**
  - Memetakan prop `variant` (`brand`, `accent`, `success`, `neutral`) ke kelas CSS di `resources/css/app.css`.
  - Jika prop `href` diberikan dan tombol tidak `disabled`, komponen merender `<Link>` milik `@inertiajs/react` untuk navigasi SPA; jika tidak, merender elemen `<button>` native untuk aksi form/klik.

#### 2. `resources/js/Components/UI/WovenDivider.jsx` `[BARU]`

```jsx
import React from 'react';

export default function WovenDivider({ className = '' }) {
    return (
        <div
            className={`flex items-center justify-center gap-3 py-2 ${className}`}
            aria-hidden="true"
        >
            <span className="h-2.5 w-2.5 rotate-45 bg-brand rounded-[2px]" />
            <span className="h-3 w-3 rotate-45 bg-accent rounded-[2px]" />
            <span className="h-2.5 w-2.5 rotate-45 bg-brand rounded-[2px]" />
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Components/UI/WovenDivider.jsx`**
- **Fungsi & Tujuan:** Elemen pemisah dekoratif bermotif belah ketupat tenun khas Ratahan untuk halaman publik.
- **Penjelasan Kode:** Menggunakan tiga kotak kecil yang diputar 45 derajat (`rotate-45`) dengan warna `--color-brand` dan `--color-accent`, serta atribut `aria-hidden="true"` agar diabaikan oleh *screen reader*.

#### 3. `resources/js/Layouts/GuestLayout.jsx` `[BARU]`

```jsx
import React from 'react';
import { Link, usePage } from '@inertiajs/react';

export default function GuestLayout({ children, showAuthLinks = true }) {
    const { auth } = usePage().props;

    return (
        <div className="min-h-screen bg-canvas text-ink flex flex-col">
            <header className="border-b border-border-subtle bg-surface/90 sticky top-0 z-20">
                <div className="max-w-5xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-2.5 min-h-11 px-1 rounded-[12px]"
                    >
                        <img
                            src="/images/pasanku_app_icon.png"
                            alt="Logo Pasanku"
                            width={36}
                            height={37}
                            className="w-9 h-9 rounded-[8px] object-contain"
                        />
                        <span className="font-display font-bold text-xl tracking-tight text-ink">
                            PASANKU
                        </span>
                    </Link>

                    {showAuthLinks && (
                        <nav aria-label="Navigasi tamu" className="flex items-center gap-2">
                            {auth?.user ? (
                                <Link
                                    href={`/${auth.user.role}`}
                                    className="tactile-brand inline-flex items-center justify-center min-h-11 px-4 rounded-[12px] text-sm font-semibold"
                                >
                                    Buka Dasbor
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/login"
                                        className="inline-flex items-center justify-center min-h-11 px-4 rounded-[12px] text-sm font-semibold text-ink hover:bg-surface-soft"
                                    >
                                        Masuk
                                    </Link>
                                    <Link
                                        href="/register"
                                        className="tactile-brand inline-flex items-center justify-center min-h-11 px-4 rounded-[12px] text-sm font-semibold"
                                    >
                                        Daftar
                                    </Link>
                                </>
                            )}
                        </nav>
                    )}
                </div>
            </header>

            <main className="flex-1 flex flex-col">{children}</main>
        </div>
    );
}
```

**Penjelasan Kode — `resources/js/Layouts/GuestLayout.jsx`**
- **Fungsi & Tujuan:** Kerangka tata letak publik untuk halaman `Welcome`, `Login`, dan `Register`.
- **Penjelasan Kode:**
  - Membaca `auth` dari `usePage().props` untuk menampilkan tautan `Masuk` dan `Daftar` bagi tamu, atau tombol `Buka Dasbor` menuju `/${auth.user.role}` bagi pengguna yang sudah masuk.
  - Prop `showAuthLinks` (default `true`) dapat dimatikan (`false`) pada halaman `/login` dan `/register` agar header tetap bersih tanpa tautan berulang.
  - Seluruh tautan di header memiliki tinggi minimum `min-h-11` (44px) sesuai standar target sentuh.

---

## Task 1.3: Fondasi Data Auth & RBAC (Enum `UserRole`, Migrasi Auth, Model `User` & `Profile` v1, Factory, Seeder Awal)

### Tujuan dan Konsep

Seluruh tabel domain PASANKU memakai UUID sebagai *primary key*. Kredensial autentikasi (`users`: `username`, `email`, `password`) dipisahkan dari profil peran domain (`profiles`: `full_name`, `role`, `is_active`) menggunakan relasi 1-ke-1 berbasis *Shared Primary Key* (`profiles.id` merujuk langsung ke `users.id`). Sementara itu, dua migrasi bawaan Laravel (`0001_01_01_000001_create_cache_table.php` dan `0001_01_01_000002_create_jobs_table.php`) tetap dibiarkan apa adanya.

Pada Increment 1A ini:
- `Profile` dibuat dalam **versi awal (v1)** yang hanya memiliki `$fillable`, `casts()`, dan relasi `user()` (relasi progres belajar, kuis, XP, dan remedial baru ditambahkan di modul berikutnya saat tabelnya dibuat).
- `DatabaseSeeder` versi awal hanya memanggil `InitialAdminSeeder` untuk menanamkan akun awal `admin` dan `validator` (karena registrasi publik hanya boleh membuat akun `learner`).

### Berkas yang Dibuat atau Diubah

- `app/Enums/UserRole.php` `[BARU]`
- `database/migrations/0001_01_01_000000_create_users_table.php` `[UBAH]`
- `database/migrations/2026_01_02_000001_add_username_to_users_table.php` `[BARU]`
- `database/migrations/2026_01_01_000001_create_profiles_table.php` `[BARU]`
- `app/Models/User.php` `[UBAH]`
- `app/Models/Profile.php` `[BARU]` *(v1: hanya `$fillable`, `casts()`, dan relasi `user()`)*
- `database/factories/UserFactory.php` `[UBAH]`
- `database/seeders/InitialAdminSeeder.php` `[BARU]`
- `database/seeders/DatabaseSeeder.php` `[UBAH]` *(v1: hanya memanggil `InitialAdminSeeder`)*

### Langkah dan Kode Lengkap

#### 1. `app/Enums/UserRole.php` `[BARU]`

```php
<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Validator = 'validator';
    case Learner = 'learner';
}
```

**Penjelasan Kode — `app/Enums/UserRole.php`**
- **Fungsi & Tujuan:** Mendefinisikan tiga peran akses resmi PASANKU sebagai PHP *Backed String Enum* agar tidak memakai string mentah di controller, middleware, maupun model.
- **Penjelasan Kode:** Kasus `Admin = 'admin'`, `Validator = 'validator'`, dan `Learner = 'learner'` cocok dengan nilai kolom `enum` pada tabel `profiles`, sehingga otomatis di-cast oleh Eloquent dan dibandingkan secara ketat oleh `EnsureUserHasRole`.

#### 2. `database/migrations/0001_01_01_000000_create_users_table.php` `[UBAH]`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
```

**Penjelasan Kode — `database/migrations/0001_01_01_000000_create_users_table.php`**
- **Fungsi & Tujuan:** Menyesuaikan migrasi autentikasi dan sesi bawaan Laravel agar mendukung *primary key* UUID di seluruh tabel pengguna.
- **Penjelasan Kode:**
  - Tabel `users` mengganti `$table->id()` menjadi `$table->uuid('id')->primary()`.
  - Tabel `sessions` mengganti `foreignId('user_id')` menjadi `foreignUuid('user_id')->nullable()->index()` karena `SESSION_DRIVER=database` menyimpan ID pengguna ke kolom tersebut.
- **Breakdown Query & Skema/Transaksi:**
  - Jika `sessions.user_id` dibiarkan bertipe integer, login akan gagal saat menulis UUID 36 karakter ke kolom `user_id`. Tidak dipasang *foreign key* keras di `sessions.user_id` agar sesi tamu (`null`) tetap ringan.

#### 3. `database/migrations/2026_01_02_000001_add_username_to_users_table.php` `[BARU]`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('id');
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
            $table->string('email')->nullable(false)->change();
        });
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_02_000001_add_username_to_users_table.php`**
- **Fungsi & Tujuan:** Menambahkan dukungan login berbasis `username` untuk akun Admin dan Validator sekaligus mengizinkan `email` bernilai `null`.
- **Penjelasan Kode:**
  - Kolom `username` (maks. 50 karakter) diletakkan setelah `id` dengan sifat `nullable()->unique()`.
  - Kolom `email` diubah menjadi `nullable()` karena Admin dan Validator awal login menggunakan `username` tanpa email.
- **Breakdown Query & Skema/Transaksi:**
  - Baik di MySQL maupun SQLite, banyak baris dengan nilai `NULL` diizinkan pada kolom berindeks `UNIQUE`, sehingga Pelajar tetap dapat mendaftar hanya dengan `email` (`username = null`) sementara Admin/Validator masuk hanya dengan `username` (`email = null`).

#### 4. `database/migrations/2026_01_01_000001_create_profiles_table.php` `[BARU]`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreign('id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->enum('role', ['admin', 'validator', 'learner'])->default('learner');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
```

**Penjelasan Kode — `database/migrations/2026_01_01_000001_create_profiles_table.php`**
- **Fungsi & Tujuan:** Menyimpan identitas domain (`full_name`), peran otorisasi (`role`), dan status aktivasi akun (`is_active`) terpisah dari tabel kredensial `users`.
- **Penjelasan Kode:**
  - `role` memakai tipe `enum` `['admin', 'validator', 'learner']` dengan default `'learner'`, dan `is_active` memakai `boolean` default `true`.
- **Breakdown Query & Skema/Transaksi:**
  - Pola *Shared Primary Key* ditegakkan lewat `$table->uuid('id')->primary()` diikuti `$table->foreign('id')->references('id')->on('users')->cascadeOnDelete()`. Setiap baris `profiles` terjamin berkorespondensi tepat 1:1 dengan `users` dan otomatis terhapus bila akun `users` dihapus.

#### 5. `app/Models/User.php` `[UBAH]`

```php
<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    protected $fillable = [
        'username',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'id', 'id');
    }
}
```

**Penjelasan Kode — `app/Models/User.php`**
- **Fungsi & Tujuan:** Model `Authenticatable` utama yang menangani sesi masuk, hashing password, dan penghubung ke profil domain pengguna.
- **Penjelasan Kode:**
  - Trait `HasUuids` otomatis mengisi UUID saat `User::create(...)` dipanggil.
  - `$hidden = ['password', 'remember_token']` melindungi kredensial agar tidak pernah bocor jika model diserialisasi ke JSON.
  - Relasi `profile(): HasOne` memetakan foreign key `'id'` dan local key `'id'` sesuai pola *Shared Primary Key*.

#### 6. `app/Models/Profile.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'full_name',
        'role',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id', 'id');
    }
}
```

**Penjelasan Kode — `app/Models/Profile.php` (v1)**
- **Fungsi & Tujuan:** Model profil pengguna versi awal yang menyimpan nama lengkap, peran Enum `UserRole`, dan status aktif. *(Relasi progres, percobaan kuis, remedial, XP, dan lencana baru ditambahkan pada modul Increment berikutnya ketika tabelnya dibuat.)*
- **Penjelasan Kode:**
  - `'id'` dimasukkan ke `$fillable` bersama `$incrementing = false` dan `$keyType = 'string'` agar UUID milik `User` dapat diteruskan eksplisit saat membuat `Profile`.
  - `casts()` mengonversi kolom `role` menjadi instance `UserRole` dan `is_active` menjadi `boolean`.

#### 7. `database/factories/UserFactory.php` `[UBAH]`

```php
<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
```

**Penjelasan Kode — `database/factories/UserFactory.php`**
- **Fungsi & Tujuan:** Factory pembuatan data `User` yang cepat untuk kebutuhan pengujian Pest.
- **Penjelasan Kode:**
  - Menghapus atribut `name` bawaan Laravel (karena nama lengkap ada di tabel `profiles`) dan men-cache hash password ke properti statis `$password` agar pengujian tetap cepat.

#### 8. `database/seeders/InitialAdminSeeder.php` `[BARU]`

```php
<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class InitialAdminSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            [
                'username' => 'admin',
                'legacy_email' => 'admin@pasanku.test',
                'full_name' => 'Admin Pasanku',
                'role' => UserRole::Admin,
            ],
            [
                'username' => 'validator',
                'legacy_email' => 'validator@pasanku.test',
                'full_name' => 'Validator Bahasa Pasan',
                'role' => UserRole::Validator,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::where('username', $account['username'])
                ->orWhere('email', $account['legacy_email'])
                ->first();

            if ($user) {
                $user->update([
                    'username' => $account['username'],
                    'email' => null,
                ]);
            } else {
                $user = User::create([
                    'username' => $account['username'],
                    'email' => null,
                    'password' => Hash::make('password123'),
                ]);
            }

            Profile::updateOrCreate(
                ['id' => $user->id],
                [
                    'full_name' => $account['full_name'],
                    'role' => $account['role'],
                    'is_active' => true,
                ]
            );
        }
    }
}
```

**Penjelasan Kode — `database/seeders/InitialAdminSeeder.php`**
- **Fungsi & Tujuan:** Menanamkan akun awal `admin` dan `validator` (password: `password123`) karena pendaftaran publik hanya diperbolehkan membuat akun `learner` (Aturan Domain 8).
- **Penjelasan Kode:**
  - Memeriksa apakah akun sudah ada berdasarkan `username` atau `legacy_email` sebelum membuat baris baru sehingga seeder aman dijalankan berkali-kali (*idempoten*).
- **Breakdown Query & Skema/Transaksi:**
  - `Profile::updateOrCreate(['id' => $user->id], [...])` memastikan relasi *Shared Primary Key* `users.id = profiles.id` dan status `is_active => true` selalu sinkron.

#### 9. `database/seeders/DatabaseSeeder.php` `[UBAH]` *(v1)*

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            InitialAdminSeeder::class,
        ]);
    }
}
```

**Penjelasan Kode — `database/seeders/DatabaseSeeder.php` (v1)**
- **Fungsi & Tujuan:** Titik masuk utama `php artisan db:seed` versi awal yang pada Increment 1A hanya memanggil `InitialAdminSeeder`. *(Seeder kurikulum, lencana, dan konten Bagian 1 akan ditambahkan bertahap pada Modul 02 dan Modul 04.)*
- **Penjelasan Kode:** Memanggil `$this->call([InitialAdminSeeder::class])` agar `php artisan migrate:fresh --seed` langsung membuat tabel auth/profil beserta akun `admin` dan `validator`.

### Checkpoint Verifikasi Task 1.3

Jalankan migrasi dan seeder awal serta periksa sintaks PHP seluruh model dan seeder:

```powershell
php -l app/Enums/UserRole.php
php -l app/Models/User.php
php -l app/Models/Profile.php
php -l database/seeders/InitialAdminSeeder.php
php artisan migrate:fresh --seed
```

**Penjelasan Kode — Verifikasi Migrasi dan Seeder Awal**
- **Fungsi & Tujuan:** Memastikan tidak ada syntax error PHP serta seluruh tabel migrasi (`users`, `password_reset_tokens`, `sessions`, `cache`, `jobs`, `profiles`) terbentuk bersih di MySQL `pasanku` lengkap dengan akun `admin` dan `validator`.
- **Penjelasan Kode:** `php -l` memvalidasi sintaks berkas PHP sebelum `php artisan migrate:fresh --seed` menjalankan migrasi dan `DatabaseSeeder` v1.

---

## Task 1.4: Middleware RBAC, Halaman Landing, Register, Login, dan Logout

### Tujuan dan Konsep

Pada tahap ini Anda membangun seluruh jalur gerbang masuk dan kontrol akses aplikasi:
1. **`HandleInertiaRequests` (v1) & `EnsureUserHasRole`:** Membagikan `auth.user` dan pesan `flash` dasar (`success`, `error`) ke setiap halaman React (tanpa `total_xp` yang baru hadir di Modul 05), serta menegakkan otorisasi peran dan status `is_active` di sisi server lewat alias middleware `role`.
2. **Halaman Landing (`Welcome`):** Menampilkan ajakan belajar untuk tamu, atau tombol `Lanjutkan sebagai {nama}` menuju `/${user.role}` bila sudah masuk.
3. **Registrasi Publik (`Register` v1):** Selalu menetapkan `role = UserRole::Learner` dan `is_active = true` di dalam `DB::transaction()` serta mengabaikan input `role` palsu dari klien. *(Pembukaan otomatis Bagian 1 di `unit_unlocks` akan ditambahkan pada Modul 02 saat tabel `units` dan `unit_unlocks` dibuat.)*
4. **Login Multi-Identitas & Logout (`Login`, `Logout`):** Mendeteksi otomatis input `email` (memiliki `@`) atau `username`, melindungi percobaan masuk dengan *rate limiter* (5 kali / 60 detik), menolak akun nonaktif (`is_active = false`), meregenerasi sesi, dan mengarahkan per peran (`admin.dashboard`, `validator.queue`, `learner.home`).

### Berkas yang Dibuat atau Diubah

- `app/Http/Middleware/HandleInertiaRequests.php` `[BARU]` *(v1: tanpa `XpTransaction`, tanpa `total_xp`, `flash` hanya `'success'` dan `'error'`)*
- `app/Http/Middleware/EnsureUserHasRole.php` `[BARU]`
- `bootstrap/app.php` `[UBAH]`
- `app/Http/Controllers/WelcomeController.php` `[BARU]`
- `resources/js/Pages/Welcome.jsx` `[BARU]`
- `app/Http/Requests/Auth/RegisterRequest.php` `[BARU]`
- `app/Http/Controllers/Auth/RegisterController.php` `[BARU]` *(v1: buat `User` + `Profile` `Learner`, belum sentuh `Unit`/`UnitUnlock`)*
- `resources/js/Pages/Auth/Register.jsx` `[BARU]`
- `app/Http/Requests/Auth/LoginRequest.php` `[BARU]`
- `app/Http/Controllers/Auth/LoginController.php` `[BARU]`
- `app/Http/Controllers/Auth/LogoutController.php` `[BARU]`
- `resources/js/Pages/Auth/Login.jsx` `[BARU]`

### Langkah dan Kode Lengkap

#### 1. `app/Http/Middleware/HandleInertiaRequests.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Http\Middleware;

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
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
```

**Penjelasan Kode — `app/Http/Middleware/HandleInertiaRequests.php` (v1)**
- **Fungsi & Tujuan:** Menyuntikkan *shared props* global (`auth.user` dan `flash` dasar) ke seluruh komponen halaman React.
- **Penjelasan Kode:**
  - `$rootView = 'app'` merujuk ke `resources/views/app.blade.php`.
  - Pada v1 ini `total_xp` belum disertakan karena `XpTransaction` dan sistem gamifikasi baru dibangun pada Modul 05; `flash` hanya mengirim `'success'` dan `'error'` secara *lazy* via closure.
- **Breakdown Query & Skema/Transaksi:**
  - `$request->user()?->loadMissing('profile')` memuat relasi `profile` sekali per request bila belum termuat.
  - Proyeksi kolom eksplisit pada `'user'` menjamin kolom sensitif (`password`, `remember_token`) tidak pernah terserialisasi ke JSON `data-page` di browser.

#### 2. `app/Http/Middleware/EnsureUserHasRole.php` `[BARU]`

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

**Penjelasan Kode — `app/Http/Middleware/EnsureUserHasRole.php`**
- **Fungsi & Tujuan:** Menegakkan RBAC dan pemeriksaan status aktif akun di sisi server (Aturan Domain 7).
- **Penjelasan Kode:**
  - Parameter variadik `string ...$roles` mendukung satu peran (`role:admin`) maupun beberapa peran (`role:admin,validator` untuk `/preview`).
  - Akun nonaktif (`! $profile->is_active`) langsung dilogout, sesinya diinvalidasi, token CSRF diregenerasi, lalu dihentikan dengan HTTP `403`.
  - Akses lintas peran ditolak dengan `abort(403, ...)` memakai perbandingan ketat (`strict: true`).
- **Breakdown Query & Skema/Transaksi:**
  - `$user->profile` membaca status `is_active` dan `role` aktual dari tabel `profiles` sehingga penonaktifan akun langsung memutus akses pada request berikutnya.

#### 3. `bootstrap/app.php` `[UBAH]`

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

**Penjelasan Kode — `bootstrap/app.php`**
- **Fungsi & Tujuan:** Mendaftarkan middleware Inertia ke grup `web` dan alias `'role'` ke `EnsureUserHasRole` pada konfigurasi Laravel 13.
- **Penjelasan Kode:**
  - `$middleware->web(append: [HandleInertiaRequests::class])` menjalankan Inertia setelah sesi dan autentikasi aktif.
  - `$middleware->alias(['role' => EnsureUserHasRole::class])` memungkinkan proteksi rute dengan syntax ringkas `role:learner`, `role:admin`, `role:validator`, atau `role:admin,validator`.

#### 4. `app/Http/Controllers/WelcomeController.php` `[BARU]`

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

**Penjelasan Kode — `app/Http/Controllers/WelcomeController.php`**
- **Fungsi & Tujuan:** *Thin controller* untuk halaman landing publik `/`.
- **Penjelasan Kode:** Langsung merender komponen `Welcome` karena informasi `auth.user` sudah disuntikkan otomatis oleh `HandleInertiaRequests`.

#### 5. `resources/js/Pages/Welcome.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Pages/Welcome.jsx`**
- **Fungsi & Tujuan:** Halaman landing utama PASANKU yang memperkenalkan pembelajaran Bahasa Pasan dan menyediakan pintu masuk ke `/register`, `/login`, atau dasbor peran pengguna.
- **Penjelasan Kode:**
  - Membaca `auth.user` dari `usePage().props` untuk mengganti dua tombol tamu (`MULAI BELAJAR` dan `SUDAH PUNYA AKUN`) menjadi satu tombol `Lanjutkan sebagai {user.full_name}` menuju `/${user.role}` ketika sudah login.
  - Menggunakan komponen `GuestLayout`, `TactileButton`, dan `WovenDivider` serta dimensi eksplisit gambar maskot (`width={630} height={593}`) agar tidak terjadi pergeseran tata letak (CLS).

#### 6. `app/Http/Requests/Auth/RegisterRequest.php` `[BARU]`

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

**Penjelasan Kode — `app/Http/Requests/Auth/RegisterRequest.php`**
- **Fungsi & Tujuan:** Memvalidasi data pendaftaran Pelajar pada batas kepercayaan sebelum menyentuh controller.
- **Penjelasan Kode:**
  - Field `role` sengaja tidak masuk ke `rules()` sehingga payload `role` apa pun yang disisipkan pengirim tidak akan pernah diterima sebagai input yang sah.
- **Breakdown Query & Skema/Transaksi:**
  - Aturan `'unique:users,email'` menjalankan pengecekan `SELECT COUNT(*) FROM users WHERE email = ?` sebelum transaksi database berjalan.

#### 7. `app/Http/Controllers/Auth/RegisterController.php` `[BARU]` *(v1)*

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Profile;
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

            Profile::create([
                'id' => $user->id,
                'full_name' => $request->string('full_name')->trim()->toString(),
                'role' => UserRole::Learner,
                'is_active' => true,
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('learner.home');
    }
}
```

**Penjelasan Kode — `app/Http/Controllers/Auth/RegisterController.php` (v1)**
- **Fungsi & Tujuan:** Menangani tampilan formulir pendaftaran (`create`) dan pembentukan akun `learner` baru beserta profilnya (`store`). *(Pembukaan otomatis Bagian 1 di `unit_unlocks` akan ditambahkan pada Modul 02 saat skema kurikulum tersedia.)*
- **Penjelasan Kode:**
  - Email dinormalisasi ke huruf kecil (`->lower()`), nama lengkap di-trim, lalu password di-hash dengan `Hash::make(...)`.
  - `Auth::login($user)` dan `$request->session()->regenerate()` memulai sesi yang aman dari serangan *session fixation*, lalu mengalihkan ke `learner.home`.
- **Breakdown Query & Skema/Transaksi:**
  - **`DB::transaction(...)`:** Membungkus pembuatan baris `users` dan `profiles` secara atomik agar tidak pernah tercipta user tanpa profil.
  - `'role' => UserRole::Learner` dan `'is_active' => true` ditetapkan langsung di server sehingga manipulasi input `'role' => 'admin'` dari HTTP request sepenuhnya diabaikan (Aturan Domain 8).

#### 8. `resources/js/Pages/Auth/Register.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Pages/Auth/Register.jsx`**
- **Fungsi & Tujuan:** Formulir pendaftaran Pelajar responsif dengan umpan balik error validasi per kolom.
- **Penjelasan Kode:**
  - `useForm` mengelola payload formulir dan mengirim `post('/register')`.
  - Setiap field input memiliki tinggi `h-12` (48px), label `<label htmlFor>`, dan pesan error disertai ikon `AlertCircle` agar pesan kesalahan tidak hanya mengandalkan warna.

#### 9. `app/Http/Requests/Auth/LoginRequest.php` `[BARU]`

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

**Penjelasan Kode — `app/Http/Requests/Auth/LoginRequest.php`**
- **Fungsi & Tujuan:** Memvalidasi input login multi-identitas (`email` atau `username`).
- **Penjelasan Kode:** Field `login` memakai aturan `string` (bukan `email`) agar username `admin` dan `validator` tetap lolos validasi.

#### 10. `app/Http/Controllers/Auth/LoginController.php` `[BARU]`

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

**Penjelasan Kode — `app/Http/Controllers/Auth/LoginController.php`**
- **Fungsi & Tujuan:** Menangani login multi-identitas dengan proteksi *rate limiting*, verifikasi `is_active`, regenerasi sesi, dan pengalihan berbasis peran.
- **Penjelasan Kode:**
  - `RateLimiter::tooManyAttempts($throttleKey, 5)` membatasi maksimal 5 kegagalan per kombinasi `login|ip` dalam jendela 60 detik.
  - `str_contains($loginInput, '@') ? 'email' : 'username'` memetakan otomatis input email atau username ke kolom database yang sesuai.
  - Ekspresi `match ($profile->role)` mengarahkan ke rute dasbor masing-masing peran (`admin.dashboard`, `validator.queue`, `learner.home`).
- **Breakdown Query & Skema/Transaksi:**
  - `Auth::attempt($credentials, ...)` menjalankan query lookup `users` berdasarkan `email` atau `username` dan memverifikasi hash bcrypt.
  - `Auth::user()->load('profile')` memuat profil terkait untuk memeriksa kolom `is_active` sebelum mengizinkan sesi berlanjut.

#### 11. `app/Http/Controllers/Auth/LogoutController.php` `[BARU]`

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

**Penjelasan Kode — `app/Http/Controllers/Auth/LogoutController.php`**
- **Fungsi & Tujuan:** Mengakhiri sesi pengguna secara bersih dan aman.
- **Penjelasan Kode:** Memanggil `Auth::logout()`, `$request->session()->invalidate()`, dan `$request->session()->regenerateToken()` sebelum mengarahkan pengguna kembali ke rute `welcome`.

#### 12. `resources/js/Pages/Auth/Login.jsx` `[BARU]`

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

**Penjelasan Kode — `resources/js/Pages/Auth/Login.jsx`**
- **Fungsi & Tujuan:** Antarmuka masuk terpadu untuk seluruh peran (Pelajar dengan email; Admin dan Validator dengan username).
- **Penjelasan Kode:**
  - `useForm` mengelola field `login`, `password`, dan `remember`, serta menonaktifkan tombol submit saat `processing` bernilai `true`.
  - Input `login` (`type="text"`) dan `password` memenuhi tinggi 48px (`h-12`) dengan pesan galat per field yang disertai ikon `AlertCircle`.

---

## Task 1.5: Rute Awal `routes/web.php` (v1) dan Pengujian `AuthAndRbacTest` (v1)

### Tujuan dan Konsep

Pada Increment 1A ini, controller beranda untuk Pelajar (`LearningPathController`), Admin (`DashboardController`), Validator (`ReviewQueueController`), dan Mode Pratinjau (`PreviewController`) belum dibangun. Namun `RegisterController`, `LoginController`, `GuestLayout`, dan `AuthAndRbacTest` sudah memerlukan *named routes* `learner.home`, `validator.queue`, `admin.dashboard`, dan `preview.path` yang terlindungi penuh oleh middleware `auth` dan `role:*`.

Karena itu, Anda menulis `routes/web.php` versi awal (v1) berisi rute publik/autentikasi lengkap dan **4 rute placeholder sementara** yang akan diganti satu per satu oleh controller aslinya pada modul-modul Increment berikutnya. Setelah itu, seluruh alur autentikasi dan proteksi RBAC `403` langsung diuji lewat `AuthAndRbacTest` v1 dan diverifikasi langsung di browser.

### Berkas yang Dibuat atau Diubah

- `routes/web.php` `[BARU]` *(v1: rute publik/auth + 4 placeholder sementara `learner.home`, `validator.queue`, `admin.dashboard`, `preview.path`)*
- `tests/Feature/AuthAndRbacTest.php` `[BARU]` *(v1: uji render Inertia, paksa peran `learner` & abaikan `role=admin`, login per peran & tolak akun nonaktif, serta proteksi RBAC `403`)*

### Langkah dan Kode Lengkap

#### 1. `routes/web.php` `[BARU]` *(v1)*

Ganti isi rute bawaan instalasi Laravel pada `routes/web.php` dengan kode lengkap v1 berikut:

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

// Placeholder sementara (diganti Controller asli di Increment berikutnya)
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

**Penjelasan Kode — `routes/web.php` (v1)**
- **Fungsi & Tujuan:** Mendefinisikan rute publik (`welcome`), autentikasi tamu (`login`, `register`), `logout`, serta empat kerangka rute berproteksi peran (`learner`, `validator`, `admin`, `preview`).
- **Penjelasan Kode:**
  - Grup `Route::middleware('guest')` memastikan pengguna yang sudah login tidak membuka ulang halaman `/login` atau `/register`; `POST /logout` wajib melalui middleware `auth` dengan proteksi CSRF Laravel.
  - Empat placeholder sementara (`learner.home`, `validator.queue`, `admin.dashboard`, `preview.path`) tetap menerapkan middleware nyata `['auth', 'role:...']` sehingga pengalihan setelah login/register dan pengujian RBAC `403` langsung berjalan sejak Increment 1A.

#### 2. `tests/Feature/AuthAndRbacTest.php` `[BARU]` *(v1)*

```php
<?php

use App\Enums\UserRole;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\InitialAdminSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('welcome, login, and register pages render via inertia', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Welcome'));
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
});

test('public registration always assigns learner role and ignores forged role input', function () {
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
});

test('login accepts username for admin/validator and email for learner, redirecting per role and rejecting inactive accounts', function () {
    $this->seed(InitialAdminSeeder::class);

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

**Penjelasan Kode — `tests/Feature/AuthAndRbacTest.php` (v1)**
- **Fungsi & Tujuan:** Menguji seluruh alur vertikal Increment 1A secara otomatis di SQLite `:memory:` menggunakan Pest dan `assertInertia`.
- **Penjelasan Kode:**
  - **Test 1:** Memastikan `/`, `/login`, dan `/register` merender komponen Inertia `Welcome`, `Auth/Login`, dan `Auth/Register`.
  - **Test 2:** Mengirim payload `'role' => 'admin'` ke `POST /register` dan memastikan server mengabaikannya sehingga peran tersimpan tetap `UserRole::Learner` dan `is_active === true`. *(Pengecekan `UnitUnlock` Bagian 1 akan ditambahkan pada Modul 02 bersama `InitialCurriculumSeeder`.)*
  - **Test 3:** Menguji login `username` untuk `admin` dan `validator`, penolakan akun `validator` yang dinonaktifkan (`is_active = false`), serta siklus registrasi dan login ulang `learner` dengan `email`.
  - **Test 4:** Memastikan akun `learner` menerima HTTP `403 Forbidden` saat mengakses `/admin`, `/validator`, dan `/preview`.
- **Breakdown Query & Skema/Transaksi:**
  - `$this->seed(InitialAdminSeeder::class)` mengisi tabel `users` dan `profiles` dengan akun awal `admin` dan `validator` sebelum skenario login berjalan.
  - `User::where('email', ...)->firstOrFail()` dan `$validator->profile->update(['is_active' => false])` memverifikasi penulisan serta pembaruan langsung pada skema UUID `users` ↔ `profiles`.

---

### Checkpoint Verifikasi Akhir Modul 01

1. Jalankan migrasi ulang lengkap dengan seeder awal, eksekusi tes `AuthAndRbacTest`, dan build aset produksi Vite:

```powershell
php artisan migrate:fresh --seed
php artisan test --filter=AuthAndRbacTest
npm run build
```

**Penjelasan Kode — Verifikasi Database, Test Suite, dan Build Vite**
- **Fungsi & Tujuan:** Membuktikan skema auth, seeder `InitialAdminSeeder`, seluruh skenario `AuthAndRbacTest` (4 test pass), serta kompilasi React JSX + Tailwind CSS v4 berjalan bersih tanpa galat.
- **Penjelasan Kode:** `php artisan migrate:fresh --seed` membangun ulang database MySQL `pasanku`; `php artisan test --filter=AuthAndRbacTest` menguji fitur di SQLite memori; `npm run build` mengompilasi bundel frontend ke `public/build/`.

2. **Uji Langsung di Browser:** Jalankan server lokal Laravel (dan Vite bila ingin *hot reload*):

```powershell
# Terminal 1: jalankan server pengembangan Laravel
php artisan serve

# Terminal 2 (opsional saat pengembangan aktif): jalankan Vite HMR
# (jika sebelumnya sudah menjalankan `npm run build`, Laravel sudah bisa memuat aset produksi tanpa terminal 2)
npm run dev
```

**Penjelasan Kode — Menjalankan Server Lokal untuk Pengujian Browser**
- **Fungsi & Tujuan:** Menguji antarmuka autentikasi dan RBAC secara visual dan interaktif langsung di browser.
- **Penjelasan Kode:** `php artisan serve` membuka aplikasi di `http://127.0.0.1:8000` (`http://localhost:8000`), sedangkan `npm run dev` menyajikan aset JSX/CSS secara langsung dengan Fast Refresh (atau gunakan hasil `npm run build` jika hanya menjalankan `php artisan serve`).

Buka browser lalu uji alur berikut:
- **`http://127.0.0.1:8000/` (`Welcome`):** Pastikan logo maskot ayam jago merah tampil bersih di atas latar `#FFF9F0`, tombol `MULAI BELAJAR` mengarah ke `/register`, dan `SUDAH PUNYA AKUN` mengarah ke `/login`.
- **`http://127.0.0.1:8000/register` (`Register`):** Daftarkan akun Pelajar baru (mis. `budi@example.com`, password minimal 8 karakter). Pastikan setelah submit Anda langsung diarahkan ke `/learner` dengan tampilan `Learner Home Placeholder`.
- **`http://127.0.0.1:8000/login` (`Login`):** Buka kembali `/login` (atau hapus cookie/sesi lebih dulu karena belum ada tombol logout di placeholder), lalu coba masuk dengan `admin` / `password123` (mengarah ke `/admin` `Admin Dashboard Placeholder`) dan `validator` / `password123` (mengarah ke `/validator` `Validator Queue Placeholder`).

---

[Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 02](./02-inc1b-kurikulum-soal-dan-seeder-awal.md)
