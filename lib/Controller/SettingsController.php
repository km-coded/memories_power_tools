<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCA\MemoriesPowerTools\Service\DiagnosticsService;
use OCA\MemoriesPowerTools\Service\ExifIndexService;
use OCA\MemoriesPowerTools\Service\FolderService;
use OCA\MemoriesPowerTools\Service\LensCorrectionService;
use OCA\MemoriesPowerTools\Service\SettingsService;
use OCA\MemoriesPowerTools\Service\UserSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class SettingsController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private SettingsService $settings,
        private DiagnosticsService $diagnostics,
        private ExifIndexService $exifIndex,
        private LensCorrectionService $lensFix,
        private FolderService $folderService,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function show(): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        return new JSONResponse($this->settings->get($user->getUID())->toArray());
    }

    #[NoAdminRequired]
    public function save(
        bool $mergeOlympusOm = true,
        bool $excludeSmartphones = false,
        bool $excludeActionCams = false,
        string $lightboxInfo = 'below',
        array $infoFields = UserSettings::DEFAULT_INFO_FIELDS,
        string $openWith = 'files',
        string $memoriesLink = '',
        string $memoriesRoot = '',
        string $rawMode = 'separate',
        string $editedMode = 'off',
        bool $includeShared = true,
        bool $useExifIndex = true,
        bool $metaButtonAlways = false,
    ): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        $settings = new UserSettings(
            mergeOlympusOm: $mergeOlympusOm,
            excludeSmartphones: $excludeSmartphones,
            excludeActionCams: $excludeActionCams,
            lightboxInfo: $lightboxInfo,
            infoFields: array_values(array_filter($infoFields, 'is_string')),
            openWith: $openWith,
            memoriesLink: $memoriesLink,
            memoriesRoot: $memoriesRoot,
            rawMode: $rawMode,
            editedMode: $editedMode,
            includeShared: $includeShared,
            useExifIndex: $useExifIndex,
            metaButtonAlways: $metaButtonAlways,
        );
        $this->settings->save($user->getUID(), $settings);
        return new JSONResponse($settings->toArray());
    }

    #[NoAdminRequired]
    public function diagnostics(string $scope = 'timeline'): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        try {
            return new JSONResponse($this->diagnostics->run($user->getUID(), $scope === 'all' ? 'all' : 'timeline'));
        } catch (\Throwable $e) {
            $this->logger->error('memories_power_tools diagnostics failed: ' . $e->getMessage(), [
                'app' => 'memories_power_tools',
                'exception' => $e,
            ]);
            return new JSONResponse(
                ['error' => 'diagnostics_failed', 'message' => 'Diagnostics failed; see the Nextcloud log.'],
                Http::STATUS_INTERNAL_SERVER_ERROR,
            );
        }
    }

    /** The user's lens corrections. */
    #[NoAdminRequired]
    public function lensFixes(): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        return new JSONResponse(['rules' => $this->lensFix->list($user->getUID())]);
    }

    /** Creates or changes a lens correction. */
    #[NoAdminRequired]
    public function saveLensFix(string $lens = '', string $name = '', string $folder = '*', string $make = '*', string $model = '*'): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        try {
            $this->lensFix->save($user->getUID(), $lens, $name, $folder, $make, $model);
        } catch (\InvalidArgumentException $e) {
            return new JSONResponse(['error' => 'bad_request', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
        return new JSONResponse(['rules' => $this->lensFix->list($user->getUID())]);
    }

    /** Removes a lens correction. */
    #[NoAdminRequired]
    public function removeLensFix(int $id): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        $this->lensFix->delete($user->getUID(), $id);
        return new JSONResponse(['rules' => $this->lensFix->list($user->getUID())]);
    }

    /** Folders with photos whose path contains $q (for the folder filter). */
    #[NoAdminRequired]
    public function folders(string $q = '', string $scope = 'timeline'): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        try {
            $folders = $this->folderService->search($user->getUID(), $scope === 'all' ? 'all' : 'timeline', mb_substr($q, 0, 190));
        } catch (\Throwable $e) {
            $this->logger->error('memories_power_tools folder search failed: ' . $e->getMessage(), [
                'app' => 'memories_power_tools',
                'exception' => $e,
            ]);
            return new JSONResponse(['error' => 'folders_failed', 'message' => 'Folder search failed; see the Nextcloud log.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
        return new JSONResponse(['folders' => $folders]);
    }

    /** State of the optional EXIF index (table, rows, exiftool). */
    #[NoAdminRequired]
    public function exifIndex(): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        try {
            return new JSONResponse($this->exifIndex->stats());
        } catch (\Throwable $e) {
            $this->logger->error('memories_power_tools exif index status failed: ' . $e->getMessage(), [
                'app' => 'memories_power_tools',
                'exception' => $e,
            ]);
            return new JSONResponse(
                ['error' => 'exif_index_failed', 'message' => 'Could not read the EXIF index state; see the Nextcloud log.'],
                Http::STATUS_INTERNAL_SERVER_ERROR,
            );
        }
    }

    /** Explains how the files with a given name are grouped (shown, hidden, badges). */
    #[NoAdminRequired]
    public function grouping(string $q = '', string $scope = 'timeline'): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->unauthorized();
        }
        $q = trim($q);
        if (mb_strlen($q) < 2 || mb_strlen($q) > 80) {
            return new JSONResponse(
                ['error' => 'bad_query', 'message' => 'Enter 2 to 80 characters of a file name, e.g. SAM_9677.'],
                Http::STATUS_BAD_REQUEST,
            );
        }
        try {
            return new JSONResponse($this->diagnostics->explainGrouping($user->getUID(), $scope === 'all' ? 'all' : 'timeline', $q));
        } catch (\Throwable $e) {
            $this->logger->error('memories_power_tools grouping check failed: ' . $e->getMessage(), [
                'app' => 'memories_power_tools',
                'exception' => $e,
            ]);
            return new JSONResponse(
                ['error' => 'grouping_failed', 'message' => 'The check failed; see the Nextcloud log.'],
                Http::STATUS_INTERNAL_SERVER_ERROR,
            );
        }
    }

    private function unauthorized(): JSONResponse {
        return new JSONResponse(['error' => 'unauthorized', 'message' => 'Not logged in.'], Http::STATUS_UNAUTHORIZED);
    }
}
