<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use OCP\IRequest;

class StatusController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IAppManager $appManager,
        private IDBConnection $db,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function show(): JSONResponse {
        return new JSONResponse([
            'app' => 'memories_power_tools',
            'version' => $this->appManager->getAppVersion('memories_power_tools'),
            'memories' => [
                'installed_and_enabled' => $this->appManager->isEnabledForUser('memories'),
                'index_table_present' => $this->db->tableExists('memories'),
            ],
            'extension_api' => [
                'available' => false,
                'note' => 'Waiting for the upstream Memories extension API proposal. '
                    . 'Analytics read the Memories EXIF index through MemoriesExifRepository only.',
            ],
        ]);
    }
}
