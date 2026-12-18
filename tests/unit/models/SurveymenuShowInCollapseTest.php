<?php

namespace ls\tests;

/**
 * The "Show in collapse" setting of survey menus and survey menu entries is
 * saved from their forms (#20960).
 */
class SurveymenuShowInCollapseTest extends TestBaseClass
{
    public function testMenuEntryShowInCollapseIsSaved(): void
    {
        $this->assertShowInCollapseIsSaved(\SurveymenuEntries::model());
    }

    public function testMenuShowInCollapseIsSaved(): void
    {
        $this->assertShowInCollapseIsSaved(\Surveymenu::model());
    }

    /**
     * Sets the value like the form does (massive assignment of the posted
     * attributes), saves and reloads the first record, in both directions.
     * The original value is restored afterwards.
     * @param \CActiveRecord $finder
     */
    private function assertShowInCollapseIsSaved(\CActiveRecord $finder): void
    {
        $record = $finder->find(['order' => 'id']);
        $this->assertNotNull($record, 'No record of ' . get_class($finder) . ' in the test database');
        $original = (int) $record->showincollapse;
        try {
            foreach ([1 - $original, $original] as $value) {
                $record->setAttributes(['showincollapse' => (string) $value]);
                $this->assertTrue($record->save(), 'Could not save: ' . json_encode($record->getErrors()));
                $reloaded = $finder->findByPk($record->id);
                $this->assertSame($value, (int) $reloaded->showincollapse, get_class($finder) . ': showincollapse was not saved');
            }
        } finally {
            $finder->updateByPk($record->id, ['showincollapse' => $original]);
        }
    }
}
