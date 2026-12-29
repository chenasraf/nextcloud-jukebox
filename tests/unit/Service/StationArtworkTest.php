<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\StationArtwork;
use PHPUnit\Framework\TestCase;

final class StationArtworkTest extends TestCase {
	public function testPrefersAppIconsThenSizedIconsThenThePreviewImage(): void {
		$html = <<<'HTML'
			<html><head>
			<link rel="icon" href="/favicon-16.png" sizes="16x16">
			<link rel="shortcut icon" href="favicon.ico">
			<link rel="icon" href="/logo.svg" type="image/svg+xml">
			<meta property="og:image" content="https://cdn.example.org/share.jpg">
			<link rel="icon" href="/icon-192.png" sizes="32x32 192x192">
			<link rel="apple-touch-icon" href="//static.example.org/touch.png">
			</head></html>
			HTML;

		$this->assertSame([
			'https://static.example.org/touch.png',
			'https://radio.example.org/icon-192.png',
			'https://radio.example.org/favicon-16.png',
			'https://cdn.example.org/share.jpg',
			'https://radio.example.org/live/favicon.ico',
			'https://radio.example.org/favicon.ico',
		], StationArtwork::candidates($html, 'https://radio.example.org/live/index.html'));
	}

	public function testAPageWithoutIconsStillTriesTheSiteFavicon(): void {
		$this->assertSame(['http://radio.example.org:8000/favicon.ico'], StationArtwork::candidates('', 'http://radio.example.org:8000/stream'));
		$this->assertSame(['https://radio.example.org/favicon.ico'], StationArtwork::candidates('<p>not much here', 'https://radio.example.org/'));
	}

	public function testLeavesOutAddressesItCantLoad(): void {
		$html = '<link rel="icon" href="data:image/png;base64,AAAA"><link rel="icon" href="javascript:alert(1)">'
			. '<meta property="og:image" content="/art/cover.svgz">';

		$this->assertSame(['https://radio.example.org/favicon.ico'], StationArtwork::candidates($html, 'https://radio.example.org/'));
	}

	public function testOnlyImagesBecomeDataUrls(): void {
		$this->assertSame('data:image/png;base64,' . base64_encode("\x89PNG\r\n"), StationArtwork::dataUrl("\x89PNG\r\n"));
		$this->assertStringStartsWith('data:image/jpeg;base64,', (string)StationArtwork::dataUrl("\xFF\xD8\xFF\xE0JFIF"));
		$this->assertStringStartsWith('data:image/x-icon;base64,', (string)StationArtwork::dataUrl("\x00\x00\x01\x00\x01\x00"));
		$this->assertStringStartsWith('data:image/webp;base64,', (string)StationArtwork::dataUrl('RIFF0000WEBPVP8 '));
		$this->assertNull(StationArtwork::dataUrl('<!DOCTYPE html><html>'));
		$this->assertNull(StationArtwork::dataUrl('<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'));
		$this->assertNull(StationArtwork::dataUrl(''));
	}
}
