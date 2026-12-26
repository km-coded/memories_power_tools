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
            'urlPhotos' => $this->urlGenerator->linkToRoute('memories_power_tools.photos.index'),
            'urlPreview' => $this->routeOrFallback('core.Preview.getPreviewByFileId', [], '/index.php/core/preview'),
            'urlFile' => $this->routeOrFallback('files.view.showFile', ['fileid' => '__ID__'], '/index.php/f/__ID__'),
            'urlMemories' => rtrim($this->routeOrFallback('memories.page.main', [], '/index.php/apps/memories'), '/'),
            'urlSettings' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.show'),
            'urlDiagnostics' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.diagnostics'),
            'urlPhotoFix' => $this->urlGenerator->linkToRoute('memories_power_tools.photos.saveFix'),
            'urlPhotoFixRemove' => $this->urlGenerator->linkToRoute('memories_power_tools.photos.removeFix'),
            'urlLensfun' => $this->urlGenerator->linkToRoute('memories_power_tools.photos.lensfunSearch'),
            'urlFolders' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.folders'),
            'urlLensFix' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.lensFixes'),
            'urlExifIndex' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.exifIndex'),
            'urlGrouping' => $this->urlGenerator->linkToRoute('memories_power_tools.settings.grouping'),
            'version' => $this->appManager->getAppVersion('memories_power_tools'),
        ]);
    }

    /** Core/Files routes can differ between Nextcloud versions; fall back to the stable paths. */
    private function routeOrFallback(string $route, array $params, string $fallbackPath): string {
        try {
            return $this->urlGenerator->linkToRoute($route, $params);
        } catch (\Throwable) {
            return $this->urlGenerator->getWebroot() . $fallbackPath;
        }
    }
}
