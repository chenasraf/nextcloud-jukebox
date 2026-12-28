<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox;

/**
 * Shapes shared by API responses. The OpenAPI extractor reads them from here.
 *
 * @psalm-type JukeboxBookSummary = array{
 *   id: int,
 *   title: string,
 *   author: ?string,
 *   narrator: ?string,
 *   series: ?string,
 *   seriesIndex: ?string,
 *   duration: int,
 *   hasCover: bool,
 *   progressMs: ?int,
 * }
 */
class ResponseDefinitions {
}
