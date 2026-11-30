<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\IConfig;

final class SettingsService {
    private const APP = 'memories_power_tools';

    public function __construct(private IConfig $config) {
    }

    public function get(string $uid): UserSettings {
        return new UserSettings(
            mergeOlympusOm: $this->config->getUserValue($uid, self::APP, 'merge_olympus_om', '1') === '1',
            excludeSmartphones: $this->config->getUserValue($uid, self::APP, 'exclude_smartphones', '0') === '1',
            excludeActionCams: $this->config->getUserValue($uid, self::APP, 'exclude_action_cams', '0') === '1',
            lensAliases: $this->config->getUserValue($uid, self::APP, 'lens_aliases', ''),
        );
    }

    public function save(string $uid, UserSettings $s): void {
        $this->config->setUserValue($uid, self::APP, 'merge_olympus_om', $s->mergeOlympusOm ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'exclude_smartphones', $s->excludeSmartphones ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'exclude_action_cams', $s->excludeActionCams ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'lens_aliases', $s->lensAliases);
    }
}
