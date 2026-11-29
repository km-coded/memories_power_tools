<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

class StatusController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IAppManager $appManager,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function show(): JSONResponse {
        $memoriesEnabled = $this->appManager->isEnabledForUser('memories');

        return new JSONResponse([
            'app' => 'memories_power_tools',
            'version' => '0.1.0',
            'memories' => [
                'installed_and_enabled' => $memoriesEnabled,
            ],
            'extension_api' => [
                'available' => false,
                'note' => 'Waiting for the upstream Memories extension API proposal.',
            ],
        ]);
    }
}
