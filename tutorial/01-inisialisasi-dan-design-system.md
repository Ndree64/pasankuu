[Sebelumnya: Peta Tutorial](./00-peta-tutorial-dan-persiapan.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 02](./02-database-enum-model-dan-seeder.md)

# Modul 01: Inisialisasi Proyek dan Design System

Modul ini menyiapkan fondasi aplikasi PASANKU dari proyek Laravel kosong hingga memiliki konfigurasi Inertia.js, React 19 (JSX), Vite 8, Tailwind CSS v4 dengan seluruh token warna hangat dan efek taktil 3D, delapan komponen UI dasar, serta tiga layout responsif (`GuestLayout`, `AppLayout`, dan `FocusLayout`).

---

## Task 1.1: Inisialisasi Proyek Laravel dan Instalasi Paket Backend/Frontend

### Tujuan dan Konsep

PASANKU memadukan backend Laravel 13 dengan antarmuka React 19 dalam satu repositori menggunakan Inertia.js dan Ziggy. Pada tahap ini, Anda membuat proyek Laravel baru, memasang seluruh dependensi PHP dan JavaScript yang diperlukan, mengaktifkan Pest sebagai *test runner*, serta membersihkan berkas sisa bawaan instalasi Laravel agar struktur proyek tetap rapi.

### Berkas yang Dibuat atau Diubah

- `composer.json`
- `package.json`
- Penghapusan berkas sisa bawaan: `resources/js/app.js` dan `resources/views/welcome.blade.php` (jika ada)

### Langkah dan Kode Lengkap

Jalankan perintah berikut secara berurutan di PowerShell pada folder kerja Anda (misalnya `D:\Projects\`):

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

Pastikan isi berkas `composer.json` dan `package.json` di root proyek sesuai dengan referensi lengkap proyek PASANKU di bawah ini.

#### `composer.json`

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

#### `package.json`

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

### Bedah Kode Penting

1. **Kombinasi `inertiajs/inertia-laravel` dan `tightenco/ziggy`:** Inertia menjembatani respons controller Laravel menjadi *props* React, sementara Ziggy membagikan daftar nama rute Laravel (`route(...)`) ke JavaScript sehingga tautan di frontend selalu sinkron dengan `routes/web.php`.
2. **Pest 4 dengan `pest-plugin-laravel`:** Mengaktifkan sintaks pengujian ekspresif dan helper Laravel termasuk `assertInertia()` yang nanti dipakai di seluruh *Feature Test*. Izin `"pestphp/pest-plugin": true` pada bagian `config.allow-plugins` menjaga agar instalasi Composer tidak terhenti oleh prompt konfirmasi plugin.
3. **Tailwind CSS v4 melalui `@tailwindcss/vite`:** Tailwind v4 tidak lagi membutuhkan berkas `tailwind.config.js` terpisah karena seluruh token tema (`@theme`) dideklarasikan langsung di dalam CSS dan dikompilasi oleh plugin Vite.
4. **Penghapusan `resources/js/app.js` dan `welcome.blade.php`:** PASANKU memakai `.jsx` untuk seluruh kode React dan satu root HTML `resources/views/app.blade.php`. Menghapus berkas bawaan mencegah kebingungan saat proses bundling Vite.

### Checkpoint Verifikasi

Jalankan perintah berikut di PowerShell untuk memastikan paket backend dan frontend terpasang tanpa galat:

```powershell
php artisan --version
./vendor/bin/pest --version
npm list react @inertiajs/react tailwindcss lucide-react --depth=0
```

Pastikan tidak ada pesan *missing package* dan direktori `vendor/` serta `node_modules/` sudah terbentuk.

---

## Task 1.2: Konfigurasi Environment, Vite, Root Blade Inertia, Entrypoint React, dan Pest

### Tujuan dan Konsep

Setelah paket terpasang, Anda perlu menghubungkan seluruh jalur eksekusi aplikasi: konfigurasi database MySQL lokal di `.env`, konfigurasi test suite di SQLite `:memory:` lewat `phpunit.xml` dan `tests/Pest.php`, kompilasi aset frontend oleh `vite.config.js`, template HTML tunggal `app.blade.php`, dan titik masuk React `app.jsx` yang merender komponen di `resources/js/Pages/`.

### Berkas yang Dibuat atau Diubah

- `.env.example` dan `.env`
- `phpunit.xml`
- `tests/Pest.php`
- `vite.config.js`
- `resources/views/app.blade.php`
- `resources/js/app.jsx`

### Langkah dan Kode Lengkap

Pertama, perbarui `.env.example`, `phpunit.xml`, `tests/Pest.php`, `vite.config.js`, buat `resources/views/app.blade.php`, dan buat `resources/js/app.jsx` dengan isi lengkap berikut.

#### `.env.example`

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

#### `phpunit.xml`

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

#### `tests/Pest.php`

```php
<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
```

#### `vite.config.js`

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

#### `resources/views/app.blade.php`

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

#### `resources/js/app.jsx`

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

Setelah keenam berkas di atas tersimpan, buat database MySQL bernama `pasanku` di Laragon (atau klien MySQL Anda), salin `.env.example` menjadi `.env`, dan hasilkan kunci aplikasi dengan perintah berikut di PowerShell:

```powershell
# 1. Buat database MySQL 'pasanku' (pastikan MySQL Laragon sedang berjalan)
mysql -u root -e "CREATE DATABASE IF NOT EXISTS pasanku CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Salin .env.example menjadi .env (JANGAN pernah commit .env ke Git)
Copy-Item .env.example .env

# 3. Hasilkan APP_KEY secara otomatis ke dalam .env
php artisan key:generate
```

### Bedah Kode Penting

1. **Konfigurasi `.env.example` berbahasa Indonesia dan MySQL Laragon:** `APP_LOCALE=id`, `DB_CONNECTION=mysql`, `DB_DATABASE=pasanku`, dan `SESSION_DRIVER=database` menyiapkan aplikasi agar langsung cocok dengan lingkungan Laragon lokal sekaligus menggunakan sesi berbasis tabel `sessions`. Ingat bahwa `.env` wajib diabaikan oleh `.gitignore`.
2. **Isolasi Pengujian di `phpunit.xml` dan `tests/Pest.php`:** `phpunit.xml` mengarahkan seluruh pengujian ke `sqlite` `:memory:` dan `BCRYPT_ROUNDS=4` agar *test suite* berjalan cepat dan tidak menyentuh database MySQL `pasanku` milik pengembangan. `tests/Pest.php` otomatis menerapkan `RefreshDatabase` untuk seluruh berkas di folder `tests/Feature`.
3. **Urutan Direktif di `resources/views/app.blade.php`:** Direktif `@routes` (Ziggy) harus dimuat sebelum `@viteReactRefresh` dan `@vite(...)` agar objek `route()` tersedia saat skrip React dijalankan, sementara `@inertiaHead` dan `@inertia` menjadi titik kait judul halaman dinamis serta root DOM aplikasi.
4. **Resolusi Halaman di `resources/js/app.jsx`:** Fungsi `resolvePageComponent` memetakan nama halaman yang dikirim dari `Inertia::render('NamaHalaman')` ke berkas `./Pages/NamaHalaman.jsx`, dan indikator loading atas memakai warna merek `#C92A2A` (`--color-brand`).

### Checkpoint Verifikasi

Pastikan database `pasanku` sudah dibuat, `.env` sudah memiliki nilai `APP_KEY=base64:...`, dan konfigurasi aplikasi terbaca dengan benar:

```powershell
php artisan about --only=environment
mysql -u root -e "SHOW DATABASES LIKE 'pasanku';"
```

Pastikan `APP_NAME` terbaca sebagai `Pasanku` dan database `pasanku` muncul pada output MySQL.

---

## Task 1.3: Menyiapkan Aset Maskot dan Design System Tailwind CSS v4 (`app.css`)

### Tujuan dan Konsep

Identitas visual PASANKU bertumpu pada palet terang hangat (*warm cream*), tipografi ramah baca, efek tombol taktil 3D (seperti tombol fisik yang tertekan ke bawah saat diklik), animasi umpan balik yang halus, serta aksesibilitas penuh bagi pengguna dengan preferensi *reduced motion* dan navigasi papan ketik. Seluruh token desain didefinisikan di dalam blok `@theme` pada `resources/css/app.css`.

### Berkas yang Dibuat atau Diubah

- `public/images/pasanku_app_icon.png`
- `public/images/pasanku_logo_cream.png`
- `public/images/pasanku_logo_full.png`
- `resources/css/app.css`

### Langkah dan Kode Lengkap

1. Buat folder `public/images/` lalu salin ketiga berkas aset maskot resmi PASANKU ke dalam folder tersebut:
   - `public/images/pasanku_app_icon.png` (ikon aplikasi sudut membulat untuk favicon, header navigasi, dan `EmptyState`)
   - `public/images/pasanku_logo_cream.png` (logo dan maskot dengan latar `#FFF9F0` untuk halaman `Welcome`, `Login`, dan `Register`)
   - `public/images/pasanku_logo_full.png` (logo dan maskot dengan latar `#FFFFFF` untuk dokumentasi atau kartu berlatar putih)

```powershell
New-Item -ItemType Directory -Force -Path public/images
# Salin ketiga berkas PNG dari folder aset Anda atau repositori sumber ke public/images/
```

2. Ganti seluruh isi `resources/css/app.css` dengan kode berikut secara utuh.

#### `resources/css/app.css`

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

### Bedah Kode Penting

1. **Blok `@theme` dengan palet terang hangat:** Warna latar `--color-canvas: #FFF9F0`, kartu `--color-surface: #FFFFFF`, teks utama `--color-ink: #4A1F0C`, warna merek merah crimson `--color-brand: #C92A2A`, emas aksen `--color-accent: #F5A623`, dan hijau sukses `--color-success: #2B7A4B` otomatis menghasilkan utilitas Tailwind seperti `bg-canvas`, `text-ink`, `border-border-subtle`, dan `bg-brand`. Perhatikan bahwa teks di atas `--color-accent` selalu memakai `--color-ink` agar kontras tetap memenuhi standar keterbacaan.
2. **Utilitas tombol taktil 3D (`.tactile-brand`, `.tactile-accent`, `.tactile-success`, `.tactile-neutral`, `.tactile-locked`):** Efek kedalaman dicapai menggunakan `box-shadow: 0 4px 0 var(--color-*-lip)`. Saat tombol ditekan (`:active:not(:disabled)`), elemen bergeser turun `4px` (`translateY(4px)`) sementara tinggi bayangan menyusut menjadi `0` sehingga tombol terasa benar-benar tertekan.
3. **Kursor interaktif dan *focus ring* di `@layer base`:** Semua tautan, tombol aktif, tab, dan input mendapat kursor `pointer` (atau `not-allowed` saat `disabled`), serta *outline* fokus `2px solid var(--color-brand)` pada `:focus-visible` untuk navigasi papan ketik yang jelas.
4. **Animasi `slideUpFeedback` dan `prefers-reduced-motion`:** Kelas `.animate-slide-up` memunculkan panel umpan balik soal dan panel skor akhir dengan halus selama `200ms`. Jika sistem operasi pengguna mengaktifkan *reduce motion*, media query `@media (prefers-reduced-motion: reduce)` langsung memangkas durasi animasi dan transisi menjadi `0.01ms`.

### Checkpoint Verifikasi

Periksa keberadaan ketiga berkas gambar dan uji kompilasi Tailwind CSS v4 melalui PowerShell:

```powershell
Get-ChildItem public/images/*.png | Select-Object Name, Length
```

Pastikan `pasanku_app_icon.png`, `pasanku_logo_cream.png`, dan `pasanku_logo_full.png` hadir di `public/images/` dengan ukuran bukan nol.

---

## Task 1.4: Membangun 8 Komponen UI Dasar

### Tujuan dan Konsep

Sebelum membangun halaman mana pun, Anda menyiapkan delapan komponen UI standar di `resources/js/Components/UI/`. Komponen-komponen ini memastikan seluruh tombol memenuhi target sentuh minimal 44px (`min-h-12` = 48px), status tidak pernah hanya mengandalkan warna (selalu disertai ikon dan label), *loading* dan galat tampil konsisten, serta soal lintas empat tipe dapat diringkas dengan seragam di panel Admin dan Validator.

### Berkas yang Dibuat atau Diubah

- `resources/js/Components/UI/TactileButton.jsx`
- `resources/js/Components/UI/WovenDivider.jsx`
- `resources/js/Components/UI/ProgressBar.jsx`
- `resources/js/Components/UI/StatusBadge.jsx`
- `resources/js/Components/UI/PageSkeleton.jsx`
- `resources/js/Components/UI/EmptyState.jsx`
- `resources/js/Components/UI/ErrorState.jsx`
- `resources/js/Components/UI/QuestionSummary.jsx`

### Langkah dan Kode Lengkap

Buat direktori `resources/js/Components/UI/` terlebih dahulu:

```powershell
New-Item -ItemType Directory -Force -Path resources/js/Components/UI
```

Lalu buat kedelapan komponen React berikut secara utuh.

#### 1. `resources/js/Components/UI/TactileButton.jsx`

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

#### 2. `resources/js/Components/UI/WovenDivider.jsx`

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

#### 3. `resources/js/Components/UI/ProgressBar.jsx`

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

#### 4. `resources/js/Components/UI/StatusBadge.jsx`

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

#### 5. `resources/js/Components/UI/PageSkeleton.jsx`

```jsx
import React from 'react';

export default function PageSkeleton({ rows = 3, label = 'Memuat data...' }) {
    return (
        <div className="space-y-4" aria-busy="true" aria-label={label}>
            <div className="h-8 w-52 rounded-[12px] bg-surface-soft animate-pulse" />
            <div className="space-y-3">
                {Array.from({ length: rows }).map((_, index) => (
                    <div
                        key={index}
                        className="p-5 rounded-[16px] bg-surface-soft border border-border-subtle space-y-2.5 animate-pulse"
                    >
                        <div className="h-4 w-2/5 rounded bg-border-subtle" />
                        <div className="h-3.5 w-4/5 rounded bg-border-subtle" />
                    </div>
                ))}
            </div>
        </div>
    );
}
```

#### 6. `resources/js/Components/UI/EmptyState.jsx`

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

#### 7. `resources/js/Components/UI/ErrorState.jsx`

```jsx
import React from 'react';
import { AlertCircle } from 'lucide-react';
import TactileButton from './TactileButton';

export default function ErrorState({
    title = 'Terjadi kendala',
    message = 'Permintaan tidak dapat diproses saat ini. Silakan coba kembali.',
    backHref = '/',
    backLabel = 'Kembali',
}) {
    return (
        <div
            role="alert"
            className="bg-brand-tint border border-brand rounded-[16px] p-6 flex flex-col sm:flex-row sm:items-center gap-4"
        >
            <div className="flex items-start gap-3 flex-1">
                <AlertCircle className="w-6 h-6 text-brand shrink-0 mt-0.5" aria-hidden="true" />
                <div className="space-y-1">
                    <h2 className="font-display text-lg font-bold text-ink">{title}</h2>
                    <p className="text-sm text-ink-soft">{message}</p>
                </div>
            </div>
            {backHref && (
                <TactileButton variant="neutral" href={backHref} className="shrink-0">
                    {backLabel}
                </TactileButton>
            )}
        </div>
    );
}
```

#### 8. `resources/js/Components/UI/QuestionSummary.jsx`

```jsx
import React from 'react';
import { CheckCircle2 } from 'lucide-react';

const QUESTION_TYPE_LABELS = {
    multiple_choice: 'Pilihan Ganda',
    word_order: 'Susun Kata',
    matching: 'Mencocokkan Pasangan',
    fill_blank: 'Melengkapi Kalimat Rumpang',
};

export function questionTypeLabel(type) {
    return QUESTION_TYPE_LABELS[type] ?? type;
}

export default function QuestionSummary({ question }) {
    const qType = question.question_type;
    const qData = question.question_data || {};
    const aKey = question.answer_key || {};

    if (qType === 'multiple_choice') {
        const correctId = aKey.correct_option;
        const options = qData.options || [];

        return (
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                {options.map((opt) => {
                    const isCorrect = opt.id === correctId;
                    return (
                        <div
                            key={opt.id}
                            className={`px-3 py-2 rounded-[10px] border text-sm flex items-center justify-between gap-2 ${
                                isCorrect
                                    ? 'bg-success-tint border-success text-ink font-semibold'
                                    : 'bg-surface border-border-subtle text-ink-soft'
                            }`}
                        >
                            <span>
                                <strong className="mr-1.5">{opt.id}.</strong>
                                {opt.label}
                            </span>
                            {isCorrect && <CheckCircle2 className="w-4 h-4 text-success shrink-0" aria-hidden="true" />}
                        </div>
                    );
                })}
            </div>
        );
    }

    if (qType === 'word_order') {
        const words = qData.words || [];
        const wordMap = Object.fromEntries(words.map((w) => [w.id, w.text]));
        const correctOrder = aKey.correct_order || [];

        return (
            <div className="space-y-2">
                <div className="flex flex-wrap gap-1.5">
                    {words.map((w) => {
                        const isUsed = correctOrder.includes(w.id);
                        return (
                            <span
                                key={w.id}
                                className={`px-2.5 py-1 rounded-[8px] border text-xs ${
                                    isUsed
                                        ? 'bg-surface border-border-control text-ink font-semibold'
                                        : 'bg-surface-soft border-border-subtle text-ink-soft'
                                }`}
                            >
                                {w.text}
                            </span>
                        );
                    })}
                </div>
                {correctOrder.length > 0 && (
                    <div className="px-3 py-2 rounded-[10px] bg-success-tint border border-success text-sm flex items-center justify-between gap-2 text-ink">
                        <span>
                            <strong>Kunci urutan:</strong>{' '}
                            {correctOrder.map((id) => wordMap[id] || id).join(' ')}
                        </span>
                        <CheckCircle2 className="w-4 h-4 text-success shrink-0" aria-hidden="true" />
                    </div>
                )}
            </div>
        );
    }

    if (qType === 'matching') {
        const leftItems = qData.left_items || [];
        const rightMap = Object.fromEntries((qData.right_items || []).map((r) => [r.id, r.text]));
        const pairs = aKey.pairs || {};

        return (
            <div className="space-y-1.5">
                {leftItems.map((left) => {
                    const rightId = pairs[left.id];
                    return (
                        <div
                            key={left.id}
                            className="px-3 py-2 rounded-[10px] bg-success-tint border border-success text-sm flex flex-wrap items-center justify-between gap-2 text-ink"
                        >
                            <span className="font-semibold">{left.text}</span>
                            <span className="text-xs font-bold text-success">
                                Pasangan: {rightMap[rightId] || rightId || '-'}
                            </span>
                        </div>
                    );
                })}
            </div>
        );
    }

    if (qType === 'fill_blank') {
        const correctChoiceId = aKey.correct_choice;
        const choices = qData.choices || [];

        return (
            <div className="space-y-2">
                <p className="px-3 py-2 rounded-[10px] bg-surface border border-border-subtle text-sm text-ink font-medium">
                    Kalimat: {qData.template || '___'}
                </p>
                <div className="flex flex-wrap gap-2">
                    {choices.map((ch) => {
                        const isCorrect = ch.id === correctChoiceId;
                        return (
                            <span
                                key={ch.id}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] border text-xs ${
                                    isCorrect
                                        ? 'bg-success-tint border-success text-ink font-bold'
                                        : 'bg-surface border-border-subtle text-ink-soft'
                                }`}
                            >
                                <span>
                                    {ch.id}. {ch.label}
                                </span>
                                {isCorrect && <CheckCircle2 className="w-3.5 h-3.5 text-success" aria-hidden="true" />}
                            </span>
                        );
                    })}
                </div>
            </div>
        );
    }

    return null;
}
```

### Bedah Kode Penting

1. **Polimorfisme `TactileButton`:** Jika `href` diberikan dan `disabled` bernilai `false`, komponen otomatis merender `<Link>` milik Inertia agar navigasi SPA berjalan mulus; jika tidak, ia merender `<button>`. Tinggi minimum `min-h-12` (48px) melampaui batas minimum target sentuh 44px.
2. **Aksesibilitas `StatusBadge` dan `ProgressBar`:** `StatusBadge` memadukan ikon `lucide-react` (`aria-hidden="true"`), border, warna latar, dan teks label sehingga status tetap terbaca bagi pengguna buta warna. `ProgressBar` memakai `role="progressbar"` lengkap dengan `aria-valuenow`, `aria-valuemin`, dan `aria-valuemax`.
3. **Komponen Keadaan (`PageSkeleton`, `EmptyState`, `ErrorState`):** Ketiga komponen ini memenuhi standar desain untuk memuat data (`aria-busy="true"`), keadaan kosong dengan maskot `/images/pasanku_app_icon.png`, dan pesan galat dengan `role="alert"`.
4. **Dukungan 4 Jenis Soal di `QuestionSummary`:** Satu komponen terpadu menangani pratinjau struktur soal beserta sorotan kunci jawaban untuk `multiple_choice`, `word_order`, `matching`, dan `fill_blank`, plus ekspor fungsi `questionTypeLabel` untuk halaman Admin dan Validator.

### Checkpoint Verifikasi

Pastikan kedelapan berkas sudah tersimpan di `resources/js/Components/UI/`:

```powershell
Get-ChildItem resources/js/Components/UI/*.jsx | Select-Object Name
```

Harus muncul tepat delapan berkas: `EmptyState.jsx`, `ErrorState.jsx`, `PageSkeleton.jsx`, `ProgressBar.jsx`, `QuestionSummary.jsx`, `StatusBadge.jsx`, `TactileButton.jsx`, dan `WovenDivider.jsx`.

---

## Task 1.5: Membangun 3 Layout Responsif Aplikasi

### Tujuan dan Konsep

PASANKU memisahkan struktur tata letak menjadi tiga layout di `resources/js/Layouts/`:
1. `GuestLayout.jsx` untuk halaman publik dan autentikasi (`Welcome`, `Login`, `Register`).
2. `AppLayout.jsx` sebagai kerangka utama aplikasi yang beradaptasi menurut peran (`learner`, `validator`, `admin`) dan ukuran layar (navigasi bawah 3 tab atau 4 tab di mobile `< 768px`, sidebar kiri di tablet/desktop `>= 768px`, serta dukungan `rightRail` kondisional untuk layar `xl`), lengkap dengan banner Mode Pratinjau dan *flash message*.
3. `FocusLayout.jsx` sebagai kanvas bebas gangguan berlebar maksimal `960px` tanpa navigasi global untuk pemutar pelajaran (`LessonPlayer`), pemutar kuis (`QuizPlayer`), dan simulasi pratinjau.

### Berkas yang Dibuat atau Diubah

- `resources/js/Layouts/GuestLayout.jsx`
- `resources/js/Layouts/AppLayout.jsx`
- `resources/js/Layouts/FocusLayout.jsx`

### Langkah dan Kode Lengkap

Buat direktori `resources/js/Layouts/` terlebih dahulu:

```powershell
New-Item -ItemType Directory -Force -Path resources/js/Layouts
```

Lalu buat ketiga file layout berikut secara utuh.

#### 1. `resources/js/Layouts/GuestLayout.jsx`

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

#### 2. `resources/js/Layouts/AppLayout.jsx`

```jsx
import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    BookMarked,
    User,
    ClipboardCheck,
    History,
    Eye,
    LayoutDashboard,
    Layers,
    Users,
    LogOut,
    CheckCircle2,
    AlertCircle,
    Sparkles,
} from 'lucide-react';

function getNavConfig(role) {
    if (role === 'admin') {
        return {
            sectionLabel: 'PANEL ADMIN',
            mobileTabs: [
                { label: 'Ringkasan', href: '/admin', match: '/admin', exact: true, Icon: LayoutDashboard },
                { label: 'Kurikulum', href: '/admin/units', matches: ['/admin/units', '/admin/lessons', '/admin/quizzes'], Icon: Layers },
                { label: 'Kamus', href: '/admin/kamus', match: '/admin/kamus', Icon: BookMarked },
                { label: 'Validator', href: '/admin/validators', match: '/admin/validators', Icon: Users },
            ],
            sidebarItems: [
                { label: 'Ringkasan', href: '/admin', match: '/admin', exact: true, Icon: LayoutDashboard },
                { label: 'Kurikulum', href: '/admin/units', matches: ['/admin/units', '/admin/lessons', '/admin/quizzes'], Icon: Layers },
                { label: 'Kamus', href: '/admin/kamus', match: '/admin/kamus', Icon: BookMarked },
                { label: 'Validator', href: '/admin/validators', match: '/admin/validators', Icon: Users },
                { label: 'Mode Pratinjau', href: '/preview', match: '/preview', Icon: Eye },
            ],
        };
    }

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
        mobileTabs: [
            { label: 'Belajar', href: '/learner', match: '/learner', exact: true, Icon: BookOpen },
            { label: 'Kamus', href: '/learner/kamus', match: '/learner/kamus', Icon: BookMarked },
            { label: 'Profil', href: '/learner/profil', match: '/learner/profil', Icon: User },
        ],
        sidebarItems: [
            { label: 'Belajar', href: '/learner', match: '/learner', exact: true, Icon: BookOpen },
            { label: 'Kamus', href: '/learner/kamus', match: '/learner/kamus', Icon: BookMarked },
            { label: 'Profil', href: '/learner/profil', match: '/learner/profil', Icon: User },
        ],
    };
}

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

export default function AppLayout({
    children,
    rightRail = null,
    isPreview = false,
    previewControls = null,
}) {
    const { url, props } = usePage();
    const user = props.auth?.user;
    const flash = props.flash || {};
    const role = user?.role || 'learner';
    const nav = getNavConfig(role);
    const exitPreviewHref = role === 'admin' ? '/admin' : '/validator';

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
                    <Link href={role === 'learner' ? '/learner' : `/${role}`} className="flex items-center gap-2.5 min-h-11">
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
                        {nav.sectionLabel}
                    </p>
                    {nav.sidebarItems.map((item) => {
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
                        <div className="flex items-center justify-between gap-2 mt-1">
                            <span className="text-xs uppercase font-semibold text-ink-soft">{ROLE_LABELS[role] ?? role}</span>
                            {role === 'learner' && (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                    <Sparkles className="w-3 h-3" aria-hidden="true" />
                                    {user?.total_xp ?? 0} XP
                                </span>
                            )}
                        </div>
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

            {/* Right Area (Mobile Top Bar + Preview Banner + Main Content + Bottom Nav) */}
            <div className="flex-1 flex flex-col min-w-0">
                {/* Mobile Top Bar (< 768px) */}
                <header className="md:hidden sticky top-0 z-20 h-14 px-4 bg-surface border-b border-border-subtle shadow-focal flex items-center justify-between gap-2">
                    <Link href={role === 'learner' ? '/learner' : `/${role}`} className="flex items-center gap-2 min-h-11">
                        <img
                            src="/images/pasanku_app_icon.png"
                            alt="Ikon Pasanku"
                            width={30}
                            height={31}
                            className="w-7 h-7 rounded-[8px] object-contain"
                        />
                        <span className="font-display font-bold text-lg text-ink">PASANKU</span>
                    </Link>

                    <div className="flex items-center gap-2">
                        {role === 'learner' && (
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-[8px] bg-accent text-ink text-xs font-bold">
                                <Sparkles className="w-3.5 h-3.5" aria-hidden="true" />
                                {user?.total_xp ?? 0} XP
                            </span>
                        )}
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
                className={`md:hidden fixed bottom-0 inset-x-0 z-30 h-[68px] bg-surface border-t border-border-subtle shadow-focal grid ${
                    nav.mobileTabs.length === 3 ? 'grid-cols-3' : 'grid-cols-4'
                }`}
            >
                {nav.mobileTabs.map((item) => {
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

#### 3. `resources/js/Layouts/FocusLayout.jsx`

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

### Bedah Kode Penting

1. **Adaptasi Guest Header di `GuestLayout.jsx`:** Apabila pengguna sudah masuk (`auth?.user`), tombol `Masuk` dan `Daftar` otomatis berganti menjadi `Buka Dasbor` menuju `/${auth.user.role}` sehingga pengguna yang masih login tidak kebingungan saat membuka halaman depan.
2. **Navigasi Responsif Per Peran di `AppLayout.jsx`:** Fungsi `getNavConfig(role)` menyediakan 3 tab bawah untuk `learner` (`Belajar`, `Kamus`, `Profil`) dan 4 tab bawah untuk `admin` maupun `validator`, sementara di layar tablet/desktop (`md:` ke atas) beralih menjadi sidebar kiri tetap (`w-56 lg:w-[248px]`). Khusus `learner`, lencana total XP selalu muncul di sidebar dan bilah atas mobile.
3. **Tata Letak `rightRail` Kondisional di `AppLayout.jsx`:** Saat prop `rightRail` dikirim (dipakai di `LearningPath` dan `Profile`), area utama berubah menjadi tata letak dua kolom pada breakpoint `xl` (`max-w-[896px]` untuk konten utama dan `xl:w-[360px]` untuk rail kanan). Saat `rightRail` kosong, konten utama memakai lebar penuh `max-w-[1120px]`.
4. **Banner Mode Pratinjau dan Flash Message:** Baik `AppLayout` maupun `FocusLayout` mendukung prop `isPreview` untuk menampilkan pita amber bertuliskan `Mode Pratinjau: progres tidak disimpan`. `AppLayout` juga otomatis merender `flash.success` dan `flash.error` dari shared props Inertia dengan peran aksesibilitas `status` dan `alert`.
5. **Kanvas Fokus 960px di `FocusLayout.jsx`:** Menghilangkan sidebar dan navigasi bawah agar Pelajar dapat berkonsentrasi penuh pada materi atau soal, cukup dengan tombol tutup `44x44px` (`w-11 h-11`) di kiri dan `<ProgressBar />` di bagian atas.

### Checkpoint Verifikasi

Jalankan build produksi Vite untuk memverifikasi bahwa konfigurasi Vite, Tailwind CSS v4 (`resources/css/app.css`), `resources/js/app.jsx`, seluruh komponen UI, dan ketiga file Layout berhasil dikompilasi tanpa satu pun galat sintaks atau impor yang hilang:

```powershell
npm run build
```

Pastikan perintah selesai dengan exit code `0` dan menghasilkan berkas manifest serta aset terkompilasi di direktori `public/build/`.

---

[Sebelumnya: Peta Tutorial](./00-peta-tutorial-dan-persiapan.md) | [Daftar Isi](./00-peta-tutorial-dan-persiapan.md) | [Selanjutnya: Modul 02](./02-database-enum-model-dan-seeder.md)

