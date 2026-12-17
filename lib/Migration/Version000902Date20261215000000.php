<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the version of the field list a row was read with, so rows can be refreshed after the list changes.
 * Existing rows get version 1 (the list used so far), i.e. nothing is read again just because of this update.
 */
class Version000902Date20261215000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('mpt_exif')) {
            return null; // created with the column by a later run of the first migration
        }
        $table = $schema->getTable('mpt_exif');
        if ($table->hasColumn('extractor_version')) {
            return null;
        }
        $table->addColumn('extractor_version', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
        return $schema;
    }
}
