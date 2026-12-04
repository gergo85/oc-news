<?php namespace Indikator\News\Updates;

use October\Rain\Database\Updates\Migration;
use Schema;
use Db;

class ChangeColumnsType extends Migration
{
    public function up()
    {
        // These tables still carry the pre-prefix names at this point in the
        // migration chain (renamed later by add_prefix_to_tables.php).
        //
        // Raw MODIFY is used on MySQL/MariaDB on purpose: Doctrine DBAL's
        // ->change() re-emits the tables' nullable columns (news_posts.image,
        // news_subscribers.common) with an invalid "DEFAULT ''NULL''" clause on
        // MariaDB, which aborts the whole plugin update.
        $this->changeColumn('news_posts', 'statistics', 'INT NOT NULL DEFAULT 0', function ($table) {
            $table->integer('statistics')->change();
        });
        $this->changeColumn('news_subscribers', 'statistics', 'INT NOT NULL DEFAULT 0', function ($table) {
            $table->integer('statistics')->change();
        });
    }

    public function down()
    {
        $this->changeColumn('news_posts', 'statistics', "VARCHAR(191) NOT NULL DEFAULT '0'", function ($table) {
            $table->string('statistics')->change();
        });
        $this->changeColumn('news_subscribers', 'statistics', "VARCHAR(191) NOT NULL DEFAULT '0'", function ($table) {
            $table->string('statistics')->change();
        });
    }

    /**
     * Change a column's type while preserving its definition, avoiding Doctrine
     * DBAL's ->change() on MySQL/MariaDB. Other drivers keep the schema builder
     * path (they are not affected by the DBAL default-value bug).
     *
     * @param string   $table
     * @param string   $column
     * @param string   $mysqlDefinition Column definition for the MODIFY statement
     * @param callable $fallback        Schema builder closure for other drivers
     */
    protected function changeColumn($table, $column, $mysqlDefinition, callable $fallback)
    {
        if (!Schema::hasColumn($table, $column)) {
            return;
        }

        if (in_array(Db::connection()->getDriverName(), ['mysql', 'mariadb'])) {
            Db::statement("ALTER TABLE `{$table}` MODIFY `{$column}` {$mysqlDefinition}");
            return;
        }

        Schema::table($table, $fallback);
    }
}
