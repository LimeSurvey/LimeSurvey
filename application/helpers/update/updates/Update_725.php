<?php

namespace LimeSurvey\Helpers\Update;

class Update_725 extends DatabaseUpdateBase
{
    /**
     * Adds the random_salt column to the questions table, unless it already exists
     *
     * The salt gives every question its own random order of subquestions. Existing questions keep an empty salt,
     * and with it their order in running surveys. They get their salt when the survey is activated the next time.
     *
     * @return void
     */
    #[\Override]
    public function up()
    {
        $columnNames = $this->db->schema->getTable('{{questions}}', true)->columnNames;

        if (!in_array('random_salt', $columnNames, true)) {
            addColumn('{{questions}}', 'random_salt', 'integer NULL');
        }
    }
}
