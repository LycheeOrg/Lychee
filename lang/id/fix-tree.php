<?php

return [
	/*
	|--------------------------------------------------------------------------
	| Fix-tree Page
	|--------------------------------------------------------------------------
	*/
	'title' => 'Pemeliharaan',
	'intro' => 'Halaman ini memungkinkan Anda untuk mengurutkan ulang dan memperbaiki album secara manual.<br />Sebelum melakukan modifikasi apa pun, kami sangat menyarankan Anda membaca tentang struktur pohon Nested Set.',
	'warning' => 'Anda dapat benar-benar merusak instalasi Lychee Anda di sini, ubah nilai dengan risiko Anda sendiri.',
	'help' => [
		'header' => 'Bantuan',
		'hover' => 'Arahkan kursor ke id atau judul untuk menyorot album terkait.',
		'left' => '<span class="text-muted-color-emphasis font-bold">Kiri</span>',
		'right' => '<span class="text-muted-color-emphasis font-bold">Kanan</span>',
		'convenience' => 'Untuk kenyamanan Anda, tombol <i class="pi pi-angle-up" ></i> dan <i class="pi pi-angle-down" ></i> memungkinkan Anda mengubah nilai %s dan %s masing-masing sebesar +1 dan -1 dengan propagasi.',
		'left-right-warn' => 'Tombol <i class="text-warning-600 pi pi-chevron-circle-left" ></i> dan <i class="text-warning-600 pi pi-chevron-circle-right" ></i> menunjukkan bahwa nilai %s (dan masing-masing %s) diduplikasi di suatu tempat.',
		'parent-marked' => '<span class="font-bold text-danger-600">ID Induk</span> yang ditandai menunjukkan bahwa %s dan %s tidak memenuhi struktur pohon Nested Set. Edit <span class="font-bold text-danger-600">ID Induk</span> atau nilai %s/%s.',
		'slowness' => 'Halaman ini akan lambat jika jumlah album sangat banyak.',
	],
	'buttons' => [
		'reset' => 'Atur Ulang',
		'check' => 'Periksa',
		'apply' => 'Terapkan',
	],
	'no-changes' => 'Tidak ada perubahan untuk diterapkan.',
	'table' => [
		'title' => 'Judul',
		'left' => 'Kiri',
		'right' => 'Kanan',
		'id' => 'Id',
		'parent' => 'ID Induk',
	],
	'errors' => [
		'invalid' => 'Pohon tidak valid!',
		'invalid_details' => 'Kami tidak menerapkannya karena ini dijamin menjadi status yang rusak.',
		'invalid_left' => 'Album %s memiliki nilai kiri yang tidak valid.',
		'invalid_right' => 'Album %s memiliki nilai kanan yang tidak valid.',
		'invalid_left_right' => 'Album %s memiliki nilai kiri/kanan yang tidak valid. Kiri harus secara ketat lebih kecil dari kanan: %s < %s.',
		'duplicate_left' => 'Album %s memiliki duplikat nilai kiri %s.',
		'duplicate_right' => 'Album %s memiliki duplikat nilai kanan %s.',
		'parent' => 'Album %s memiliki id induk yang tidak terduga %s.',
		'unknown' => 'Album %s mengalami kesalahan yang tidak diketahui.',
	],
];
