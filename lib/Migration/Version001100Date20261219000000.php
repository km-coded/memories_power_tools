<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Lens corrections get a folder: a correction applies to the photos of one folder (and below) instead of every
 * photo with that lens name. Rules created before keep working as "everywhere" (scope_path '*').
 */
class Version001100Date20261219000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('mpt_lens_fix')) {
            return null;
        }
        $table = $schema->getTable('mpt_lens_fix');
        if ($table->hasColumn('scope_path')) {
            return null;
        }

        $table->addColumn('scope_path', Types::STRING, ['notnull' => true, 'length' => 190, 'default' => '*']);
        if ($table->hasIndex('mpt_lensfix_uniq')) {
            $table->dropIndex('mpt_lensfix_uniq');
        }
        $table->addUniqueIndex(['uid', 'match_key', 'scope_path', 'scope_make', 'scope_model'], 'mpt_lensfix_uniq2');

        return $schema;
    }
}
