<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Optional EXIF index: fields that Memories does not keep (lens of older cameras, 35mm factor, ...),
 * read from the files with exiftool and matched to oc_filecache by file id.
 */
class Version000900Date20261214000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if ($schema->hasTable('mpt_exif')) {
            return null;
        }

        $table = $schema->createTable('mpt_exif');
        $table->addColumn('fileid', Types::BIGINT, ['notnull' => true, 'length' => 20]);
        // mtime and size of the file when it was read: a changed file is read again
        $table->addColumn('mtime', Types::BIGINT, ['notnull' => true, 'default' => 0]);
        $table->addColumn('size', Types::BIGINT, ['notnull' => true, 'default' => 0]);
        $table->addColumn('indexed_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
        // 0 = data stored, 1 = file read but none of the wanted fields present
        $table->addColumn('status', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
        $table->addColumn('data', Types::TEXT, ['notnull' => false]);
        $table->setPrimaryKey(['fileid']);
        $table->addIndex(['indexed_at'], 'mpt_exif_indexed_idx');

        return $schema;
    }
}
