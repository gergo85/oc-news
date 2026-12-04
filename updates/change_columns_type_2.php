<?php namespace Indikator\News\Updates;

use October\Rain\Database\Updates\Migration;
use Schema;
use Db;

class ChangeColumnsType2 extends Migration
{
    public function up()
    {
        $this->changeColumn('indikator_news_posts', 'featured', 'SMALLINT NOT NULL DEFAULT 2', function ($table) {
            $table->smallInteger('featured')->default(2)->change();
        });
        $this->changeColumn('indikator_news_posts', 'category_id', 'INT NOT NULL DEFAULT 0', function ($table) {
            $table->integer('category_id')->default(0)->change();
        });
        $this->changeColumn('indikator_news_categories', 'sort_order', 'INT NOT NULL DEFAULT 1', function ($table) {
            $table->integer('sort_order')->default(1)->change();
        });

        $this->addIndex('indikator_news_posts', 'category_id');
        $this->addIndex('indikator_news_posts', 'featured');
        $this->addIndex('indikator_news_posts', 'published_at');
        $this->addIndex('indikator_news_posts', 'slug');
        $this->addIndex('indikator_news_categories', 'sort_order');
        $this->addIndex('indikator_news_categories', 'slug');
    }

    public function down()
    {
        $this->dropIndex('indikator_news_posts', 'slug');
        $this->dropIndex('indikator_news_posts', 'category_id');
        $this->dropIndex('indikator_news_posts', 'published_at');
        $this->dropIndex('indikator_news_posts', 'featured');
        $this->dropIndex('indikator_news_categories', 'slug');
        $this->dropIndex('indikator_news_categories', 'sort_order');

        $this->changeColumn('indikator_news_posts', 'featured', "VARCHAR(1) NOT NULL DEFAULT '2'", function ($table) {
            $table->string('featured', 1)->default(2)->change();
        });
        // category_id is intentionally left as-is on rollback (handled by the
        // nested categories migration).
        $this->changeColumn('indikator_news_categories', 'sort_order', "VARCHAR(3) NOT NULL DEFAULT '1'", function ($table) {
            $table->string('sort_order', 3)->default(1)->change();
        });
    }

    /**
     * Change a column's type while preserving its definition.
     *
     * Raw MODIFY is used on MySQL/MariaDB on purpose: Doctrine DBAL's ->change()
     * re-emits the nullable `image` column of indikator_news_posts with an
     * invalid "DEFAULT ''NULL''" clause on MariaDB, which aborts the whole plugin
     * update ("You have an error in your SQL syntax ... COLLATE utf8mb4_unicode_ci").
     * Other drivers (sqlite, pgsql) are not affected, so they keep the schema
     * builder path.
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

    protected function addIndex($table, $column)
    {
        if (!Schema::hasColumn($table, $column)) {
            return;
        }

        try {
            Schema::table($table, function ($blueprint) use ($column) {
                $blueprint->index($column);
            });
        }
        catch (\Exception $e) {
            // Index already exists.
        }
    }

    protected function dropIndex($table, $column)
    {
        try {
            Schema::table($table, function ($blueprint) use ($table, $column) {
                $blueprint->dropIndex($table.'_'.$column.'_index');
            });
        }
        catch (\Exception $e) {
            // Index does not exist.
        }
    }
}
