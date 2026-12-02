<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $combined = ['mc_pasan_to_id', 'mc_id_to_pasan', 'multiple_choice', 'word_order', 'matching', 'fill_blank'];
        $final = ['multiple_choice', 'word_order', 'matching', 'fill_blank'];

        $this->migrateQuestionTypeColumn('lesson_questions', $combined, $final, [
            'mc_pasan_to_id' => 'multiple_choice',
            'mc_id_to_pasan' => 'multiple_choice',
        ]);

        $this->migrateQuestionTypeColumn('quiz_questions', $combined, $final, [
            'mc_pasan_to_id' => 'multiple_choice',
            'mc_id_to_pasan' => 'multiple_choice',
        ]);
    }

    public function down(): void
    {
        $combined = ['mc_pasan_to_id', 'mc_id_to_pasan', 'multiple_choice', 'word_order', 'matching', 'fill_blank'];
        $legacy = ['mc_pasan_to_id', 'mc_id_to_pasan', 'matching', 'fill_blank'];

        $this->migrateQuestionTypeColumn('lesson_questions', $combined, $legacy, [
            'multiple_choice' => 'mc_pasan_to_id',
            'word_order' => 'mc_pasan_to_id',
        ]);

        $this->migrateQuestionTypeColumn('quiz_questions', $combined, $legacy, [
            'multiple_choice' => 'mc_pasan_to_id',
            'word_order' => 'mc_pasan_to_id',
        ]);
    }

    /**
     * @param  array<int, string>  $combined
     * @param  array<int, string>  $target
     * @param  array<string, string>  $valueMap
     */
    private function migrateQuestionTypeColumn(string $tableName, array $combined, array $target, array $valueMap): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $combinedSql = $this->enumListSql($combined);
            $targetSql = $this->enumListSql($target);

            DB::statement("ALTER TABLE `{$tableName}` MODIFY COLUMN `question_type` ENUM({$combinedSql}) NOT NULL");
            $this->remapValues($tableName, $valueMap);
            DB::statement("ALTER TABLE `{$tableName}` MODIFY COLUMN `question_type` ENUM({$targetSql}) NOT NULL");

            return;
        }

        Schema::disableForeignKeyConstraints();
        try {
            Schema::table($tableName, function (Blueprint $table) use ($combined) {
                $table->enum('question_type', $combined)->change();
            });

            $this->remapValues($tableName, $valueMap);

            Schema::table($tableName, function (Blueprint $table) use ($target) {
                $table->enum('question_type', $target)->change();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * @param  array<int, string>  $values
     */
    private function enumListSql(array $values): string
    {
        return implode(', ', array_map(fn (string $v) => "'{$v}'", $values));
    }

    /**
     * @param  array<string, string>  $valueMap
     */
    private function remapValues(string $tableName, array $valueMap): void
    {
        foreach ($valueMap as $from => $to) {
            DB::table($tableName)
                ->where('question_type', $from)
                ->update(['question_type' => $to]);
        }
    }
};
