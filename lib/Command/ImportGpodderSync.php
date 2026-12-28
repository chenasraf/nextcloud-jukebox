<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Jukebox\Command;

use OCA\Jukebox\Service\GpodderSyncService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the gPodder sync the background job runs, on demand.
 */
class ImportGpodderSync extends Command {
	public function __construct(
		private GpodderSyncService $gpodderService,
		private IUserManager $userManager,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		parent::configure();
		$this->setName('jukebox:import-gpodder-sync')
			->setDescription('Import podcast subscriptions and listening progress from gPodder Sync')
			->addArgument('user-id', InputArgument::OPTIONAL, 'User to import for')
			->addOption('all', null, InputOption::VALUE_NONE, 'Import for every user with gPodder Sync enabled')
			->addOption('full', null, InputOption::VALUE_NONE, 'Look at every row again, not just changes since the last import');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		/** @var string|null $userId */
		$userId = $input->getArgument('user-id');
		$full = (bool)$input->getOption('full');

		if ($input->getOption('all')) {
			$this->gpodderService->syncAllUsers($full);
			$output->writeln('<info>Imported gPodder Sync data for all users.</info>');
			return 0;
		}
		if ($userId === null) {
			$output->writeln('<error>Give a user ID, or --all.</error>');
			return 1;
		}

		$user = $this->userManager->get($userId);
		if ($user === null) {
			$output->writeln("<error>No user {$userId}.</error>");
			return 1;
		}
		if (!$this->gpodderService->isAvailable($user)) {
			$output->writeln("<error>gPodder Sync isn't enabled for {$userId}.</error>");
			return 1;
		}

		$result = $this->gpodderService->syncUser($userId, $full);
		$output->writeln(sprintf(
			'<info>%s: %d subscriptions and %d listening actions sent to gPodder; %d subscription changes and %d listening actions imported.</info>',
			$userId,
			$result->subscriptionsSent,
			$result->playsSent,
			$result->subscriptionsChanged,
			$result->actionsImported,
		));
		if ($result->actionsDeferred > 0) {
			$output->writeln(sprintf(
				'%d actions wait for their podcasts\' episodes and are imported on a later run.',
				$result->actionsDeferred,
			));
		}
		return 0;
	}
}
