<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

class PageController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function index(): TemplateResponse {
        return new TemplateResponse('memories_power_tools', 'index');
    }
}
