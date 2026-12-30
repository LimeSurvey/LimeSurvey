<?php

namespace LimeSurvey\Helpers\Update;

use CException;

/**
 * Stores the descriptions of the core themes as Twig, so they are translated into the current admin language
 */
class Update_727 extends DatabaseUpdateBase
{
    /**
     * @throws CException
     */
    #[\Override]
    public function up()
    {
        $descriptions = [
            'vanilla' => '{{gT("A clean and simple base that can be used by developers to create their own Bootstrap based theme.")}}',
            'fruity' => '{{gT("A fruity theme for a flexible use. This theme offers monochromes variations and many options for easy customizations.")}}',
            'fruity_twentythree' => '{{gT("Our default theme for a fruity and flexible use. This theme offers single color variations")}}',
        ];
        foreach ($descriptions as $name => $description) {
            $this->db->createCommand()->update(
                "{{templates}}",
                ['description' => $description],
                "name = :name",
                [':name' => $name]
            );
        }
    }
}
