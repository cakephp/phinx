<?php
declare(strict_types=1);

/**
 * MIT License
 * For full license information, please view the LICENSE file that was distributed with this source code.
 */

namespace Phinx\Migration;

/**
 * Marks a migration that must run without Phinx's automatic transaction.
 */
interface NonTransactionalMigrationInterface extends MigrationInterface
{
}
