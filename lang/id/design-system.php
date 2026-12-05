<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
	'title' => 'Sistem Desain',
	'description' => 'Referensi langsung untuk token dan komponen yang digunakan oleh antarmuka frontend v8. Setiap sampel warna dan kontrol pada halaman ini membaca properti kustom CSS asli dan komponen Nuxt UI yang sedang digunakan, sehingga tidak akan pernah usang seperti maket statis.',

	'sections' => [
		'foundations' => 'Dasar',
		'colors' => 'Palet warna',
		'typography' => 'Tipografi',
		'buttons' => 'Tombol',
		'badges' => 'Lencana & chip',
		'forms' => 'Kontrol formulir',
		'feedback' => 'Umpan balik & status',
		'radius' => 'Radius & elevasi',
	],

	'loading' => [
		'full_page' => 'Pemuat halaman penuh',
		'full_page_description' => 'Tampilan lambat dan bertahap — digunakan di balik layar hitam penuh saat tampilan dimuat.',
		'mini_spinner' => 'Pemutar mini',
		'mini_spinner_description' => 'Varian cepat, langsung terlihat — digunakan secara inline untuk tombol, daftar, dan status pemuatan kecil.',
	],

	'foundations' => [
		'system' => 'Kit komponen',
		'system_value' => '@nuxt/ui pada Tailwind CSS v4',
		'body_font' => 'Font isi',
		'body_font_value' => 'Libre Franklin, di-host sendiri (Vazirmatn untuk Arab/Persia)',
		'mono_font' => 'Font monospasi',
		'mono_font_value' => 'Tumpukan monospasi sistem (ui-monospace)',
		'icons' => 'Kumpulan ikon',
		'icons_value' => 'Lucide, melalui Iconify (UIcon)',
		'theme' => 'Tema',
		'theme_value' => 'Tema gelap/terang tunggal, dialihkan di Pengaturan — tanpa penggantian per bagian',
	],

	'colors' => [
		'primary' => 'Utama — warna merek, tindakan utama, tautan, status aktif',
		'secondary' => 'Sekunder — tindakan dan pilihan alternatif',
		'neutral' => 'Netral — teks, batas, permukaan (Slate dalam mode terang, Zinc dalam mode gelap)',
		'success' => 'Berhasil — konfirmasi, status positif',
		'warning' => 'Peringatan — kehati-hatian, masalah non-blokir',
		'error' => 'Kesalahan — tindakan destruktif, kegagalan',
		'info' => 'Info — pesan informatif',
		'resolved_from' => 'Diselesaikan secara langsung dari :token',
	],

	'typography' => [
		'display' => 'Tampilan',
		'heading' => 'Judul',
		'body' => 'Teks isi',
		'body_sample' => 'The quick brown fox jumps over the lazy dog — judul album, label formulir, dan teks sehari-hari dirender dalam tumpukan ini.',
		'mono' => 'Monospasi',
		'mono_sample' => 'file_name.jpg · f/3.5 · ISO 125',
		'emphasis' => 'Skala penekanan teks',
		'emphasis_sample' => 'Foto yang diambil pada hari ini di tahun-tahun sebelumnya',
	],

	'buttons' => [
		'intro' => 'Setiap warna yang didukung oleh sistem tombol, dalam varian yang benar-benar digunakan di seluruh aplikasi.',
	],

	'forms' => [
		'input_label' => 'Judul album',
		'input_placeholder' => 'Musim panas di Kyoto',
		'select_label' => 'Urutkan menurut',
		'checkbox_label' => 'Tampilkan album sensitif',
		'switch_label' => 'Album publik',
		'switch_description' => 'Siapa pun yang memiliki tautan dapat melihat album ini',
		'textarea_label' => 'Deskripsi',
		'textarea_placeholder' => 'Tambahkan deskripsi untuk album ini…',
		'radio_legend' => 'Logika kecocokan tag',
	],

	'feedback' => [
		'alert_info' => 'Foto baru ditambahkan ke album ini.',
		'alert_success' => 'Pengaturan disimpan.',
		'alert_warning' => 'Album ini dapat dilihat oleh siapa saja yang memiliki tautan.',
		'alert_error' => 'Tidak dapat mencapai server — perubahan tidak disimpan.',
		'empty_title' => 'Belum ada yang dibagikan',
		'empty_description' => 'Album yang dibagikan dan izinnya akan muncul di sini setelah Anda membagikan album pertama Anda.',
	],
];
