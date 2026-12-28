<?php

declare(strict_types=1);

namespace OCA\Jukebox\Tests\Unit\Http;

use OCA\Jukebox\Http\DataUrlImage;
use PHPUnit\Framework\TestCase;

class DataUrlImageTest extends TestCase {
	public function testDecodesARasterImage(): void {
		$image = DataUrlImage::parse('data:image/jpeg;base64,' . base64_encode("\xff\xd8\xff\xe0JFIF"));

		$this->assertNotNull($image);
		$this->assertSame('image/jpeg', $image->mime);
		$this->assertSame("\xff\xd8\xff\xe0JFIF", $image->bytes);
	}

	public function testRefusesTypesThatCanRunScript(): void {
		$this->assertNull(DataUrlImage::parse('data:image/svg+xml;base64,' . base64_encode('<svg onload="alert(1)"/>')));
		$this->assertNull(DataUrlImage::parse('data:text/html;base64,' . base64_encode('<script>alert(1)</script>')));
	}

	public function testRefusesAnythingElse(): void {
		$this->assertNull(DataUrlImage::parse(''));
		$this->assertNull(DataUrlImage::parse('https://example.com/cover.jpg'));
		$this->assertNull(DataUrlImage::parse('data:image/png;base64,%%%not base64%%%'));
		$this->assertNull(DataUrlImage::parse('data:image/png;base64,'));
	}
}
