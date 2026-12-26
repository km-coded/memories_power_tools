<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCA\MemoriesPowerTools\Service\LensCorrectionService;
use OCA\MemoriesPowerTools\Service\PhotoFixService;
use OCA\MemoriesPowerTools\Service\PhotoSearchService;
use OCA\MemoriesPowerTools\Service\LensfunDb;
use OCA\MemoriesPowerTools\Service\ShotFilter;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class PhotosController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private IAppManager $appManager,
        private IDBConnection $db,
        private PhotoSearchService $photos,
        private PhotoFixService $photoFix,
        private LensfunDb $lensfun,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Photos behind the current filters.
     *
     * Equipment/time filters: make, model, lens, year, scope=timeline|all
     * Chart bins (indexes as returned in `stats.*[].key`): focal (+ equiv=1 for 35mm bins), aperture,
     * iso, shutter, ev, hour (0-23), weekday (0=Mon), month (0=Jan)
     * Paging: sort=desc|asc, offset, limit
     */
    #[NoAdminRequired]
    public function index(
        string $make = '',
        string $model = '',
        string $lens = '',
        string $year = '',
        string $folder = '',
        string $scope = 'timeline',
        string $focal = '',
        string $equiv = '',
        string $aperture = '',
        string $iso = '',
        string $shutter = '',
        string $ev = '',
        string $hour = '',
        string $weekday = '',
        string $month = '',
        string $sort = 'desc',
        string $offset = '0',
        string $limit = '60',
    ): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'unauthorized', 'message' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->appManager->isEnabledForUser('memories')) {
            return new JSONResponse(['error' => 'memories_missing', 'message' => 'Memories is not enabled for this user.'], Http::STATUS_CONFLICT);
        }
        if (!$this->db->tableExists('memories')) {
            return new JSONResponse(['error' => 'memories_index_missing', 'message' => 'The Memories index table does not exist yet.'], Http::STATUS_CONFLICT);
        }

        $filter = new ShotFilter(
            make: $make !== '' ? $make : null,
            model: $model !== '' ? $model : null,
            lens: $lens !== '' ? $lens : null,
            year: $this->num($year, 1900, 2200),
            focal: $equiv === '1' ? null : $this->num($focal, 0, 50),
            focal35: $equiv === '1' ? $this->num($focal, 0, 50) : null,
            aperture: $this->num($aperture, 0, 100),
            iso: $this->num($iso, 0, 100),
            shutter: $this->num($shutter, 0, 100),
            ev: $this->num($ev, -4, 22),
            hour: $this->num($hour, 0, 23),
            weekday: $this->num($weekday, 0, 6),
            month: $this->num($month, 0, 11),
            folder: ($folderPath = trim(LensCorrectionService::clean($folder, 190), '/')) !== '' ? $folderPath : null,
        );

        try {
            $result = $this->photos->search(
                $user->getUID(),
                $filter,
                $scope === 'all' ? 'all' : 'timeline',
                $sort === 'asc' ? 'asc' : 'desc',
                $this->num($offset, 0, 10000000) ?? 0,
                $this->num($limit, 1, PhotoSearchService::MAX_LIMIT) ?? 60,
            );
        } catch (\Throwable $e) {
            $this->logger->error('memories_power_tools photo search failed: ' . $e->getMessage(), [
                'app' => 'memories_power_tools',
                'exception' => $e,
            ]);
            return new JSONResponse(
                ['error' => 'search_failed', 'message' => 'Photo search failed; see the Nextcloud log.'],
                Http::STATUS_INTERNAL_SERVER_ERROR,
            );
        }

        return new JSONResponse($result);
    }

    /** Sets the metadata correction for one or several photos. Body: ids (list), lens, focal_min, focal_max, aperture */
    #[NoAdminRequired]
    public function saveFix(array $ids = [], string $lens = '', float $focal_min = 0, float $focal_max = 0, float $aperture = 0): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'unauthorized', 'message' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
        }
        try {
            $n = $this->photoFix->save($user->getUID(), array_map('intval', $ids), $lens, $focal_min, $focal_max, $aperture);
        } catch (\InvalidArgumentException $e) {
            return new JSONResponse(['error' => 'bad_request', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
        return new JSONResponse(['saved' => $n]);
    }

    /** Removes the metadata correction of one or several photos. */
    #[NoAdminRequired]
    public function removeFix(array $ids = []): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'unauthorized', 'message' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
        }
        return new JSONResponse(['removed' => $this->photoFix->remove($user->getUID(), array_map('intval', $ids))]);
    }

    /** Lens names and focal / aperture ranges from the Lensfun database. */
    #[NoAdminRequired]
    public function lensfunSearch(string $q = ''): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'unauthorized', 'message' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
        }
        return new JSONResponse([
            'status' => $this->lensfun->status(),
            'lenses' => mb_strlen(trim($q)) >= 2 ? $this->lensfun->search(mb_substr($q, 0, 120)) : [],
        ]);
    }

    private function num(string $v, int $min, int $max): ?int {
        if ($v === '' || preg_match('/^-?\d{1,8}$/', $v) !== 1) {
            return null;
        }
        $n = (int)$v;
        return ($n >= $min && $n <= $max) ? $n : null;
    }
}
