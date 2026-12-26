<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Per-photo metadata corrections: lens name, focal length range and aperture of one file (or several at once).
 */
class Version001200Date20261222000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if ($schema->hasTable('mpt_photo_fix')) {
            return null;
        }
        $table = $schema->createTable('mpt_photo_fix');
        $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
        $table->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
        $table->addColumn('fileid', Types::BIGINT, ['notnull' => true, 'length' => 20]);
        $table->addColumn('lens', Types::STRING, ['notnull' => true, 'length' => 160]);
        $table->addColumn('focal_min', Types::FLOAT, ['notnull' => true, 'default' => 0]);
        $table->addColumn('focal_max', Types::FLOAT, ['notnull' => true, 'default' => 0]);
        $table->addColumn('aperture', Types::FLOAT, ['notnull' => true, 'default' => 0]);
        $table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uid', 'fileid'], 'mpt_photofix_uniq');
        return $schema;
    }
}
