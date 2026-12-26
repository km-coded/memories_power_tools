<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Service;

use OCP\IConfig;

final class SettingsService {
    private const APP = 'memories_power_tools';

    public function __construct(private IConfig $config) {
    }

    public function get(string $uid): UserSettings {
        $fields = $this->config->getUserValue($uid, self::APP, 'info_fields', implode(',', UserSettings::DEFAULT_INFO_FIELDS));

        return new UserSettings(
            mergeOlympusOm: $this->config->getUserValue($uid, self::APP, 'merge_olympus_om', '1') === '1',
            excludeSmartphones: $this->config->getUserValue($uid, self::APP, 'exclude_smartphones', '0') === '1',
            excludeActionCams: $this->config->getUserValue($uid, self::APP, 'exclude_action_cams', '0') === '1',
            includeShared: $this->config->getUserValue($uid, self::APP, 'include_shared', '1') === '1',
            useExifIndex: $this->config->getUserValue($uid, self::APP, 'use_exif_index', '1') === '1',
            metaButtonAlways: $this->config->getUserValue($uid, self::APP, 'meta_button_always', '0') === '1',
            lightboxInfo: $this->config->getUserValue($uid, self::APP, 'lightbox_info', 'below'),
            infoFields: $fields === '' ? [] : explode(',', $fields),
            openWith: $this->config->getUserValue($uid, self::APP, 'open_with', 'files'),
            memoriesLink: $this->config->getUserValue($uid, self::APP, 'memories_link', UserSettings::DEFAULT_MEMORIES_LINK),
            memoriesRoot: $this->config->getUserValue($uid, self::APP, 'memories_root', ''),
            rawMode: $this->config->getUserValue($uid, self::APP, 'raw_mode', 'separate'),
            editedMode: $this->config->getUserValue($uid, self::APP, 'edited_mode', 'off'),
        );
    }

    public function save(string $uid, UserSettings $s): void {
        $this->config->setUserValue($uid, self::APP, 'merge_olympus_om', $s->mergeOlympusOm ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'exclude_smartphones', $s->excludeSmartphones ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'exclude_action_cams', $s->excludeActionCams ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'include_shared', $s->includeShared ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'use_exif_index', $s->useExifIndex ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'meta_button_always', $s->metaButtonAlways ? '1' : '0');
        $this->config->setUserValue($uid, self::APP, 'lightbox_info', $s->lightboxInfo);
        $this->config->setUserValue($uid, self::APP, 'info_fields', implode(',', $s->infoFields));
        $this->config->setUserValue($uid, self::APP, 'open_with', $s->openWith);
        $this->config->setUserValue($uid, self::APP, 'memories_link', $s->memoriesLink);
        $this->config->setUserValue($uid, self::APP, 'memories_root', $s->memoriesRoot);
        $this->config->setUserValue($uid, self::APP, 'raw_mode', $s->rawMode);
        $this->config->setUserValue($uid, self::APP, 'edited_mode', $s->editedMode);
    }
}
