<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;

/**
 * Signs and checks stream links that work without a Nextcloud session, for
 * players that fetch media themselves, such as a Chromecast. A link names one
 * item of one user and stops working when it expires.
 *
 * @psalm-api Reached through the stream-link routes, which Psalm can't see
 */
class StreamLinkSigner {
	/** How long a link plays, in seconds: long enough to start and seek around a long episode */
	public const LIFETIME = 6 * 60 * 60;
	public const KINDS = ['track', 'podcast', 'audiobook', 'video', 'radio'];

	private const SECRET_KEY = 'stream_link_secret';

	public function __construct(
		private IAppConfig $appConfig,
		private ISecureRandom $random,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @return array{token: string, expires: int}
	 */
	public function sign(string $userId, string $kind, string $item): array {
		$expires = $this->time->getTime() + self::LIFETIME;
		$payload = self::encode((string)json_encode(['u' => $userId, 'k' => $kind, 'i' => $item, 'e' => $expires]));
		return ['token' => $payload . '.' . $this->signature($payload), 'expires' => $expires];
	}

	/**
	 * @return array{userId: string, kind: string, item: string}|null Null for a
	 *                                                                link that's malformed, tampered with or expired
	 */
	public function verify(string $token): ?array {
		$parts = explode('.', $token);
		if (count($parts) !== 2 || !hash_equals($this->signature($parts[0]), $parts[1])) {
			return null;
		}
		$data = json_decode(self::decode($parts[0]), true);
		if (!is_array($data)
			|| !is_string($data['u'] ?? null) || !is_string($data['k'] ?? null)
			|| !is_string($data['i'] ?? null) || !is_int($data['e'] ?? null)
			|| !in_array($data['k'], self::KINDS, true)
			|| $data['e'] < $this->time->getTime()) {
			return null;
		}
		return ['userId' => $data['u'], 'kind' => $data['k'], 'item' => $data['i']];
	}

	private function signature(string $payload): string {
		return self::encode(hash_hmac('sha256', $payload, $this->secret(), true));
	}

	/**
	 * Made once per server; replacing it in the app config cancels every link out there
	 */
	private function secret(): string {
		$secret = $this->appConfig->getValueString(Application::APP_ID, self::SECRET_KEY, '', lazy: true);
		if ($secret === '') {
			$secret = $this->random->generate(64, ISecureRandom::CHAR_ALPHANUMERIC);
			$this->appConfig->setValueString(Application::APP_ID, self::SECRET_KEY, $secret, lazy: true, sensitive: true);
		}
		return $secret;
	}

	private static function encode(string $bytes): string {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}

	private static function decode(string $text): string {
		return (string)base64_decode(strtr($text, '-_', '+/'), true);
	}
}
