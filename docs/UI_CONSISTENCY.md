# Pola tampilan modul

Halaman yang memakai `AuthenticatedLayout` menampilkan header modul sebagai kartu putih di atas latar abu muda. Header memakai batas lebar 1600 px, padding responsif, sudut membulat, border, dan ukuran judul yang sama dengan Dashboard. Area konten modul utama memakai batas lebar yang sama, sehingga tepi header, ringkasan, filter, dan tabel sejajar pada layar desktop. Pada layar kecil, padding layout tetap 16–24 px dan isi dapat membungkus sesuai komponen masing-masing.

Modul yang mengikuti pola ini mencakup Dashboard, Validasi/Rekap Aktivitas, Absensi Harian/Rekap Absensi, Dinas Luar, Kategori, Pengguna/PJLP, Seksi, Laporan Kendala, dan Log Aktivitas. Halaman notifikasi tetap memakai kolom isi yang lebih sempit agar daftar pesan mudah dibaca, sementara headernya mengikuti kartu bersama. Halaman login/pendaftaran dan area cetak resmi tetap memakai layout khusus.

Perubahan ini hanya mengatur presentasi. Tombol, filter, otorisasi, data, dan alur simpan tidak diubah. Build frontend memeriksa kompilasi, tetapi tampilan responsif dan interaksi di browser belum diverifikasi melalui test otomatis sesuai kebijakan proyek.
