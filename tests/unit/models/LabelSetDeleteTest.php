<?php

namespace ls\tests;

/**
 * Tests for deleting label sets, their labels and their uploaded files.
 */
class LabelSetDeleteTest extends TestBaseClass
{
    /** @var int[] Ids of the label sets created by a test */
    private $labelSetIds = [];

    /**
     * Removes the label sets, labels and upload folders a test created.
     *
     * @return void
     */
    public function tearDown(): void
    {
        foreach ($this->labelSetIds as $lid) {
            $labelIds = \Yii::app()->db->createCommand()
                ->select('id')
                ->from('{{labels}}')
                ->where('lid = :lid', [':lid' => $lid])
                ->queryColumn();
            if (!empty($labelIds)) {
                \LabelL10n::model()->deleteAll(['condition' => 'label_id IN (' . implode(',', array_map('intval', $labelIds)) . ')']);
            }
            \Label::model()->deleteAll('lid = :lid', [':lid' => $lid]);
            \LabelSet::model()->deleteByPk($lid);
            rmdirr($this->getUploadFolder($lid));
        }
        $this->labelSetIds = [];
        parent::tearDown();
    }

    /**
     * Deleting a label set through the static model removes its labels, translations and upload folder.
     *
     * @return void
     */
    public function testDeleteLabelSetRemovesLabelsAndOwnUploadFolder()
    {
        $lid = $this->createLabelSetWithUploadedFile('Delete me');
        $labelIds = array_map(
            function ($label) {
                return $label->id;
            },
            \Label::model()->findAllByAttributes(['lid' => $lid])
        );

        $this->assertTrue(\LabelSet::model()->deleteLabelSet($lid));

        $this->assertNull(\LabelSet::model()->findByPk($lid));
        $this->assertSame('0', (string) \Label::model()->countByAttributes(['lid' => $lid]));
        $this->assertSame('0', (string) \LabelL10n::model()->count(['condition' => 'label_id IN (' . implode(',', $labelIds) . ')']));
        $this->assertDirectoryDoesNotExist($this->getUploadFolder($lid));
    }

    /**
     * Deleting a label set keeps the other label sets with their labels, translations and uploaded files.
     *
     * @return void
     */
    public function testDeleteLabelSetKeepsOtherLabelSets()
    {
        $deletedLid = $this->createLabelSetWithUploadedFile('Delete me');
        $keptLid = $this->createLabelSetWithUploadedFile('Keep me');
        $keptLabel = \Label::model()->findByAttributes(['lid' => $keptLid]);

        $this->assertTrue(\LabelSet::model()->deleteLabelSet($deletedLid));

        $this->assertNotNull(\LabelSet::model()->findByPk($keptLid));
        $this->assertNotNull(\Label::model()->findByPk($keptLabel->id));
        $this->assertSame('Keep me', \LabelL10n::model()->findByAttributes(['label_id' => $keptLabel->id])->title);
        $this->assertFileExists($this->getUploadFolder($keptLid) . '/images/image.png');
        $this->assertFileExists(App()->getConfig('uploaddir') . '/labels/index.html');
    }

    /**
     * Deleting the labels before saving new ones keeps the label set and its uploaded files.
     *
     * @return void
     */
    public function testDeleteLabelsForLabelSetKeepsUploadedFiles()
    {
        $lid = $this->createLabelSetWithUploadedFile('<img alt="" src="/upload/labels/1/images/image.png" />Flowers');

        \LabelSet::model()->findByPk($lid)->deleteLabelsForLabelSet();

        $this->assertSame('0', (string) \Label::model()->countByAttributes(['lid' => $lid]));
        $this->assertNotNull(\LabelSet::model()->findByPk($lid));
        $this->assertFileExists($this->getUploadFolder($lid) . '/images/image.png');
    }

    /**
     * Creates a label set with one label and an uploaded file in its upload folder.
     *
     * @param string $title Title of the label
     * @return int The label set id
     */
    private function createLabelSetWithUploadedFile($title)
    {
        $labelSet = new \LabelSet();
        $labelSet->label_name = 'LabelSetDeleteTest';
        $labelSet->languages = 'en';
        $labelSet->owner_id = 1;
        $this->assertTrue($labelSet->save(), json_encode($labelSet->getErrors()));
        $this->labelSetIds[] = $labelSet->lid;

        $label = new \Label();
        $label->lid = $labelSet->lid;
        $label->code = 'L001';
        $label->sortorder = 0;
        $label->assessment_value = 0;
        $this->assertTrue($label->save(), json_encode($label->getErrors()));

        $labelL10n = new \LabelL10n();
        $labelL10n->label_id = $label->id;
        $labelL10n->language = 'en';
        $labelL10n->title = $title;
        $this->assertTrue($labelL10n->save(), json_encode($labelL10n->getErrors()));

        $imagesFolder = $this->getUploadFolder($labelSet->lid) . '/images';
        mkdir($imagesFolder, 0777, true);
        file_put_contents($imagesFolder . '/image.png', 'image');

        return (int) $labelSet->lid;
    }

    /**
     * Returns the upload folder of a label set.
     *
     * @param int $lid The label set id
     * @return string The absolute path of the folder
     */
    private function getUploadFolder($lid)
    {
        return App()->getConfig('uploaddir') . '/labels/' . $lid;
    }
}
