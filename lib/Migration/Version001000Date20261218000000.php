<?php
declare(strict_types=1);

namespace OCA\MemoriesPowerTools\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Lens corrections: "this lens name is wrong, show it as ..." (per user, optionally limited to one body).
 * Kept apart from the EXIF index so that re-reading files never overwrites a correction.
 */
class Version001000Date20261218000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if ($schema->hasTable('mpt_lens_fix')) {
            return null;
        }

        $table = $schema->createTable('mpt_lens_fix');
        $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
        $table->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
        // normalised lens name the rule matches (lower case, single spaces) and the text as shown
        $table->addColumn('match_key', Types::STRING, ['notnull' => true, 'length' => 160]);
        $table->addColumn('match_label', Types::STRING, ['notnull' => true, 'length' => 160]);
        // body the rule is limited to; '*' = any body
        $table->addColumn('scope_make', Types::STRING, ['notnull' => true, 'length' => 48, 'default' => '*']);
        $table->addColumn('scope_model', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '*']);
        $table->addColumn('new_name', Types::STRING, ['notnull' => true, 'length' => 160]);
        $table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['uid', 'match_key', 'scope_make', 'scope_model'], 'mpt_lensfix_uniq');

        return $schema;
    }
}
