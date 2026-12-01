<?php

return [
	/*
	|--------------------------------------------------------------------------
	| Import from Server
	|--------------------------------------------------------------------------
	*/
	'title' => 'Sinkronkan file server Anda',
	'description' => 'Sinkronkan file server Anda dengan Lychee. Ini akan mengimpor foto dari direktori dan semua direktori anak. Proses ini sangat lambat dan kami menyarankan untuk menggunakan worker dan antrean untuk menghindari waktu habis.',
	'sync' => 'Sinkronkan',
	'loading' => 'Memuat...',
	'selected_directory' => 'Direktori yang saat ini dipilih:',
	'resync_metadata' => 'Sinkronkan ulang metadata dari file yang ada.',
	'delete_imported' => 'Hapus file asli.',
	'import_via_symlink' => 'Impor foto melalui symlink alih-alih menyalin file.',
	'skip_duplicates' => 'Lewati foto dan album jika sudah ada di galeri.',
	'delete_missing_photos' => 'Hapus foto di album yang tidak ada di direktori yang disinkronkan.',
	'delete_missing_albums' => 'Hapus album di album induk yang tidak ada di direktori yang disinkronkan.',
	'importing_please_be_patient' => 'Mengimpor, harap bersabar...',
	'import_started' => 'Impor berhasil dimulai',
	'root_folder_content_hint' => 'Konten dari folder yang dipilih langsung masuk ke album target. Penghapusan foto dan album yang hilang kemudian berlaku untuk album target.',
];
