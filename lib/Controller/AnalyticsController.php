<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCA\MemoriesPowerTools\Service\AnalyticsService;
use OCA\MemoriesPowerTools\Service\LensCorrectionService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class AnalyticsController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private IAppManager $appManager,
        private IDBConnection $db,
        private AnalyticsService $analytics,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Equipment overview (always whole scope) plus statistics (filtered).
     *
     * Query: make, model, lens (keys from the gear tree), year, folder (path in the file tree, also limits the equipment lists), scope=timeline|all, refresh=1
     */
    #[NoAdminRequired]
    public function show(
        string $make = '',
        string $model = '',
        string $lens = '',
        string $year = '',
        string $folder = '',
        string $scope = 'timeline',
        string $refresh = '',
    ): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'unauthorized', 'message' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->appManager->isEnabledForUser('memories')) {
            return new JSONResponse(
                ['error' => 'memories_missing', 'message' => 'Memories is not enabled for this user.'],
                Http::STATUS_CONFLICT,
            );
        }
        if (!$this->db->tableExists('memories')) {
            return new JSONResponse(
                ['error' => 'memories_index_missing', 'message' => 'The Memories index table does not exist yet. Run the Memories indexer first.'],
                Http::STATUS_CONFLICT,
            );
        }

        $filters = [
            'make' => $make !== '' ? $make : null,
            'model' => $model !== '' ? $model : null,
            'lens' => $lens !== '' ? $lens : null,
            'year' => (ctype_digit($year) && (int)$year >= 1900 && (int)$year <= 2200) ? (int)$year : null,
            'folder' => ($folderPath = trim(LensCorrectionService::clean($folder, 190), '/')) !== '' ? $folderPath : null,
        ];
        $scopeMode = $scope === 'all' ? 'all' : 'timeline';

        try {
            $result = $this->analytics->analyze($user->getUID(), $filters, $scopeMode, $refresh === '1');
        } catch (\Throwable $e) {
            $this->logger->error('memories_power_tools analytics failed: ' . $e->getMessage(), [
                'app' => 'memories_power_tools',
                'exception' => $e,
            ]);
            return new JSONResponse(
                [
                    'error' => 'analysis_failed',
                    'message' => 'Analysis failed. The Memories index schema may differ from what this version expects; see the Nextcloud log.',
                ],
                Http::STATUS_INTERNAL_SERVER_ERROR,
            );
        }

        return new JSONResponse($result);
    }
}
