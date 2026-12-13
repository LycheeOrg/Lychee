<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Colour label of a photo within one album (`photo_album.colour_label`).
 *
 * `NULL` in the column means no label (Feature 129, FR-129-03). Purple was
 * added by Feature 131 (FR-131-17, ADR-131-01).
 */
enum ColourLabel: string
{
	case RED = 'red';
	case YELLOW = 'yellow';
	case GREEN = 'green';
	case BLUE = 'blue';
	case PURPLE = 'purple';

	/**
	 * Names of Lightroom's default label set, in English and in the
	 * languages of its interface (Feature 131, Appendix A), lower case.
	 *
	 * Lightroom writes the *name* of the label in `xmp:Label`. Unknown words
	 * cost nothing, so the table is generous.
	 */
	private const XMP_NAMES = [
		'red' => ['red', 'rot', 'rouge', 'rojo', 'rosso', 'rood', 'vermelho', 'röd', 'rød', 'punainen', 'czerwony', 'červená', 'красный', 'kırmızı',
			'レッド', '红色', '紅色', '빨강'],
		'yellow' => ['yellow', 'gelb', 'jaune', 'amarillo', 'giallo', 'geel', 'amarelo', 'gul', 'keltainen', 'żółty', 'žlutá', 'жёлтый', 'желтый', 'sarı',
			'イエロー', '黄色', '黃色', '노랑'],
		'green' => ['green', 'grün', 'vert', 'verde', 'groen', 'grön', 'grøn', 'grønn', 'vihreä', 'zielony', 'zelená', 'зелёный', 'зеленый', 'yeşil',
			'グリーン', '绿色', '綠色', '초록'],
		'blue' => ['blue', 'blau', 'bleu', 'azul', 'blu', 'blauw', 'blå', 'sininen', 'niebieski', 'modrá', 'синий', 'mavi',
			'ブルー', '蓝色', '藍色', '파랑'],
		'purple' => ['purple', 'lila', 'violett', 'violet', 'pourpre', 'morado', 'púrpura', 'viola', 'paars', 'roxo', 'purpur', 'lilla', 'violetti', 'fioletowy', 'fialová', 'фиолетовый', 'пурпурный', 'mor',
			'パープル', '紫色', '보라'],
	];

	/**
	 * Maps an `xmp:Label` onto a colour label (Feature 131, FR-131-04).
	 *
	 * The label is trimmed and compared case-insensitively with the names
	 * of Lightroom's default label set; anything else gives `null`.
	 */
	public static function fromXmpLabel(string $label): ?self
	{
		$name = mb_strtolower(trim($label));
		foreach (self::XMP_NAMES as $value => $names) {
			if (in_array($name, $names, true)) {
				return self::from($value);
			}
		}

		return null;
	}
}
