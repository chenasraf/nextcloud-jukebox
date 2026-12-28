<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Jukebox\Command;

use OCA\Jukebox\Db\PodcastSubscriptionMapper;
use OCA\Jukebox\Service\PodcastRefresher;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks podcast feeds for new episodes now, the way the background job does,
 * without waiting for each feed's hourly interval.
 */
class PodcastFetchEpisodes extends Command {
	public function __construct(
		private PodcastSubscriptionMapper $subMapper,
		private PodcastRefresher $refresher,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('jukebox:podcast-fetch-episodes')
			->setDescription('Check podcast feeds for new episodes: every subscription, one user\'s, or one')
			->addArgument('userId', InputArgument::OPTIONAL, 'User ID')
			->addArgument('subscriptionId', InputArgument::OPTIONAL, 'Subscription ID');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		/** @var string|null $userId */
		$userId = $input->getArgument('userId');
		/** @var string|null $subscriptionId */
		$subscriptionId = $input->getArgument('subscriptionId');

		if ($userId !== null && $userId !== '' && $subscriptionId !== null && $subscriptionId !== '') {
			$subs = [$this->subMapper->find($userId, (int)$subscriptionId)];
		} elseif ($userId !== null && $userId !== '') {
			$subs = array_values($this->subMapper->findAllBySubscribed($userId, true));
		} else {
			$subs = array_values($this->subMapper->findAllSubscribed());
		}

		$checked = $this->refresher->refresh($subs, force: true);
		$output->writeln(sprintf('<info>Checked %d feeds for %d subscriptions.</info>', $checked, count($subs)));
		foreach ($subs as $sub) {
			if ($sub->getLastFetchError() !== null) {
				$output->writeln("<comment>{$sub->getUrl()}: {$sub->getLastFetchError()}</comment>");
			}
		}
		return Command::SUCCESS;
	}
}
