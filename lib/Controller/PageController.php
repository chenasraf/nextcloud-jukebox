<?php

declare(strict_types=1);

namespace OCA\Jukebox\Controller;

use OCA\Jukebox\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class PageController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private LoggerInterface $logger,
	) {
		$this->logger->info('Jukebox page controller loaded');
		parent::__construct($appName, $request);
	}

	/**
	 * Main app page
	 *
	 * @return TemplateResponse<Http::STATUS_OK,array{}>
	 *
	 * 200: OK
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		$this->logger->info('Jukebox main page loaded');
		$response = new TemplateResponse(Application::APP_ID, 'app', [
			'script' => Application::getViteEntryScript('main.ts'),
			'style' => Application::getViteEntryScript('style.css'),
		]);
		// YouTube videos play in YouTube's embedded player, which loads its
		// script from youtube.com, and their thumbnails come from YouTube too
		$policy = new ContentSecurityPolicy();
		$policy->addAllowedScriptDomain('https://www.youtube.com');
		$policy->addAllowedFrameDomain('https://www.youtube-nocookie.com');
		$policy->addAllowedFrameDomain('https://www.youtube.com');
		$policy->addAllowedImageDomain('https://i.ytimg.com');
		// Channel pictures
		$policy->addAllowedImageDomain('https://yt3.googleusercontent.com');
		$policy->addAllowedImageDomain('https://yt3.ggpht.com');
		// Podcast directory covers
		$policy->addAllowedImageDomain('https://*.mzstatic.com');
		$response->setContentSecurityPolicy($policy);
		return $response;
	}

	/**
	 * Client-side route
	 *
	 * The frontend uses history routing, so a reload or deep link on any app path
	 * must serve the same page as the index and let the router pick the view.
	 *
	 * @param string $path Client-side route path
	 * @return TemplateResponse<Http::STATUS_OK,array{}>
	 *
	 * 200: OK
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/{path}', requirements: ['path' => '.+'])]
	public function catchAll(string $path): TemplateResponse {
		return $this->index();
	}
}
