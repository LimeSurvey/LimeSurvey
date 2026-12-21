<?php

namespace ls\tests;

/**
 * The validation of the text fields of survey menus and survey menu entries
 * uses the length of the database columns (#20964).
 */
class SurveymenuTextLengthTest extends TestBaseClass
{
    public function testMenuTextLengths(): void
    {
        $this->assertTextLengths(new \Surveymenu(), [
            'name' => 128,
            'title' => 168,
            'position' => 192,
        ]);
    }

    public function testMenuEntryTextLengths(): void
    {
        $entry = new \SurveymenuEntries();
        $entry->menu_id = 1;
        $this->assertTextLengths($entry, [
            'name' => 168,
            'title' => 168,
            'menu_title' => 168,
            'menu_icon' => 192,
            'menu_class' => 192,
            'menu_link' => 192,
            'action' => 192,
            'template' => 192,
            'partial' => 192,
            'classes' => 192,
            'getdatamethod' => 192,
            'language' => 32,
        ]);
    }

    /**
     * The generated names of entries with the same title are unique, and not longer than the database column.
     */
    public function testGeneratedNameOfSameLongTitle(): void
    {
        $title = str_repeat('a', 168);
        $entries = [];
        try {
            for ($i = 0; $i < 3; $i++) {
                $entry = new \SurveymenuEntries();
                $entry->menu_id = 1;
                $entry->title = $title;
                // Saving moves another entry with the same position, so don't use one of the default entries
                $entry->ordering = 1000 + $i;
                $entry->changed_at = date('Y-m-d H:i:s');
                // Entries without a creator are never deleted
                $entry->created_by = 1;
                $this->assertTrue($entry->save(), 'Could not save: ' . json_encode($entry->getErrors()));
                $entries[] = $entry;
                $this->assertSame($title, $entry->title);
                $this->assertLessThanOrEqual(168, strlen($entry->name));
            }
        } finally {
            foreach ($entries as $entry) {
                $entry->delete();
            }
        }
    }

    /**
     * Checks that a longer value is a validation error, and that the database accepts the longest valid values.
     * @param \CActiveRecord $model
     * @param array<string, int> $lengths maximum length by attribute
     */
    private function assertTextLengths(\CActiveRecord $model, array $lengths): void
    {
        foreach ($lengths as $attribute => $length) {
            $model->$attribute = str_repeat('a', $length + 1);
            $this->assertFalse($model->validate([$attribute]), "$attribute: " . ($length + 1) . ' characters must be refused');
            $model->$attribute = str_repeat('a', $length);
        }
        $model->changed_at = date('Y-m-d H:i:s');
        // Entries without a creator are never deleted
        $model->created_by = 1;
        try {
            $this->assertTrue($model->save(), 'Could not save: ' . json_encode($model->getErrors()));
        } finally {
            if (!$model->getIsNewRecord()) {
                $model->delete();
            }
        }
    }
}
