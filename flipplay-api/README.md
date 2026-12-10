# FlipPlay REST API — Modul 4 & Modul 5 (Creator Studio)

Backend REST API untuk platform katalog hiburan digital **FlipPlay** (Anime & Manga) menggunakan **Laravel 12**, **JWT Auth (`php-open-source-saver/jwt-auth`)**, **RBAC Middleware (`role:creator`)**, **Creator Studio CRUD**, dan **File Upload Thumbnail**.

## Persiapan & Menjalankan Proyek

```bash
cd flipplay-api
composer install
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
php artisan storage:link
php artisan migrate:fresh --seed
php artisan serve
```

Server berjalan di `http://127.0.0.1:8000`.

## Akun Seeder Siap Uji (`CreatorSeeder`)

| Role | Email | Password |
| :--- | :--- | :--- |
| `creator` | `creator@flipplay.com` | `password123` |
| `user` | `user@flipplay.com` | `password123` |

## Daftar Endpoint REST API

### 1. Public Routes (Tanpa Token)
| Method | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `POST` | `/api/auth/register` | Registrasi user baru (role selalu dipaksa `'user'`) |
| `POST` | `/api/auth/login` | Login & dapatkan JWT token (`200` / `401`) |
| `GET` | `/api/media` | Katalog publik media (`?search=` & pagination 10 item) |
| `GET` | `/api/media/{media}` | Detail satu media beserta relasi `users` |

### 2. Protected Routes (`middleware: auth:api`)
| Method | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `POST` | `/api/auth/logout` | Logout & invalidate/blacklist token aktif |
| `GET` | `/api/auth/me` | Profil user yang sedang login |
| `GET` | `/api/users/{user}/collection` | Daftar koleksi media milik user |
| `POST` | `/api/users/{user}/collection` | Tambah `media_id` ke koleksi (`409` jika duplikat) |
| `DELETE` | `/api/users/{user}/collection/{media}` | Hapus media dari koleksi (`404` jika tidak ada) |

### 3. Creator Studio Routes (`middleware: auth:api, role:creator`)
| Method | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/api/creator/contents` | Daftar konten Creator Studio (`?search=` & pagination) |
| `GET` | `/api/creator/contents/{media}` | Detail konten Creator Studio |
| `POST` | `/api/creator/contents` | Buat konten baru + upload `thumbnail` (`form-data`, `201`) |
| `PATCH` / `PUT` | `/api/creator/contents/{media}` | Update parsial & ganti gambar (`POST` + `_method=PATCH`, hapus file lama) |
| `DELETE` | `/api/creator/contents/{media}` | Hapus konten beserta file `thumbnail` dari disk `public` |

## Pengujian Otomatis & Postman
- **Automated Feature Test (PHPUnit):**
  ```bash
  php artisan test
  ```
- **Koleksi Postman:**
  Impor file [`postman/FlipPlay-API.postman_collection.json`](./postman/FlipPlay-API.postman_collection.json) ke Postman untuk menguji seluruh skenario Auth JWT, RBAC (`401`/`403`), Creator Studio CRUD, File Upload (`201`/`422`/ganti gambar/delete), dan Koleksi User.
