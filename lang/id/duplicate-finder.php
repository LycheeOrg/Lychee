<?php

return [
	/*
	|--------------------------------------------------------------------------
	| Duplicate Finder Page
	|--------------------------------------------------------------------------
	*/
	'title' => 'Pemeliharaan',
	'intro' => 'Pada halaman ini Anda akan menemukan gambar duplikat yang ditemukan di database Anda.',
	'found' => ' duplikat ditemukan!',
	'invalid-search' => 'Setidaknya kondisi checksum atau judul harus dicentang.',
	'checksum-must-match' => 'Checksum harus sama.',
	'title-must-match' => 'Judul harus sama.',
	'must-be-in-same-album' => 'Harus berada di album yang sama.',
	'columns' => [
		'album' => 'Album',
		'photo' => 'Foto',
		'checksum' => 'Checksum',
	],
	'warning' => [
		'no-original-left' => 'Tidak ada yang asli tersisa.',
		'keep-one' => 'Anda memilih semua duplikat dalam grup ini. Silakan pilih setidaknya satu duplikat untuk disimpan.',
	],
	'delete-selected' => 'Hapus yang dipilih',
];
