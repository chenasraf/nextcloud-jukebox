<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Tests\Unit\Service;

use OCA\Jukebox\Service\StreamLinkSigner;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

final class StreamLinkSignerTest extends TestCase {
	private int $now = 1_800_000_000;
	private string $secret = '';
	private int $secretsMade = 0;

	public function testALinkNamesItsUserAndItem(): void {
		$signer = $this->signer();
		$signed = $signer->sign('alice', 'podcast', '42');

		$this->assertSame(['userId' => 'alice', 'kind' => 'podcast', 'item' => '42'], $signer->verify($signed['token']));
		$this->assertSame($this->now + StreamLinkSigner::LIFETIME, $signed['expires']);
	}

	public function testAnEditedLinkIsRefused(): void {
		$signer = $this->signer();
		[$payload, $signature] = explode('.', $signer->sign('alice', 'podcast', '42')['token']);
		// The same signature on someone else's item
		$forged = rtrim(strtr(base64_encode((string)json_encode(['u' => 'bob', 'k' => 'podcast', 'i' => '42', 'e' => $this->now + 60])), '+/', '-_'), '=');

		$this->assertNull($signer->verify($forged . '.' . $signature));
		$this->assertNull($signer->verify($payload . '.' . strrev($signature)));
		$this->assertNull($signer->verify($payload));
		$this->assertNull($signer->verify(''));
	}

	public function testALinkStopsWorkingWhenItExpires(): void {
		$signer = $this->signer();
		$token = $signer->sign('alice', 'track', '7')['token'];

		$this->now += StreamLinkSigner::LIFETIME;
		$this->assertNotNull($signer->verify($token));
		$this->now += 1;
		$this->assertNull($signer->verify($token));
	}

	public function testOnlyKnownKindsAreAccepted(): void {
		$signer = $this->signer();

		$this->assertNull($signer->verify($signer->sign('alice', 'nonsense', '7')['token']));
	}

	public function testTheSecretIsMadeOnceAndKept(): void {
		$signer = $this->signer();
		$first = $signer->sign('alice', 'track', '7')['token'];
		$second = $signer->sign('alice', 'track', '7')['token'];

		$this->assertSame(1, $this->secretsMade);
		$this->assertSame($first, $second);
		$this->assertNotNull($this->signer()->verify($first));
	}

	public function testANewSecretCancelsEveryLink(): void {
		$token = $this->signer()->sign('alice', 'track', '7')['token'];
		$this->secret = '';

		$this->assertNull($this->signer()->verify($token));
	}

	private function signer(): StreamLinkSigner {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn () => $this->secret);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->secret = $value;
			return true;
		});
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(function (): string {
			$this->secretsMade++;
			return 'secret-' . $this->secretsMade . str_repeat('x', 56);
		});
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);
		return new StreamLinkSigner($config, $random, $time);
	}
}
