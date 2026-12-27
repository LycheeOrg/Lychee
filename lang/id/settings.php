<?php

return [
	/*
	|--------------------------------------------------------------------------
	| Settings page
	|--------------------------------------------------------------------------
	*/
	'title' => 'Pengaturan',
	'small_screen' => 'Untuk pengalaman yang lebih baik di halaman ini,<br />kami menyarankan Anda menggunakan layar yang lebih besar.',
	'tabs' => [
		'basic' => 'Dasar',
		'all_settings' => 'Semua pengaturan',
	],
	'toasts' => [
		'change_saved' => 'Perubahan disimpan!',
		'details' => 'Pengaturan telah dimodifikasi sesuai permintaan',
		'error' => 'Kesalahan!',
		'error_load_css' => 'Tidak dapat memuat dist/user.css',
		'error_load_js' => 'Tidak dapat memuat dist/custom.js',
		'error_save_css' => 'Tidak dapat menyimpan CSS',
		'error_save_js' => 'Tidak dapat menyimpan JS',
		'thank_you' => 'Terima kasih atas dukungan Anda.',
		'reload' => 'Muat ulang halaman Anda untuk fungsionalitas penuh.',
	],
	'system' => [
		'header' => 'Sistem',
		'use_dark_mode' => 'Gunakan mode gelap untuk Lychee',
		'language' => 'Bahasa yang digunakan oleh Lychee',
		'nsfw_album_visibility' => 'Buat album Sensitif terlihat secara default.',
		'nsfw_album_explanation' => 'Jika album bersifat publik, album tersebut tetap dapat diakses, hanya disembunyikan dari tampilan dan <b>dapat ditampilkan dengan menekan <kbd>H</kbd></b>.',
		'cache_enabled' => 'Aktifkan tembolok (caching) respons.',
		'cache_enabled_details' => 'Ini akan secara signifikan mempercepat waktu respons Lychee.<br> <i class="pi pi-exclamation-triangle text-warning-600 mr-2"></i>Jika Anda menggunakan album yang dilindungi kata sandi, Anda sebaiknya tidak mengaktifkan ini.',
	],
	'lychee_se' => [
		'header' => 'Lychee <span class="text-primary-emphasis">SE</span>',
		'call4action' => 'Dapatkan fitur eksklusif dan dukung pengembangan Lychee. Buka kunci <a href="https://lycheeorg.dev/get-supporter-edition/" class="text-primary-500 underline">edisi SE</a>.',
		'preview' => 'Aktifkan pratinjau fitur Lychee SE',
		'hide_call4action' => 'Sembunyikan formulir pendaftaran Lychee SE ini. Saya puas dengan Lychee apa adanya. :)',
		'hide_warning' => 'Jika diaktifkan, satu-satunya cara untuk mendaftarkan kunci lisensi Anda adalah melalui tab Lainnya di atas. Perubahan diterapkan pada pemuatan ulang halaman.',
	],
	'dropbox' => [
		'header' => 'Dropbox',
		'instruction' => 'Untuk mengimpor foto dari Dropbox Anda, Anda memerlukan kunci aplikasi drop-ins yang valid dari situs web mereka.',
		'api_key' => 'Kunci API Dropbox',
		'set_key' => 'Atur Kunci Dropbox',
	],
	'gallery' => [
		'header' => 'Galeri',
		'photo_order_column' => 'Kolom default yang digunakan untuk mengurutkan foto',
		'photo_order_direction' => 'Urutan default yang digunakan untuk mengurutkan foto',
		'album_order_column' => 'Kolom default yang digunakan untuk mengurutkan album',
		'album_order_direction' => 'Urutan default yang digunakan untuk mengurutkan album',
		'aspect_ratio' => 'Rasio aspek default untuk thumbnail album',
		'photo_layout' => 'Tata letak untuk gambar',
		'album_decoration' => 'Tampilkan dekorasi pada sampul album (sub-album dan/atau jumlah foto)',
		'album_decoration_direction' => 'Sejajarkan dekorasi album secara horizontal atau vertikal',
		'photo_overlay' => 'Informasi overlay gambar default',
		'album_date_scrubber_enabled' => 'Tampilkan pemindai tanggal pada tampilan album',
		'rounded_corners_enabled' => 'Bulatkan sudut thumbnail foto dan album',
		'album_border_enabled' => 'Tampilkan batas di sekitar thumbnail foto dan album',
		'photo_ken_burns_on_hover_enabled' => 'Aktifkan efek Ken Burns saat kursor di atas foto',
		'photo_ken_burns_on_hover_scale' => 'Jumlah zum Ken Burns saat kursor di atas foto (%)',
		'photo_ken_burns_on_hover_duration' => 'Durasi zum Ken Burns saat kursor di atas foto (detik)',
		'license_default' => 'Lisensi default yang digunakan untuk album',
		'license_help' => 'Butuh bantuan memilih?',
	],
	'geolocation' => [
		'header' => 'Geolokasi',
		'map_display' => 'Tampilkan peta berdasarkan koordinat GPS',
		'map_display_public' => 'Izinkan pengguna anonim mengakses peta',
		'map_provider' => 'Menentukan penyedia peta',
		'map_include_subalbums' => 'Sertakan gambar dari sub-album di peta',
		'location_decoding' => 'Gunakan dekode lokasi GPS',
		'location_show' => 'Tampilkan lokasi yang diekstrak dari koordinat GPS',
		'location_show_public' => 'Pengguna anonim dapat mengakses lokasi yang diekstrak dari koordinat GPS',
		'gps_coordinate_display' => 'Tampilkan koordinat GPS',
		'gps_coordinate_display_public' => 'Izinkan pengguna anonim mengakses koordinat GPS',
	],
	'cssjs' => [
		'header' => 'CSS & JS Kustom',
		'change_css' => 'Ubah CSS',
		'change_js' => 'Ubah JS',
	],
	'all' => [
		'old_setting_style' => 'Gaya pengaturan lama',
		'expert_settings' => 'Mode Pakar',
		'change_detected' => 'Beberapa pengaturan berubah.',
		'save' => 'Simpan',
		'back_to_settings' => 'Kembali ke pengaturan terkelompok',
		'reset_tooltip' => 'Klik saya untuk menyetel ulang!',
		'version_warning' => 'Kami sangat menyarankan agar Anda tidak memodifikasi nilai ini.',
	],
	'tool_option' => [
		'disabled' => 'dinonaktifkan',
		'enabled' => 'diaktifkan',
		'discover' => 'temukan',
	],
	'groups' => [
		'general' => 'Umum',
		'system' => 'Sistem',
		'modules' => 'Modul',
		'advanced' => 'Lanjutan',
	],
	'config' => [
		'use_admin_dashboard' => [
			'label' => 'Gunakan dasbor admin',
			'help' => 'Ganti submenu admin bertingkat dengan satu tautan ke halaman dasbor admin baru.',
		],
	],
	'password_field' => [
		'set' => 'Atur',
		'not_set' => 'Belum diatur',
		'placeholder' => 'Kata sandi baru',
		'clear' => 'Bersihkan',
	],
	'search' => [
		'placeholder' => 'Search settings…',
		'no_results' => 'No setting matches your search.',
	],
];
