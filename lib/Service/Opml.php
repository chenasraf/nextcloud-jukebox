<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Service;

/**
 * OPML, the subscription list podcast apps import and export.
 */
final class Opml {
	/**
	 * The feeds an OPML document lists, at any depth of folders
	 *
	 * @return list<array{url: string, title: ?string}> In document order, each feed once
	 * @throws \InvalidArgumentException When it isn't OPML
	 */
	public static function parse(string $xml): array {
		$previous = libxml_use_internal_errors(true);
		try {
			// No network access and no entity expansion: the file comes from a user
			$doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		if ($doc === false || strtolower($doc->getName()) !== 'opml') {
			throw new \InvalidArgumentException('Not an OPML file');
		}

		$feeds = [];
		$outlines = $doc->xpath('//outline') ?: [];
		foreach ($outlines as $outline) {
			$attributes = [];
			foreach ($outline->attributes() ?? [] as $name => $value) {
				$attributes[strtolower($name)] = trim((string)$value);
			}
			$url = $attributes['xmlurl'] ?? '';
			if ($url === '' || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || isset($feeds[$url])) {
				continue;
			}
			$title = $attributes['title'] ?? $attributes['text'] ?? '';
			$feeds[$url] = ['url' => $url, 'title' => $title !== '' ? $title : null];
		}
		return array_values($feeds);
	}

	/**
	 * @param list<array{url: string, title: ?string}> $feeds
	 */
	public static function build(array $feeds, string $title): string {
		$doc = new \DOMDocument('1.0', 'UTF-8');
		$doc->formatOutput = true;
		$opml = $doc->appendChild($doc->createElement('opml'));
		$opml->setAttribute('version', '2.0');
		$head = $opml->appendChild($doc->createElement('head'));
		$head->appendChild($doc->createElement('title'))->appendChild($doc->createTextNode($title));
		$head->appendChild($doc->createElement('dateCreated'))->appendChild($doc->createTextNode(gmdate(DATE_RFC2822)));
		$body = $opml->appendChild($doc->createElement('body'));
		foreach ($feeds as $feed) {
			$outline = $doc->createElement('outline');
			$name = $feed['title'] ?? $feed['url'];
			$outline->setAttribute('type', 'rss');
			$outline->setAttribute('text', $name);
			$outline->setAttribute('title', $name);
			$outline->setAttribute('xmlUrl', $feed['url']);
			$body->appendChild($outline);
		}
		return (string)$doc->saveXML();
	}
}
