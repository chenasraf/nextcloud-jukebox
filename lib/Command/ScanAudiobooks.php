<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Command;

use OCA\Jukebox\Service\AudiobookScannerService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ScanAudiobooks extends Command {
	public function __construct(
		private AudiobookScannerService $service,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('jukebox:scan-audiobooks')
			->setDescription('Scan audiobooks for one user, or for all users')
			->addArgument('uid', InputArgument::OPTIONAL, 'User ID to scan. Without it, every user who has signed in is scanned.');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		/** @var string|null $uid */
		$uid = $input->getArgument('uid');

		if (is_string($uid) && $uid !== '') {
			$output->writeln("<info>Scanning audiobooks for user '$uid'...</info>");
			$this->service->scanUserByUID($uid);
		} else {
			$output->writeln('<info>Scanning audiobooks for all users...</info>');
			$this->service->scanAllUsers();
		}

		$output->writeln('<info>Scan completed.</info>');
		return Command::SUCCESS;
	}
}
