---
name: project-context
description: Membaca dan memelihara memori konteks proyek di .agents/context/PROJECT.md. Gunakan di AWAL setiap sesi baru, sebelum scan repo, dan SETIAP KALI selesai mengubah struktur, dependensi, arsitektur, keputusan penting, atau status pekerjaan.
---

# Project Context

Skill ini membuat konteks proyek bertahan antar sesi. Sumber kebenarannya adalah satu file:
`.agents/context/PROJECT.md`. Tujuannya: user tidak perlu menjelaskan ulang dan agen
tidak perlu scan ulang seluruh repo setiap sesi baru.

## 1. Awal sesi (wajib)

1. Cek apakah `.agents/context/PROJECT.md` ada.
2. **Jika ada**: baca seluruhnya. Anggap isinya benar. JANGAN scan ulang seluruh repo.
   Verifikasi hanya bagian yang relevan dengan tugas saat ini (cukup buka file terkait).
   Bandingkan `Last updated` / commit terakhir dengan `git log -1` untuk melihat apakah
   ada perubahan di luar sesi agen.
3. **Jika tidak ada**: lakukan bootstrap (bagian 2).

## 2. Bootstrap (hanya jika PROJECT.md belum ada)

Scan bertahap, hemat konteks:
1. Baca `README`, file manifest (`package.json`, `composer.json`, `requirements.txt`,
   `pyproject.toml`, dsb.), dan file env contoh (`.env.example`).
2. Lihat struktur folder level 1-2 saja, abaikan `node_modules`, `vendor`, `dist`, `.git`.
3. Buka hanya entry point, routing, dan konfigurasi utama.
4. Salin template dari `.agents/context/PROJECT.md` lalu isi. Tandai hal yang belum
   pasti dengan `(belum diverifikasi)`, jangan menebak.
5. Tanyakan ke user hanya hal yang tidak bisa disimpulkan dari kode (tujuan bisnis,
   keputusan desain, rencana ke depan).

## 3. Selama & akhir pekerjaan (update)

Perbarui PROJECT.md bila terjadi salah satu hal ini:
- Menambah/menghapus fitur, modul, route, tabel, atau dependensi penting
- Mengubah arsitektur, struktur folder, atau cara menjalankan proyek
- User mengambil keputusan penting (catat ALASANNYA di bagian Keputusan)
- Status tugas berubah (selesai, tertunda, ketemu bug)

Cara update:
- Edit hanya bagian yang berubah, jangan tulis ulang seluruh file.
- Perbarui `Last updated` dan tambah 1 baris di `Changelog`.
- Pindahkan item selesai dari `Sedang dikerjakan` ke `Changelog`.

## 4. Aturan

- Jaga file tetap ringkas (target < 200 baris). Ringkas atau hapus info usang.
- Tulis fakta yang bisa diverifikasi, bukan opini atau tebakan.
- **JANGAN pernah menyimpan** secret: password, API key, token, isi `.env`, kredensial DB.
  Cukup tulis nama variabelnya.
- Jangan menyalin kode panjang; cukup path file + penjelasan 1 baris.
- Jika isi PROJECT.md bertentangan dengan kode sebenarnya, percaya kode lalu perbaiki
  PROJECT.md dan beri tahu user.