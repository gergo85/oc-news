<?php namespace Indikator\News\Updates;

use October\Rain\Database\Updates\Migration;
use Schema;
use Db;

class UpdateSendFeature extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('indikator_news_posts', 'last_send_at')) {
            Schema::table('indikator_news_posts', function($table) {
                $table->dateTime('last_send_at')->nullable();
            });
        }

        // Raw MODIFY on MySQL/MariaDB: Doctrine DBAL's ->change() re-emits the
        // nullable `image` column with an invalid "DEFAULT ''NULL''" clause on
        // MariaDB and aborts the update. See change_columns_type_2.php.
        $this->changeColumn('indikator_news_posts', 'send', 'TINYINT(1) NOT NULL DEFAULT 0', function ($table) {
            $table->boolean('send')->default(false)->change();
        });
    }

    public function down()
    {
        if (Schema::hasColumn('indikator_news_posts', 'last_send_at')) {
            Schema::table('indikator_news_posts', function($table) {
                $table->dropColumn('last_send_at');
            });
        }

        $this->changeColumn('indikator_news_posts', 'send', "VARCHAR(1) NOT NULL DEFAULT '1'", function ($table) {
            $table->string('send', 1)->default('1')->change();
        });
    }

    /**
     * Change a column's type while preserving its definition, avoiding Doctrine
     * DBAL's ->change() on MySQL/MariaDB (which corrupts the nullable `image`
     * column's default). Other drivers keep the schema builder path.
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
