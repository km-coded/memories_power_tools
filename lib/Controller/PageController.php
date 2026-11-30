<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

class PageController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IURLGenerator $urlGenerator,
        private IAppManager $appManager,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        Util::addStyle('memories_power_tools', 'style');
        Util::addScript('memories_power_tools', 'main');

        return new TemplateResponse('memories_power_tools', 'index', [
            'urlAnalytics' => $this->urlGenerator->linkToRoute('memories_power_tools.analytics.show'),
            'urlSettings' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.show'),
            'urlDiagnostics' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.diagnostics'),
            'version' => $this->appManager->getAppVersion('memories_power_tools'),
        ]);
    }
}
